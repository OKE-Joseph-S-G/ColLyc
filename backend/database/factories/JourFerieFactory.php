<?php

namespace Database\Factories;

use App\Enums\JourFerieCategorie;
use App\Models\AnneeScolaire;
use App\Models\JourFerie;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JourFerie>
 */
class JourFerieFactory extends Factory
{
    public function definition(): array
    {
        $date = $this->faker->dateTimeBetween('2025-01-01', '2026-12-31');

        return [
            'date' => $date->format('Y-m-d'),
            'libelle' => $this->faker->randomElement([
                'Fête du Travail',
                'Fête de l\'Ascension',
                'Lundi de Pentecôte',
                'Fêtes des cultes et traditions du Bénin',
            ]),
            'categorie' => $this->faker->randomElement(JourFerieCategorie::cases()),
            // Le jour férié est toujours rattaché à une année : c'est de là
            // qu'il tient son établissement.
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'chome' => true,
        ];
    }
}
