<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Absence;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\CalendrierScolaireService;
use Database\Seeders\AnneeScolaireSeeder;
use Database\Seeders\JourFerieSeeder;
use Database\Seeders\PeriodeNonCoursSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Garde-fous d'écriture fondés sur le calendrier scolaire officiel
 * (arrêté interministériel n°010) :
 *
 *  - ABSENCES   : la création est refusée hors jour de cours et hors année active ;
 *                 la JUSTIFICATION reste toujours possible, y compris un jour non
 *                 ouvert (on rattrape un jour non ouvré, la règle ne porte que sur
 *                 la création) ;
 *  - NOTES      : jamais de valorisation hors jour de cours, sauf évaluation
 *                 explicitement marquée « rattrapage » (samedi, congé) ;
 *  - EMPLOI DU TEMPS : un créneau daté ne peut pas tomber un jour férié ; le
 *                 samedi reste autorisé (jour de rattrapage choisi par
 *                 l'enseignant) ;
 *  - ARCHIVAGE  : une année ne se clôture qu privée de trimestre actif.
 *
 * Tous les messages de refus sont produits par `CalendrierScolaireService::motifRefus()`.
 */
class CalendrierGardeFousTest extends TestCase
{
    use RefreshDatabase;

    private User $profUser;

    private Enseignant $enseignant;

    private Classe $classe;

    private ClasseMatiere $classeMatiere;

    private Trimestre $trimestre1;

    private Eleve $eleve;

    private Inscription $inscription;

    private AnneeScolaire $anneeActive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AnneeScolaireSeeder::class, JourFerieSeeder::class, PeriodeNonCoursSeeder::class]);

        $this->anneeActive = AnneeScolaire::query()->where('libelle', '2025-2026')->firstOrFail();

        $this->profUser = User::factory()->create(['role' => Role::Enseignant->value]);
        $this->enseignant = Enseignant::factory()->create(['user_id' => $this->profUser->id]);
        $this->classe = Classe::factory()->create(['annee_scolaire_id' => $this->anneeActive->id]);
        $this->classeMatiere = ClasseMatiere::factory()->create([
            'classe_id' => $this->classe->id,
            'enseignant_id' => $this->enseignant->id,
        ]);

        $this->trimestre1 = Trimestre::query()->where('annee_scolaire_id', $this->anneeActive->id)->where('numero', 1)->firstOrFail();

        $this->eleve = Eleve::factory()->create();
        $this->inscription = Inscription::query()->create([
            'eleve_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'annee_scolaire_id' => $this->anneeActive->id,
            'date_inscription' => $this->anneeActive->date_debut?->toDateString(),
            'statut' => 'actif',
        ]);
    }

    // ---------------------------------------------------------------- absences

    public function test_creer_une_absence_un_jour_ferie_est_refuse_avec_le_motif_officiel(): void
    {
        $reponse = $this->creerAbsence('2026-05-01')->assertStatus(422);

        $message = (string) $reponse->json('message');

        // 01/05/2026 = Fête du Travail
        $this->assertStringContainsString('01/05/2026', $message);
        $this->assertStringContainsString('Fête du Travail', $message);
        $this->assertStringContainsString("n'est pas un jour de cours", $message);
        $this->assertStringContainsString("d'absence", $message);

        $this->assertSame(0, Absence::query()->count());
    }

    public function test_creer_une_absence_le_samedi_est_refusee_car_le_samedi_nest_pas_un_jour_de_cours(): void
    {
        $reponse = $this->creerAbsence('2025-10-11')->assertStatus(422);

        $this->assertStringContainsString(
            CalendrierScolaireService::MOTIF_SAMEDI,
            (string) $reponse->json('message'),
        );

        $this->assertSame(0, Absence::query()->count());
    }

    public function test_creer_une_absence_le_dimanche_est_refusee(): void
    {
        $reponse = $this->creerAbsence('2025-10-12')->assertStatus(422);

        $this->assertStringContainsString(
            CalendrierScolaireService::MOTIF_WEEK_END,
            (string) $reponse->json('message'),
        );
    }

    public function test_creer_une_absence_pendant_une_periode_non_cours_est_refusee(): void
    {
        // 15/07/2026 : grandes vacances
        $reponse = $this->creerAbsence('2026-07-15')->assertStatus(422);

        $this->assertStringContainsString('Grandes vacances', (string) $reponse->json('message'));
    }

    public function test_creer_une_absence_un_dernier_jour_de_trimestre_reste_autorisee(): void
    {
        // 19/12/2025 : dernier jour de cours du T1 (« après les cours de
        // l'après-midi », le congé ne commence que le lendemain).
        $this->creerAbsence('2025-12-19')->assertCreated();

        $this->assertDatabaseHas('absences', [
            'eleve_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'date_absence' => '2025-12-19',
            'justifiee' => false,
        ]);
    }

    public function test_le_garde_fou_suit_la_date_declaree_et_non_la_date_du_jour(): void
    {
        // Deux déclarations consécutives, deux jours différents : seule la date
        // transmise est évaluée. La règle est donc appliquée PAR JOUR, pas une
        // seule fois à la création du modèle.
        $this->creerAbsence('2025-10-08')->assertCreated();
        $this->creerAbsence('2025-10-09')->assertCreated();
        $this->creerAbsence('2025-10-11')->assertStatus(422);

        $this->assertSame(2, Absence::query()->count());
    }

    public function test_creer_une_absence_hors_annee_scolaire_active_est_refusee(): void
    {
        $reponse = $this->creerAbsence('2027-01-15')->assertStatus(422);

        $message = (string) $reponse->json('message');
        $this->assertStringContainsString('15/01/2027', $message);
        $this->assertStringContainsString('hors de l\'année scolaire active', $message);
        $this->assertStringContainsString('2025-2026', $message);
    }

    public function test_justifier_une_absence_leve_meme_si_le_jour_est_devenu_non_cours(): void
    {
        // Une absence peut avoir été créée avant un changement de calendrier, ou
        // concerner un jour depuis déclaré férié : la JUSTIFICATION reste possible.
        $absence = Absence::query()->create([
            'eleve_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->classeMatiere->matiere_id,
            'date_absence' => '2026-05-01',
            'justifiee' => false,
        ]);

        $this->actingAs($this->profUser)
            ->postJson("/api/v1/espace-prof/absences/{$absence->id}/justifier")
            ->assertOk();

        $this->assertTrue($absence->fresh()->justifiee);
    }

    public function test_creer_une_absence_dans_une_matiere_non_affectee_au_prof_est_refusee(): void
    {
        $autre = ClasseMatiere::factory()->create();

        $this->actingAs($this->profUser)
            ->postJson('/api/v1/espace-prof/absences', [
                'eleve_id' => $this->eleve->id,
                'classe_id' => $this->classe->id,
                'matiere_id' => $autre->matiere_id,
                'date_absence' => '2025-10-08',
            ])
            ->assertForbidden();
    }

    // ------------------------------------------------- notes et évaluations

    public function test_planifier_une_evaluation_un_jour_ferie_est_refuse(): void
    {
        $reponse = $this->planifierEvaluation('2026-05-01')->assertStatus(422);

        $this->assertStringContainsString('Fête du Travail', (string) $reponse->json('message'));
    }

    public function test_planifier_une_evaluation_un_samedi_est_refuse_sans_rattrapage(): void
    {
        $reponse = $this->planifierEvaluation('2025-10-11')->assertStatus(422);

        $this->assertStringContainsString(
            CalendrierScolaireService::MOTIF_SAMEDI,
            (string) $reponse->json('message'),
        );
    }

    public function test_une_evaluation_de_rattrapage_est_planifiable_le_samedi(): void
    {
        $reponse = $this->actingAs($this->profUser)
            ->postJson('/api/v1/evaluations', [
                'classe_matiere_id' => $this->classeMatiere->id,
                'trimestre_id' => $this->trimestre1->id,
                'type' => 'devoir',
                'numero' => 4,
                'date_evaluation' => '2025-10-11',
                'rattrapage' => true,
            ])
            ->assertCreated();

        $this->assertSame('2025-10-11', $reponse->json('data.date_evaluation'));
        $this->assertTrue($reponse->json('data.rattrapage'));
    }

    public function test_la_derogation_rattrapage_ne_franchit_pas_un_ferie_chome(): void
    {
        $this->actingAs($this->profUser)
            ->postJson('/api/v1/evaluations', [
                'classe_matiere_id' => $this->classeMatiere->id,
                'trimestre_id' => $this->trimestre1->id,
                'type' => 'devoir',
                'numero' => 5,
                'date_evaluation' => '2026-05-01',
                'rattrapage' => true,
            ])
            ->assertStatus(422);
    }

    public function test_valider_une_note_une_evaluation_non_cours_est_refuse(): void
    {
        $evaluation = $this->evaluationALaDate('2026-05-01');

        $reponse = $this->actingAs($this->profUser)
            ->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
                'notes' => [['inscription_id' => $this->inscription->id, 'valeur' => 12.5]],
            ])
            ->assertStatus(422);

        $this->assertStringContainsString('Fête du Travail', (string) $reponse->json('message'));
        $this->assertDatabaseMissing('notes', ['evaluation_id' => $evaluation->id]);
    }

    public function test_valider_une_note_une_evaluation_de_rattrapage_le_samedi_est_accepte(): void
    {
        $evaluation = $this->evaluationALaDate('2025-10-11', rattrapage: true);

        $this->actingAs($this->profUser)
            ->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
                'notes' => [['inscription_id' => $this->inscription->id, 'valeur' => 15]],
            ])
            ->assertOk();

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $this->inscription->id,
            'valeur' => 15,
        ]);
    }

    public function test_importer_des_notes_hors_jour_de_cours_est_refuse(): void
    {
        $evaluation = $this->evaluationALaDate('2026-05-01');

        $reponse = $this->actingAs($this->profUser)
            ->post("/api/v1/evaluations/{$evaluation->id}/notes/import", [
                'fichier' => UploadedFile::fake()->createWithContent(
                    'notes.csv',
                    "matricule;valeur\n{$this->eleve->matricule};14\n",
                ),
            ], ['Accept' => 'application/json']);

        $reponse->assertStatus(422);
        $this->assertDatabaseMissing('notes', ['evaluation_id' => $evaluation->id]);
    }

    public function test_le_champ_rattrapage_est_expose_par_l_api_de_lecture(): void
    {
        $this->evaluationALaDate('2025-10-11', rattrapage: true, numero: 1);
        $this->evaluationALaDate('2025-10-08', numero: 2);

        $data = $this->actingAs($this->profUser)
            ->getJson("/api/v1/classe-matieres/{$this->classeMatiere->id}/evaluations?trimestre_id={$this->trimestre1->id}")
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $data);

        $parNumero = collect($data)->sortBy('numero')->values();
        $this->assertTrue($parNumero[0]['rattrapage']);
        $this->assertFalse($parNumero[1]['rattrapage']);
    }

    // --------------------------------------------------------- emploi du temps

    public function test_planifier_un_creneau_date_un_ferie_est_refuse(): void
    {
        $this->creneau('vendredi', '2026-05-01')
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'Fête du Travail'));

        $this->assertSame(0, EmploiDuTemps::query()->count());
    }

    public function test_planifier_un_creneau_date_le_samedi_de_rattrapage_est_accepte(): void
    {
        $this->creneau('samedi', '2025-10-11')->assertCreated();

        $this->assertDatabaseHas('emploi_du_temps', ['jour' => 'samedi', 'date' => '2025-10-11']);
    }

    public function test_la_grille_hebdomadaire_du_samedi_reste_autorisee(): void
    {
        $this->creneau('samedi')->assertCreated();

        $this->assertDatabaseHas('emploi_du_temps', ['jour' => 'samedi', 'date' => null]);
    }

    public function test_un_ferie_isole_ne_supprime_pas_le_jour_de_la_grille(): void
    {
        // Le 01/05/2026 est un vendredi férié : cela ne doit pas rendre tous les
        // vendredis non planifiables.
        $this->creneau('vendredi')->assertCreated();
    }

    public function test_la_grille_hebdomadaire_refuse_un_jour_sans_aucun_cours_dans_l_annee(): void
    {
        // Année active entièrement contenue dans les grandes vacances.
        $this->anneeActive->update(['date_debut' => '2026-06-27', 'date_fin' => '2026-09-13']);

        $this->creneau('lundi')
            ->assertStatus(422)
            ->assertJsonPath('erreur', fn (string $m): bool => str_contains($m, 'Grandes vacances'));

        $this->assertSame(0, EmploiDuTemps::query()->count());
    }

    // --------------------------------------------------- clôture d'année scolaire

    public function test_cloture_refusee_si_un_trimestre_reste_actif(): void
    {
        $anneeSuivante = $this->anneeSuivante();

        $reponse = $this->actingAs($this->directeur())
            ->postJson('/api/v1/promotions/cloturer', [
                'annee_scolaire_id' => $this->anneeActive->id,
                'annee_suivante_id' => $anneeSuivante->id,
            ])
            ->assertStatus(422);

        $this->assertStringContainsString('trimestre actif', (string) $reponse->json('message'));
        $this->assertStringContainsString('n°1', (string) $reponse->json('message'));

        // Aucun effet de bord : l'année reste active.
        $this->assertTrue($this->anneeActive->fresh()->active);
        $this->assertFalse($anneeSuivante->fresh()->active);
    }

    public function test_cloture_bascule_lannee_active_sur_lannee_suivante(): void
    {
        $anneeSuivante = $this->anneeSuivante();
        $this->trimestre1->update(['actif' => false]);

        $reponse = $this->actingAs($this->directeur())
            ->postJson('/api/v1/promotions/cloturer', [
                'annee_scolaire_id' => $this->anneeActive->id,
                'annee_suivante_id' => $anneeSuivante->id,
            ])
            ->assertOk();

        $this->assertFalse($reponse->json('data.deja_cloturee'));
        $this->assertSame('2025-2026', $reponse->json('data.annee'));
        $this->assertSame($anneeSuivante->libelle, $reponse->json('data.annee_suivante'));

        $this->assertFalse($this->anneeActive->fresh()->active);
        $this->assertTrue($anneeSuivante->fresh()->active);
        $this->assertSame(
            $anneeSuivante->id,
            AnneeScolaire::query()->where('active', true)->value('id'),
        );
    }

    public function test_cloture_est_idempotente_et_sans_effet_de_bord(): void
    {
        $anneeSuivante = $this->anneeSuivante();
        $trimestreActif = $this->trimestre1;
        $trimestreActif->update(['actif' => false]);

        $directeur = $this->directeur();

        $this->actingAs($directeur)->postJson('/api/v1/promotions/cloturer', [
            'annee_scolaire_id' => $this->anneeActive->id,
            'annee_suivante_id' => $anneeSuivante->id,
        ])->assertOk();

        // Relance : aucun effet de bord, pas d'erreur, pas de double bascule.
        $reponse = $this->actingAs($directeur)->postJson('/api/v1/promotions/cloturer', [
            'annee_scolaire_id' => $this->anneeActive->id,
            'annee_suivante_id' => $anneeSuivante->id,
        ])->assertOk();

        $this->assertTrue($reponse->json('data.deja_cloturee'));
        $this->assertFalse($this->anneeActive->fresh()->active);
        $this->assertTrue($anneeSuivante->fresh()->active);
    }

    public function test_cloture_refusee_si_aucune_annee_suivante_n_est_fournie(): void
    {
        $this->trimestre1->update(['actif' => false]);

        $reponse = $this->actingAs($this->directeur())
            ->postJson('/api/v1/promotions/cloturer', ['annee_scolaire_id' => $this->anneeActive->id])
            ->assertStatus(422);

        $this->assertStringContainsString('année scolaire suivante', (string) $reponse->json('message'));
        $this->assertTrue($this->anneeActive->fresh()->active);
    }

    public function test_le_passage_en_classe_continue_de_fonctionner_apres_une_cloture(): void
    {
        $anneeSuivante = $this->anneeSuivante();
        $this->trimestre1->update(['actif' => false]);

        $directeur = $this->directeur();

        $this->actingAs($directeur)->postJson('/api/v1/promotions/cloturer', [
            'annee_scolaire_id' => $this->anneeActive->id,
            'annee_suivante_id' => $anneeSuivante->id,
        ])->assertOk();

        // Promotion sans élève : le rapport reste vide, l'exécution ne casse pas.
        $reponse = $this->actingAs($directeur)->postJson('/api/v1/promotions/executer', [
            'annee_scolaire_id' => $this->anneeActive->id,
            'annee_cible_id' => $anneeSuivante->id,
        ])->assertOk();

        $this->assertSame(0, $reponse->json('data.promus'));
        $this->assertFalse($this->anneeActive->fresh()->active);
    }

    // --------------------------------------------------------------- utilitaires

    private function directeur(): User
    {
        return User::factory()->create(['role' => Role::Directeur->value]);
    }

    /**
     * Année suivante déterministe : le libellé est forcé car
     * `AnneeScolaireFactory` tire son libellé d'un compteur statique partagé par
     * tous les tests du processus, donc non reproductible.
     */
    private function anneeSuivante(): AnneeScolaire
    {
        return AnneeScolaire::factory()->create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-14',
            'date_fin' => '2027-07-15',
            'active' => false,
        ]);
    }

    private function creerAbsence(string $date)
    {
        return $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/absences', [
            'eleve_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->classeMatiere->matiere_id,
            'date_absence' => $date,
            'observations' => 'Maladie',
        ]);
    }

    private function planifierEvaluation(string $date)
    {
        return $this->actingAs($this->profUser)->postJson('/api/v1/evaluations', [
            'classe_matiere_id' => $this->classeMatiere->id,
            'trimestre_id' => $this->trimestre1->id,
            'type' => 'interrogation',
            'numero' => 2,
            'date_evaluation' => $date,
        ]);
    }

    private function evaluationALaDate(string $date, bool $rattrapage = false, int $numero = 7): Evaluation
    {
        return Evaluation::factory()
            ->for($this->classeMatiere, 'classeMatiere')
            ->for($this->trimestre1, 'trimestre')
            ->create([
                'type' => 'devoir',
                'numero' => $numero,
                'date_evaluation' => $date,
                'rattrapage' => $rattrapage ? true : null,
            ]);
    }

    /**
     * Créneau posé par la DIRECTION : depuis que la grille est publiée par
     * l'administration, l'enseignant ne crée plus ses propres créneaux (il les
     * consulte seulement). Les garde-fous calendrier sont donc testés sur l'API
     * de la direction.
     */
    private function creneau(string $jour, ?string $date = null)
    {
        return $this->actingAs($this->directeur())->postJson("/api/v1/classes/{$this->classe->id}/emploi-du-temps", [
            'matiere_id' => $this->classeMatiere->matiere_id,
            'jour' => $jour,
            'date' => $date,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ]);
    }
}
