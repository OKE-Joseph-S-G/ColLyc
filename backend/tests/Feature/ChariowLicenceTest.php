<?php

namespace Tests\Feature;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutCheckoutChariow;
use App\Enums\StatutLicenceChariow;
use App\Models\ChariowCheckout;
use App\Models\ChariowLicence;
use App\Models\ChariowWebhookEvent;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Rapprochement des licences Chariow avec les écoles ColLyc.
 *
 * La clé de licence n'apparaît que dans les événements `license.*` : ce sont
 * eux qui disent sous quelle licence une école fonctionne. Ce fichier vérifie
 * que la licence est rattachée à la bonne école, qu'un événement rejoué ne
 * la duplique pas, et qu'une licence d'école inconnue n'est attribuée à
 * personne.
 */
class ChariowLicenceTest extends TestCase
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

    private function signer(string $corps): string
    {
        return 'sha256='.hash_hmac('sha256', $corps, self::SECRET);
    }

    /**
     * Envoie un Pulse signé à l'endpoint public, corps transmis tel quel.
     *
     * @param  array<string, mixed>  $charge
     */
    private function envoyerPulse(array $charge, string $livraisonId): TestResponse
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
                'HTTP_X_CHARIOW_SIGNATURE' => $this->signer($corps),
                'HTTP_X_PULSE_DELIVERY_ID' => $livraisonId,
                'HTTP_X_PULSE_ID' => 'pulse_test',
                'HTTP_X_PULSE_EVENT' => $charge['event'] ?? '',
            ],
            $corps,
        );
    }

    /**
     * Événement de licence, avec le client de l'école.
     *
     * @param  array<string, mixed>  $licence
     * @param  array<string, mixed>  $customer
     * @return array<string, mixed>
     */
    private function evenementLicence(string $event, array $licence = [], array $customer = []): array
    {
        return [
            'event' => $event,
            'license' => array_merge([
                'id' => 'lic_1',
                'key' => 'COLL-1234-ABCD',
                'status' => 'active',
                'activation_count' => 1,
                'max_activations' => 5,
                'activated_at' => '2026-10-21T10:35:00+00:00',
                'expires_at' => '2027-10-21T10:35:00+00:00',
            ], $licence),
            'product' => ['id' => 'prd_standard_mois', 'name' => 'ColLyc Standard — Accès 1 mois'],
            'customer' => array_merge([
                'id' => 'cus_1',
                'email' => 'direction@chariow.bj',
                'country' => 'BJ',
            ], $customer),
            'store' => ['id' => 'str_1', 'name' => 'ColLyc'],
        ];
    }

    /** Checkout payé par l'école pour le produit standard mensuel. */
    private function checkoutPaye(): ChariowCheckout
    {
        return ChariowCheckout::query()->create([
            'etablissement_id' => $this->ecole->id,
            'reference' => 'COLCHA-TESTREF',
            'plan' => PlanColLyc::Standard,
            'periode' => PeriodeFacturation::Mensuel,
            'montant_fcfa' => 15000,
            'statut' => StatutCheckoutChariow::Paye,
            'paye_le' => now(),
        ]);
    }

    public function test_licence_rattachee_a_l_ecole_par_le_client(): void
    {
        $this->envoyerPulse($this->evenementLicence('license.issued'), 'dlv_lic_1')->assertOk();

        $licence = ChariowLicence::query()->first();

        $this->assertNotNull($licence);
        $this->assertSame('lic_1', $licence->chariow_license_id);
        $this->assertSame('COLL-1234-ABCD', $licence->chariow_license_key);
        $this->assertSame($this->ecole->id, $licence->etablissement_id);
        $this->assertSame(StatutLicenceChariow::Active, $licence->statut);
        $this->assertTrue($licence->estActive());
    }

    public function test_licence_rattachee_a_l_ecole_par_son_code_lorsqu_elle_na_pas_d_email(): void
    {
        // Sans email, l'ouverture du paiement envoie `code@collyc.app`.
        $this->ecole->update(['email' => null]);

        $this->envoyerPulse(
            $this->evenementLicence('license.issued', customer: ['email' => 'cha@collyc.app']),
            'dlv_lic_code',
        )->assertOk();

        $this->assertSame($this->ecole->id, ChariowLicence::query()->first()?->etablissement_id);
    }

    public function test_licence_inconnue_est_conservee_sans_etre_attribuee(): void
    {
        $this->envoyerPulse(
            $this->evenementLicence('license.issued', customer: ['id' => 'cus_inconnu', 'email' => 'inconnu@ailleurs.bj']),
            'dlv_lic_inconnue',
        )->assertOk();

        $licence = ChariowLicence::query()->first();

        $this->assertNotNull($licence);
        $this->assertNull($licence->etablissement_id);

        // Aucun abonnement n'est activé par un événement de licence.
        $this->assertDatabaseCount('paiements_abonnement', 0);

        $evenement = ChariowWebhookEvent::query()->where('delivery_id', 'dlv_lic_inconnue')->first();
        $this->assertNotNull($evenement);
        $this->assertTrue($evenement->estTraite());
    }

    public function test_evenement_rejoue_ne_duplique_pas_la_licence(): void
    {
        $this->envoyerPulse($this->evenementLicence('license.issued'), 'dlv_rejoue_1')->assertOk();
        $this->envoyerPulse($this->evenementLicence('license.issued'), 'dlv_rejoue_2')->assertOk();

        $this->assertDatabaseCount('chariow_licences', 1);
    }

    public function test_licence_expiree_change_de_statut(): void
    {
        $this->envoyerPulse($this->evenementLicence('license.issued'), 'dlv_lic_1')->assertOk();
        $this->envoyerPulse(
            $this->evenementLicence('license.expired', ['id' => 'lic_1', 'key' => 'COLL-1234-ABCD']),
            'dlv_lic_expiree',
        )->assertOk();

        $licence = ChariowLicence::query()->first();

        $this->assertSame(StatutLicenceChariow::Expiree, $licence?->statut);
        $this->assertFalse($licence?->estActive());
    }

    public function test_licence_proche_de_l_echeance_reste_active(): void
    {
        $this->envoyerPulse($this->evenementLicence('license.issued'), 'dlv_lic_1')->assertOk();
        $this->envoyerPulse(
            $this->evenementLicence('license.nearing_expiry', ['id' => 'lic_1', 'key' => 'COLL-1234-ABCD']),
            'dlv_lic_echeance',
        )->assertOk();

        $this->assertSame(StatutLicenceChariow::Active, ChariowLicence::query()->first()?->statut);
    }

    public function test_la_vente_memorise_le_client_chariow_de_l_ecole(): void
    {
        $this->checkoutPaye();

        $vente = [
            'event' => 'successful.sale',
            'sale' => [
                'id' => 'sal_test_1',
                'amount' => ['value' => 15000, 'currency' => 'XOF'],
                'status' => 'completed',
                'custom_metadata' => ['collyc_reference' => 'COLCHA-TESTREF'],
            ],
            'product' => ['id' => 'prd_standard_mois'],
            'customer' => ['id' => 'cus_1', 'email' => 'direction@chariow.bj'],
            'store' => ['id' => 'str_1', 'name' => 'ColLyc'],
        ];

        $this->envoyerPulse($vente, 'dlv_vente')->assertOk();

        $this->ecole->refresh();

        $this->assertSame('cus_1', $this->ecole->chariow_customer_id);
        $this->assertSame('direction@chariow.bj', $this->ecole->chariow_customer_email);
    }

    public function test_la_licence_de_l_ecole_est_lisible_par_sa_direction(): void
    {
        $this->envoyerPulse($this->evenementLicence('license.issued'), 'dlv_lic_1')->assertOk();

        $reponse = $this->withToken($this->token($this->direction))
            ->getJson('/api/v1/support/licence');

        $reponse->assertOk();
        $reponse->assertJsonPath('data.cle', 'COLL-1234-ABCD');
        $reponse->assertJsonPath('data.statut', StatutLicenceChariow::Active->value);
    }

    public function test_lecture_de_la_licence_reservee_a_la_direction(): void
    {
        $enseignant = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $this->ecole->id,
        ]);

        $this->withToken($this->token($enseignant))
            ->getJson('/api/v1/support/licence')
            ->assertForbidden();
    }
}
