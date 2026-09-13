<?php

namespace Database\Factories;

use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Note;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'evaluation_id' => Evaluation::factory(),
            'inscription_id' => Inscription::factory(),
            'valeur' => $this->faker->randomFloat(2, 5, 18),
            'absent' => false,
        ];
    }
}
