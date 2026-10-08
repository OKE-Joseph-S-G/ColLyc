<?php

namespace Database\Seeders;

use App\Models\AnneeScolaire;
use App\Models\Etablissement;
use Illuminate\Database\Seeder;

class AnneeScolaireSeeder extends Seeder
{
    /** Trimestre en cours au moment du seed (scolarité béninoise : rentrée de septembre). */
    private const TRIMESTRE_ACTIF = 1;

    /**
     * Calendrier officiel de l'année scolaire 2025-2026 (arrêté interministériel
     * n°010). Volumes officiels de l'arrêté, pour mémoire :
     *   T1 = 14 semaines de travail   (15/09/2025 → 19/12/2025)
     *   T2 = 11 semaines et 3 jours   (05/01/2026 → 01/04/2026, congé de détente
     *                                   du 20/02 au 01/03/2026 exclu du décompte)
     *   T3 = 10 semaines et 2 jours   (16/04/2026 → 26/06/2026)
     *
     * Aucun volume n'est stocké en base : il se recalcule à la volée via
     * CalendrierScolaireService::joursTravailEntre(), qui lit ces dates.
     *
     * L'année scolaire s'achève le 13/09/2026 (dernier jour des grandes vacances),
     * ce qui laisse le 14/09/2026 comme reprise effective des activités pédagogiques.
     */
    public function run(): void
    {
        $etablissement = $this->etablissementCible();

        // Les dates ne sont pas écrites ici : elles viennent de config/calendrier.php,
        // que l'inscription d'une école réelle lit aussi. Deux copies de l'arrêté
        // finiraient par diverger, et les volumes horaires avec.
        $modele = config('calendrier.annee_scolaire');

        $annee = AnneeScolaire::updateOrCreate(
            ['etablissement_id' => $etablissement->id, 'libelle' => $modele['libelle']],
            [
                'date_debut' => $modele['date_debut'],
                'date_fin' => $modele['date_fin'],
                'active' => true,
            ],
        );

        foreach ($modele['trimestres'] as $trimestre) {
            $annee->trimestres()->updateOrCreate(
                ['numero' => $trimestre['numero']],
                [
                    'etablissement_id' => $etablissement->id,
                    'numero' => $trimestre['numero'],
                    'date_debut' => $trimestre['date_debut'],
                    'date_fin' => $trimestre['date_fin'],
                    'actif' => $trimestre['numero'] === self::TRIMESTRE_ACTIF,
                ],
            );
        }

        // Invariant : une seule année active et un seul trimestre actif, quelle que
        // soit la façon dont la base a été remplie auparavant (seeders de démo, etc.).
        // Le périmètre est celui de l'école : chaque école a sa propre année active.
        AnneeScolaire::query()
            ->deLEtablissement($etablissement->id)
            ->whereKeyNot($annee->getKey())
            ->where('active', true)
            ->update(['active' => false]);

        $annee->trimestres()
            ->where('numero', '!=', self::TRIMESTRE_ACTIF)
            ->where('actif', true)
            ->update(['actif' => false]);

        $annee->trimestres()
            ->where('numero', self::TRIMESTRE_ACTIF)
            ->update(['actif' => true]);
    }

    /**
     * Année scolaire servant de référence de démonstration.
     *
     * L'année appartient à une école : on la rattache donc à l'école de
     * démonstration si aucune n'existe encore. Sans cela l'année resterait
     * orpheline, invisible de toute requête d'école, et aucun compte ne
     * trouverait d'année active.
     */
    private function etablissementCible(): Etablissement
    {
        if ($etablissement = Etablissement::query()->first()) {
            return $etablissement;
        }

        $this->call(EtablissementSeeder::class);

        return Etablissement::query()->firstOrFail();
    }
}
