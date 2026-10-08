<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\User;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MatiereStandardEnseignantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Role::Directeur->value]);
    }

    public function test_refuse_l_affectation_quand_la_matiere_ne_correspond_pas_a_la_matiere_standard(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => '1&#232;re C']);

        $matiereEPS = Matiere::factory()->create(['nom' => '&#201;ducation Physique et Sportive']);
        $matiereMaths = Matiere::factory()->create(['nom' => 'Math&#233;matiques']);

        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'matiere_id' => $matiereEPS->id,
            'nom' => 'TCHABI',
            'prenoms' => 'Emile',
        ]);

        $classeMatiere = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiereMaths->id,
            'enseignant_id' => null,
        ]);

        $reponse = $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $matiereMaths->id,
                'enseignant_id' => $enseignant->id,
            ]);

        $reponse->assertUnprocessable();

        $message = $reponse->json('message');

        $this->assertStringContainsString('TCHABI', $message);
        $this->assertStringContainsString('ne peut enseigner que', $message);
        $this->assertStringContainsString('&#201;ducation Physique', $message);
        $this->assertStringContainsString('Math&#233;matiques', $message);

        $this->assertNull($classeMatiere->fresh()->enseignant_id);
    }

    public function test_accepte_l_affectation_quand_la_matiere_correspond_a_la_matiere_standard(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => '1&#232;re C']);

        $matiereEPS = Matiere::factory()->create(['nom' => '&#201;ducation Physique et Sportive']);

        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'matiere_id' => $matiereEPS->id,
            'nom' => 'TCHABI',
            'prenoms' => 'Emile',
        ]);

        $classeMatiere = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiereEPS->id,
            'enseignant_id' => null,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $matiereEPS->id,
                'enseignant_id' => $enseignant->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.enseignant_id', $enseignant->id);

        $this->assertSame($enseignant->id, $classeMatiere->fresh()->enseignant_id);
    }
}
