<?php

namespace Database\Factories;

use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Matiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClasseMatiere>
 */
class ClasseMatiereFactory extends Factory
{
    public function definition(): array
    {
        return [
            'classe_id' => Classe::factory(),
            'matiere_id' => Matiere::factory(),
            'coefficient' => 1,
            'nb_interros_prevus' => 2,
            'nb_devoirs_prevus' => 2,
            'enseignant_id' => null,
        ];
    }
}
