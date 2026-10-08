<?php

namespace Database\Factories;

use App\Enums\Sexe;
use App\Models\Eleve;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Eleve>
 */
class EleveFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        return [
            'matricule' => sprintf('ELV-%05d', ++self::$sequence),
            'nom' => strtoupper($this->faker->lastName()),
            'prenoms' => $this->faker->firstName(),
            'sexe' => Sexe::Masculin,
            'date_naissance' => $this->faker->dateTimeBetween('-20 years', '-10 years')->format('Y-m-d'),
            'lieu_naissance' => $this->faker->city(),
            'nationalite' => 'Béninoise',
            'tuteur_nom' => $this->faker->name(),
            'tuteur_telephone' => '+2299'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ];
    }

    public function feminin(): static
    {
        return $this->state(fn (): array => ['sexe' => Sexe::Feminin]);
    }
}
