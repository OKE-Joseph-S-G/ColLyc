<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Changement d'email depuis l'espace personnel : le compte porte un marqueur
 * (email_modifie_le) que la direction voit, et les fiches liées suivent sans
 * jamais écraser la donnée de l'école.
 */
class ChangementEmailProfilTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['code' => 'COL-EMAIL']);
        $this->directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);
    }

    public function test_enseignant_change_son_email_la_fiche_suit_et_le_marqueur_se_pose(): void
    {
        $profUser = User::factory()->create([
            'role' => Role::Enseignant,
            'email' => 'prof.ancien@example.com',
            'etablissement_id' => $this->ecole->id,
        ]);
        $fiche = Enseignant::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'user_id' => $profUser->id,
            'email' => 'prof.ancien@example.com',
        ]);

        $this->withToken($profUser->createToken('test')->plainTextToken)
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Professeur Exemple',
                'email' => 'prof.nouveau@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'prof.nouveau@example.com');

        $this->assertDatabaseHas('enseignants', [
            'id' => $fiche->id,
            'email' => 'prof.nouveau@example.com',
        ]);
        $this->assertNotNull($profUser->refresh()->email_modifie_le);

        // La direction voit le marqueur dans la liste des enseignants.
        $this->actingAs($this->directeur)
            ->getJson('/api/v1/enseignants')
            ->assertOk()
            ->assertJsonPath('data.0.id', $fiche->id)
            ->assertJsonPath('data.0.email', 'prof.nouveau@example.com')
            ->assertJsonPath('data.0.email_modifie_le', now()->toDateString());
    }

    public function test_un_censeur_qui_change_son_email_apparait_dans_les_comptes_de_l_ecole(): void
    {
        $censeur = User::factory()->create([
            'role' => Role::Censeur,
            'email' => 'censeur.ancien@example.com',
            'etablissement_id' => $this->ecole->id,
        ]);

        $this->actingAs($censeur)
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Censeur Exemple',
                'email' => 'censeur.nouveau@example.com',
            ])
            ->assertOk();

        $this->actingAs($this->directeur)
            ->getJson('/api/v1/comptes-ecole')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $censeur->id,
                'email_modifie_le' => now()->toDateString(),
            ]);
    }

    public function test_parent_change_son_email_la_fiche_qui_le_suivait_est_mise_a_jour(): void
    {
        $parent = User::factory()->create([
            'role' => Role::Parent,
            'email' => 'maman.ancien@example.com',
            'etablissement_id' => $this->ecole->id,
        ]);
        $eleve = Eleve::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'tuteur_email' => 'maman.ancien@example.com',
        ]);
        $parent->eleves()->attach($eleve->id);

        $this->withToken($parent->createToken('test')->plainTextToken)
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Maman Exemple',
                'email' => 'maman.nouveau@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'maman.nouveau@example.com');

        $this->assertDatabaseHas('eleves', [
            'id' => $eleve->id,
            'tuteur_email' => 'maman.nouveau@example.com',
        ]);

        // La direction voit le marqueur sur la fiche élève.
        $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves')
            ->assertOk()
            ->assertJsonPath('data.0.id', $eleve->id)
            ->assertJsonPath('data.0.tuteur_email', 'maman.nouveau@example.com')
            ->assertJsonPath('data.0.tuteur_email_modifie_le', now()->toDateString());
    }

    public function test_le_parent_qui_change_son_email_ne_touche_pas_la_fiche_d_un_autre_tuteur(): void
    {
        $parent = User::factory()->create([
            'role' => Role::Parent,
            'email' => 'maman@example.com',
            'etablissement_id' => $this->ecole->id,
        ]);
        $eleve = Eleve::factory()->create([
            'etablissement_id' => $this->ecole->id,
            // La fiche cite le père ; le compte lié est celui de la mère.
            'tuteur_email' => 'papa@example.com',
        ]);
        $parent->eleves()->attach($eleve->id);

        $this->withToken($parent->createToken('test')->plainTextToken)
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Maman Exemple',
                'email' => 'maman.nouveau@example.com',
            ])
            ->assertOk();

        $this->assertDatabaseHas('eleves', [
            'id' => $eleve->id,
            'tuteur_email' => 'papa@example.com',
        ]);
        // Le marqueur est tout de même posé : la direction le voit sur la fiche.
        $this->assertNotNull($parent->refresh()->email_modifie_le);

        $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves')
            ->assertOk()
            ->assertJsonPath('data.0.tuteur_email', 'papa@example.com')
            ->assertJsonPath('data.0.tuteur_email_modifie_le', now()->toDateString());
    }

    public function test_la_direction_qui_change_l_email_d_un_enseignant_efface_le_marqueur(): void
    {
        $profUser = User::factory()->create([
            'role' => Role::Enseignant,
            'email' => 'prof@example.com',
            'email_modifie_le' => now()->subDays(2),
            'etablissement_id' => $this->ecole->id,
        ]);
        $fiche = Enseignant::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'user_id' => $profUser->id,
            'email' => 'prof@example.com',
        ]);

        $this->actingAs($this->directeur)
            ->putJson("/api/v1/enseignants/{$fiche->id}", [
                'nom' => $fiche->nom,
                'prenoms' => $fiche->prenoms,
                'sexe' => $fiche->sexe->value,
                'email' => 'prof.ecole@example.com',
                'telephone' => $fiche->telephone,
            ])
            ->assertOk();

        $this->assertDatabaseHas('enseignants', [
            'id' => $fiche->id,
            'email' => 'prof.ecole@example.com',
        ]);
        $this->assertNull($profUser->refresh()->email_modifie_le);
        $this->assertSame('prof.ecole@example.com', $profUser->email);
    }
}
