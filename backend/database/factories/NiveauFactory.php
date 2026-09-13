<?php

namespace Database\Factories;

use App\Enums\Cycle;
use App\Models\Niveau;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Niveau>
 */
class NiveauFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('niv-??'),
            'nom' => '6ème',
            'cycle' => Cycle::Premier,
            'ordre' => 1,
        ];
    }
}
