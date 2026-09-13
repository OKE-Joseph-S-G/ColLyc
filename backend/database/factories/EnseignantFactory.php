<?php

namespace Database\Factories;

use App\Enums\Sexe;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Matiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enseignant>
 */
class EnseignantFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        return [
            'matricule' => sprintf('ENS-%05d', ++self::$sequence),
            'nom' => strtoupper($this->faker->lastName()),
            'prenoms' => $this->faker->firstName(),
            'sexe' => Sexe::Masculin,
            'telephone' => '+2299'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'email' => $this->faker->unique()->safeEmail(),
            'diplome' => 'Licence',
            'matiere_id' => Matiere::factory(),
            'etablissement_id' => Etablissement::factory(),
            'user_id' => null,
        ];
    }
}
