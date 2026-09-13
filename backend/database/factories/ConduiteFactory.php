<?php

namespace Database\Factories;

use App\Models\Conduite;
use App\Models\Inscription;
use App\Models\Trimestre;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conduite>
 */
class ConduiteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inscription_id' => Inscription::factory(),
            'trimestre_id' => Trimestre::factory(),
            'note' => $this->faker->randomFloat(2, 10, 20),
            'observation' => null,
            'saisie_par' => null,
        ];
    }
}
