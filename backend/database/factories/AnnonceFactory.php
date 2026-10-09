<?php

namespace Database\Factories;

use App\Enums\AudienceAnnonce;
use App\Models\Annonce;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Annonce>
 */
class AnnonceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
            'auteur_id' => User::factory(),
            'titre' => 'Information de la direction',
            'contenu' => 'Une information importante à lire attentivement.',
            'audience' => AudienceAnnonce::Tous,
            'publie_le' => now(),
        ];
    }
}
