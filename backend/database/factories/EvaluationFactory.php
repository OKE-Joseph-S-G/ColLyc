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
    /**
     * Mardi du premier trimestre officiel (07/10/2025) : jour de cours garanti,
     * hors férié et hors période non-cours.
     *
     * Volontairement DÉTERMINISTE et non `now()` : la saisie de notes est
     * refusée en 422 sur un jour qui n'est pas un jour de cours. Avec `now()`,
     * toute note enregistrée un samedi ou un dimanche par cette factory
     * échouerait — et surtout, le résultat d'un test changerait selon le jour où
     * on le lance. Les tests de saisie需要一个 jour de cours connu à l'avance.
     */
    public const JOUR_DE_COURS = '2025-10-07';

    public function definition(): array
    {
        return [
            'classe_matiere_id' => ClasseMatiere::factory(),
            'trimestre_id' => Trimestre::factory(),
            'enseignant_id' => null,
            'type' => TypeEvaluation::Interrogation,
            'numero' => 1,
            'date_evaluation' => self::JOUR_DE_COURS,
            'rattrapage' => null,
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

    /** Évaluation planifiée un jour de cours officiel (défaut de la factory). */
    public function jourDeCours(?string $date = null): static
    {
        return $this->state(fn (): array => [
            'date_evaluation' => $date ?? self::JOUR_DE_COURS,
            'rattrapage' => null,
        ]);
    }

    /**
     * Évaluation de rattrapage : déroge à la règle du jour de cours (samedi,
     * congé, vacances). N'est jamais acceptée un jour férié chômé.
     */
    public function rattrapage(?string $date = null): static
    {
        return $this->state(fn (): array => [
            'date_evaluation' => $date ?? '2025-10-11',
            'rattrapage' => true,
        ]);
    }
}
