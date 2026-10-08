<?php

namespace Database\Factories;

use App\Enums\Sexe;
use App\Models\Enseignant;
use App\Models\Matiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enseignant>
 */
class EnseignantFactory extends Factory
{
    /**
     * Le compteur est statique et n'est jamais remis à zéro entre deux tests : on
     * l'initialise hors de la plage réellement utilisée en production
     * (`ENS-00001` à `ENS-00060`) pour qu'une fiche de factory ne puisse jamais
     * entrer en collision avec un matricule issu des seeders.
     */
    private const PREMIER_MATRICULE = 100000;

    private static int $sequence = 0;

    public function definition(): array
    {
        return [
            'matricule' => sprintf('ENS-%05d', self::PREMIER_MATRICULE + ++self::$sequence),
            'nom' => strtoupper($this->faker->lastName()),
            'prenoms' => $this->faker->firstName(),
            'sexe' => Sexe::Masculin,
            'telephone' => '+2299'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'email' => $this->faker->unique()->safeEmail(),
            'diplome' => 'Licence',
            'matiere_id' => Matiere::factory(),
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
            'user_id' => null,
        ];
    }
}
