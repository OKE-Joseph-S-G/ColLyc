<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use App\Models\Trimestre;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trimestre>
 */
class TrimestreFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        return [
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'numero' => ++self::$sequence,
            'date_debut' => '2025-09-15',
            'date_fin' => '2025-12-20',
            'actif' => false,
        ];
    }

    /**
     * Indique explicitement le numéro du trimestre (1 à 3).
     */
    public function numero(int $numero): static
    {
        return $this->state(fn (): array => ['numero' => $numero]);
    }
}
