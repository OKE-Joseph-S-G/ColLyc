<?php

namespace Tests\Feature;

use App\Enums\CategorieDepense;
use App\Enums\Role;
use App\Enums\TypeEvenementAudit;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Depense;
use App\Models\Eleve;
use App\Models\Etablissement;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L'espace comptable d'une école.
 *
 * Le comptable encaisse, relance et saisit les dépenses ; il ne touche ni aux
 * notes ni aux bulletins. Le cloisonnement reste le même que pour la
 * direction : un comptable ne voit jamais la caisse d'un autre collège.
 */
class EspaceComptableTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private AnneeScolaire $annee;

    private User $directeur;

    private User $comptable;

    private Classe $classe;

    private Eleve $eleve;

    private Frais $frais;

    private Paiement $paiement;

    private Depense $depense;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['code' => 'COL-CAISSE']);

        // L'année doit couvrir la date du jour : les totaux « année » de la
        // caisse bornent les dépenses et les échéances sur ces deux dates.
        $this->annee = AnneeScolaire::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'active' => true,
            'date_debut' => now()->startOfYear()->toDateString(),
            'date_fin' => now()->endOfYear()->toDateString(),
        ]);

        $this->directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        $this->comptable = User::factory()->create([
            'role' => Role::Comptable,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        $this->classe = Classe::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'annee_scolaire_id' => $this->annee->id,
        ]);

        $this->eleve = Eleve::factory()->create([
            'etablissement_id' => $this->ecole->id,
        ]);

        Inscription::factory()->create([
            'eleve_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'annee_scolaire_id' => $this->annee->id,
        ]);

        $this->frais = Frais::factory()->create([
            'annee_scolaire_id' => $this->annee->id,
            'montant' => 25000,
        ]);

        $this->paiement = Paiement::factory()->create([
            'eleve_id' => $this->eleve->id,
            'frais_id' => $this->frais->id,
            'montant' => 10000,
            'date_paiement' => now()->toDateString(),
        ]);

        $this->depense = Depense::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'montant' => 3000,
            'date_depense' => now()->toDateString(),
        ]);
    }

    public function test_le_comptable_lit_le_tableau_de_caisse_de_son_ecole(): void
    {
        $this->actingAs($this->comptable)
            ->getJson('/api/v1/espace-comptable')
            ->assertOk()
            ->assertJsonPath('aujourd_hui.encaissements', 10000)
            ->assertJsonPath('aujourd_hui.depenses', 3000)
            ->assertJsonPath('aujourd_hui.solde', 7000)
            ->assertJsonPath('recouvrement.total_paye', 10000)
            ->assertJsonPath('recouvrement.total_restant', 15000)
            ->assertJsonPath('recouvrement.total_attendu', 25000)
            ->assertJsonPath('recouvrement.taux_recouvrement', 40)
            ->assertJsonPath('recouvrement.eleves', 1)
            ->assertJsonPath('annee_totaux.depenses', 3000)
            ->assertJsonCount(14, 'journal_caisse');
    }

    public function test_la_direction_voit_aussi_la_caisse(): void
    {
        $this->actingAs($this->directeur)
            ->getJson('/api/v1/espace-comptable')
            ->assertOk()
            ->assertJsonPath('recouvrement.total_paye', 10000);
    }

    public function test_le_censeur_et_l_enseignant_n_entrent_pas_dans_la_caisse(): void
    {
        $censeur = User::factory()->create([
            'role' => Role::Censeur,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        $enseignant = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        foreach ([$censeur, $enseignant] as $utilisateur) {
            $this->actingAs($utilisateur)
                ->getJson('/api/v1/espace-comptable')
                ->assertForbidden();

            $this->actingAs($utilisateur)
                ->postJson('/api/v1/depenses', [
                    'categorie' => CategorieDepense::Entretien->value,
                    'libelle' => 'Réparation',
                    'montant' => 1000,
                    'date_depense' => now()->toDateString(),
                    'mode_paiement' => 'especes',
                ])
                ->assertForbidden();
        }
    }

    public function test_le_comptable_enregistre_une_depense_tracee(): void
    {
        $this->actingAs($this->comptable)
            ->postJson('/api/v1/depenses', [
                'categorie' => CategorieDepense::Entretien->value,
                'libelle' => 'Réparation de la toiture',
                'montant' => 12000,
                'date_depense' => now()->toDateString(),
                'mode_paiement' => 'especes',
                'reference' => 'BC-2026-01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.categorie', CategorieDepense::Entretien->value)
            ->assertJsonPath('data.montant', 12000);

        $this->assertDatabaseHas('depenses', [
            'etablissement_id' => $this->ecole->id,
            'user_id' => $this->comptable->id,
            'libelle' => 'Réparation de la toiture',
            'montant' => 12000,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'code' => TypeEvenementAudit::DepenseEnregistree->value,
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->comptable->id,
        ]);
    }

    public function test_le_comptable_supprime_une_depense_avec_trace(): void
    {
        $this->actingAs($this->comptable)
            ->deleteJson("/api/v1/depenses/{$this->depense->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('depenses', ['id' => $this->depense->id]);

        $this->assertDatabaseHas('audit_logs', [
            'code' => TypeEvenementAudit::DepenseSupprimee->value,
            'etablissement_id' => $this->ecole->id,
        ]);
    }

    public function test_la_liste_des_depenses_filtre_par_categorie_et_periode(): void
    {
        Depense::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'categorie' => CategorieDepense::Transport->value,
            'montant' => 7000,
            'date_depense' => now()->subDays(2)->toDateString(),
        ]);

        $this->actingAs($this->comptable)
            ->getJson('/api/v1/depenses?categorie=transport')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.categorie', CategorieDepense::Transport->value)
            ->assertJsonPath('total', 7000);
    }

    public function test_un_comptable_ne_voit_pas_la_caisse_d_un_autre_college(): void
    {
        $autreEcole = Etablissement::factory()->create(['code' => 'COL-VOISIN']);

        $comptableEtranger = User::factory()->create([
            'role' => Role::Comptable,
            'etablissement_id' => $autreEcole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        $this->actingAs($comptableEtranger)
            ->getJson('/api/v1/depenses')
            ->assertOk()
            ->assertJsonMissing(['id' => $this->depense->id]);

        $this->actingAs($comptableEtranger)
            ->deleteJson("/api/v1/depenses/{$this->depense->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('depenses', ['id' => $this->depense->id]);
    }

    public function test_le_comptable_peut_encaisser_et_consulter_la_scolarite(): void
    {
        $this->actingAs($this->comptable)
            ->postJson('/api/v1/paiements', [
                'eleve_id' => $this->eleve->id,
                'frais_id' => $this->frais->id,
                'montant' => 5000,
                'date_paiement' => now()->toDateString(),
                'mode_paiement' => 'especes',
            ])
            ->assertCreated()
            ->assertJsonPath('data.montant', 5000);

        $this->assertDatabaseHas('paiements', [
            'eleve_id' => $this->eleve->id,
            'frais_id' => $this->frais->id,
            'montant' => 5000,
        ]);

        $this->actingAs($this->comptable)->getJson('/api/v1/paiements')->assertOk();
        $this->actingAs($this->comptable)->getJson('/api/v1/paiements/impayes')->assertOk();
        $this->actingAs($this->comptable)->getJson('/api/v1/frais')->assertOk();
        $this->actingAs($this->comptable)->getJson('/api/v1/classes')->assertOk();
        $this->actingAs($this->comptable)->getJson('/api/v1/eleves')->assertOk();
    }

    public function test_le_comptable_n_accede_pas_au_tableau_de_bord_pedagogique(): void
    {
        $this->actingAs($this->comptable)
            ->getJson('/api/v1/dashboard')
            ->assertForbidden();
    }
}
