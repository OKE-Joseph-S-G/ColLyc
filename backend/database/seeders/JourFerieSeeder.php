<?php

namespace Database\Seeders;

use App\Enums\JourFerieCategorie;
use App\Models\AnneeScolaire;
use App\Models\JourFerie;
use Illuminate\Database\Seeder;

/**
 * Fêtes et jours fériés de l'année scolaire 2025-2026.
 *
 * Source : arrêté interministériel n°010. Toutes ces journées sont chômées,
 * aucune exception, et ne sont donc jamais des jours de cours.
 *
 * Les deux jours des cultes et traditions (08 et 09/01/2026) sont deux fêtes
 * distinctes : le 09 n'est pas un jour de report du 08.
 */
class JourFerieSeeder extends Seeder
{
    public function run(): void
    {
        $annee = AnneeScolaire::query()
            ->where('libelle', '2025-2026')
            ->first();

        if ($annee === null) {
            $this->command?->warn('Année scolaire 2025-2026 introuvable : Langer AnneeScolaireSeeder avant JourFerieSeeder.');

            return;
        }

        $fetes = [
            ['date' => '2026-01-08', 'libelle' => 'Fêtes des cultes et traditions du Bénin', 'categorie' => JourFerieCategorie::FeteReligieuse],
            ['date' => '2026-01-09', 'libelle' => 'Fêtes des cultes et traditions du Bénin', 'categorie' => JourFerieCategorie::FeteReligieuse],
            ['date' => '2026-05-01', 'libelle' => 'Fête du Travail', 'categorie' => JourFerieCategorie::FeteCivique],
            ['date' => '2026-05-14', 'libelle' => 'Fête de l\'Ascension', 'categorie' => JourFerieCategorie::FeteReligieuse],
            ['date' => '2026-05-25', 'libelle' => 'Lundi de Pentecôte', 'categorie' => JourFerieCategorie::FeteReligieuse],
        ];

        foreach ($fetes as $fete) {
            JourFerie::updateOrCreate(
                ['date' => $fete['date'], 'annee_scolaire_id' => $annee->getKey()],
                [
                    'libelle' => $fete['libelle'],
                    'categorie' => $fete['categorie'],
                    'etablissement_id' => $annee->etablissement_id,
                    'chome' => true,
                ],
            );
        }
    }
}
