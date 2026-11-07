<?php

namespace Tests\Feature;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutDemandeReabonnement;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\DemandeReabonnement;
use App\Models\Etablissement;
use App\Models\Inscription;
use App\Models\PaiementAbonnement;
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Devis « Sur mesure » : la suite de la grille, pas un échappatoire.
 *
 * Le sur mesure s'ouvre quand la grille s'arrête : plus de 1 000 élèves actifs,
 * ou un besoin contractuel explicite. En dehors de cela, l'école a un plan qui
 * la contient, et la plateforme le lui dit plutôt que de facturer un contrat
 * bespoke pour acheter ce que Pro ou Premium donnent déjà.
 */
class DevisSurMesureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function ecole(): Etablissement
    {
        return Etablissement::factory()->create();
    }

    private function direction(Etablissement $ecole): User
    {
        return User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $ecole->id,
        ]);
    }

    private function plateforme(): User
    {
        return User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
    }

    /**
     * École avec une année active et un nombre d'élèves inscrits.
     *
     * Le comptage du plafond de scolarité se fait sur l'année active : c'est
     * donc elle qu'il faut fabriquer, sinon le test vérifierait autre chose.
     */
    private function ecoleAvecEleves(int $nombre): Etablissement
    {
        $ecole = $this->ecole();
        $annee = AnneeScolaire::factory()->create([
            'etablissement_id' => $ecole->id,
            'active' => true,
        ]);
        $classe = Classe::factory()->create([
            'etablissement_id' => $ecole->id,
            'annee_scolaire_id' => $annee->id,
        ]);

        Inscription::factory()->count($nombre)->create([
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
        ]);

        return $ecole;
    }

    public function test_les_offres_annoncent_le_plan_minimum_et_l_effectif(): void
    {
        $ecole = $this->ecoleAvecEleves(3);
        $directeur = $this->direction($ecole);

        $reponse = $this->actingAs($directeur)->getJson('/api/v1/support/reabonnement/offres');

        $reponse->assertOk()
            ->assertJsonPath('data.situation.eleves_actifs', 3)
            ->assertJsonPath('data.situation.plan_minimal', PlanColLyc::Decouverte->value)
            ->assertJsonPath('data.situation.plan_minimal_libelle', PlanColLyc::Decouverte->label());

        // Le sur measure est proposé, mais comme devis : pas de prix, pas de
        // paiement en ligne.
        $reponse->assertJsonPath('data.plans.3.value', PlanColLyc::SurMesure->value)
            ->assertJsonPath('data.plans.3.sur_devis', true)
            ->assertJsonPath('data.plans.3.prix_mensuel_fcfa', null)
            ->assertJsonPath('data.plans.3.chariow_disponible', false);
    }

    public function test_un_devis_est_refuse_quand_la_grille_suffit_a_l_ecole(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(3);
        $directeur = $this->direction($ecole);

        // 3 élèves actifs : Découverte suffit. Le sur measure n'a pas lieu d'être.
        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Nous|Refermons pas.',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'sur_mesure_non_justifie')
            ->assertJsonPath('plan_minimal', PlanColLyc::Decouverte->value)
            ->assertJsonPath('eleves_actifs', 3);

        $this->assertSame(0, DemandeReabonnement::query()->count());
    }

    public function test_un_devis_est_refuse_meme_avec_une_capture_sans_besoin_particulier(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(3);
        $directeur = $this->direction($ecole);

        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'mensuel',
            'note' => 'Bonjour, nousBONnejournons pas.',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'sur_mesure_non_justifie');
    }

    public function test_un_devis_est_accepte_avec_un_besoin_contractuel_explicite(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(3);
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();

        $reponse = $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Nous gérons deux sites, avec un contrat et un périmètre négociés.',
        ]);

        $reponse->assertCreated()
            ->assertJsonPath('data.plan', PlanColLyc::SurMesure->value)
            ->assertJsonPath('data.montant_fcfa', null)
            ->assertJsonPath('data.statut', StatutDemandeReabonnement::EnAttente->value);

        $demande = DemandeReabonnement::query()->sole();
        $this->assertNull($demande->montant_fcfa);
        $this->assertNull($demande->preuve_path);
        $this->assertNull($demande->reference_transfert);

        // La plateforme reçoit la demande : c'est elle qui chiffre.
        Notification::assertSentTo($plateforme, CollycNotification::class, function (CollycNotification $notification): bool {
            return str_contains($notification->titre, 'devis');
        });
    }

    public function test_un_devis_est_accepte_au_dela_du_plafond_du_premium(): void
    {
        Notification::fake();

        // 1 001 élèves : aucun plan du catalogue ne contient cette école.
        $ecole = $this->ecoleAvecEleves(1_001);
        $directeur = $this->direction($ecole);

        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Effectif important, durée longue souhaitée.',
        ])->assertCreated()
            ->assertJsonPath('data.plan', PlanColLyc::SurMesure->value);
    }

    public function test_la_plateforme_saisit_le_montant_negocie_puis_active_l_ecole(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(3);
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();

        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Contrat particulier sur deux sites.',
        ])->assertCreated();

        $demande = DemandeReabonnement::query()->sole();

        // Sans montant saisi, la plateforme ne peut pas encaisser : la demande
        // reste en attente.
        $this->actingAs($plateforme)
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('montant_fcfa');

        $this->assertSame(0, PaiementAbonnement::query()->count());

        $reponse = $this->actingAs($plateforme)
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider", [
                'montant_fcfa' => 480_000,
            ]);

        $reponse->assertOk()
            ->assertJsonPath('data.statut', StatutDemandeReabonnement::Validee->value);

        $paiement = PaiementAbonnement::query()->sole();
        $this->assertSame(PlanColLyc::SurMesure, $paiement->plan);
        $this->assertSame(480_000, $paiement->montant_fcfa);
        $this->assertSame(PlanColLyc::SurMesure, $ecole->fresh()->plan);

        Notification::assertSentTo($directeur, CollycNotification::class, function (CollycNotification $notification): bool {
            return str_contains($notification->titre, 'réactivé');
        });
    }

    public function test_la_periode_du_devis_suit_la_demande(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(3);
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();

        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Contrat particulier sur deux sites.',
        ])->assertCreated();

        $demande = DemandeReabonnement::query()->sole();

        $this->actingAs($plateforme)
            ->postJson("/api/v1/plateforme/reabonnements/{$demande->id}/valider", [
                'montant_fcfa' => 480_000,
            ])->assertOk();

        $paiement = PaiementAbonnement::query()->sole();
        $this->assertSame(PeriodeFacturation::Annuel, $paiement->periode);
        $this->assertSame(
            now()->addMonths(12)->subDay()->toDateString(),
            $paiement->periode_fin->toDateString(),
        );
    }

    public function test_la_plateforme_lit_le_conseil_ia_d_un_devis(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(300);
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();

        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Contrat particulier sur deux sites.',
        ])->assertCreated();

        $demande = DemandeReabonnement::query()->sole();

        $this->actingAs($plateforme)
            ->getJson("/api/v1/plateforme/reabonnements/{$demande->id}/conseil-devis")
            ->assertOk()
            ->assertJsonPath('data.justifie', true)
            ->assertJsonPath('data.situation.eleves_actifs', 300)
            ->assertJsonPath('data.situation.plan_minimal', PlanColLyc::Pro->value)
            ->assertJsonPath('data.recommandation', 'etudier');
    }

    public function test_une_ecole_n_accede_pas_au_conseil_ia_d_un_devis(): void
    {
        Notification::fake();

        $ecole = $this->ecoleAvecEleves(300);
        $directeur = $this->direction($ecole);

        $this->actingAs($directeur)->postJson('/api/v1/support/reabonnement', [
            'plan' => PlanColLyc::SurMesure->value,
            'periode' => 'annuel',
            'note' => 'Contrat particulier sur deux sites.',
        ])->assertCreated();

        $demande = DemandeReabonnement::query()->sole();

        $this->actingAs($directeur)
            ->getJson("/api/v1/plateforme/reabonnements/{$demande->id}/conseil-devis")
            ->assertForbidden();
    }

    public function test_le_conseil_ia_est_reserve_aux_devis(): void
    {
        Notification::fake();

        $ecole = $this->ecole();
        $directeur = $this->direction($ecole);
        $plateforme = $this->plateforme();

        $demande = new DemandeReabonnement([
            'plan' => PlanColLyc::Pro,
            'periode' => PeriodeFacturation::Mensuel,
            'montant_fcfa' => 35_000,
            'mode_paiement' => 'mobile_money',
            'statut' => StatutDemandeReabonnement::EnAttente,
        ]);
        $demande->etablissement_id = $ecole->id;
        $demande->auteur_id = $directeur->id;
        $demande->save();

        $this->actingAs($plateforme)
            ->getJson("/api/v1/plateforme/reabonnements/{$demande->id}/conseil-devis")
            ->assertStatus(422)
            ->assertJsonPath('code', 'conseil_reserve_aux_devis');
    }
}
