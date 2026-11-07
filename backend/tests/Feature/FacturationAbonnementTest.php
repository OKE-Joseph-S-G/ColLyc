<?php

namespace Tests\Feature;

use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Models\ChangementAbonnement;
use App\Models\Etablissement;
use App\Models\PaiementAbonnement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Facturation des abonnements ColLyc → école.
 *
 * L'encaissement est manuel : la plateforme enregistre un paiement hors ligne et
 * produit une preuve. Ce qui est testé ici, c'est que payer active l'école, que
 * le montant déduit du plan peut être corrigé, que la couverture se prolonge au
 * lieu de recommencer, et qu'une école ne peut pas s'auto-facturer.
 */
class FacturationAbonnementTest extends TestCase
{
    use RefreshDatabase;

    private function plateforme(): User
    {
        return User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
    }

    private function token(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('facturation')->plainTextToken;
    }

    private function ecole(array $attributs = []): Etablissement
    {
        return Etablissement::factory()->create($attributs);
    }

    public function test_un_encaissement_active_l_ecole_et_genere_un_recu(): void
    {
        $ecole = $this->ecole(['statut' => StatutEtablissement::EnAttente, 'plan' => PlanColLyc::Decouverte]);

        $reponse = $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
                'mode_paiement' => 'mobile_money',
                'reference' => 'MM-2026-0001',
            ])
            ->assertCreated()
            // Le montant vient de la grille : Standard = 15 000 F par mois.
            ->assertJsonPath('data.montant_fcfa', 15000)
            ->assertJsonPath('data.plan', 'standard')
            ->assertJsonPath('data.periode', 'mensuel')
            // Une référence transmise par l'API (reprise d'un chèque, d'un
            // export d'opérateur) reste prioritaire sur celle générée.
            ->assertJsonPath('data.reference', 'MM-2026-0001');

        // Le reçu porte un numéro attribué par la base, pas une valeur devinée.
        $this->assertStringStartsWith('AB-', $reponse->json('data.recu_numero'));

        $ecole->refresh();
        $this->assertSame(StatutEtablissement::Actif, $ecole->statut);
        $this->assertSame(PlanColLyc::Standard, $ecole->plan);
        $this->assertTrue($ecole->abonnementEnCours());

        // La décision d'abonnement reste tracée : c'est ce qui permet de
        // répondre à une école qui contesterait plus tard.
        $this->assertSame(1, ChangementAbonnement::query()->where('etablissement_id', $ecole->id)->count());
    }

    public function test_la_reference_est_generee_par_le_systeme(): void
    {
        $ecole = $this->ecole();

        $reponse = $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
            ])
            ->assertCreated();

        // Personne ne saisit de numéro de transaction : la référence est
        // produite par le système, au même titre que le numéro de reçu.
        $this->assertMatchesRegularExpression('/^REF-[A-Za-z0-9]{10}$/', (string) $reponse->json('data.reference'));
        $this->assertMatchesRegularExpression('/^AB-\d{4}-\d{4}$/', (string) $reponse->json('data.recu_numero'));
    }

    public function test_un_encaissement_annuel_applique_la_remise(): void
    {
        $ecole = $this->ecole();

        // Pro annuel = 35 000 × 12 × 0,85 = 357 000.
        $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'annuel',
                'plan' => 'pro',
            ])
            ->assertCreated()
            ->assertJsonPath('data.montant_fcfa', 357000);
    }

    public function test_le_montant_peut_etre_corrige_pour_un_tarif_negocie(): void
    {
        $ecole = $this->ecole();

        $reponse = $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'annuel',
                'plan' => 'sur_mesure',
                'montant_fcfa' => 720000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.montant_fcfa', 720000);

        $paiement = PaiementAbonnement::query()->findOrFail($reponse->json('data.id'));
        $this->assertSame(720000, $paiement->montant_fcfa);
    }

    public function test_un_plan_negocie_sans_montant_est_refuse(): void
    {
        $ecole = $this->ecole();

        $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'annuel',
                'plan' => 'sur_mesure',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'montant_requis');

        $this->assertSame(0, PaiementAbonnement::query()->count());
    }

    public function test_un_renouvellement_anticipe_prolonge_la_couverture(): void
    {
        $ecole = $this->ecole([
            'statut' => StatutEtablissement::Actif,
            'plan' => PlanColLyc::Standard,
            'abonnement_jusqua' => now()->addDays(10)->toDateString(),
        ]);

        $couvertureExistante = $ecole->abonnement_jusqua;

        $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
            ])
            ->assertCreated()
            // La nouvelle période reprend le lendemain de la couverture payée :
            // les dix jours restants ne sont pas perdus.
            ->assertJsonPath('data.periode_debut', $couvertureExistante->copy()->addDay()->toDateString());

        $this->assertTrue($ecole->fresh()->abonnement_jusqua->greaterThan($couvertureExistante));
    }

    public function test_deux_encaissements_ne_couvrent_jamais_les_memes_jours(): void
    {
        $ecole = $this->ecole();
        $jeton = $this->token($this->plateforme());

        // Dates relatives à aujourd'hui : le premier encaissement laisse une
        // couverture encore en cours au moment du second, quel que soit le jour
        // où la suite tourne.
        $premierDate = now()->subDays(10)->toDateString();
        $secondDate = now()->toDateString();

        $premier = $this->withToken($jeton)
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
                'date_paiement' => $premierDate,
            ])
            ->assertCreated();

        $second = $this->withToken($jeton)
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
                'date_paiement' => $secondDate,
            ])
            ->assertCreated();

        // C'est l'invariant qui rend la double facturation impossible : quel
        // que soit le moment où l'on encaisse, la période suivante commence
        // au lendemain de la précédente, jamais dessus.
        $this->assertSame(
            Carbon::parse($premier->json('data.periode_fin'))->addDay()->toDateString(),
            $second->json('data.periode_debut'),
        );

        $this->assertSame(2, PaiementAbonnement::query()->where('etablissement_id', $ecole->id)->count());
        $this->assertTrue($ecole->fresh()->abonnementEnCours());
    }

    public function test_le_recu_est_un_document_pdf(): void
    {
        $ecole = $this->ecole();

        $reponse = $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
            ])
            ->assertCreated();

        $this->withToken($this->token($this->plateforme()))
            ->get("/api/v1/plateforme/paiements/{$reponse->json('data.id')}/recu")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_la_grille_tarifaire_est_exposee_a_la_console(): void
    {
        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/plans')
            ->assertOk()
            ->assertJsonCount(count(PlanColLyc::cases()), 'data')
            ->assertJsonFragment([
                'value' => 'standard',
                'prix_mensuel_fcfa' => 15000,
                'prix_annuel_fcfa' => 153000,
            ]);
    }

    public function test_une_ecole_ne_peut_pas_encaisser_son_propre_abonnement(): void
    {
        $ecole = $this->ecole();
        $directeur = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->withToken($this->token($directeur))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'premium',
            ])
            ->assertForbidden();

        $this->assertSame(0, PaiementAbonnement::query()->count());
    }

    public function test_les_paiements_sont_listables_par_etablissement(): void
    {
        $ecoleA = $this->ecole();
        $ecoleB = $this->ecole();

        $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecoleA->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
            ])
            ->assertCreated();

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/paiements?etablissement_id='.$ecoleA->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.etablissement.id', $ecoleA->id);

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/paiements?etablissement_id='.$ecoleB->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_la_periode_mensuelle_couvre_un_mois_revolu(): void
    {
        $ecole = $this->ecole();

        // Un mois payé le 15 mars se termine le 14 avril : le lendemain est le
        // premier jour non couvert.
        $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/etablissements/{$ecole->id}/paiements", [
                'periode' => 'mensuel',
                'plan' => 'standard',
                'date_paiement' => '2026-03-15',
            ])
            ->assertCreated()
            ->assertJsonPath('data.periode_debut', '2026-03-15')
            ->assertJsonPath('data.periode_fin', '2026-04-14');
    }
}
