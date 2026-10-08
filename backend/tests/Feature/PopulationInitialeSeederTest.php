<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Enums\StatutInscription;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PopulationInitialeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Garantit le contrat de `PopulationInitialeSeeder` : une population initiale
 * exploitable (classes de la 6ème à la Tle, programme, corps enseignant, élèves
 * inscrits et parents) et strictement idempotente, sans aucun doublon.
 */
class PopulationInitialeSeederTest extends TestCase
{
    use RefreshDatabase;

    private const NB_ELEVES = 300;

    private const NB_ENSEIGNANTS = 60;

    private const NB_CLASSES = 19;

    private const NB_AFFECTATIONS = 190;

    /**
     * Le seeder s'appuie sur le référentiel (matières, niveau, année active,
     * établissement) : on part du même point de départ que `db:seed`.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    /**
     * L'école de démonstration doit tenir dans son plan.
     *
     * Une démo au-dessus de son plafond afficherait un bandeau d'abonnement
     * saturé et refuserait la première inscription : le seeder aurait produit une
     * démonstration inutilisable, et rien dans les autres tests ne l'aurait
     * signalé puisque les comptes de démonstration sont eux-mêmes dans le
     * plafond.
     */
    public function test_l_etablissement_de_demonstration_tient_dans_son_plan(): void
    {
        $ecole = Etablissement::query()->where('code', 'COL-DJAS26')->firstOrFail();

        $this->assertSame(StatutEtablissement::Actif, $ecole->statut);
        $this->assertTrue(
            $ecole->plan->suffitPour($ecole->elevesActifs()),
            sprintf(
                'L\'école de démonstration compte %d élèves pour un plan %s plafonné à %s.',
                $ecole->elevesActifs(),
                $ecole->plan->value,
                $ecole->plan->plafondEleves() ?? '∞',
            ),
        );
    }

    public function test_il_cree_dix_neuf_classes_de_la_sixieme_a_la_terminale(): void
    {

        $classes = Classe::query()->with('niveau')->get();

        $this->assertCount(self::NB_CLASSES, $classes);

        $noms = $classes->pluck('nom');
        $this->assertTrue($noms->contains('6ème M1'));
        $this->assertTrue($noms->contains('Tle D'));
        $this->assertSame(self::NB_CLASSES, $noms->unique()->count());

        foreach ($classes as $classe) {
            $this->assertSame(50, $classe->effectif_max, "Effectif maximal de {$classe->nom}");

            if (in_array($classe->niveau->code, ['2nde', '1ere', 'term'], true)) {
                $this->assertNotNull($classe->serie_id, "La classe {$classe->nom} doit porter une série.");
            } else {
                $this->assertNull($classe->serie_id, "La classe {$classe->nom} ne doit porter aucune série.");
            }
        }

        $parNiveau = $classes->groupBy(fn (Classe $classe): string => $classe->niveau->code);

        $this->assertSame(
            ['1ere', '2nde', '3eme', '4eme', '5eme', '6eme', 'term'],
            $parNiveau->keys()->sort()->values()->all(),
        );

        foreach (['6eme', '5eme', '4eme', '3eme'] as $niveau) {
            $this->assertCount(1, $parNiveau[$niveau], "Une seule classe M1 attendue pour le niveau {$niveau}");
        }

        foreach (['2nde', '1ere', 'term'] as $niveau) {
            $this->assertCount(5, $parNiveau[$niveau], "Cinq classes (A1, A2, B, C, D) attendues pour le niveau {$niveau}");
        }
    }

    public function test_chaque_classe_recupere_le_programme_de_son_niveau(): void
    {
        $this->assertSame(self::NB_CLASSES * Matiere::query()->count(), ClasseMatiere::query()->count());

        foreach (Classe::query()->get() as $classe) {
            $attendues = DB::table('matiere_niveau')
                ->where('niveau_id', $classe->niveau_id)
                ->pluck('matiere_id')
                ->sort()
                ->all();

            $this->assertNotEmpty($attendues, "Le niveau de {$classe->nom} n'a aucun programme");

            $this->assertSame(
                $attendues,
                $classe->classeMatieres()->pluck('matiere_id')->sort()->values()->all(),
                "Programme incomplet pour la classe {$classe->nom}",
            );
        }
    }

    public function test_il_cree_soixante_enseignants_tous_affectes_a_au_moins_une_classe(): void
    {
        $this->assertSame(self::NB_ENSEIGNANTS, Enseignant::query()->count());
        $this->assertSame(
            self::NB_ENSEIGNANTS,
            User::query()->where('role', Role::Enseignant)->count(),
            'Chaque fiche enseignant doit disposer d\'un compte.',
        );
        $this->assertSame(
            0,
            Enseignant::query()->whereNull('user_id')->count(),
            'Toute fiche enseignant doit être rattachée à un compte.',
        );

        $sansAffectation = Enseignant::query()
            ->whereDoesntHave('classeMatieres')
            ->pluck('matricule')
            ->all();

        $this->assertSame([], $sansAffectation, 'Des enseignants sont restés sans affectation.');
    }

    public function test_chaque_couple_classe_matiere_enseignee_est_couvert_une_seule_fois(): void
    {
        $enseignees = Matiere::query()->where('est_conduite', false)->pluck('id');

        $lignes = ClasseMatiere::query()
            ->whereIn('matiere_id', $enseignees)
            ->whereNotNull('enseignant_id')
            ->get(['classe_id', 'matiere_id', 'enseignant_id']);

        $this->assertCount(self::NB_AFFECTATIONS, $lignes);
        $this->assertCount(self::NB_CLASSES * $enseignees->count(), $lignes);

        $couples = $lignes->map(fn (ClasseMatiere $ligne): string => $ligne->classe_id.'-'.$ligne->matiere_id);
        $this->assertSame($couples->count(), $couples->unique()->count(), 'Un couple (classe, matière) est couvert plusieurs fois.');

        $doublons = $lignes
            ->groupBy(fn (ClasseMatiere $ligne): string => $ligne->classe_id.'-'.$ligne->enseignant_id)
            ->filter(fn ($groupe): bool => $groupe->count() > 1);

        $this->assertCount(0, $doublons, 'Un enseignant porte deux matières dans la même classe.');

        $incoherentes = DB::table('classe_matieres as cm')
            ->join('enseignants as e', 'e.id', '=', 'cm.enseignant_id')
            ->whereColumn('e.matiere_id', '!=', 'cm.matiere_id')
            ->count();

        $this->assertSame(0, $incoherentes, 'Un enseignant est affecté à une matière hors de sa spécialité.');
    }

    public function test_chaque_classe_a_un_professeur_principal_qui_y_enseigne(): void
    {
        $classes = Classe::query()->with('professeurPrincipal')->get();

        $this->assertCount(self::NB_CLASSES, $classes);

        foreach ($classes as $classe) {
            $this->assertNotNull($classe->professeurPrincipal, "La classe {$classe->nom} n'a pas de professeur principal.");

            $enseigneDansLaClasse = ClasseMatiere::query()
                ->where('classe_id', $classe->id)
                ->where('enseignant_id', $classe->professeurPrincipal->id)
                ->exists();

            $this->assertTrue(
                $enseigneDansLaClasse,
                "{$classe->professeurPrincipal->nom} est professeur principal de {$classe->nom} sans y enseigner.",
            );
        }
    }

    public function test_il_inscrit_les_trois_cents_eleves_sur_les_classes_de_l_annee_active(): void
    {
        $this->assertSame(self::NB_ELEVES, Eleve::query()->count());

        $this->assertSame(0, User::query()->where('role', Role::Eleve)->count(), 'Aucun compte élève ne doit être créé.');
        $this->assertSame(0, Eleve::query()->whereNotNull('user_id')->count(), 'Aucun élève ne doit être rattaché à un compte.');

        $matricules = Eleve::query()->orderBy('id')->pluck('matricule');
        $this->assertSame($matricules->count(), $matricules->unique()->count());

        $this->assertSame('ELV-2025-0001', $matricules->first());
        $this->assertSame('ELV-2025-0300', $matricules->last());

        $this->assertSame(self::NB_ELEVES, Inscription::query()->count());
        $this->assertSame(
            self::NB_ELEVES,
            Inscription::query()->where('statut', StatutInscription::Actif)->count(),
            'Toutes les inscriptions doivent être actives.',
        );

        $parClasse = Inscription::query()->get()->groupBy('classe_id');
        $this->assertCount(self::NB_CLASSES, $parClasse, 'Chaque classe doit recevoir des élèves.');

        $effectifs = $parClasse->map->count()->sort()->values()->all();
        $this->assertSame([15, 16], array_values(array_unique($effectifs)), 'Répartition non équilibrée des élèves.');
        $this->assertSame(self::NB_ELEVES, array_sum($effectifs));
    }

    public function test_il_cree_un_compte_parent_par_eleve_avec_des_coordonnees_uniques(): void
    {
        $this->assertSame(self::NB_ELEVES, User::query()->where('role', Role::Parent)->count());
        $this->assertSame(self::NB_ELEVES, DB::table('tuteur_eleves')->count());

        foreach (Eleve::query()->with('tuteurs')->cursor() as $eleve) {
            $this->assertCount(1, $eleve->tuteurs, "L'élève {$eleve->matricule} doit avoir exactement un tuteur.");
        }

        $partages = DB::table('tuteur_eleves')
            ->selectRaw('user_id, COUNT(*) as total')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $this->assertCount(0, $partages, 'Un compte parent est rattaché à plusieurs élèves.');

        $sansCoordonnees = Eleve::query()
            ->whereNull('tuteur_email')
            ->orWhereNull('tuteur_telephone')
            ->count();

        $this->assertSame(0, $sansCoordonnees, 'Un élève attend sa désignation de tuteur.');
    }

    public function test_les_comptes_generes_s_utilisent_le_mot_de_passe_attendu(): void
    {
        $comptes = User::query()
            ->whereIn('role', [Role::Enseignant, Role::Parent])
            ->get();

        $this->assertCount(self::NB_ENSEIGNANTS + self::NB_ELEVES, $comptes);

        foreach ($comptes->take(20) as $compte) {
            $this->assertTrue(
                Hash::check('password', $compte->password),
                "Le compte {$compte->email} n'expose pas le mot de passe « password ».",
            );
            $this->assertFalse((bool) $compte->doit_changer_mot_de_passe);
        }
    }

    public function test_les_adresses_et_telephones_sont_uniques_pour_eviter_les_fusions_de_comptes(): void
    {
        $emails = User::query()->pluck('email');
        $this->assertSame($emails->count(), $emails->unique()->count(), 'Deux comptes partagent la même adresse.');

        $emailsEnseignants = Enseignant::query()->pluck('email');
        $this->assertSame($emailsEnseignants->count(), $emailsEnseignants->unique()->count());

        // Le service rapproche les tuteurs par téléphone : la colonne doit être discriminant.
        $telephones = Eleve::query()->pluck('tuteur_telephone')->filter();
        $this->assertSame($telephones->count(), $telephones->unique()->count(), 'Deux élèves partagent le téléphone de leur tuteur.');
    }

    public function test_le_seeder_est_idempotent(): void
    {
        $reference = $this->empreinte();

        $this->seed(PopulationInitialeSeeder::class);
        $this->seed(PopulationInitialeSeeder::class);

        $this->assertSame($reference, $this->empreinte(), 'Une seconde exécution a modifié la base.');
    }

    public function test_le_seeder_preserve_les_affectations_et_designations_deja_enregistrees(): void
    {
        // Une désignation faite par la direction doit survivre au seeder.
        $classe = Classe::query()->where('nom', '6ème M1')->firstOrFail();
        $titulaire = ClasseMatiere::query()
            ->where('classe_id', $classe->id)
            ->whereNotNull('enseignant_id')
            ->firstOrFail();

        $classe->update(['professeur_principal_id' => $titulaire->enseignant_id]);

        // Une affectation déjà enregistrée dans une autre classe doit être conservée.
        $autreLigne = ClasseMatiere::query()
            ->whereNotNull('enseignant_id')
            ->where('classe_id', '!=', $classe->id)
            ->firstOrFail();

        $this->seed(PopulationInitialeSeeder::class);

        $this->assertDatabaseHas('classes', [
            'id' => $classe->id,
            'professeur_principal_id' => $titulaire->enseignant_id,
        ]);
        $this->assertDatabaseHas('classe_matieres', [
            'id' => $autreLigne->id,
            'enseignant_id' => $autreLigne->enseignant_id,
        ]);
        $this->assertSame(self::NB_AFFECTATIONS, ClasseMatiere::query()->whereNotNull('enseignant_id')->count());
    }

    /**
     * Empreinte logique de la population : elle détecte tout doublon ou toute perte
     * de relation sans dépendre de l'ordre des identifiants techniques.
     *
     * @return array<string, int>
     */
    private function empreinte(): array
    {
        return [
            'comptes' => User::query()->whereIn('role', [Role::Enseignant, Role::Parent])->count(),
            'enseignants' => Enseignant::query()->count(),
            'eleves' => Eleve::query()->count(),
            'classes' => Classe::query()->count(),
            'programme' => ClasseMatiere::query()->count(),
            'affectations' => ClasseMatiere::query()->whereNotNull('enseignant_id')->count(),
            'pp' => Classe::query()->whereNotNull('professeur_principal_id')->count(),
            'paires_tuteur' => DB::table('tuteur_eleves')->count(),
            'inscriptions' => DB::table('inscriptions')->count(),
        ];
    }
}
