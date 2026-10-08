<?php

namespace Database\Factories;

use App\Enums\PeriodeNonCoursType;
use App\Models\AnneeScolaire;
use App\Models\PeriodeNonCours;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PeriodeNonCours>
 */
class PeriodeNonCoursFactory extends Factory
{
    public function definition(): array
    {
        $debut = $this->faker->dateTimeBetween('2025-09-01', '2026-03-31');

        return [
            'libelle' => 'Période non-cours',
            'type' => $this->faker->randomElement(PeriodeNonCoursType::cases()),
            'date_debut' => $debut->format('Y-m-d'),
            'date_fin' => (clone $debut)->modify('+6 days')->format('Y-m-d'),
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'trimestre_id' => null,
            'jours_ouvres_inclus' => false,
        ];
    }
}
