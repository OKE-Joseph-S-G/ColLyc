<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use App\Models\Frais;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Frais>
 */
class FraisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'libelle' => 'Frais de scolarité — T1',
            'montant' => 25000,
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'trimestre_id' => null,
            'obligatoire' => true,
        ];
    }
}
