<?php

namespace Tests\Feature;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutCheckoutChariow;
use App\Models\ChariowCheckout;
use App\Models\ChariowWebhookEvent;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Intégration Chariow : de l'ouverture d'un paiement en ligne à l'activation.
 *
 * Ce fichier vérifie que l'activation d'un abonnement ne se fait que sur un
 * Pulse authentifié et rattaché à une école connue. Il couvre les deux refus
 * qui protègent l'argent et le droit d'écriture — signature invalide, référence
 * inconnue — et la garantie que rejouer une livraison ne double jamais la
 * couverture.
 */
class ChariowAbonnementTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    private Etablissement $ecole;

    private User $direction;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('chariow.api_key', 'sk_test_cle');
        config()->set('chariow.webhook_secret', self::SECRET);
        config()->set('chariow.produits', [
            PlanColLyc::Standard->value => [
                PeriodeFacturation::Mensuel->value => 'prd_standard_mois',
                PeriodeFacturation::Annuel->value => 'prd_standard_an',
            ],
            PlanColLyc::Pro->value => [
                PeriodeFacturation::Mensuel->value => 'prd_pro_mois',
                PeriodeFacturation::Annuel->value => 'prd_pro_an',
            ],
            PlanColLyc::Premium->value => [
                PeriodeFacturation::Mensuel->value => null,
                PeriodeFacturation::Annuel->value => null,
            ],
        ]);

        $this->ecole = Etablissement::factory()->create([
            'code' => 'CHA',
            'nom' => 'Collège Chariow',
            'email' => 'direction@chariow.bj',
            'telephone' => '+229 97 00 00 00',
        ]);

        $this->direction = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
        ]);
    }

    private function token(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('chariow')->plainTextToken;
    }

    /**
     * Signe un corps exactement comme Chariow : HMAC-SHA256 du corps brut,
     * préfixé de `sha256=`.
     */
    private function signer(string $corps): string
    {
        return 'sha256='.hash_hmac('sha256', $corps, self::SECRET);
    }

    /**
     * Envoie un Pulse signé à l'endpoint public.
     *
     * Le corps est transmis tel quel (jamais re-encodé) pour que la signature
     * porte sur les mêmes octets que ceux calculés dans le test.
     *
     * @param  array<string, mixed>  $charge
     */
    private function envoyerPulse(array $charge, string $livraisonId, ?string $signature = null): TestResponse
    {
        $corps = json_encode($charge, JSON_UNESCAPED_SLASHES);

        return $this->call(
            'POST',
            '/api/v1/webhooks/chariow',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CHARIOW_SIGNATURE' => $signature ?? $this->signer($corps),
                'HTTP_X_PULSE_DELIVERY_ID' => $livraisonId,
                'HTTP_X_PULSE_ID' => 'pulse_test',
                'HTTP_X_PULSE_EVENT' => $charge['event'] ?? '',
            ],
            $corps,
        );
    }

    /** Crée un checkout en attente pour l'école, et renvoie sa référence. */
    private function checkoutEnAttente(PlanColLyc $plan = PlanColLyc::Standard, PeriodeFacturation $periode = PeriodeFacturation::Mensuel): string
    {
        $checkout = ChariowCheckout::query()->create([
            'etablissement_id' => $this->ecole->id,
            'reference' => 'COLCHA-TESTREF',
            'plan' => $plan,
            'periode' => $periode,
            'montant_fcfa' => $periode->montantCatalogue($plan) ?? 0,
            'statut' => StatutCheckoutChariow::EnAttente,
        ]);

        return $checkout->reference;
    }

    private function vente(string $reference): array
    {
        return [
            'event' => 'successful.sale',
            'sale' => [
                'id' => 'sal_test_1',
                'amount' => ['value' => 15000, 'currency' => 'XOF'],
                'status' => 'completed',
                'custom_metadata' => ['collyc_reference' => $reference, 'collyc_etablissement' => (string) $this->ecole->id],
            ],
            'product' => ['id' => 'prd_standard_mois', 'name' => 'ColLyc Standard — Mensuel'],
            'customer' => ['id' => 'cus_1', 'email' => 'direction@chariow.bj'],
            'store' => ['id' => 'str_1', 'name' => 'ColLyc'],
        ];
    }

    public function test_signature_invalide_est_rejetee_sans_ecriture(): void
    {
        $this->checkoutEnAttente();

        $reponse = $this->envoyerPulse(
            $this->vente('COLCHA-TESTREF'),
            'dlv_invalide',
            signature: 'sha256=deadbeef',
        );

        $reponse->assertStatus(401);
        $this->assertDatabaseCount('chariow_webhook_events', 0);
        $this->assertDatabaseCount('paiements_abonnement', 0);
    }

    public function test_livraison_sans_identifiant_est_refusee(): void
    {
        $corps = json_encode($this->vente('COLCHA-TESTREF'), JSON_UNESCAPED_SLASHES);

        $reponse = $this->call('POST', '/api/v1/webhooks/chariow', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHARIOW_SIGNATURE' => $this->signer($corps),
            'HTTP_X_PULSE_DELIVERY_ID' => '',
        ], $corps);

        $reponse->assertStatus(422);
        $this->assertDatabaseCount('chariow_webhook_events', 0);
    }

    public function test_vente_reussie_active_l_abonnement(): void
    {
        $reference = $this->checkoutEnAttente();

        $reponse = $this->envoyerPulse($this->vente($reference), 'dlv_ok_1');

        $reponse->assertOk();

        $this->ecole->refresh();
        $this->assertTrue($this->ecole->abonnementEnCours());
        $this->assertSame(PlanColLyc::Standard, $this->ecole->plan);

        $this->assertDatabaseHas('paiements_abonnement', [
            'etablissement_id' => $this->ecole->id,
            'mode_paiement' => 'chariow',
            'reference' => $reference,
        ]);

        $this->assertDatabaseHas('chariow_checkouts', [
            'reference' => $reference,
            'statut' => StatutCheckoutChariow::Paye->value,
        ]);

        $evenement = ChariowWebhookEvent::query()->where('delivery_id', 'dlv_ok_1')->first();
        $this->assertNotNull($evenement);
        $this->assertTrue($evenement->estTraite());
        $this->assertSame($this->ecole->id, $evenement->etablissement_id);
    }

    public function test_livraison_rejouee_ne_double_pas_la_couverture(): void
    {
        $reference = $this->checkoutEnAttente();
        $charge = $this->vente($reference);

        $this->envoyerPulse($charge, 'dlv_replay')->assertOk();
        $couvertureApresPremier = $this->ecole->fresh()->abonnement_jusqua;

        // Même identifiant de livraison : Chariow réémet tant qu'il n'a pas de 2xx.
        $this->envoyerPulse($charge, 'dlv_replay')->assertOk();

        $this->assertSame($couvertureApresPremier->toDateString(), $this->ecole->fresh()->abonnement_jusqua->toDateString());
        $this->assertDatabaseCount('paiements_abonnement', 1);
    }

    public function test_reference_inconnue_journalise_sans_activer(): void
    {
        $reponse = $this->envoyerPulse($this->vente('COLCHA-INEXISTANT'), 'dlv_inconnu');

        $reponse->assertOk();

        $this->ecole->refresh();
        $this->assertFalse($this->ecole->abonnementEnCours());
        $this->assertDatabaseCount('paiements_abonnement', 0);

        $evenement = ChariowWebhookEvent::query()->where('delivery_id', 'dlv_inconnu')->first();
        $this->assertNotNull($evenement);
        $this->assertFalse($evenement->estTraite());
        $this->assertNotNull($evenement->erreur);
    }

    public function test_evenement_de_licence_est_journalise_sans_activation(): void
    {
        $charge = [
            'event' => 'license.issued',
            'license' => ['id' => 'lic_1', 'key' => 'STD-1234', 'status' => 'active'],
        ];

        $this->envoyerPulse($charge, 'dlv_licence')->assertOk();

        $this->assertDatabaseCount('paiements_abonnement', 0);
        $evenement = ChariowWebhookEvent::query()->where('delivery_id', 'dlv_licence')->first();
        $this->assertNotNull($evenement);
        $this->assertTrue($evenement->estTraite());
    }

    public function test_direction_ouvre_un_paiement_en_ligne(): void
    {
        Http::fake([
            'api.chariow.com/v1/checkout' => Http::response([
                'data' => [
                    'step' => 'payment',
                    'purchase' => ['id' => 'sal_xyz', 'status' => 'awaiting_payment'],
                    'payment' => [
                        'checkout_url' => 'https://pay.chariow.com/checkout/abc',
                        'transaction_id' => 'txn_1',
                        'gateway' => 'orqex',
                    ],
                ],
            ], 200),
        ]);

        $reponse = $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Standard->value,
                'periode' => PeriodeFacturation::Mensuel->value,
            ]);

        $reponse->assertOk();
        $reponse->assertJsonPath('data.url_paiement', 'https://pay.chariow.com/checkout/abc');
        $reponse->assertJsonPath('data.montant_fcfa', 15000);

        $this->assertDatabaseHas('chariow_checkouts', [
            'etablissement_id' => $this->ecole->id,
            'statut' => StatutCheckoutChariow::EnAttente->value,
            'chariow_transaction_id' => 'txn_1',
        ]);

        Http::assertSent(fn ($requete): bool => str_contains($requete->url(), '/v1/checkout')
            && $requete['product_id'] === 'prd_standard_mois'
            && $requete['payment_currency'] === 'XOF');
    }

    public function test_le_telephone_du_payeur_est_transmis_au_format_local(): void
    {
        Http::fake([
            'api.chariow.com/v1/checkout' => Http::response([
                'data' => [
                    'step' => 'payment',
                    'payment' => ['checkout_url' => 'https://pay.chariow.com/checkout/abc', 'transaction_id' => 'txn_1'],
                ],
            ], 200),
        ]);

        $this->direction->update(['telephone' => '+229 97 00 00 00']);

        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Standard->value,
                'periode' => PeriodeFacturation::Mensuel->value,
            ])
            ->assertOk();

        // Chariow refuse un numéro international : c'est le format local qui part.
        Http::assertSent(fn ($requete): bool => $requete['phone']['number'] === '0197000000'
            && $requete['phone']['country_code'] === 'BJ');
    }

    public function test_paiement_refuse_sans_mobile_exploitable(): void
    {
        // L'école n'a qu'une ligne fixe et la direction aucun mobile.
        $this->ecole->update(['telephone' => '+229 21 30 00 00']);
        $this->direction->update(['telephone' => null]);

        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Standard->value,
                'periode' => PeriodeFacturation::Mensuel->value,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'telephone_mobile_requis');

        Http::assertNothingSent();
    }

    public function test_refus_de_chariow_est_remonte_sans_erreur_technique(): void
    {
        Http::fake([
            'api.chariow.com/v1/checkout' => Http::response([
                'message' => 'Invalid phone number. Check the number and country code.',
            ], 400),
        ]);

        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Standard->value,
                'periode' => PeriodeFacturation::Mensuel->value,
            ])
            ->assertStatus(503)
            ->assertJsonPath('code', 'paiement_en_ligne_indisponible');
    }

    public function test_plan_non_vendu_en_ligne_renvoie_503(): void
    {
        // Premium n'a pas d'identifiant de produit configuré.
        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Premium->value,
                'periode' => PeriodeFacturation::Mensuel->value,
            ])
            ->assertStatus(503);

        Http::assertNothingSent();
    }

    public function test_le_montant_est_lu_du_catalogue_jamais_du_client(): void
    {
        Http::fake([
            'api.chariow.com/v1/checkout' => Http::response([
                'data' => [
                    'step' => 'payment',
                    'payment' => ['checkout_url' => 'https://pay.chariow.com/checkout/abc', 'transaction_id' => 'txn_1'],
                ],
            ], 200),
        ]);

        // Un montant glissé par le client est ignoré : le catalogue fait foi.
        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Standard->value,
                'periode' => PeriodeFacturation::Mensuel->value,
                'montant_fcfa' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('chariow_checkouts', [
            'etablissement_id' => $this->ecole->id,
            'montant_fcfa' => 15000,
        ]);
    }

    public function test_paiement_en_ligne_est_reserve_a_la_direction(): void
    {
        $enseignant = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $this->ecole->id,
        ]);

        $this->withToken($this->token($enseignant))
            ->postJson('/api/v1/support/paiement-en-ligne', [
                'plan' => PlanColLyc::Standard->value,
                'periode' => PeriodeFacturation::Mensuel->value,
            ])
            ->assertForbidden();
    }
}
