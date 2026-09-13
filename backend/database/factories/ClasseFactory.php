<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Etablissement;
use App\Models\Niveau;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Classe>
 */
class ClasseFactory extends Factory
{
    public function definition(): array
    {
        $niveau = Niveau::factory()->create();

        return [
            'nom' => '3ème A',
            'niveau_id' => $niveau->id,
            'serie_id' => null,
            'etablissement_id' => Etablissement::factory(),
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'effectif_max' => 60,
            'professeur_principal_id' => null,
        ];
    }
}
