<?php

namespace Tests\Feature;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Models\Etablissement;
use App\Models\PaiementAbonnement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les reçus d'abonnement consultés par l'école elle-même.
 *
 * ColLyc facture et tamponne, mais la preuve de règlement appartient au
 * client : le directeur doit pouvoir la récupérer sans écrire au support.
 * Le filtre `etablissement_id` est posé à la main dans le contrôleur — il est
 * testé ici, puisqu'aucun global scope ne le protège.
 */
class RecusAbonnementEcoleTest extends TestCase
{
    use RefreshDatabase;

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

    private function recu(Etablissement $ecole, array $attributs = []): PaiementAbonnement
    {
        return PaiementAbonnement::query()->create(array_merge([
            'etablissement_id' => $ecole->id,
            'plan' => PlanColLyc::Standard,
            'periode' => PeriodeFacturation::Mensuel,
            'montant_fcfa' => 15_000,
            'date_paiement' => now(),
            'periode_debut' => now(),
            'periode_fin' => now()->addMonth(),
            'mode_paiement' => 'especes',
            'reference' => 'MM-2026-0001',
            'recu_numero' => 'AB-2026-0001',
        ], $attributs));
    }

    public function test_la_direction_liste_ses_propres_recus(): void
    {
        $ecoleA = $this->ecole(['nom' => 'CEG A']);
        $ecoleB = $this->ecole(['nom' => 'CEG B']);

        $this->recu($ecoleA, ['recu_numero' => 'AB-2026-0001', 'montant_fcfa' => 15_000]);
        $this->recu($ecoleA, ['recu_numero' => 'AB-2026-0002', 'montant_fcfa' => 420_000]);
        // Le reçu du voisin ne doit jamais apparaître dans la liste.
        $this->recu($ecoleB, ['recu_numero' => 'AB-2026-0003']);

        $this->actingAs($this->direction($ecoleA))
            ->getJson('/api/v1/etablissement/paiements-abonnement')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.recu_numero', 'AB-2026-0002')
            ->assertJsonPath('data.0.montant_fcfa', 420_000)
            ->assertJsonPath('data.0.plan_libelle', PlanColLyc::Standard->label())
            ->assertJsonPath('data.0.enregistre_par', null)
            ->assertJsonStructure([
                'data' => [['id', 'recu_numero', 'plan_libelle', 'periode_libelle', 'montant_fcfa', 'date_paiement', 'periode_debut', 'periode_fin']],
                'abonnement' => ['statut_libelle', 'plan_libelle', 'abonnement_jusqua'],
            ]);
    }

    public function test_le_recu_d_abonnement_se_telecharge_en_pdf(): void
    {
        $ecole = $this->ecole();
        $recu = $this->recu($ecole, ['recu_numero' => 'AB-2026-0042']);

        $reponse = $this->actingAs($this->direction($ecole))
            ->get("/api/v1/etablissement/paiements-abonnement/{$recu->id}/recu");

        $reponse->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="recu-abonnement-AB-2026-0042.pdf"');

        $this->assertStringStartsWith('%PDF', (string) $reponse->getContent());
    }

    public function test_une_ecole_ne_peut_pas_lire_le_recu_d_une_autre(): void
    {
        $ecoleA = $this->ecole();
        $ecoleB = $this->ecole();
        $recuDuVoisin = $this->recu($ecoleB, ['recu_numero' => 'AB-2026-0099']);

        $direction = $this->direction($ecoleA);

        $this->actingAs($direction)
            ->getJson("/api/v1/etablissement/paiements-abonnement/{$recuDuVoisin->id}/recu")
            ->assertForbidden();

        $this->actingAs($direction)
            ->getJson('/api/v1/etablissement/paiements-abonnement')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_le_censeur_peut_consulter_les_recus(): void
    {
        $ecole = $this->ecole();
        $this->recu($ecole);

        $this->actingAs($this->direction($ecole, 'censeur'))
            ->getJson('/api/v1/etablissement/paiements-abonnement')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_un_enseignant_ne_peut_pas_consulter_les_recus(): void
    {
        $ecole = $this->ecole();
        $recu = $this->recu($ecole);
        $enseignant = User::factory()->create(['role' => Role::Enseignant, 'etablissement_id' => $ecole->id]);

        $this->actingAs($enseignant)
            ->getJson('/api/v1/etablissement/paiements-abonnement')
            ->assertForbidden();

        $this->actingAs($enseignant)
            ->getJson("/api/v1/etablissement/paiements-abonnement/{$recu->id}/recu")
            ->assertForbidden();
    }

    public function test_l_administration_plateforme_ne_peut_pas_lire_les_recus_d_une_ecole(): void
    {
        $ecole = $this->ecole();
        $recu = $this->recu($ecole);
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);

        $this->actingAs($plateforme)
            ->getJson('/api/v1/etablissement/paiements-abonnement')
            ->assertForbidden();

        $this->actingAs($plateforme)
            ->getJson("/api/v1/etablissement/paiements-abonnement/{$recu->id}/recu")
            ->assertForbidden();
    }
}
