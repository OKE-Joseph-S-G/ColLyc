<?php

namespace Database\Factories;

use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'canal' => 'email',
            'sujet' => 'Information ColLyc',
            'contenu' => 'Bonjour, votre enfant est en règle.',
            'statut' => 'envoye',
            'destinataires_count' => 1,
            'destinataires' => [['nom' => 'Tuteur', 'email' => 'tuteur@example.com']],
            'emetteur_id' => User::factory(),
        ];
    }
}
