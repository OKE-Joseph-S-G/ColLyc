<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Absence;
use App\Models\AnneeScolaire;
use App\Models\CahierTexte;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\User;
use App\Services\CalendrierScolaireService;
use Database\Seeders\AnneeScolaireSeeder;
use Database\Seeders\JourFerieSeeder;
use Database\Seeders\PeriodeNonCoursSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Appel et cahier de textes d'une seance de cours.
 *
 * Ce que ces tests verrouillent :
 *
 *  - l'ecriture est reelle (lignes `absences` et `cahier_textes`) et idempotente ;
 *  - elle est bornee au cours affecte a l'enseignant connecte ;
 *  - elle est refusee hors jour de cours, avec le motif officiel, sauf si la
 *    seance est explicitement declaree « rattrapage ».
 */
class CahierTexteAppelTest extends TestCase
{
    use RefreshDatabase;

    /** Mardi du premier trimestre officiel : jour de cours garanti. */
    private const JOUR_DE_COURS = '2025-10-07';

    /** Samedi suivant : jour de rattrapage. */
    private const SAMEDI = '2025-10-11';

    private User $profUser;

    private Enseignant $enseignant;

    private Classe $classe;

    private ClasseMatiere $classeMatiere;

    private Eleve $absent;

    private Eleve $present;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AnneeScolaireSeeder::class, JourFerieSeeder::class, PeriodeNonCoursSeeder::class]);

        $anneeActive = AnneeScolaire::query()->where('libelle', '2025-2026')->firstOrFail();

        $this->profUser = User::factory()->create(['role' => Role::Enseignant->value]);
        $this->enseignant = Enseignant::factory()->create(['user_id' => $this->profUser->id]);
        $this->classe = Classe::factory()->create(['annee_scolaire_id' => $anneeActive->id]);
        $this->classeMatiere = ClasseMatiere::factory()->create([
            'classe_id' => $this->classe->id,
            'enseignant_id' => $this->enseignant->id,
        ]);

        $this->absent = $this->inscrireEleve($anneeActive, 'BEN');
        $this->present = $this->inscrireEleve($anneeActive, 'DOSSOU');
    }

    // ------------------------------------------------------------------ seances

    public function test_l_etat_de_la_seance_liste_les_eleves_avec_leur_presence(): void
    {
        $this->appel(absent: true)->assertOk();

        $data = $this->seance(self::JOUR_DE_COURS)
            ->assertOk()
            ->assertJsonPath('data.cours.classe_matiere_id', $this->classeMatiere->id)
            ->assertJsonPath('data.cours.matiere', $this->classeMatiere->matiere->nom)
            ->json('data');

        $presents = collect($data['eleves'])->keyBy('eleve_id');

        $this->assertCount(2, $data['eleves']);
        $this->assertFalse($presents[$this->absent->id]['present']);
        $this->assertTrue($presents[$this->present->id]['present']);
        $this->assertSame(1, $data['absents']);
        $this->assertNull($data['cahier']);
    }

    public function test_l_etat_de_la_seance_rend_le_contenu_du_cahier_deja_signé(): void
    {
        $this->cahier('Chapitre 1', 'Contenu de la séance.')->assertOk();

        $cahier = $this->seance(self::JOUR_DE_COURS)->assertOk()->json('data.cahier');

        $this->assertSame('Chapitre 1', $cahier['titre_chapitre']);
        $this->assertSame('Contenu de la séance.', $cahier['contenu']);
    }

    public function test_un_cours_non_affecte_a_l_enseignant_est_refuse(): void
    {
        $autre = ClasseMatiere::factory()->create();

        $this->seance(self::JOUR_DE_COURS, $autre->id)->assertForbidden();

        $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/appels', [
            'classe_matiere_id' => $autre->id,
            'date' => self::JOUR_DE_COURS,
            'eleves' => [['eleve_id' => $this->absent->id, 'present' => false]],
        ])->assertForbidden();
    }

    // -------------------------------------------------------------------- appel

    public function test_l_appel_cree_une_absence_par_eleve_absent(): void
    {
        $reponse = $this->appel(absent: true)->assertOk();

        $this->assertSame(1, $reponse->json('data.presentes'));
        $this->assertSame(1, $reponse->json('data.absents'));

        $this->assertDatabaseHas('absences', [
            'eleve_id' => $this->absent->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->classeMatiere->matiere_id,
            'date_absence' => self::JOUR_DE_COURS,
            'justifiee' => false,
            'observations' => 'Maladie',
        ]);

        $this->assertSame(1, Absence::query()->count());
    }

    public function test_rejouer_l_appel_ne_duplique_pas_l_absence(): void
    {
        $this->appel(absent: true);
        $this->appel(absent: true);

        $this->assertSame(1, Absence::query()->count());
    }

    public function test_corriger_l_appel_retire_l_absence_de_l_eleve_revenu(): void
    {
        $this->appel(absent: true)->assertOk();

        $this->appel(absent: false)->assertOk();

        $this->assertSame(0, Absence::query()->count());
    }

    public function test_l_appel_refuse_un_eleve_non_inscrit_dans_la_classe(): void
    {
        $etranger = Eleve::factory()->create();

        $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/appels', [
            'classe_matiere_id' => $this->classeMatiere->id,
            'date' => self::JOUR_DE_COURS,
            'eleves' => [['eleve_id' => $etranger->id, 'present' => false]],
        ])
            ->assertStatus(422)
            ->assertJsonPath('erreur', fn (string $m): bool => str_contains($m, 'ne fait pas partie de cette classe'));

        $this->assertSame(0, Absence::query()->count());
    }

    public function test_l_appel_exige_au_moins_un_eleve(): void
    {
        $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/appels', [
            'classe_matiere_id' => $this->classeMatiere->id,
            'date' => self::JOUR_DE_COURS,
            'eleves' => [],
        ])->assertStatus(422);
    }

    // ------------------------------------------------------- garde-fou calendrier

    public function test_l_appel_le_samedi_est_refuse_avec_le_motif_officiel(): void
    {
        $this->appel(absent: true, date: self::SAMEDI)
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.date.0',
                fn (string $m): bool => str_contains($m, CalendrierScolaireService::MOTIF_SAMEDI),
            );

        $this->assertSame(0, Absence::query()->count());
    }

    public function test_l_appel_de_rattrapage_le_samedi_est_accepte(): void
    {
        $this->appel(absent: true, date: self::SAMEDI, rattrapage: true)->assertOk();

        $this->assertDatabaseHas('absences', [
            'eleve_id' => $this->absent->id,
            'date_absence' => self::SAMEDI,
        ]);
    }

    public function test_la_derogation_rattrapage_ne_franchit_pas_un_ferie_chome(): void
    {
        $this->appel(absent: true, date: '2026-05-01', rattrapage: true)
            ->assertStatus(422)
            ->assertJsonPath('errors.date.0', fn (string $m): bool => str_contains($m, 'Fête du Travail'));

        $this->assertSame(0, Absence::query()->count());
    }

    public function test_l_appel_hors_annee_scolaire_active_est_refuse(): void
    {
        $this->appel(absent: true, date: '2027-01-15')
            ->assertStatus(422)
            ->assertJsonPath('errors.date.0', fn (string $m): bool => str_contains($m, 'hors de l\'année scolaire active'));

        $this->assertSame(0, Absence::query()->count());
    }

    // --------------------------------------------------------- cahier de textes

    public function test_le_cahier_de_textes_est_enregistre_puis_ecrase(): void
    {
        $this->cahier('Chapitre 1', 'Premier contenu.')->assertOk();
        $this->cahier('Chapitre 1 bis', 'Contenu révisé.')->assertOk();

        $this->assertSame(1, CahierTexte::query()->count());

        $cahier = CahierTexte::query()->firstOrFail();

        $this->assertSame('Chapitre 1 bis', $cahier->titre_chapitre);
        $this->assertSame('Contenu révisé.', $cahier->contenu);
        $this->assertSame('Exercices 1 à 3.', $cahier->travail_a_faire);
        $this->assertSame(self::JOUR_DE_COURS, $cahier->date_cours->toDateString());
        $this->assertSame($this->profUser->id, $cahier->user_id);
    }

    public function test_le_cahier_de_textes_refuse_un_jour_non_cours_sans_rattrapage(): void
    {
        $this->cahier('Chapitre 1', 'Contenu.', date: self::SAMEDI)
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.date.0',
                fn (string $m): bool => str_contains($m, CalendrierScolaireService::MOTIF_SAMEDI),
            );

        $this->assertSame(0, CahierTexte::query()->count());
    }

    public function test_le_cahier_de_textes_accepte_une_seance_de_rattrapage(): void
    {
        $this->cahier('Séance de rattrapage', 'Contenu.', date: self::SAMEDI, rattrapage: true)->assertOk();

        $this->assertDatabaseHas('cahier_textes', [
            'classe_id' => $this->classe->id,
            'date_cours' => self::SAMEDI,
            'titre_chapitre' => 'Séance de rattrapage',
        ]);
    }

    public function test_le_cahier_de_textes_exige_un_titre_et_un_contenu(): void
    {
        $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/cahier', [
            'classe_matiere_id' => $this->classeMatiere->id,
            'date' => self::JOUR_DE_COURS,
            'titre_chapitre' => '',
            'contenu' => '',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['titre_chapitre', 'contenu']);
    }

    // ------------------------------------------------------------- autorisations

    public function test_la_lecture_de_la_seance_est_reservee_aux_enseignants(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Parent->value]))
            ->getJson("/api/v1/espace-prof/seances?classe_matiere_id={$this->classeMatiere->id}&date=".self::JOUR_DE_COURS)
            ->assertForbidden();
    }

    public function test_une_seance_avec_une_date_hors_format_est_refusee(): void
    {
        $this->seance('07/10/2025')->assertStatus(422);
    }

    // --------------------------------------------------------------- utilitaires

    private function inscrireEleve(AnneeScolaire $annee, string $nom): Eleve
    {
        $eleve = Eleve::factory()->create(['nom' => $nom]);

        Inscription::query()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'annee_scolaire_id' => $annee->id,
            'date_inscription' => $annee->date_debut?->toDateString(),
            'statut' => 'actif',
        ]);

        return $eleve;
    }

    private function seance(string $date, ?int $classeMatiereId = null)
    {
        return $this->actingAs($this->profUser)->getJson(
            '/api/v1/espace-prof/seances?classe_matiere_id='.($classeMatiereId ?? $this->classeMatiere->id)."&date={$date}",
        );
    }

    /**
     * Appel des deux élèves de la classe : `$absent` place l'unique absent sur
     * `BEN`, `false` déclare tout le monde présent (cas d'une correction).
     */
    private function appel(
        bool $absent,
        string $date = self::JOUR_DE_COURS,
        bool $rattrapage = false,
    ) {
        return $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/appels', [
            'classe_matiere_id' => $this->classeMatiere->id,
            'date' => $date,
            'rattrapage' => $rattrapage,
            'eleves' => [
                [
                    'eleve_id' => $this->absent->id,
                    'present' => ! $absent,
                    'observations' => $absent ? 'Maladie' : null,
                ],
                [
                    'eleve_id' => $this->present->id,
                    'present' => true,
                    'observations' => null,
                ],
            ],
        ]);
    }

    private function cahier(
        string $titre,
        string $contenu,
        string $date = self::JOUR_DE_COURS,
        bool $rattrapage = false,
    ) {
        return $this->actingAs($this->profUser)->postJson('/api/v1/espace-prof/cahier', [
            'classe_matiere_id' => $this->classeMatiere->id,
            'date' => $date,
            'rattrapage' => $rattrapage,
            'titre_chapitre' => $titre,
            'contenu' => $contenu,
            'travail_a_faire' => 'Exercices 1 à 3.',
        ]);
    }
}
