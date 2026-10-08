<?php

namespace Database\Factories;

use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Matiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmploiDuTemps>
 */
class EmploiDuTempsFactory extends Factory
{
    /**
     * Produit par défaut un créneau de GRILLE HEBDOMADAIRE déterministe
     * (lundi 08:00-09:00), hors férié et hors période non-cours de l'année
     * officielle.
     *
     * Pour un créneau cohérent avec le programme d'une classe — l'enseignant
     * étant alors celui affecté à la matière — utiliser `pourCours()`.
     */
    public function definition(): array
    {
        return [
            'classe_id' => Classe::factory(),
            'matiere_id' => Matiere::factory(),
            'enseignant_id' => Enseignant::factory(),
            'jour' => 'lundi',
            'date' => null,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ];
    }

    /** Séance de la grille hebdomadaire. */
    public function hebdomadaire(string $jour = 'lundi', string $debut = '08:00', string $fin = '09:00', ?string $salle = 'B12'): static
    {
        return $this->state(fn (): array => [
            'jour' => $jour,
            'date' => null,
            'heure_debut' => $debut,
            'heure_fin' => $fin,
            'salle' => $salle,
        ]);
    }

    /** Séance exceptionnelle datée (rattrapage, cours déplacé…). */
    public function datee(string $date, string $debut = '08:00', string $fin = '09:00', ?string $salle = 'B12'): static
    {
        return $this->state(fn (): array => [
            'date' => $date,
            'heure_debut' => $debut,
            'heure_fin' => $fin,
            'salle' => $salle,
        ]);
    }

    /**
     * Aligne le créneau sur l'affectation réelle (classe, matière, enseignant).
     */
    public function pourCours(ClasseMatiere $cours): static
    {
        return $this->state(fn (): array => [
            'classe_id' => $cours->classe_id,
            'matiere_id' => $cours->matiere_id,
            'enseignant_id' => $cours->enseignant_id,
        ]);
    }
}
