<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Absence;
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
use App\Models\Trimestre;
use App\Models\User;
use App\Services\BulletinService;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Analyse des performances (fiche élève) et vue de pilotage des risques.
 * Le moteur est un scoring statistique transparent, pas un modèle neuronal.
 */
class AnalyseIaTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe3eme;

    private Classe $classeTerm;

    private Trimestre $trimestre;

    private User $directeur;

    private User $enseignant;

    private Enseignant $ficheEnseignant;

    /**
     * @var array<string, int> matiere code => id
     */
    private array $matieres = [];

    protected function setUp(): void
    {
        parent::setUp();

        $ecole = EtablissementFactory::etablissementDuScenario();

        $this->directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);

        $this->enseignant = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);
        $this->ficheEnseignant = Enseignant::factory()->create([
            'etablissement_id' => $ecole->id,
            'user_id' => $this->enseignant->id,
        ]);

        $niveau3 = Niveau::factory()->create(['code' => '3eme', 'nom' => '3ème']);
        $niveauTerm = Niveau::factory()->create(['code' => 'term', 'nom' => 'Terminale']);
        $annee = AnneeScolaire::factory()->create();

        $this->classe3eme = Classe::factory()
            ->for($ecole)
            ->for($niveau3)
            ->for($annee)
            ->create(['nom' => '3ème A']);
        $this->classeTerm = Classe::factory()
            ->for($ecole)
            ->for($niveauTerm)
            ->for($annee)
            ->create(['nom' => 'Terminale A']);

        $this->trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1, 'actif' => true]);

        foreach (['MATHS' => 3, 'FRANCAIS' => 2, 'EPS' => 1] as $code => $coef) {
            $matiere = Matiere::factory()->create(['code' => $code]);
            $this->matieres[$code] = $matiere->id;

            $this->classe3eme->classeMatieres()->create([
                'matiere_id' => $matiere->id,
                'coefficient' => $coef,
            ]);
            $this->classeTerm->classeMatieres()->create([
                'matiere_id' => $matiere->id,
                'coefficient' => $coef,
            ]);
        }

        $conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);
        $this->classe3eme->classeMatieres()->create(['matiere_id' => $conduite->id, 'coefficient' => 1]);
        $this->classeTerm->classeMatieres()->create(['matiere_id' => $conduite->id, 'coefficient' => 1]);

        // L'enseignant n'enseigne que la 3ème A.
        $this->classe3eme->classeMatieres()
            ->where('matiere_id', $this->matieres['MATHS'])
            ->first()
            ?->update(['enseignant_id' => $this->ficheEnseignant->id]);
    }

    public function test_directeur_obtient_la_fiche_danalyse_complete(): void
    {
        [$fort, $fragile] = $this->inscrireDeuxEleves($this->classe3eme);
        $this->genererBulletin();

        $reponse = $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves/'.$fort->eleve_id.'/analyse-ia')
            ->assertOk();

        $data = $reponse->json('data');

        $this->assertSame('3eme', $data['periode']['niveau']);
        $this->assertArrayHasKey('moyenne_generale', $data['bulletin']);
        $this->assertNotEmpty($data['historique']);
        $this->assertArrayHasKey('sens', $data['tendance']);
        $this->assertArrayHasKey('passage_annuel', $data['probabilites']);
        // 3ème → examen BEPC.
        $this->assertSame('BEPC', $data['probabilites']['seuil_examen']);
        $this->assertIsInt($data['probabilites']['examen']);
        $this->assertNotEmpty($data['matieres']);
        $this->assertNotEmpty($data['recommandations']);

        // Profils opposés : le fragile est à risque élevé, le fort sans risque.
        $reponseFragile = $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves/'.$fragile->eleve_id.'/analyse-ia')
            ->assertOk();
        $reponseFort = $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves/'.$fort->eleve_id.'/analyse-ia')
            ->assertOk();

        $this->assertSame('eleve', $reponseFragile->json('data.probabilites.niveau_risque'));
        $this->assertSame('aucun', $reponseFort->json('data.probabilites.niveau_risque'));
    }

    public function test_enseignant_voit_seulement_ses_classes(): void
    {
        [$fort] = $this->inscrireDeuxEleves($this->classe3eme);
        [$autre] = $this->inscrireDeuxEleves($this->classeTerm);
        $this->genererBulletin();

        // Classe autorisée : 200.
        $this->actingAs($this->enseignant)
            ->getJson('/api/v1/eleves/'.$fort->eleve_id.'/analyse-ia')
            ->assertOk();

        // Classe hors périmètre : 403.
        $this->actingAs($this->enseignant)
            ->getJson('/api/v1/eleves/'.$autre->eleve_id.'/analyse-ia')
            ->assertForbidden();
    }

    public function test_analyse_sans_bulletin_renvoie_422(): void
    {
        [$fort] = $this->inscrireDeuxEleves($this->classe3eme);

        $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves/'.$fort->eleve_id.'/analyse-ia')
            ->assertUnprocessable();
    }

    public function test_vue_de_pilotage_repartit_les_risques_par_classe(): void
    {
        [$fort] = $this->inscrireDeuxEleves($this->classe3eme);
        $this->inscrireDeuxEleves($this->classeTerm);
        $this->genererBulletin();

        $reponse = $this->actingAs($this->directeur)
            ->getJson('/api/v1/eleves/risques-ia')
            ->assertOk();

        $data = $reponse->json('data');

        $this->assertSame(4, array_sum($data['repartition']));
        $this->assertArrayHasKey('3ème A', $data['par_classe']);
        $this->assertArrayHasKey('Terminale A', $data['par_classe']);

        // Les deux élèves fragiles (seconds de chaque classe) sont à risque.
        $ids = array_column($data['plus_a_risque'], 'id');
        sort($ids);

        $fragile3eme = Inscription::query()->where('classe_id', $this->classe3eme->id)->orderBy('id')->get()[1]->eleve_id;
        $fragileTerm = Inscription::query()->where('classe_id', $this->classeTerm->id)->orderBy('id')->get()[1]->eleve_id;
        $attendus = [$fragile3eme, $fragileTerm];
        sort($attendus);

        $this->assertSame($attendus, $ids);
    }

    public function test_enseignant_ne_voit_que_sa_classe_dans_le_pilotage(): void
    {
        [$fort] = $this->inscrireDeuxEleves($this->classe3eme);
        $this->inscrireDeuxEleves($this->classeTerm);
        $this->genererBulletin();

        $reponse = $this->actingAs($this->enseignant)
            ->getJson('/api/v1/eleves/risques-ia')
            ->assertForbidden();
    }

    private function inscrireDeuxEleves(Classe $classe): array
    {
        return collect(Eleve::factory()->count(2)->create())
            ->map(fn (Eleve $e): Inscription => Inscription::factory()
                ->for($e)
                ->for($classe)
                ->create(['annee_scolaire_id' => $classe->annee_scolaire_id]))
            ->all();
    }

    /**
     * Génère un bulletin par classe avec deux profils opposés :
     * un élève fort (≈13.5/20) et un fragile (≈7.5/20) en Maths.
     */
    private function genererBulletin(): void
    {
        $profils = [
            $this->classe3eme->inscriptions->sortBy('id')->values()->all(),
            $this->classeTerm->inscriptions->sortBy('id')->values()->all(),
        ];

        foreach ($profils as $inscriptions) {
            if (count($inscriptions) < 2) {
                continue;
            }
            $fort = $inscriptions[0];
            $fragile = $inscriptions[1];

            // Évaluations uniques par (matière, type, numero) pour la classe.
            $interroMaths = $this->creerEvaluation($this->matieres['MATHS'], $fort->classe_id, 'interrogation', 1);
            $devoirMaths = $this->creerEvaluation($this->matieres['MATHS'], $fort->classe_id, 'devoir', 1);
            $interroFrancais = $this->creerEvaluation($this->matieres['FRANCAIS'], $fort->classe_id, 'interrogation', 1);
            $interroEps = $this->creerEvaluation($this->matieres['EPS'], $fort->classe_id, 'interrogation', 1);

            foreach ([$fort, $fragile] as $position => $inscription) {
                $maths = $position === 0 ? 16.0 : 6.0;
                $francais = $position === 0 ? 14.0 : 9.0;
                $eps = $position === 0 ? 15.0 : 11.0;

                foreach ([[$interroMaths, $maths], [$devoirMaths, $maths], [$interroFrancais, $francais], [$interroEps, $eps]] as [$evaluation, $valeur]) {
                    $evaluation->notes()->create([
                        'inscription_id' => $inscription->id,
                        'valeur' => $valeur,
                    ]);
                }

                Conduite::query()->create([
                    'inscription_id' => $inscription->id,
                    'trimestre_id' => $this->trimestre->id,
                    'note' => 16,
                ]);

                if ($position === 1) {
                    Absence::query()->create([
                        'eleve_id' => $inscription->eleve_id,
                        'classe_id' => $inscription->classe_id,
                        'matiere_id' => $this->matieres['MATHS'],
                        'date_absence' => now()->subDay(),
                        'justifiee' => false,
                    ]);
                }
            }

            app(BulletinService::class)->genererPourClasse($inscriptions[0]->classe, $this->trimestre);
        }
    }

    private function creerEvaluation(int $matiereId, int $classeId, string $type, int $numero): Evaluation
    {
        $classeMatiere = ClasseMatiere::query()
            ->where('classe_id', $classeId)
            ->where('matiere_id', $matiereId)
            ->firstOrFail();

        return $classeMatiere->evaluations()->create([
            'type' => $type,
            'numero' => $numero,
            'trimestre_id' => $this->trimestre->id,
        ]);
    }
}
