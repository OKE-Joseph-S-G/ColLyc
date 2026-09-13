<?php

namespace Database\Factories;

use App\Enums\TypeEvaluation;
use App\Models\ClasseMatiere;
use App\Models\Evaluation;
use App\Models\Trimestre;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Evaluation>
 */
class EvaluationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'classe_matiere_id' => ClasseMatiere::factory(),
            'trimestre_id' => Trimestre::factory(),
            'enseignant_id' => null,
            'type' => TypeEvaluation::Interrogation,
            'numero' => 1,
            'date_evaluation' => now()->format('Y-m-d'),
            'duree_minutes' => 30,
            'note_max' => 20,
            'titre' => null,
        ];
    }

    public function interrogation(int $numero = 1): static
    {
        return $this->state(fn (): array => ['type' => TypeEvaluation::Interrogation, 'numero' => $numero]);
    }

    public function devoir(int $numero = 1): static
    {
        return $this->state(fn (): array => ['type' => TypeEvaluation::Devoir, 'numero' => $numero]);
    }
}
