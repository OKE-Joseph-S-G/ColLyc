<?php

namespace Tests\Feature;

use App\Enums\Cycle;
use App\Enums\Role;
use App\Enums\TypeEvaluation;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Trimestre;
use App\Models\User;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $enseignant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Role::Directeur->value]);
        $this->enseignant = User::factory()->create(['role' => 'enseignant']);
    }

    private function login(User $user): string
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'user' => ['email', 'role']]);

        return $response->json('token');
    }

    public function test_login_renvoie_un_token_et_les_infos_utilisateur(): void
    {
        $this->login($this->admin);
    }

    public function test_login_refuse_les_mauvais_identifiants(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->admin->email,
            'password' => 'mauvais-mot-de-passe',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_routes_protegees_sans_token(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/eleves')->assertUnauthorized();
    }

    public function test_me_renvoie_le_role_libelle(): void
    {
        $token = $this->login($this->admin);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role_libelle', 'Directeur')
            ->assertJsonPath('data.email', $this->admin->email);
    }

    public function test_creation_classe_copie_le_programme_du_niveau(): void
    {
        // Programme du niveau : 2 matières avec coefficients différents + conduite
        $niveau = Niveau::factory()->create(['code' => '3eme', 'cycle' => Cycle::Premier]);

        $maths = Matiere::factory()->create(['code' => 'MATHS']);
        $francais = Matiere::factory()->create(['code' => 'FRANCAIS']);
        $conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);

        foreach ([[$maths, 3], [$francais, 3], [$conduite, 1]] as [$matiere, $coef]) {
            $niveau->matieres()->attach($matiere, [
                'coefficient' => $coef,
                'nb_interros_prevus' => 2,
                'nb_devoirs_prevus' => 2,
            ]);
        }

        $token = $this->login($this->admin);

        $reponse = $this->withToken($token)->postJson('/api/v1/classes', [
            'nom' => '3ème B',
            'niveau_id' => $niveau->id,
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
            'annee_scolaire_id' => AnneeScolaire::factory()->create()->id,
        ]);

        $reponse->assertCreated()->assertJsonPath('data.nom', '3ème B');

        $classe = Classe::query()->where('nom', '3ème B')->firstOrFail();
        $this->assertSame(3, $classe->classeMatieres()->count());

        $cmMaths = ClasseMatiere::query()
            ->where('classe_id', $classe->id)
            ->where('matiere_id', $maths->id)
            ->firstOrFail();
        $this->assertSame(3, $cmMaths->coefficient);
    }

    public function test_saisie_des_notes_pour_une_evaluation(): void
    {
        $enseignant = Enseignant::factory()->create(['user_id' => $this->enseignant->id]);

        $eleveA = Eleve::factory()->create();
        $eleveB = Eleve::factory()->create();
        $inscriptionA = Inscription::factory()->for($eleveA)->for(Classe::factory())->create();
        $classe = $inscriptionA->classe;
        $inscriptionB = Inscription::factory()->for($eleveB)->for($classe)->create([
            'annee_scolaire_id' => $classe->annee_scolaire_id,
        ]);

        $cm = ClasseMatiere::factory()->for($classe)->create(['coefficient' => 3, 'enseignant_id' => $enseignant->id]);
        $evaluation = Evaluation::factory()->for($cm)->for(Trimestre::factory())
            ->create(['type' => TypeEvaluation::Interrogation, 'numero' => 1]);

        $token = $this->login($this->enseignant);

        $reponse = $this->withToken($token)->postJson(
            "/api/v1/evaluations/{$evaluation->id}/notes",
            [
                'notes' => [
                    ['inscription_id' => $inscriptionA->id, 'valeur' => 14.5],
                    ['inscription_id' => $inscriptionB->id, 'absent' => true],
                ],
            ],
        );

        $reponse->assertOk()->assertJsonPath('total_notes', 2);

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscriptionA->id,
            'valeur' => 14.5,
            'absent' => false,
        ]);
        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscriptionB->id,
            'valeur' => null,
            'absent' => true,
        ]);

        // La re-saisie met à jour sans dupliquer (idempotent)
        $this->withToken($token)->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
            'notes' => [['inscription_id' => $inscriptionA->id, 'valeur' => 16]],
        ])->assertOk();

        $this->assertDatabaseCount('notes', 2);
        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscriptionA->id,
            'valeur' => 16,
        ]);
    }

    public function test_enseignant_ne_peut_pas_generer_de_bulletins(): void
    {
        $token = $this->login($this->enseignant);

        $this->withToken($token)->postJson('/api/v1/bulletins/generer', [
            'classe_id' => 999,
            'trimestre_id' => 999,
        ])->assertForbidden();
    }

    public function test_flux_complet_jusquaux_bulletins(): void
    {
        $token = $this->login($this->admin);

        // Montage d'une mini-classe : 1 matière coef 3 + conduite coef 1
        $niveau = Niveau::factory()->create();
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->numero(1)->create();
        $classe = Classe::factory()->for(Niveau::factory()->create())->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);

        $maths = Matiere::factory()->create(['code' => 'MATHS']);
        $conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);
        $cmMaths = ClasseMatiere::factory()->for($classe)->for($maths)->create(['coefficient' => 3]);
        ClasseMatiere::factory()->for($classe)->for($conduite)->create(['coefficient' => 1]);

        $inscriptions = collect([Eleve::factory()->create(), Eleve::factory()->create()])
            ->map(fn (Eleve $e): Inscription => Inscription::factory()->for($e)->for($classe)
                ->create(['annee_scolaire_id' => $annee->id]));

        $evaluation = Evaluation::factory()->for($cmMaths)->for($trimestre)
            ->create(['type' => TypeEvaluation::Devoir, 'numero' => 1]);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
            'notes' => [
                ['inscription_id' => $inscriptions[0]->id, 'valeur' => 15],
                ['inscription_id' => $inscriptions[1]->id, 'valeur' => 9],
            ],
        ])->assertOk();

        $this->withToken($token)->postJson('/api/v1/conduites', [
            'trimestre_id' => $trimestre->id,
            'conduites' => [
                ['inscription_id' => $inscriptions[0]->id, 'note' => 18],
                ['inscription_id' => $inscriptions[1]->id, 'note' => 12],
            ],
        ])->assertOk();

        // Génération des bulletins via l'API
        $bulletins = $this->withToken($token)->postJson('/api/v1/bulletins/generer', [
            'classe_id' => $classe->id,
            'trimestre_id' => $trimestre->id,
        ])->assertOk();

        $this->assertCount(2, $bulletins->json('data'));

        // Élève 1 : Maths 15×3=45, conduite 18×1 → MG = 63/4 = 15.75, 1er
        $premier = $bulletins->json('data.0');
        $this->assertSame(15.75, $premier['moyenne_generale']);
        $this->assertSame('Bien', $premier['mention']);
        $this->assertSame('Admis(e)', $premier['decision']);

        // Élève 2 : Maths 9×3=27, conduite 12×1 → MG = 39/4 = 9.75, redoublant
        $deuxieme = $bulletins->json('data.1');
        $this->assertSame(9.75, $deuxieme['moyenne_generale']);
        $this->assertNull($deuxieme['mention']);
        $this->assertSame('Redoublant(e)', $deuxieme['decision']);

        // Consultation détaillée d'un bulletin
        $idPremier = $premier['id'];
        $detail = $this->withToken($token)->getJson("/api/v1/bulletins/{$idPremier}")
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $detail['lignes_matieres']); // Maths + Conduite

        $ligneMaths = collect($detail['lignes_matieres'])->firstWhere('matiere.code', 'MATHS');
        $this->assertSame(15.0, (float) $ligneMaths['moyenne_matiere']);
        $this->assertSame(45.0, (float) $ligneMaths['moyenne_ponderee']);
        $this->assertSame(3, $ligneMaths['coefficient']);
    }
}
