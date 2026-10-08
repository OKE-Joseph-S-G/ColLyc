<?php

namespace Database\Seeders;

use App\Enums\PeriodeNonCoursType;
use App\Models\AnneeScolaire;
use App\Models\PeriodeNonCours;
use App\Models\Trimestre;
use Illuminate\Database\Seeder;

/**
 * Périodes sans cours de l'année scolaire 2025-2026 (arrêté interministériel n°010).
 *
 * `date_fin` est toujours INCLUSIVE. Toutes ces périodes ont
 * `jours_ouvres_inclus = false` : aucun jour de cours n'y est compté.
 *
 * RÈGLE DES DEMI-JOURNÉES (arrêté n°010) : l'arrêté libelle ces congés
 * « du <date>, après les cours de l'après-midi ». Le jour cité EST donc un jour
 * de cours — seul le matin a été dispenser — et la période non-cours ne
 * commence que le LENDEMAIN. On retient donc systématiquement le lendemain :
 *   - « du 19/12/2025, après les cours de l'après-midi » → congés du 20/12/2025 ;
 *   - « du 26/06/2026, après les cours de l'après-midi » → vacances du 27/06/2026.
 * Le dernier jour de cours de chaque trimestre (19/12, 01/04, 26/06) reste donc
 * un jour de travail à part entière.
 *
 * Seule exception : la pré-rentrée (08/09 → 12/09/2025), qui précède la rentrée
 * et ne retire donc aucun jour de cours.
 *
 * Le congé de détente (21/02 → 01/03/2026) est rattaché au T2 : il en réduit le
 * volume de travail sans modifier les bornes du trimestre.
 */
class PeriodeNonCoursSeeder extends Seeder
{
    public function run(): void
    {
        $annee = AnneeScolaire::query()
            ->where('libelle', '2025-2026')
            ->first();

        if ($annee === null) {
            $this->command?->warn('Année scolaire 2025-2026 introuvable : lancez AnneeScolaireSeeder avant PeriodeNonCoursSeeder.');

            return;
        }

        $trimestre2 = Trimestre::query()
            ->where('annee_scolaire_id', $annee->getKey())
            ->where('numero', 2)
            ->first();

        // `date_debut` = LENDEMAIN du jour cité par l'arrêté (« après les cours de
        // l'après-midi ») : ce jour-là reste un jour de cours complet.
        $periodes = [
            [
                // Avant la rentrée : aucun jour de cours à retirer.
                'libelle' => 'Pré-rentrée 2025-2026',
                'type' => PeriodeNonCoursType::PreRentree,
                'date_debut' => '2025-09-08',
                'date_fin' => '2025-09-12',
                'trimestre_id' => null,
            ],
            [
                // « du 19/12/2025, après les cours de l'après-midi » → 19/12 travaillé.
                'libelle' => 'Congés de fin du 1er trimestre',
                'type' => PeriodeNonCoursType::CongeFinTrimestre,
                'date_debut' => '2025-12-20',
                'date_fin' => '2026-01-04',
                'trimestre_id' => null,
            ],
            [
                // « du 20/02/2026, après les cours de l'après-midi » → 20/02 travaillé.
                'libelle' => 'Congé de détente',
                'type' => PeriodeNonCoursType::CongeDetente,
                'date_debut' => '2026-02-21',
                'date_fin' => '2026-03-01',
                'trimestre_id' => $trimestre2?->getKey(),
            ],
            [
                // « du 01/04/2026, après les cours de l'après-midi » → 01/04 travaillé.
                'libelle' => 'Congés de fin du 2e trimestre',
                'type' => PeriodeNonCoursType::CongeFinTrimestre,
                'date_debut' => '2026-04-02',
                'date_fin' => '2026-04-15',
                'trimestre_id' => null,
            ],
            [
                // « du 26/06/2026, après les cours de l'après-midi » → 26/06 travaillé.
                'libelle' => 'Grandes vacances 2025-2026',
                'type' => PeriodeNonCoursType::GrandesVacances,
                'date_debut' => '2026-06-27',
                'date_fin' => '2026-09-13',
                'trimestre_id' => null,
            ],
        ];

        foreach ($periodes as $periode) {
            PeriodeNonCours::updateOrCreate(
                [
                    'annee_scolaire_id' => $annee->getKey(),
                    'type' => $periode['type'],
                    'date_debut' => $periode['date_debut'],
                ],
                [
                    'libelle' => $periode['libelle'],
                    'date_fin' => $periode['date_fin'],
                    'etablissement_id' => $annee->etablissement_id,
                    'trimestre_id' => $periode['trimestre_id'],
                    'jours_ouvres_inclus' => false,
                ],
            );
        }
    }
}
