<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les comptes d'administration d'une école, du directeur au censeur.
 *
 * Avant cet écran, aucun compte censeur ne pouvait naître : le censeur devait
 * emprunter l'identifiant du directeur, et chaque validation de note devenait
 * impossible à attribuer. La création reste à la direction, seule : ouvrir la
 * porte de l'école n'est pas un acte ordinaire.
 */
class ComptesEcoleTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['code' => 'COL-COMPTES']);
        $this->directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);
    }

    private function censeur(array $surcharge = []): User
    {
        return User::factory()->create(array_merge([
            'role' => Role::Censeur,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ], $surcharge));
    }

    public function test_la_direction_liste_seulement_les_comptes_de_son_ecole(): void
    {
        $censeur = $this->censeur(['name' => 'Sylvie AKPO']);
        User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $this->ecole->id,
        ]);

        $reponse = $this->actingAs($this->directeur)->getJson('/api/v1/comptes-ecole');

        $reponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $roles = collect($reponse->json('data'))->pluck('role');
        $this->assertEqualsCanonicalizing(
            [Role::Directeur->value, Role::Censeur->value],
            $roles->all(),
        );
        $this->assertContains($censeur->id, collect($reponse->json('data'))->pluck('id')->all());
    }

    public function test_le_directeur_cree_un_compte_censeur_rattache_a_son_ecole(): void
    {
        $reponse = $this->actingAs($this->directeur)->postJson('/api/v1/comptes-ecole', [
            'name' => 'Sylvie AKPO',
            'email' => 'sylvie.akpo@ceg.bj',
            'password' => 'provisoire123',
        ]);

        $reponse->assertCreated()
            ->assertJsonPath('data.role', Role::Censeur->value)
            ->assertJsonPath('data.doit_changer_mot_de_passe', true)
            ->assertJsonPath('data.desactive_le', null);

        $this->assertDatabaseHas('users', [
            'email' => 'sylvie.akpo@ceg.bj',
            'role' => Role::Censeur->value,
            'etablissement_id' => $this->ecole->id,
        ]);

        // Le mot de passe provisoire fonctionne, mais n'ouvre qu'une porte :
        // celle du changement.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'sylvie.akpo@ceg.bj',
            'password' => 'provisoire123',
        ])->assertForbidden()
            ->assertJsonPath('doit_changer_mot_de_passe', true);
    }

    public function test_le_directeur_cree_un_compte_comptable(): void
    {
        $reponse = $this->actingAs($this->directeur)->postJson('/api/v1/comptes-ecole', [
            'name' => 'Marc DOSSOU',
            'email' => 'marc.dossou@ceg.bj',
            'password' => 'provisoire123',
            'role' => Role::Comptable->value,
        ]);

        $reponse->assertCreated()
            ->assertJsonPath('data.role', Role::Comptable->value)
            ->assertJsonPath('data.doit_changer_mot_de_passe', true);

        $this->assertDatabaseHas('users', [
            'email' => 'marc.dossou@ceg.bj',
            'role' => Role::Comptable->value,
            'etablissement_id' => $this->ecole->id,
        ]);
    }

    public function test_le_directeur_ne_peut_pas_creer_un_second_directeur(): void
    {
        $this->actingAs($this->directeur)->postJson('/api/v1/comptes-ecole', [
            'name' => 'Second Directeur',
            'email' => 'second@ceg.bj',
            'password' => 'provisoire123',
            'role' => Role::Directeur->value,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'second@ceg.bj']);
    }

    public function test_un_email_deja_utilise_est_refuse(): void
    {
        User::factory()->create(['email' => 'occupe@ceg.bj']);

        $this->actingAs($this->directeur)->postJson('/api/v1/comptes-ecole', [
            'name' => 'Doublon',
            'email' => 'occupe@ceg.bj',
            'password' => 'provisoire123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_un_mot_de_passe_trop_court_est_refuse(): void
    {
        $this->actingAs($this->directeur)->postJson('/api/v1/comptes-ecole', [
            'name' => 'Sylvie AKPO',
            'email' => 'sylvie.akpo@ceg.bj',
            'password' => 'court',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_un_censeur_ne_peut_pas_creer_de_compte(): void
    {
        $censeur = $this->censeur();

        $this->actingAs($censeur)->postJson('/api/v1/comptes-ecole', [
            'name' => 'Autre Censeur',
            'email' => 'autre@ceg.bj',
            'password' => 'provisoire123',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'autre@ceg.bj']);
    }

    public function test_un_enseignant_est_exclu_de_la_gestion_des_comptes(): void
    {
        $enseignant = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        $this->actingAs($enseignant)->getJson('/api/v1/comptes-ecole')->assertForbidden();
        $this->actingAs($enseignant)->postJson('/api/v1/comptes-ecole', [
            'name' => 'X',
            'email' => 'x@ceg.bj',
            'password' => 'provisoire123',
        ])->assertForbidden();
    }

    public function test_un_directeur_ne_peut_pas_desactiver_son_propre_compte(): void
    {
        $reponse = $this->actingAs($this->directeur)
            ->patchJson("/api/v1/comptes-ecole/{$this->directeur->id}");

        $reponse->assertStatus(422)->assertJsonPath('code', 'auto_desactivation_interdite');
        $this->assertNull($this->directeur->fresh()->desactive_le);
    }

    public function test_un_compte_censeur_se_desactive_et_se_reactive_sans_suppression(): void
    {
        $censeur = $this->censeur();

        $this->actingAs($this->directeur)
            ->patchJson("/api/v1/comptes-ecole/{$censeur->id}")
            ->assertOk();
        $this->assertNotNull($censeur->fresh()->desactive_le);

        // Le compte subsiste : ses validations de notes doivent rester
        // attribuables après le départ du titulaire.
        $this->assertDatabaseHas('users', ['id' => $censeur->id]);

        $this->actingAs($this->directeur)
            ->patchJson("/api/v1/comptes-ecole/{$censeur->id}")
            ->assertOk()
            ->assertJsonPath('data.desactive_le', null);
    }

    public function test_un_compte_desactive_ne_peut_plus_se_connecter(): void
    {
        $censeur = $this->censeur(['email' => 'sylvie.akpo@ceg.bj']);

        $this->actingAs($this->directeur)
            ->patchJson("/api/v1/comptes-ecole/{$censeur->id}")
            ->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'sylvie.akpo@ceg.bj',
            'password' => 'password',
        ])->assertForbidden()
            ->assertJsonPath('code', 'compte_desactive');
    }

    public function test_le_directeur_reinitialise_le_mot_de_passe_d_un_censeur(): void
    {
        $censeur = $this->censeur(['email' => 'sylvie.akpo@ceg.bj']);

        $this->actingAs($this->directeur)
            ->postJson("/api/v1/comptes-ecole/{$censeur->id}/mot-de-passe", [
                'password' => 'nouveaupass1',
            ])
            ->assertOk()
            ->assertJsonPath('data.doit_changer_mot_de_passe', true);

        // L'ancien mot de passe ne sert plus.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'sylvie.akpo@ceg.bj',
            'password' => 'password',
        ])->assertUnprocessable();

        // Le nouveau ouvre la porte, mais exige toujours le changement.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'sylvie.akpo@ceg.bj',
            'password' => 'nouveaupass1',
        ])->assertForbidden()
            ->assertJsonPath('doit_changer_mot_de_passe', true);
    }

    public function test_un_directeur_autre_ecole_ne_voit_ni_n_atteint_les_comptes_d_un_autre_collège(): void
    {
        $autreEcole = Etablissement::factory()->create(['code' => 'COL-AUTRE']);
        $directeurEtranger = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $autreEcole->id,
            'doit_changer_mot_de_passe' => false,
        ]);
        $censeur = $this->censeur();
        $empreinte = (string) $censeur->password;

        // Le périmètre borne la liste : aucun compte du collège voisin.
        $this->actingAs($directeurEtranger)
            ->getJson('/api/v1/comptes-ecole')
            ->assertOk()
            ->assertJsonMissing(['id' => $censeur->id]);

        // Et l'identifiant deviné reste introuvable, sans fuite de statut.
        $this->actingAs($directeurEtranger)
            ->patchJson("/api/v1/comptes-ecole/{$censeur->id}")
            ->assertNotFound();

        $this->actingAs($directeurEtranger)
            ->postJson("/api/v1/comptes-ecole/{$censeur->id}/mot-de-passe", [
                'password' => 'voldepasse1',
            ])
            ->assertNotFound();

        $this->assertNull($censeur->fresh()->desactive_le);
        $this->assertSame($empreinte, $censeur->fresh()->password);
    }
}
