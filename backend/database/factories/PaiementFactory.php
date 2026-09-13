<?php

namespace Database\Factories;

use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Paiement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Paiement>
 */
class PaiementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'eleve_id' => Eleve::factory(),
            'frais_id' => Frais::factory(),
            'montant' => 25000,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'especes',
            'reference' => null,
            'recu_numero' => null,
        ];
    }
}
