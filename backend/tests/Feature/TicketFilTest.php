<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutTicket;
use App\Models\Etablissement;
use App\Models\TicketMessage;
use App\Models\TicketSupport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Fil de discussion d'un ticket de support.
 *
 * Chaque réponse, de l'école ou de la plateforme, devient un message du fil.
 * L'école ne peut lire que les tickets de sa propre école, et une réponse
 * d'école rouvre un ticket qu'on croyait réglé.
 *
 * Les identités sont créées avant toute requête HTTP : après une requête,
 * le guard d'authentification retient encore le dernier compte connecté et
 * le hook d'appartenance d'établissement refuserait de créer une autre identité.
 */
class TicketFilTest extends TestCase
{
    use RefreshDatabase;

    private function plateforme(): User
    {
        return User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
    }

    private function token(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('fil-ticket')->plainTextToken;
    }

    private function ecole(): Etablissement
    {
        return Etablissement::factory()->create();
    }

    private function directeur(Etablissement $ecole): User
    {
        return User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);
    }

    private function ouvrirTicket(Etablissement $ecole, User $directeur): TicketSupport
    {
        $this->withToken($this->token($directeur))
            ->postJson('/api/v1/support/tickets', [
                'sujet' => 'Import impossible',
                'message' => 'Le fichier est refusé.',
            ])
            ->assertCreated();

        return TicketSupport::query()->firstOrFail();
    }

    public function test_la_reponse_de_la_plateforme_entre_dans_le_fil(): void
    {
        $plateforme = $this->plateforme();
        $ecole = $this->ecole();
        $directeur = $this->directeur($ecole);
        $ticket = $this->ouvrirTicket($ecole, $directeur);

        $this->withToken($this->token($plateforme))
            ->postJson("/api/v1/plateforme/tickets/{$ticket->id}/repondre", [
                'reponse' => 'Utilisez le modèle fourni.',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.messages.0.role', 'plateforme')
            ->assertJsonPath('data.messages.0.contenu', 'Utilisez le modèle fourni.');

        $this->assertSame(1, TicketMessage::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_la_reponse_d_une_ecole_reouvre_le_ticket(): void
    {
        $plateforme = $this->plateforme();
        $ecole = $this->ecole();
        $directeur = $this->directeur($ecole);
        $ticket = $this->ouvrirTicket($ecole, $directeur);

        $this->withToken($this->token($plateforme))
            ->postJson("/api/v1/plateforme/tickets/{$ticket->id}/repondre", ['reponse' => 'Essayez le guide.'])
            ->assertOk();

        $this->withToken($this->token($directeur))
            ->postJson("/api/v1/support/tickets/{$ticket->id}/messages", [
                'message' => 'Toujours bloqué, voici une capture.',
            ])
            ->assertOk()
            ->assertJsonPath('data.statut', 'ouvert')
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.role', 'ecole');

        $this->assertSame(StatutTicket::Ouvert, $ticket->fresh()->statut);
    }

    public function test_une_ecole_ne_voit_pas_le_fil_d_un_ticket_d_une_autre(): void
    {
        $ecoleA = $this->ecole();
        $directeurA = $this->directeur($ecoleA);
        $ecoleB = $this->ecole();
        $directeurB = $this->directeur($ecoleB);

        $ticketA = $this->ouvrirTicket($ecoleA, $directeurA);

        $this->withToken($this->token($directeurB))
            ->getJson("/api/v1/support/tickets/{$ticketA->id}")
            ->assertNotFound();
    }

    public function test_la_plateforme_lit_le_fil_d_un_ticket(): void
    {
        $plateforme = $this->plateforme();
        $ecole = $this->ecole();
        $directeur = $this->directeur($ecole);
        $ticket = $this->ouvrirTicket($ecole, $directeur);

        $this->withToken($this->token($directeur))
            ->postJson("/api/v1/support/tickets/{$ticket->id}/messages", ['message' => 'C\'est résolu pour moi.'])
            ->assertOk();

        $this->withToken($this->token($plateforme))
            ->getJson("/api/v1/plateforme/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.etablissement.id', $ecole->id)
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.messages.0.role', 'ecole');
    }
}
