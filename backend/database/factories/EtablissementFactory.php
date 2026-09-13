<?php

namespace Database\Factories;

use App\Enums\TypeEtablissement;
use App\Models\Etablissement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Etablissement>
 */
class EtablissementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nom' => 'CEG '.$this->faker->city(),
            'code' => strtoupper($this->faker->unique()->lexify('CEG-????')),
            'type' => TypeEtablissement::Public,
            'ville' => $this->faker->city(),
        ];
    }
}
