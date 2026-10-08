<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Niveau;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Classe>
 */
class ClasseFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        $niveau = Niveau::factory()->create();

        return [
            // Un nom de classe est unique par école et par année : deux classes
            // créées d'affilée sur la même année doivent donc différer.
            'nom' => sprintf('3ème %s', chr(65 + (self::$sequence++ % 26))),
            'niveau_id' => $niveau->id,
            'serie_id' => null,
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'effectif_max' => 60,
            'professeur_principal_id' => null,
        ];
    }
}
