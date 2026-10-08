<?php

namespace Tests\Feature;

use App\Enums\Decision;
use App\Enums\Mention;
use App\Models\AnneeScolaire;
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
use App\Services\BulletinService;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulletinServiceTest extends TestCase
{
    use RefreshDatabase;

    private BulletinService $service;

    private Classe $classe;

    private Trimestre $trimestre;

    /**
     * @var array<string, int> matiere code => id
     */
    private array $matieres = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(BulletinService::class);

        $etablissement = EtablissementFactory::etablissementDuScenario();
        $niveau = Niveau::factory()->create(['code' => '3eme', 'nom' => '3ème']);
        $annee = AnneeScolaire::factory()->create();

        $this->classe = Classe::factory()
            ->for($etablissement)
            ->for($niveau)
            ->for($annee)
            ->create(['nom' => '3ème A']);

        $this->trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);

        // Programme réduit mais fidèle : Maths 3, Français 3, SVT 2, EPS 1, Conduite 1
        foreach (['MATHS' => 3, 'FRANCAIS' => 3, 'SVT' => 2, 'EPS' => 1] as $code => $coef) {
            $matiere = Matiere::factory()->create(['code' => $code]);
            $this->matieres[$code] = $matiere->id;

            ClasseMatiere::factory()
                ->for($this->classe)
                ->for($matiere)
                ->create(['coefficient' => $coef]);
        }

        $conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);
        $this->matieres['CONDUITE'] = $conduite->id;

        ClasseMatiere::factory()
            ->for($this->classe)
            ->for($conduite)
            ->create(['coefficient' => 1]);
    }

    public function test_genere_les_bulletins_complets_dune_classe(): void
    {
        [$eleveA, $eleveB, $eleveC] = $this->inscrireTroisEleves();
        $this->creerEvaluationsEtNotes($eleveA, $eleveB, $eleveC);

        $bulletins = $this->service->genererPourClasse($this->classe, $this->trimestre);

        // --- Trois bulletins générés ---
        $this->assertCount(3, $bulletins);

        $bulletinA = $bulletins->firstWhere('inscription_id', $eleveA->id);
        $bulletinB = $bulletins->firstWhere('inscription_id', $eleveB->id);
        $bulletinC = $bulletins->firstWhere('inscription_id', $eleveC->id);

        // --- Élève C premier (MG 13.56) ---
        $this->assertSame(13.56, (float) $bulletinC->moyenne_generale);
        $this->assertSame(1, $bulletinC->rang);
        $this->assertSame(9.0, (float) $bulletinC->total_coefficients);
        $this->assertSame(122.0, (float) $bulletinC->total_pondere);
        $this->assertSame(Mention::AssezBien, $bulletinC->mention);
        $this->assertSame(Decision::Admis, $bulletinC->decision);
        $this->assertSame(3, $bulletinC->effectif_classe);
        $this->assertNotNull($bulletinC->genere_le);

        // --- Élève A deuxième (MG 13.33) ---
        $this->assertSame(13.33, (float) $bulletinA->moyenne_generale);
        $this->assertSame(2, $bulletinA->rang);
        $this->assertSame(Mention::AssezBien, $bulletinA->mention);
        $this->assertSame(Decision::Admis, $bulletinA->decision);

        // --- Élève B troisième (MG 8.78 → redoublant, pas de mention) ---
        $this->assertSame(8.78, (float) $bulletinB->moyenne_generale);
        $this->assertSame(3, $bulletinB->rang);
        $this->assertNull($bulletinB->mention);
        $this->assertSame(Decision::Redoublant, $bulletinB->decision);

        // --- Lignes de bulletin : seules les matières évaluées apparaissent ---
        // A : MATHS + FRANCAIS + SVT + CONDUITE (EPS non évaluée → absente)
        $this->assertCount(4, $bulletinA->bulletinMatieres);

        $ligneMathsA = $bulletinA->bulletinMatieres->firstWhere('matiere_id', $this->matieres['MATHS']);
        $this->assertTrue($ligneMathsA->est_conduite === false);
        $this->assertSame(2, $ligneMathsA->nb_interros);
        $this->assertSame(13.0, (float) $ligneMathsA->moyenne_interros); // (12+14)/2
        $this->assertSame(2, $ligneMathsA->nb_devoirs);
        $this->assertSame(12.0, (float) $ligneMathsA->moyenne_devoirs); // (11+13)/2
        $this->assertSame(12.33, (float) $ligneMathsA->moyenne_matiere); // formule officielle
        $this->assertSame(36.99, (float) $ligneMathsA->moyenne_ponderee);
        $this->assertSame(2, $ligneMathsA->rang_matiere); // derrière C (14)

        $ligneConduiteA = $bulletinA->bulletinMatieres->firstWhere('est_conduite', true);
        $this->assertNotNull($ligneConduiteA);
        $this->assertSame($this->matieres['CONDUITE'], $ligneConduiteA->matiere_id);
        $this->assertSame(17.0, (float) $ligneConduiteA->moyenne_matiere);
        $this->assertSame(1, $ligneConduiteA->coefficient);

        // EPS non évaluée : aucune ligne pour elle
        $this->assertNull(
            $bulletinA->bulletinMatieres->firstWhere('matiere_id', $this->matieres['EPS']),
        );

        // --- Rang de matière : C est 1er en Maths ---
        $ligneMathsC = $bulletinC->bulletinMatieres->firstWhere('matiere_id', $this->matieres['MATHS']);
        $this->assertSame(1, $ligneMathsC->rang_matiere);
    }

    public function test_regeneration_est_idempotent(): void
    {
        [$eleveA, $eleveB, $eleveC] = $this->inscrireTroisEleves();
        $this->creerEvaluationsEtNotes($eleveA, $eleveB, $eleveC);

        $this->service->genererPourClasse($this->classe, $this->trimestre);
        $this->service->genererPourClasse($this->classe, $this->trimestre);

        $this->assertDatabaseCount('bulletins', 3);
        // 4 lignes par élève (MATHS, FRANCAIS, SVT, CONDUITE)
        $this->assertDatabaseCount('bulletin_matieres', 12);
    }

    public function test_classe_sans_eleves_renvoie_collection_vide(): void
    {
        $bulletins = $this->service->genererPourClasse($this->classe, $this->trimestre);

        $this->assertTrue($bulletins->isEmpty());
        $this->assertDatabaseCount('bulletins', 0);
    }

    public function test_notes_absentes_exclues_du_calcul_des_moyennes(): void
    {
        $eleve = Eleve::factory()->create();
        $inscription = Inscription::factory()
            ->for($eleve)
            ->for($this->classe)
            ->create(['annee_scolaire_id' => $this->classe->annee_scolaire_id]);

        $mathsId = $this->matieres['MATHS'];
        $cm = ClasseMatiere::where('classe_id', $this->classe->id)->where('matiere_id', $mathsId)->first();

        $interro = Evaluation::factory()
            ->for($cm)
            ->for($this->trimestre)
            ->interrogation(1)
            ->create();

        $devoir = Evaluation::factory()
            ->for($cm)
            ->for($this->trimestre)
            ->devoir(1)
            ->create();

        // Note valide à l'interrogation, absence au devoir :
        // la moyenne porte sur les notes présentes uniquement.
        Note::query()->create([
            'evaluation_id' => $interro->id,
            'inscription_id' => $inscription->id,
            'valeur' => 16.0,
        ]);
        Note::query()->create([
            'evaluation_id' => $devoir->id,
            'inscription_id' => $inscription->id,
            'valeur' => null,
            'absent' => true,
        ]);

        $bulletins = $this->service->genererPourClasse($this->classe, $this->trimestre);

        $this->assertCount(1, $bulletins);
        $bulletin = $bulletins->first();

        // MG = moyenne Maths seule (16), conduite non saisie → exclue
        $this->assertSame(16.0, (float) $bulletin->moyenne_generale);
        $this->assertCount(1, $bulletin->bulletinMatieres);

        $ligne = $bulletin->bulletinMatieres->first();
        $this->assertSame(1, $ligne->nb_interros);
        $this->assertSame(16.0, (float) $ligne->moyenne_interros);
        $this->assertSame(0, $ligne->nb_devoirs);
    }

    /**
     * Inscrit trois élèves actifs dans la classe.
     *
     * @return array{0: Inscription, 1: Inscription, 2: Inscription}
     */
    private function inscrireTroisEleves(): array
    {
        return collect([Eleve::factory()->count(3)->create()])
            ->flatten()
            ->map(fn (Eleve $e): Inscription => Inscription::factory()
                ->for($e)
                ->for($this->classe)
                ->create(['annee_scolaire_id' => $this->classe->annee_scolaire_id]))
            ->all();
    }

    /**
     * Notes du scénario principal :
     * - A : Maths interros 12/14, devoirs 11/13 ; Français interros 15/17 ; SVT devoirs 9/9 ; conduite 17
     * - B : Maths interros 8/10, devoirs 7/9 ; Français interros 5/5 ; SVT devoirs 12/12 ; conduite 15
     * - C : Maths interros 14/14, devoirs 14/14 ; Français interros 14/14 ; SVT devoirs 11/11 ; conduite 16
     */
    private function creerEvaluationsEtNotes(Inscription $a, Inscription $b, Inscription $c): void
    {
        $scenarios = [
            'MATHS' => [
                'interrogation' => [[12, 8, 14], [14, 10, 14]],
                'devoir' => [[11, 7, 14], [13, 9, 14]],
            ],
            'FRANCAIS' => [
                'interrogation' => [[15, 5, 14], [17, 5, 14]],
            ],
            'SVT' => [
                'devoir' => [[9, 12, 11], [9, 12, 11]],
            ],
        ];

        foreach ($scenarios as $code => $parType) {
            $cm = ClasseMatiere::where('classe_id', $this->classe->id)
                ->where('matiere_id', $this->matieres[$code])
                ->first();

            foreach ($parType as $type => $evaluations) {
                foreach ($evaluations as $index => $notes) {
                    /** @var Evaluation $evaluation */
                    $evaluation = Evaluation::factory()
                        ->for($cm)
                        ->for($this->trimestre)
                        ->{$type}($index + 1)
                        ->create();

                    foreach ([[$a], [$b], [$c]] as $position => [$inscription]) {
                        Note::query()->create([
                            'evaluation_id' => $evaluation->id,
                            'inscription_id' => $inscription->id,
                            'valeur' => $notes[$position],
                        ]);
                    }
                }
            }
        }

        $conduites = [17, 15, 16];
        foreach ([$a, $b, $c] as $position => $inscription) {
            Conduite::query()->create([
                'inscription_id' => $inscription->id,
                'trimestre_id' => $this->trimestre->id,
                'note' => $conduites[$position],
            ]);
        }
    }
}
