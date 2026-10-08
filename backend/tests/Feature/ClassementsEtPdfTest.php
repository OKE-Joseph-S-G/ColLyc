<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TypeEvaluation;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Conduite;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Trimestre;
use App\Models\User;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClassementsEtPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private Classe $classe;

    private Trimestre $trimestre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Role::Directeur->value]);

        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $this->trimestre = Trimestre::factory()->for($annee)->numero(1)->create();
        $niveau = Niveau::factory()->create();
        $this->classe = Classe::factory()->for($niveau)->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '6ème A', 'annee_scolaire_id' => $annee->id]);

        // Deux matières : MATHS (coef 3) + Conduite (coef 1)
        $maths = Matiere::factory()->create(['code' => 'MATHS', 'nom' => 'Mathématiques']);
        $conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);
        ClasseMatiere::factory()->for($this->classe)->for($maths)->create(['coefficient' => 3]);
        ClasseMatiere::factory()->for($this->classe)->for($conduite)->create(['coefficient' => 1]);

        // Trois élèves avec des notes distinctes
        $mathsCm = ClasseMatiere::where('classe_id', $this->classe->id)->where('matiere_id', $maths->id)->firstOrFail();
        $evaluation = Evaluation::factory()->for($mathsCm)->for($this->trimestre)
            ->create(['type' => TypeEvaluation::Devoir, 'numero' => 1]);

        foreach ([[16, 18], [12, 14], [8, 10]] as [$noteMaths, $noteConduite]) {
            $eleve = Eleve::factory()->create();
            $inscription = Inscription::factory()->for($eleve)->for($this->classe)
                ->create(['annee_scolaire_id' => $annee->id]);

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

        // Génération des bulletins via l'API
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $this->admin->email,
            'password' => 'password',
        ]);
        $this->token = $login->json('token');

        $this->withToken($this->token)->postJson('/api/v1/bulletins/generer', [
            'classe_id' => $this->classe->id,
            'trimestre_id' => $this->trimestre->id,
        ])->assertOk();
    }

    public function test_classement_complet_par_ordre_de_rang(): void
    {
        // MG attendues : élève1 (16×3+18)/4=16.5 ; élève2 (36+14)/4=12.5 ; élève3 (24+10)/4=8.5
        $reponse = $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/classement?trimestre_id={$this->trimestre->id}")
            ->assertOk();

        $data = $reponse->json('data');
        $this->assertCount(3, $data);

        $this->assertSame(16.5, $data[0]['moyenne_generale']);
        $this->assertSame('Très Bien', $data[0]['mention']);
        $this->assertSame(12.5, $data[1]['moyenne_generale']);
        $this->assertSame('Assez Bien', $data[1]['mention']);
        $this->assertSame(8.5, $data[2]['moyenne_generale']);
    }

    public function test_palmares_renvoie_le_top_trois(): void
    {
        $data = $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/palmares?trimestre_id={$this->trimestre->id}")
            ->assertOk()
            ->json('data');

        $this->assertCount(3, $data);
        $this->assertSame(16.5, $data[0]['moyenne_generale']);
    }

    public function test_tableau_honneur_au_seuil_14(): void
    {
        $data = $this->withToken($this->token)
            ->getJson("/api/v1/tableau-honneur?trimestre_id={$this->trimestre->id}&seuil=14")
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $data);
        $this->assertSame(16.5, $data[0]['moyenne_generale']);
    }

    public function test_tableau_honneur_seuil_defaut_14(): void
    {
        $data = $this->withToken($this->token)
            ->getJson("/api/v1/tableau-honneur?trimestre_id={$this->trimestre->id}")
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $data);
    }

    public function test_telechargement_pdf_du_bulletin(): void
    {
        $bulletinId = $this->withToken($this->token)
            ->getJson("/api/v1/classes/{$this->classe->id}/classement?trimestre_id={$this->trimestre->id}")
            ->json('data.0.id');

        $reponse = $this->withToken($this->token)
            ->getJson("/api/v1/bulletins/{$bulletinId}/pdf");

        $reponse->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', substr((string) $reponse->getContent(), 0, 4));
    }

    public function test_endpoints_referentiels(): void
    {
        $this->withToken($this->token)->getJson('/api/v1/niveaux')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'code', 'nom']]]);

        $this->withToken($this->token)->getJson('/api/v1/trimestres')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'numero', 'actif']]]);
    }

    public function test_classement_ne_genere_pas_de_requetes_n_plus_un(): void
    {
        $compterRequetes = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->withToken($this->token)
                ->getJson("/api/v1/classes/{$this->classe->id}/classement?trimestre_id={$this->trimestre->id}")
                ->assertOk();

            $nombre = $this->requetesMetier();
            DB::disableQueryLog();

            return $nombre;
        };

        $requetesAvecTroisBulletins = $compterRequetes();

        // Cinq bulletins supplémentaires : le nombre de requêtes doit rester constant.
        foreach (range(1, 5) as $index) {
            $inscription = Inscription::factory()
                ->for(Eleve::factory())
                ->for($this->classe)
                ->create(['annee_scolaire_id' => $this->classe->annee_scolaire_id]);

            Bulletin::query()->create([
                'inscription_id' => $inscription->id,
                'trimestre_id' => $this->trimestre->id,
                'moyenne_generale' => 10 + $index * 0.5,
                'rang' => 3 + $index,
                'effectif_classe' => 8,
            ]);
        }

        $this->assertSame($requetesAvecTroisBulletins, $compterRequetes());
    }

    /**
     * Requêtes déclenchées par la fonctionnalité, hors authentification.
     *
     * Sanctum résout le porteur du jeton, puis le scope d'établissement recharge
     * parfois le même utilisateur : ce coût est identique à chaque requête et ne
     * dit rien du nombre de requêtes dues aux données.
     */
    private function requetesMetier(): int
    {
        return count(array_filter(
            DB::getQueryLog(),
            static fn (array $requete): bool => ! str_contains($requete['query'], 'personal_access_tokens')
                && ! str_starts_with($requete['query'], 'select * from `users` where `users`.`id` = ?'),
        ));
    }
}
