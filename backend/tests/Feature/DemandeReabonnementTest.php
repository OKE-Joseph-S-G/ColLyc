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
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Réabonnement : ce que l'école dépose.
 *
 * L'école choisit son plan, verse sur un compte ColLyc, et joint la capture de
 * la notification de transfert. La pièce est obligatoire — sans elle, la
 * plateforme n'a rien à contrôler — et le montant vient du catalogue, jamais
 * d'une saisie : c'est le prix annoncé qui doit être payé.
 */
class DemandeReabonnementTest extends TestCase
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

    /** Une demande déjà déposée, avec sa capture rangée sur le disque privé. */
    private function demande(Etablissement $ecole, array $attributs = []): DemandeReabonnement
    {
        Storage::disk('local')->put('demandes-reabonnement/capture-existante.png', 'capture');

        $demande = new DemandeReabonnement(array_merge([
            'plan' => PlanColLyc::Pro,
            'periode' => PeriodeFacturation::Mensuel,
            'montant_fcfa' => 35_000,
            'mode_paiement' => 'mobile_money',
            'preuve_path' => 'demandes-reabonnement/capture-existante.png',
            'statut' => StatutDemandeReabonnement::EnAttente,
        ], $attributs));
        $demande->etablissement_id = $ecole->id;
        $demande->save();

        return $demande;
    }

    public function test_les_comptes_de_depot_sont_lus_par_les_ecoles(): void
    {
        CoordonneeDepot::query()->create(['label' => 'Orange Money', 'valeur' => '+229 97 00 00 01', 'ordre' => 0]);
        CoordonneeDepot::query()->create(['label' => 'Compte UBA', 'valeur' => 'BJ01 1234 5678 9012 3456', 'ordre' => 1]);

        $ecole = $this->ecole();

        $this->actingAs($this->direction($ecole))
            ->getJson('/api/v1/support/depots')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.label', 'Orange Money')
            ->assertJsonPath('data.1.valeur', 'BJ01 1234 5678 9012 3456');
    }

    public function test_la_direction_depose_une_demande_avec_sa_capture(): void
    {
        Notification::fake();

        $ecole = $this->ecole(['nom' => 'CEG DJASSIN']);
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();

        $reponse = $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Pro->value,
            'periode' => 'mensuel',
            'mode_paiement' => 'mobile_money',
            'reference_transfert' => 'MM-2026-778811',
            'preuve' => UploadedFile::fake()->image('capture.png', 400, 300),
        ]);

        $reponse->assertCreated()
            ->assertJsonPath('data.plan', PlanColLyc::Pro->value)
            ->assertJsonPath('data.montant_fcfa', 35_000)
            ->assertJsonPath('data.statut', StatutDemandeReabonnement::EnAttente->value);

        $demande = DemandeReabonnement::query()->sole();
        $this->assertSame($ecole->id, $demande->etablissement_id);
        $this->assertSame($directeur->id, $demande->auteur_id);
        $this->assertSame(35_000, $demande->montant_fcfa);
        Storage::disk('local')->assertExists($demande->preuve_path);

        // La plateforme doit être prévenue, en cloche et en e-mail.
        Notification::assertSentTo($plateforme, CollycNotification::class, function (CollycNotification $notification, array $channels): bool {
            return in_array('database', $channels, true)
                && in_array('mail', $channels, true)
                && str_contains($notification->titre, 'CEG DJASSIN');
        });

        Notification::assertSentTo($directeur, CollycNotification::class, function (CollycNotification $notification): bool {
            return str_contains($notification->titre, 'transmise');
        });
    }

    public function test_le_montant_annuel_est_calcule_au_catalogue(): void
    {
        Notification::fake();

        $directeur = $this->direction($this->ecole());

        $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Pro->value,
            'periode' => 'annuel',
            'reference_transfert' => 'TRF-2026-900012',
            'preuve' => UploadedFile::fake()->image('capture.png'),
        ])->assertCreated()
            ->assertJsonPath('data.montant_fcfa', 357_000);
    }

    public function test_la_reference_du_transfert_est_obligatoire(): void
    {
        Notification::fake();

        $directeur = $this->direction($this->ecole());

        // Sans cette référence, la plateforme n'a aucun moyen de retrouver
        // l'opération sur son relevé : la capture seule ne dit pas ce qui a
        // été versé, ni par qui.
        $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Pro->value,
            'periode' => 'mensuel',
            'preuve' => UploadedFile::fake()->image('capture.png'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('reference_transfert');

        $this->assertSame(0, DemandeReabonnement::query()->count());
    }

    public function test_la_capture_du_virement_est_obligatoire(): void
    {
        Notification::fake();

        $directeur = $this->direction($this->ecole());

        $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Pro->value,
            'periode' => 'mensuel',
            'reference_transfert' => 'MM-2026-778811',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('preuve');

        $this->assertSame(0, DemandeReabonnement::query()->count());
    }

    public function test_le_plan_decouverte_n_est_pas_demandable(): void
    {
        Notification::fake();

        $directeur = $this->direction($this->ecole());

        // Découverte n'a pas de tarif : elle n'est pas vendable en réabonnement.
        // Le plan Sur mesure, lui, est désormais demandable — son tarif se
        // négocie, et sa recevabilité est contrôlée par DevisSurMesureTest.
        $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Decouverte->value,
            'periode' => 'mensuel',
            'reference_transfert' => 'MM-2026-778811',
            'preuve' => UploadedFile::fake()->image('capture.png'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('plan');
    }

    public function test_une_seule_demande_en_attente_a_la_fois(): void
    {
        Notification::fake();

        $ecole = $this->ecole();
        $directeur = $this->direction($ecole);
        $this->demande($ecole);

        $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Standard->value,
            'periode' => 'mensuel',
            'reference_transfert' => 'MM-2026-778812',
            'preuve' => UploadedFile::fake()->image('capture.png'),
        ])->assertStatus(409)
            ->assertJsonPath('code', 'demande_en_attente');

        $this->assertSame(1, DemandeReabonnement::query()->count());
    }

    public function test_une_ecole_ne_lit_que_ses_demandes(): void
    {
        $ecoleA = $this->ecole(['nom' => 'CEG A']);
        $ecoleB = $this->ecole(['nom' => 'CEG B']);
        $demandeDuVoisin = $this->demande($ecoleB);

        $this->actingAs($this->direction($ecoleA))
            ->getJson('/api/v1/support/reabonnement')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->direction($ecoleA))
            ->getJson("/api/v1/support/reabonnement/{$demandeDuVoisin->id}/preuve")
            ->assertNotFound();
    }

    public function test_une_ecole_suspendue_peut_quand_meme_demander_son_reabonnement(): void
    {
        Notification::fake();

        $ecole = $this->ecole(['statut' => StatutEtablissement::Suspendu]);
        $directeur = $this->direction($ecole);

        // Le verrou d'écriture reste en place ailleurs : suspendue, l'école ne
        // touche plus à ses identifiants.
        $this->actingAs($directeur)
            ->putJson('/api/v1/etablissement', ['nom' => 'Pris par la main'])
            ->assertForbidden()
            ->assertJsonPath('code', 'abonnement_suspendu');

        // Mais la porte du réabonnement est ouverte : c'est par elle qu'elle
        // règle sa dette et redevient active.
        $this->actingAs($directeur)->post('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::Pro->value,
            'periode' => 'mensuel',
            'reference_transfert' => 'TRF-2026-900013',
            'preuve' => UploadedFile::fake()->image('capture.png'),
        ])->assertCreated();
    }
}
