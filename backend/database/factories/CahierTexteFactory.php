<?php

namespace Database\Factories;

use App\Models\CahierTexte;
use App\Models\Classe;
use App\Models\Matiere;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CahierTexte>
 */
class CahierTexteFactory extends Factory
{
    /** Mardi du premier trimestre officiel (07/10/2025) : jour de cours garanti. */
    public const JOUR_DE_COURS = '2025-10-07';

    public function definition(): array
    {
        return [
            'classe_id' => Classe::factory(),
            'matiere_id' => Matiere::factory(),
            'user_id' => User::factory(),
            'date_cours' => self::JOUR_DE_COURS,
            'titre_chapitre' => 'Chapitre 1 : notions de base',
            'contenu' => 'Cours magistral et exercices d\'application.',
            'travail_a_faire' => 'Exercices 1 à 5 page 12.',
        ];
    }

    /** Séance de rattrapage : samedi, hors jour de cours officiel. */
    public function rattrapage(?string $date = null): static
    {
        return $this->state(fn (): array => ['date_cours' => $date ?? '2025-10-11']);
    }
}
