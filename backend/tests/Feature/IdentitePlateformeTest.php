<?php

namespace Tests\Feature;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Models\Etablissement;
use App\Models\IdentitePlateforme;
use App\Models\PaiementAbonnement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Cachet et signature de ColLyc : déposés par la plateforme, ils s'apposent
 * sur ses propres reçus d'abonnement — jamais sur les documents d'une école.
 */
class IdentitePlateformeTest extends TestCase
{
    use RefreshDatabase;

    private function png(): UploadedFile
    {
        $contenu = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M8AAAMBAQDJ/pLvAAAAAElFTkSuQmCC');

        return UploadedFile::fake()->createWithContent('image.png', $contenu);
    }

    private function plateforme(): User
    {
        return User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
    }

    public function test_la_plateforme_depose_son_cachet_et_sa_signature(): void
    {
        Storage::fake('public');
        $admin = $this->plateforme();

        $this->actingAs($admin)
            ->post('/api/v1/plateforme/identite/cachet', ['cachet' => $this->png()])
            ->assertOk()
            ->assertJsonPath('data.cachet_url', fn ($url): bool => is_string($url) && str_contains($url, 'plateforme/cachets/'));

        $this->actingAs($admin)
            ->post('/api/v1/plateforme/identite/signature', ['signature' => $this->png()])
            ->assertOk()
            ->assertJsonPath('data.signature_url', fn ($url): bool => is_string($url) && str_contains($url, 'plateforme/signatures/'));

        $identite = IdentitePlateforme::courant();

        Storage::disk('public')->assertExists($identite->cachet_path);
        Storage::disk('public')->assertExists($identite->signature_path);
    }

    public function test_le_recu_d_abonnement_porte_l_identite_collyc(): void
    {
        Storage::fake('public');
        $admin = $this->plateforme();
        $ecole = Etablissement::factory()->create();

        $this->actingAs($admin)->post('/api/v1/plateforme/identite/cachet', ['cachet' => $this->png()])->assertOk();
        $this->actingAs($admin)->post('/api/v1/plateforme/identite/signature', ['signature' => $this->png()])->assertOk();

        $identite = IdentitePlateforme::courant();

        $paiement = new PaiementAbonnement([
            'recu_numero' => 'AB-2026-0001',
            'plan' => PlanColLyc::Standard,
            'periode' => PeriodeFacturation::Mensuel,
            'montant_fcfa' => 15_000,
            'date_paiement' => now(),
            'periode_debut' => now(),
            'periode_fin' => now()->addMonth(),
            'mode_paiement' => 'especes',
        ]);

        $html = view('plateforme.recu-abonnement', [
            'paiement' => $paiement,
            'etablissement' => $ecole,
            'identite' => $identite,
        ])->render();

        $this->assertStringContainsString($identite->cachetDataUri(), $html);
        $this->assertStringContainsString($identite->signatureDataUri(), $html);
    }

    public function test_une_ecole_ne_peut_pas_modifier_l_identite_de_la_plateforme(): void
    {
        Storage::fake('public');

        $ecole = Etablissement::factory()->create();
        $direction = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->actingAs($direction)
            ->post('/api/v1/plateforme/identite/cachet', ['cachet' => $this->png()])
            ->assertForbidden();
    }
}
