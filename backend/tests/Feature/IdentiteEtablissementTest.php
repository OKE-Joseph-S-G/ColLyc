<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * L'identité officielle d'une école : ce qui est imprimé en tête des documents.
 *
 * Ces mentions engagent l'établissement auprès des familles (RCCM, numéro
 * d'agrément, logo). Leur écriture est donc réservée à sa propre direction, et
 * une école ne peut jamais renseigner l'identité d'une autre : l'API n'expose
 * pas d'identifiant d'école, elle ne connaît que celle du compte connecté.
 */
class IdentiteEtablissementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Un vrai PNG minimal, sans dépendre de l'extension GD (absente de cette
     * installation) que `UploadedFile::fake()->image()` exigerait.
     */
    private function logoPng(): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M8AAAMBAQDJ/pLvAAAAAElFTkSuQmCC');

        return UploadedFile::fake()->createWithContent('logo.png', $png);
    }

    /** @return array<string, mixed> */
    private function identite(array $surcharge = []): array
    {
        return array_merge([
            'nom' => 'CEG Le Nokoué',
            'sigle' => 'CEG-NKO',
            'adresse' => 'Boulevard Saint-Michel',
            'ville' => 'Cotonou',
            'telephone' => '+229 21 30 12 34',
            'email' => 'contact@ceg-nokoue.bj',
            'rccm' => 'RB/COT/23 B 1234',
            'ineps' => 'INEPS-2023-0456',
            'entete' => 'Collège d’enseignement général — Cotonou',
        ], $surcharge);
    }

    public function test_la_direction_lit_l_identite_de_son_ecole(): void
    {
        $ecole = Etablissement::factory()->create(['nom' => 'CEG Le Nokoué', 'sigle' => 'CEG-NKO']);
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->getJson('/api/v1/etablissement')
            ->assertOk()
            ->assertJsonPath('data.nom', 'CEG Le Nokoué')
            ->assertJsonPath('data.sigle', 'CEG-NKO')
            ->assertJsonPath('data.rccm', null);
    }

    public function test_la_direction_met_a_jour_l_identite(): void
    {
        $ecole = Etablissement::factory()->create(['nom' => 'Ancien nom']);
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->putJson('/api/v1/etablissement', $this->identite())
            ->assertOk()
            ->assertJsonPath('data.nom', 'CEG Le Nokoué')
            ->assertJsonPath('data.rccm', 'RB/COT/23 B 1234')
            ->assertJsonPath('data.ineps', 'INEPS-2023-0456');

        $this->assertDatabaseHas('etablissements', [
            'id' => $ecole->id,
            'nom' => 'CEG Le Nokoué',
            'sigle' => 'CEG-NKO',
            'rccm' => 'RB/COT/23 B 1234',
            'ineps' => 'INEPS-2023-0456',
        ]);
    }

    public function test_le_nom_est_obligatoire(): void
    {
        $ecole = Etablissement::factory()->create();
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->putJson('/api/v1/etablissement', $this->identite(['nom' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('nom');
    }

    public function test_le_logo_est_depose_et_expose(): void
    {
        Storage::fake('public');

        $ecole = Etablissement::factory()->create();
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->post('/api/v1/etablissement/logo', [
                'logo' => $this->logoPng(),
            ])
            ->assertOk()
            ->assertJsonPath('data.logo_url', fn ($url): bool => is_string($url) && str_contains($url, 'logos/'));

        $chemin = $ecole->refresh()->logo_path;

        $this->assertNotNull($chemin);
        $this->assertStringStartsWith('logos/', $chemin);
        Storage::disk('public')->assertExists($chemin);
    }

    public function test_le_cachet_et_la_signature_sont_deposes_et_exposes(): void
    {
        Storage::fake('public');

        $ecole = Etablissement::factory()->create();
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->post('/api/v1/etablissement/cachet', ['cachet' => $this->logoPng()])
            ->assertOk()
            ->assertJsonPath('data.cachet_url', fn ($url): bool => is_string($url) && str_contains($url, 'cachets/'));

        $this->actingAs($direction)
            ->post('/api/v1/etablissement/signature', ['signature' => $this->logoPng()])
            ->assertOk()
            ->assertJsonPath('data.signature_url', fn ($url): bool => is_string($url) && str_contains($url, 'signatures/'));

        $ecole->refresh();

        $this->assertStringStartsWith('cachets/', $ecole->cachet_path);
        $this->assertStringStartsWith('signatures/', $ecole->signature_path);
        Storage::disk('public')->assertExists($ecole->cachet_path);
        Storage::disk('public')->assertExists($ecole->signature_path);

        // Le data URI embarqué est ce que la quittance PDF affichera : on
        // vérifie qu'il est bien produit à partir de l'image déposée.
        $this->assertStringStartsWith('data:image/', (string) $ecole->cachetDataUri());
        $this->assertStringStartsWith('data:image/', (string) $ecole->signatureDataUri());
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        Storage::fake('public');

        $ecole = Etablissement::factory()->create();
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->post('/api/v1/etablissement/logo', [
                'logo' => UploadedFile::fake()->create('contrat.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('logo');
    }

    public function test_une_ecole_ne_peut_pas_modifier_l_identite_d_une_autre(): void
    {
        $ecoleA = Etablissement::factory()->create(['nom' => 'École A']);
        $ecoleB = Etablissement::factory()->create(['nom' => 'École B']);

        $directionA = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecoleA->id]);

        $this->actingAs($directionA)
            ->putJson('/api/v1/etablissement', $this->identite(['nom' => 'École A modifiée']))
            ->assertOk();

        $this->assertSame('École A modifiée', $ecoleA->refresh()->nom);
        // Aucun identifiant d'école n'est accepté : l'école voisine reste intacte.
        $this->assertSame('École B', $ecoleB->refresh()->nom);
        $this->assertNull($ecoleB->rccm);
    }

    public function test_un_enseignant_ne_peut_pas_modifier_l_identite(): void
    {
        $ecole = Etablissement::factory()->create();
        $enseignant = User::factory()->create(['role' => Role::Enseignant, 'etablissement_id' => $ecole->id]);

        $this->actingAs($enseignant)
            ->putJson('/api/v1/etablissement', $this->identite())
            ->assertForbidden();
    }

    public function test_un_parent_ne_peut_pas_lire_l_identite(): void
    {
        $parent = User::factory()->create(['role' => Role::Parent]);

        $this->actingAs($parent)
            ->getJson('/api/v1/etablissement')
            ->assertForbidden();
    }

    public function test_l_administration_plateforme_ne_peut_pas_lire_l_identite_d_une_ecole(): void
    {
        // Le compte plateforme n'a pas d'établissement : la route doit le
        // refuser par le rôle, avant même de chercher une école à lire.
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin]);

        $this->actingAs($plateforme)
            ->getJson('/api/v1/etablissement')
            ->assertForbidden();
    }
}
