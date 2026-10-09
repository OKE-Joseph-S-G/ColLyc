<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TypeEvaluation;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Conduite;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\AttestationService;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttestationsPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private AnneeScolaire $annee;

    private Niveau $niveau;

    private Classe $classe;

    private Trimestre $trimestre;

    private Matiere $maths;

    private array $eleves6A = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Role::Directeur->value]);

        $ecole = EtablissementFactory::etablissementDuScenario();
        $this->annee = AnneeScolaire::factory()->create(['active' => true]);
        $this->trimestre = Trimestre::factory()->for($this->annee)->numero(1)->create();
        $this->niveau = Niveau::factory()->create(['code' => '6eme', 'nom' => '6ème']);
        $this->classe = Classe::factory()->for($this->niveau)->for($ecole)
            ->create(['nom' => '6ème A', 'annee_scolaire_id' => $this->annee->id]);

        $this->maths = Matiere::factory()->create(['code' => 'MATHS', 'nom' => 'Mathématiques']);
        $conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);
        ClasseMatiere::factory()->for($this->classe)->for($this->maths)->create(['coefficient' => 3]);
        ClasseMatiere::factory()->for($this->classe)->for($conduite)->create(['coefficient' => 1]);

        // Trois élèves : le premier a la meilleure moyenne (16,5).
        $mathsCm = ClasseMatiere::query()
            ->where('classe_id', $this->classe->id)
            ->where('matiere_id', $this->maths->id)
            ->firstOrFail();
        $evaluation = Evaluation::factory()->for($mathsCm)->for($this->trimestre)
            ->create(['type' => TypeEvaluation::Devoir, 'numero' => 1]);

        foreach ([[16, 18], [12, 14], [8, 10]] as [$noteMaths, $noteConduite]) {
            $eleve = Eleve::factory()->create();
            $this->eleves6A[] = $eleve;
            $inscription = Inscription::factory()->for($eleve)->for($this->classe)
                ->create(['annee_scolaire_id' => $this->annee->id]);

            Note::query()->create([
                'evaluation_id' => $evaluation->id,
                'inscription_id' => $inscription->id,
                'valeur' => $noteMaths,
            ]);
            Conduite::query()->create([
                'inscription_id' => $inscription->id,
                'trimestre_id' => $this->trimestre->id,
                'note' => $noteConduite,
            ]);
        }

        $this->token = $this->postJson('/api/v1/auth/login', [
            'email' => $this->admin->email,
            'password' => 'password',
        ])->json('token');

        $this->genererBulletins($this->classe);
    }

    public function test_attestation_du_premier_de_classe_renvoie_un_pdf_valide(): void
    {
        $reponse = $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/attestations/premier-de-classe?trimestre_id={$this->trimestre->id}");

        $reponse->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', substr((string) $reponse->getContent(), 0, 4));
        $this->assertStringContainsString('attestation-1er-de-la-classe-6eme-a.pdf', $reponse->headers->get('Content-Disposition'));
    }

    public function test_le_premier_du_cycle_est_le_meilleur_de_toutes_les_classes_du_cycle(): void
    {
        // 6ème B (même cycle) avec une moyenne de 17,5 > au premier de 6ème A.
        [$classeB, $eleveB] = $this->classeAvecUnEleveExcellant();

        $service = resolve(AttestationService::class);

        $premierDeClasse = $service->premierDeClasse($this->classe, $this->trimestre);
        $this->assertSame($this->eleves6A[0]->id, $premierDeClasse->inscription->eleve->id);
        $this->assertSame(16.5, (float) $premierDeClasse->moyenne_generale);

        $premierDuCycle = $service->premierDuCycle($this->classe, $this->trimestre);
        $this->assertSame($eleveB->id, $premierDuCycle->inscription->eleve->id);
        $this->assertSame($classeB->id, $premierDuCycle->inscription->classe->id);
        $this->assertSame(17.5, (float) $premierDuCycle->moyenne_generale);

        // Quel que soit le point d'entrée, le lauréat du cycle reste le même.
        $this->assertSame($premierDuCycle->id, $service->premierDuCycle($classeB, $this->trimestre)->id);
    }

    public function test_attestation_du_premier_de_cycle_renvoie_un_pdf_distinct_de_celui_de_la_classe(): void
    {
        $this->classeAvecUnEleveExcellant();

        $pdfDeClasse = $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/attestations/premier-de-classe?trimestre_id={$this->trimestre->id}")
            ->assertOk();

        $pdfDeCycle = $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/attestations/premier-de-cycle?trimestre_id={$this->trimestre->id}")
            ->assertOk();

        $this->assertStringStartsWith('%PDF', substr((string) $pdfDeCycle->getContent(), 0, 4));
        $this->assertStringContainsString('attestation-1er-premier-cycle.pdf', $pdfDeCycle->headers->get('Content-Disposition'));
        $this->assertNotSame($pdfDeClasse->getContent(), $pdfDeCycle->getContent());
    }

    public function test_attestation_sans_bulletin_renvoie_422_avec_un_message(): void
    {
        $autreTrimestre = Trimestre::factory()->for($this->annee)->numero(2)->create();

        $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/attestations/premier-de-classe?trimestre_id={$autreTrimestre->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Aucun bulletin disponible pour cette période : générez d\'abord les bulletins du trimestre.');
    }

    public function test_attestation_sans_trimestre_id_renvoie_422_pour_validation(): void
    {
        $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/attestations/premier-de-classe")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['trimestre_id']);
    }

    public function test_enseignant_non_affecte_a_la_classe_est_refuse_403(): void
    {
        $enseignant = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ]);
        Enseignant::factory()->create([
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
            'user_id' => $enseignant->id,
        ]);

        $this->actingAs($enseignant)
            ->getJson("/api/v1/classes/{$this->classe->id}/attestations/premier-de-classe?trimestre_id={$this->trimestre->id}")
            ->assertForbidden();
    }

    private function genererBulletins(Classe $classe): void
    {
        $this->withToken($this->token)->postJson('/api/v1/bulletins/generer', [
            'classe_id' => $classe->id,
            'trimestre_id' => $this->trimestre->id,
        ])->assertOk();
    }

    /** @return array{0: Classe, 1: Eleve} */
    private function classeAvecUnEleveExcellant(): array
    {
        $classe = Classe::factory()->for($this->niveau)->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '6ème B', 'annee_scolaire_id' => $this->annee->id]);

        $conduite = Matiere::query()->where('est_conduite', true)->firstOrFail();
        ClasseMatiere::factory()->for($classe)->for($this->maths)->create(['coefficient' => 3]);
        ClasseMatiere::factory()->for($classe)->for($conduite)->create(['coefficient' => 1]);

        $mathsCm = ClasseMatiere::query()
            ->where('classe_id', $classe->id)
            ->where('matiere_id', $this->maths->id)
            ->firstOrFail();
        $evaluation = Evaluation::factory()->for($mathsCm)->for($this->trimestre)
            ->create(['type' => TypeEvaluation::Devoir, 'numero' => 1]);

        $eleve = Eleve::factory()->create();
        $inscription = Inscription::factory()->for($eleve)->for($classe)
            ->create(['annee_scolaire_id' => $this->annee->id]);

        Note::query()->create([
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscription->id,
            'valeur' => 20,
        ]);
        Conduite::query()->create([
            'inscription_id' => $inscription->id,
            'trimestre_id' => $this->trimestre->id,
            'note' => 10,
        ]);

        $this->genererBulletins($classe);

        return [$classe, $eleve];
    }
}
