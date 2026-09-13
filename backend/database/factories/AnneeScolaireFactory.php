<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnneeScolaire>
 */
class AnneeScolaireFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        self::$sequence++;

        $debut = 2020 + self::$sequence;

        return [
            'libelle' => sprintf('%d-%d', $debut, $debut + 1),
            'date_debut' => sprintf('%d-09-15', $debut),
            'date_fin' => sprintf('%d-07-10', $debut + 1),
            'active' => false,
        ];
    }
}
