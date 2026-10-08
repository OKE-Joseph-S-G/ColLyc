<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Socle multi-locataires : chaque collège est un tenant d'une base unique.
 *
 * Trois tables portaient déjà `etablissement_id` (`users`, `classes`,
 * `enseignants`). Cette migration rattache les autres **ancres** au même
 * tenant, parce qu'une donnée d'école doit pouvoir être filtrée sans passer
 * par une jointure :
 *
 * - `eleves` : la fiche élève est la racine des notes, bulletins et absences.
 *   Elle était seulement déductible via `inscriptions`, ce qui la rendait
 *   invisible à tout filtrage direct et impossible à cloisonner.
 * - `annee_scolaires` : chaque école a sa propre année active ET son propre
 *   calendrier de congés, donc ses propres lignes. Le libellé « 2025-2026 »
 *   n'est plus unique globalement, seulement par établissement.
 * - `jours_feries`, `periodes_non_cours`, `trimestres` : le calendrier officiel
 *   diffère d'un collège à l'autre ; sans clé tenant, les jours fériés d'une
 *   école s'appliqueraient aux autres.
 * - `config_sms`, `config_alertes` : une configuration par école (numéro
 *   d'expéditeur, seuils d'alerte), et non un réglage global unique.
 *
 * Les tables déjà atteignables par une ancre (`notes`, `bulletins`,
 * `paiements`, `frais`, `absences`, `emploi_du_temps`, `inscriptions`,
 * `evaluations`, `conduites`, `cahier_textes`, `bulletin_matieres`,
 * `alertes_envoyees`, `messages`) n'ont PAS de clé tenant : la dupliquer
 * ouvrirait un second chemin d'écriture capable de diverger de son ancre.
 * Elles se filtrent par leur ancre, ce qui garantit la cohérence.
 *
 * Les unicités passent de « global » à « par établissement » : deux collèges
 * produisent tous deux un matricule `2025-0001`. C'est certain, pas
 * hypothétique, dès le premier jour du SaaS.
 *
 * `users.email` reste UNIQUE globalement à ce stade : la connexion par email
 * seul deviendrait ambiguë dès qu'un parent aurait un enfant dans deux écoles.
 * Lever cette contrainte est un chantier distinct (Phase 2), qui imposera de
 * demander l'établissement à la connexion.
 */
return new class extends Migration
{
    /** Ancrés tenant obligatoires : une ligne d'école sans tenant n'a pas de sens. */
    private const ANCRES = ['eleves', 'annee_scolaires', 'trimestres', 'periodes_non_cours'];

    /** Ancrés tenant facultatifs : une ligne peut n'être rattachée à aucune année. */
    private const ANCRES_OPTIONNELLES = ['jours_feries'];

    /** Une seule ligne de configuration par établissement. */
    private const CONFIGURATIONS = ['config_sms', 'config_alertes'];

    public function up(): void
    {
        $this->ajouterColonnes();

        // Sans collège en base (installation neuve), il n'y a rien à rattacher.
        $etablissementId = DB::table('etablissements')->orderBy('id')->value('id');

        if ($etablissementId !== null) {
            $this->rattacherDonneesExistantes((int) $etablissementId);
        }

        $this->replacerUnicitesGlobales();
    }

    public function down(): void
    {
        $this->restaurerUnicitesGlobales();

        foreach (array_merge(self::ANCRES, self::ANCRES_OPTIONNELLES, self::CONFIGURATIONS) as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropForeign([$table.'_etablissement_id_foreign']);
                $blueprint->dropColumn('etablissement_id');
            });
        }
    }

    /**
     * Toutes les colonnes naissent nullables, et le restent.
     *
     * À l'installation neuve, aucune école n'existe encore : c'est l'admin
     * plateforme qui crée la première. Une contrainte NOT NULL rendrait la
     * migration impossible sur une base vide, et ferait diverger le schéma entre
     * une installation neuve et la base de développement (qui, elle, a déjà un
     * collège). L'appartenance obligatoire à un tenant est donc imposée au niveau
     * applicatif, à la création de la ligne.
     *
     * Une ligne sans tenant n'appartient à personne : elle est invisible de toute
     * école et ne remonte que chez l'admin plateforme. C'est le comportement
     * fermé qui convient à une donnée scolaire.
     */
    private function ajouterColonnes(): void
    {
        foreach (array_merge(self::ANCRES, self::ANCRES_OPTIONNELLES, self::CONFIGURATIONS) as $table) {
            if (Schema::hasColumn($table, 'etablissement_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                // La clé étrangère crée déjà l'index sur la colonne : pas de
                // second index, sinon MySQL refuse (erreur 1072).
                $blueprint->unsignedBigInteger('etablissement_id')->nullable();
                $blueprint->foreign('etablissement_id')->references('id')->on('etablissements')->cascadeOnDelete();
            });
        }
    }

    /**
     * La base ne contient qu'un collège : on rattache tout à cet établissement
     * pour que l'existant reste cohérent, et pour que ce collège devienne le
     * premier client réel de la plateforme.
     */
    private function rattacherDonneesExistantes(int $etablissementId): void
    {
        // La fiche élève suit l'inscription active la plus récente : c'est elle
        // qui dit dans quelle classe — donc dans quel collège — l'élève est en cours.
        DB::statement(
            "UPDATE eleves e
             LEFT JOIN (
                 SELECT i.eleve_id, c.etablissement_id
                 FROM inscriptions i
                 JOIN classes c ON c.id = i.classe_id
                 WHERE i.statut = 'actif'
                 ORDER BY i.id DESC
             ) dernier ON dernier.eleve_id = e.id
             SET e.etablissement_id = COALESCE(dernier.etablissement_id, ?)",
            [$etablissementId],
        );

        foreach (array_merge(['annee_scolaires'], self::CONFIGURATIONS) as $table) {
            DB::table($table)->whereNull('etablissement_id')->update(['etablissement_id' => $etablissementId]);
        }

        foreach (['jours_feries', 'periodes_non_cours', 'trimestres'] as $table) {
            DB::statement(
                "UPDATE `$table` t
                 LEFT JOIN annee_scolaires a ON a.id = t.annee_scolaire_id
                 SET t.etablissement_id = COALESCE(a.etablissement_id, ?)",
                [$etablissementId],
            );
        }

        // Les parents n'avaient aucun établissement : on le déduit de leurs enfants,
        // eux-mêmes rattachés à l'instant. Sans cela, 300 comptes resteraient
        // hors de tout périmètre d'école.
        DB::statement(
            'UPDATE users u
             LEFT JOIN (
                 SELECT t.user_id, MIN(e.etablissement_id) AS etablissement_id
                 FROM tuteur_eleves t
                 JOIN eleves e ON e.id = t.eleve_id
                 GROUP BY t.user_id
             ) rattachement ON rattachement.user_id = u.id
             SET u.etablissement_id = COALESCE(rattachement.etablissement_id, ?)
             WHERE u.etablissement_id IS NULL',
            [$etablissementId],
        );
    }

    /**
     * Un matricule n'a de sens que dans son école, et une école ne peut avoir
     * qu'une configuration SMS et qu'un jeu de seuils d'alerte.
     */
    private function replacerUnicitesGlobales(): void
    {
        Schema::table('eleves', function (Blueprint $blueprint): void {
            $blueprint->dropUnique('eleves_matricule_unique');
            $blueprint->unique(['etablissement_id', 'matricule'], 'eleves_etablissement_matricule_unique');
        });

        Schema::table('enseignants', function (Blueprint $blueprint): void {
            $blueprint->dropUnique('enseignants_matricule_unique');
            $blueprint->unique(['etablissement_id', 'matricule'], 'enseignants_etablissement_matricule_unique');
        });

        Schema::table('annee_scolaires', function (Blueprint $blueprint): void {
            $blueprint->dropUnique('annee_scolaires_libelle_unique');
            $blueprint->unique(['etablissement_id', 'libelle'], 'annee_scolaires_etablissement_libelle_unique');
        });

        foreach (self::CONFIGURATIONS as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->unique('etablissement_id', $table.'_etablissement_id_unique');
            });
        }
    }

    private function restaurerUnicitesGlobales(): void
    {
        Schema::table('eleves', function (Blueprint $blueprint): void {
            $blueprint->dropUnique('eleves_etablissement_matricule_unique');
            $blueprint->unique('matricule', 'eleves_matricule_unique');
        });

        Schema::table('enseignants', function (Blueprint $blueprint): void {
            $blueprint->dropUnique('enseignants_etablissement_matricule_unique');
            $blueprint->unique('matricule', 'enseignants_matricule_unique');
        });

        Schema::table('annee_scolaires', function (Blueprint $blueprint): void {
            $blueprint->dropUnique('annee_scolaires_etablissement_libelle_unique');
            $blueprint->unique('libelle', 'annee_scolaires_libelle_unique');
        });

        foreach (self::CONFIGURATIONS as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->dropUnique($table.'_etablissement_id_unique');
            });
        }
    }
};
