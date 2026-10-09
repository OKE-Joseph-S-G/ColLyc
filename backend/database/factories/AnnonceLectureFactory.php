<?php

namespace Database\Factories;

use App\Models\Annonce;
use App\Models\AnnonceLecture;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnnonceLecture>
 */
class AnnonceLectureFactory extends Factory
{
    public function definition(): array
    {
        return [
            'annonce_id' => Annonce::factory(),
            'user_id' => User::factory(),
            'lu_le' => now(),
        ];
    }
}
