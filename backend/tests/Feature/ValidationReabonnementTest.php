<?php

namespace Tests\Feature;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutDemandeReabonnement;
use App\Enums\StatutEtablissement;
use App\Models\CoordonneeDepot;
use App\Models\DemandeReabonnement;
use App\Models\Etablissement;
use App\Models\PaiementAbonnement;
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Réabonnement : ce que la plateforme décide.
 *
 * Contrôle de la capture, puis un seul geste — valider, qui active l'école et
 * produit le reçu — ou refuser, motivé, en prévenant l'école. Aucun montant
 * n'est ressaisi : la demande porte déjà ce qui a été annoncé au client.
 */
class ValidationReabonnementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function ecole(array $attributs = []): Etablissement
    {
        return Etablissement::factory()->create($attributs);
    }

    private function direction(Etablissement $ecole, string $role = 'directeur'): User
    {
        return User::factory()->create([
            'role' => Role::from($role),
            'etablissement_id' => $ecole->id,
        ]);
    }

    private function plateforme(): User
    {
        return User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
    }

    private function demande(Etablissement $ecole, array $attributs = []): DemandeReabonnement
    {
        Storage::disk('local')->put('demandes-reabonnement/capture-existante.png', 'capture');

        $demande = new DemandeReabonnement(array_merge([
            'plan' => PlanColLyc::Pro,
            'periode' => PeriodeFacturation::Mensuel,
            'montant_fcfa' => 35_000,
            'mode_paiement' => 'mobile_money',
            'reference_transfert' => 'MM-2026-778811',
            'preuve_path' => 'demandes-reabonnement/capture-existante.png',
            'statut' => StatutDemandeReabonnement::EnAttente,
        ], $attributs));
        $demande->etablissement_id = $ecole->id;
        $demande->save();

        return $demande;
    }

    public function test_la_plateforme_liste_les_demandes_les_en_attente_en_tete(): void
    {
        $ecoleA = $this->ecole(['nom' => 'CEG A']);
        $ecoleB = $this->ecole(['nom' => 'CEG B']);
        $this->demande($ecoleA);
        $this->demande($ecoleB, ['statut' => StatutDemandeReabonnement::Rejetee]);

        $this->actingAs($this->plateforme())
            ->getJson('/api/v1/plateforme/reabonnements')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.statut', StatutDemandeReabonnement::EnAttente->value)
            ->assertJsonPath('data.1.statut', StatutDemandeReabonnement::Rejetee->value)
            ->assertJsonPath('data.0.etablissement.nom', 'CEG A');
    }

    public function test_la_validation_active_l_ecole_et_produit_un_recu(): void
    {
        Notification::fake();

        $ecole = $this->ecole(['nom' => 'CEG DJASSIN']);
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();
        $demande = $this->demande($ecole);

        $reponse = $this->actingAs($plateforme)
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider");

        $reponse->assertOk()
            ->assertJsonPath('data.statut', StatutDemandeReabonnement::Validee->value)
            ->assertJsonPath('abonnement.statut_libelle', StatutEtablissement::Actif->label());

        $paiement = PaiementAbonnement::query()->sole();
        $this->assertSame($ecole->id, $paiement->etablissement_id);
        $this->assertSame(PlanColLyc::Pro, $paiement->plan);
        $this->assertSame(35_000, $paiement->montant_fcfa);
        $this->assertSame('mobile_money', $paiement->mode_paiement);
        $this->assertSame(now()->toDateString(), $paiement->periode_debut->toDateString());
        $this->assertSame(now()->addMonth()->subDay()->toDateString(), $paiement->periode_fin->toDateString());
        $this->assertMatchesRegularExpression('/^AB-\d{4}-\d{4}$/', (string) $paiement->recu_numero);
        $this->assertStringContainsString('MM-2026-778811', (string) $paiement->note);

        $ecole->refresh();
        $this->assertSame(StatutEtablissement::Actif, $ecole->statut);
        $this->assertSame(now()->addMonth()->subDay()->toDateString(), $ecole->abonnement_jusqua->toDateString());

        $demande->refresh();
        $this->assertSame($plateforme->id, $demande->traite_par);
        $this->assertNotNull($demande->traite_le);

        // L'école apprend son activation par cloche et par e-mail.
        Notification::assertSentTo($directeur, CollycNotification::class, function (CollycNotification $notification, array $channels): bool {
            return in_array('database', $channels, true)
                && in_array('mail', $channels, true)
                && str_contains($notification->titre, 'réactivé');
        });
    }

    public function test_une_ecole_encore_couverte_est_prolongee(): void
    {
        Notification::fake();

        $couverture = now()->addDays(10)->toDateString();
        $ecole = $this->ecole([
            'statut' => StatutEtablissement::Actif,
            'abonnement_jusqua' => $couverture,
        ]);
        $demande = $this->demande($ecole);

        $this->actingAs($this->plateforme())
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider")
            ->assertOk();

        $paiement = PaiementAbonnement::query()->sole();

        // La période suivante démarre au lendemain : aucun jour facturé deux fois.
        $debutAttendu = Carbon::parse($couverture)->addDay()->toDateString();
        $this->assertSame($debutAttendu, $paiement->periode_debut->toDateString());
        $this->assertSame(
            Carbon::parse($debutAttendu)->addMonth()->subDay()->toDateString(),
            $paiement->periode_fin->toDateString(),
        );
    }

    public function test_une_demande_deja_traitee_ne_se_valide_plus(): void
    {
        Notification::fake();

        $ecole = $this->ecole();
        $this->direction($ecole);
        $demande = $this->demande($ecole);
        $plateforme = $this->plateforme();

        $this->actingAs($plateforme)
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider")
            ->assertOk();

        $this->actingAs($plateforme)
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider")
            ->assertStatus(409)
            ->assertJsonPath('code', 'demande_deja_traitee');

        $this->assertSame(1, PaiementAbonnement::query()->count());
    }

    public function test_le_refus_motive_previent_la_direction(): void
    {
        Notification::fake();

        $ecole = $this->ecole();
        $directeur = $this->direction($ecole);
        $demande = $this->demande($ecole);
        $plateforme = $this->plateforme();

        $this->actingAs($plateforme)->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/rejeter", [
            'motif' => 'Versement non retrouvé sur le compte ColLyc.',
        ])->assertOk()
            ->assertJsonPath('data.statut', StatutDemandeReabonnement::Rejetee->value);

        $this->assertSame(0, PaiementAbonnement::query()->count());

        $demande->refresh();
        $this->assertSame('Versement non retrouvé sur le compte ColLyc.', $demande->motif_rejet);
        $this->assertSame($plateforme->id, $demande->traite_par);

        Notification::assertSentTo($directeur, CollycNotification::class, function (CollycNotification $notification): bool {
            return str_contains($notification->titre, 'refusée')
                && str_contains($notification->message, 'Versement non retrouvé');
        });
    }

    public function test_un_directeur_ne_peut_pas_controler_les_demandes(): void
    {
        $ecole = $this->ecole();
        $demande = $this->demande($ecole);
        $directeur = $this->direction($ecole);

        $this->actingAs($directeur)->getJson('/api/v1/plateforme/reabonnements')->assertForbidden();
        $this->actingAs($directeur)->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider")->assertForbidden();
        $this->actingAs($directeur)->getJson("/api/v1/plateforme/reabonnements/{$demande->id}/preuve")->assertForbidden();
        $this->actingAs($directeur)->putJson('/api/v1/plateforme/depots', [
            'coordonnees' => [['label' => 'Orange Money', 'valeur' => '+229 97 00 00 01']],
        ])->assertForbidden();

        $this->assertSame(StatutDemandeReabonnement::EnAttente, $demande->fresh()->statut);
    }

    public function test_les_comptes_de_depot_se_saisissent_par_la_plateforme(): void
    {
        $plateforme = $this->plateforme();

        $this->actingAs($plateforme)->putJson('/api/v1/plateforme/depots', [
            'coordonnees' => [
                ['label' => 'Orange Money', 'valeur' => '+229 97 00 00 01'],
                ['label' => 'Compte UBA', 'valeur' => 'BJ01 1234 5678 9012 3456'],
            ],
        ])->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.label', 'Orange Money')
            ->assertJsonPath('data.1.label', 'Compte UBA');

        // Une nouvelle saisie remplace la précédente : les comptes changent,
        // il n'y en a jamais deux versions en base.
        $this->actingAs($plateforme)->putJson('/api/v1/plateforme/depots', [
            'coordonnees' => [
                ['label' => 'Moov Money', 'valeur' => '+229 97 00 00 02'],
            ],
        ])->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame(1, CoordonneeDepot::query()->count());
        $this->assertSame('Moov Money', CoordonneeDepot::query()->sole()->label);
    }

    public function test_une_saisie_de_depot_vide_est_refusee(): void
    {
        $this->actingAs($this->plateforme())->putJson('/api/v1/plateforme/depots', [
            'coordonnees' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('coordonnees');
    }

    public function test_la_capture_se_lit_de_la_plateforme_et_de_son_ecole(): void
    {
        $ecole = $this->ecole();
        $autreEcole = $this->ecole();
        $demande = $this->demande($ecole);
        $directionAutre = $this->direction($autreEcole);

        $this->actingAs($this->plateforme())
            ->get("/api/v1/plateforme/reabonnements/{$demande->id}/preuve")
            ->assertOk();

        $this->actingAs($this->direction($ecole))
            ->get("/api/v1/support/reabonnement/{$demande->id}/preuve")
            ->assertOk()
            ->assertHeader(
                'Content-Disposition',
                'inline; filename=capture-virement-REAB-'.sprintf('%04d', $demande->id),
            );

        $this->actingAs($directionAutre)
            ->getJson("/api/v1/support/reabonnement/{$demande->id}/preuve")
            ->assertNotFound();
    }
}
