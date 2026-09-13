<?php

namespace Database\Seeders;

use App\Models\AnneeScolaire;
use Illuminate\Database\Seeder;

class AnneeScolaireSeeder extends Seeder
{
    public function run(): void
    {
        $annee = AnneeScolaire::updateOrCreate(
            ['libelle' => '2025-2026'],
            [
                'date_debut' => '2025-09-15',
                'date_fin' => '2026-07-10',
                'active' => true,
            ],
        );

        $trimestres = [
            ['numero' => 1, 'date_debut' => '2025-09-15', 'date_fin' => '2025-12-20', 'actif' => true],
            ['numero' => 2, 'date_debut' => '2026-01-05', 'date_fin' => '2026-03-31', 'actif' => false],
            ['numero' => 3, 'date_debut' => '2026-04-01', 'date_fin' => '2026-07-10', 'actif' => false],
        ];

        foreach ($trimestres as $trimestre) {
            $annee->trimestres()->updateOrCreate(
                ['numero' => $trimestre['numero']],
                $trimestre,
            );
        }
    }
}
