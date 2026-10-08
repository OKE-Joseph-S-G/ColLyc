<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Jobs\PublierEdtJob;
use App\Mail\CollycNotificationMail;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\User;
use App\Notifications\CollycNotification;
use App\Services\NotificationService;
use App\Services\SmsService;
use Database\Seeders\AnneeScolaireSeeder;
use Database\Seeders\JourFerieSeeder;
use Database\Seeders\PeriodeNonCoursSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Emploi du temps géré par la DIRECTION.
 *
 * La direction est l'unique auteur de la grille ; les enseignants la
 * consultent. Trois chevauchements sont refusés (classe, enseignant, salle) et
 * la publication notifie une seule fois chaque enseignant (application, email,
 * SMS).
 */
class EmploiDuTempsDirectionTest extends TestCase
{
    use RefreshDatabase;

    private User $directeur;

    private User $profUser;

    private Enseignant $enseignant;

    private Matiere $matiere;

    private Classe $classe;

    private ClasseMatiere $cours;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AnneeScolaireSeeder::class, JourFerieSeeder::class, PeriodeNonCoursSeeder::class]);

        $annee = AnneeScolaire::query()->where('libelle', '2025-2026')->firstOrFail();

        $this->directeur = User::factory()->create(['role' => Role::Directeur->value]);
        $this->profUser = User::factory()->create(['role' => Role::Enseignant->value]);
        $this->enseignant = Enseignant::factory()->create(['user_id' => $this->profUser->id]);
        $this->matiere = Matiere::factory()->create();
        $this->classe = Classe::factory()->create(['annee_scolaire_id' => $annee->id]);
        $this->cours = ClasseMatiere::factory()->create([
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'enseignant_id' => $this->enseignant->id,
        ]);
    }

    // ------------------------------------------------------------------- accès

    public function test_un_enseignant_ne_peut_pas_modifier_la_grille(): void
    {
        $this->actingAs($this->profUser)
            ->postJson("/api/v1/classes/{$this->classe->id}/emploi-du-temps", [
                'matiere_id' => $this->matiere->id,
                'jour' => 'lundi',
                'heure_debut' => '08:00',
                'heure_fin' => '09:00',
            ])
            ->assertForbidden();

        // L'enseignant n'écrit que des RATTRAPAGES datés : une grille
        // hebdomadaire sans date reste impossible depuis son espace.
        $this->actingAs($this->profUser)
            ->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', [
                'classe_matiere_id' => $this->cours->id,
                'jour' => 'lundi',
                'heure_debut' => '08:00',
                'heure_fin' => '09:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');

        $this->assertSame(0, EmploiDuTemps::query()->count());
    }

    // ------------------------------------------------------------------ création

    public function test_la_direction_peut_ajouter_un_creneau_a_la_grille(): void
    {
        $reponse = $this->ajouter(['salle' => 'B12'])->assertCreated();

        $this->assertSame($this->classe->id, $reponse->json('data.classe_id'));
        $this->assertSame('lundi', $reponse->json('data.jour'));
        $this->assertSame('08:00', $reponse->json('data.heure_debut'));
        $this->assertSame('09:00', $reponse->json('data.heure_fin'));
        $this->assertTrue($reponse->json('data.hebdomadaire'));
        // L'enseignant n'est pas choisi par la direction : il est déduit de
        // l'affectation de la matière.
        $this->assertSame($this->enseignant->id, $reponse->json('data.enseignant_id'));

        $this->assertDatabaseHas('emploi_du_temps', [
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'enseignant_id' => $this->enseignant->id,
            'jour' => 'lundi',
            'date' => null,
            'salle' => 'B12',
        ]);
    }

    public function test_la_matiere_doit_etre_au_programme_de_la_classe(): void
    {
        $intrus = Matiere::factory()->create();

        $this->ajouter(['matiere_id' => $intrus->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('matiere_id');

        $this->assertSame(0, EmploiDuTemps::query()->count());
    }

    public function test_une_matiere_sans_enseignant_affecte_est_refusee(): void
    {
        $sansProf = Matiere::factory()->create();

        ClasseMatiere::factory()->create([
            'classe_id' => $this->classe->id,
            'matiere_id' => $sansProf->id,
            'enseignant_id' => null,
        ]);

        $this->ajouter(['matiere_id' => $sansProf->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('matiere_id');

        $this->assertSame(0, EmploiDuTemps::query()->count());
    }

    // ------------------------------------------------------------------ conflits

    public function test_un_chevauchement_de_la_meme_classe_est_refuse(): void
    {
        $this->ajouter()->assertCreated();

        $reponse = $this->ajouter([
            'heure_debut' => '08:30',
            'heure_fin' => '09:30',
        ])->assertStatus(422);

        $this->assertStringContainsString('déjà une séance', (string) $reponse->json('erreur'));
        $this->assertCount(1, $reponse->json('conflits'));
        $this->assertSame(1, EmploiDuTemps::query()->count());
    }

    public function test_un_enseignant_ne_peut_pas_etre_dans_deux_classes_en_meme_temps(): void
    {
        [$autreClasse, $autreCours] = $this->nouvelleClasse($this->enseignant);

        $this->ajouter()->assertCreated();

        $reponse = $this->ajouter([
            'matiere_id' => $autreCours->matiere_id,
            'heure_debut' => '08:30',
            'heure_fin' => '09:30',
            'salle' => 'B22',
        ], $autreClasse)->assertStatus(422);

        $this->assertStringContainsString('a déjà une séance', (string) $reponse->json('erreur'));
        $this->assertSame(1, EmploiDuTemps::query()->count());
    }

    public function test_une_salle_ne_peut_pas_accueillir_deux_classes_en_meme_temps(): void
    {
        $autreEnseignant = Enseignant::factory()->create();
        [$autreClasse, $autreCours] = $this->nouvelleClasse($autreEnseignant);

        $this->ajouter(['salle' => 'B12'])->assertCreated();

        $reponse = $this->ajouter([
            'matiere_id' => $autreCours->matiere_id,
            'heure_debut' => '08:30',
            'heure_fin' => '09:30',
            'salle' => 'B12',
        ], $autreClasse)->assertStatus(422);

        $this->assertStringContainsString('salle B12', (string) $reponse->json('erreur'));
        $this->assertStringContainsString('déjà occupée', (string) $reponse->json('erreur'));
    }

    public function test_des_creneaux_adjacents_sont_autorises(): void
    {
        $this->ajouter(['heure_debut' => '08:00', 'heure_fin' => '09:00'])->assertCreated();

        $this->ajouter(['heure_debut' => '09:00', 'heure_fin' => '10:00'])->assertCreated();

        $this->assertSame(2, EmploiDuTemps::query()->count());
    }

    public function test_une_seance_datee_ne_entre_pas_en_conflit_avec_la_grille_hebdomadaire(): void
    {
        // 06/10/2025 : lundi de cours. Même jour de semaine et même horaire que
        // la grille : la séance datée s'y AJOUTE (rattrapage).
        $this->ajouter(['jour' => 'lundi', 'heure_debut' => '08:00', 'heure_fin' => '09:00'])->assertCreated();

        $this->ajouter([
            'jour' => 'lundi',
            'date' => '2025-10-06',
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
        ])->assertCreated();

        $this->assertSame(2, EmploiDuTemps::query()->count());
    }

    // -------------------------------------------------------- modification / suppression

    public function test_la_direction_peut_deplacer_puis_supprimer_un_creneau(): void
    {
        $id = $this->ajouter()->assertCreated()->json('data.id');

        $this->actingAs($this->directeur)
            ->putJson("/api/v1/emploi-du-temps/{$id}", [
                'matiere_id' => $this->matiere->id,
                'jour' => 'mardi',
                'heure_debut' => '10:00',
                'heure_fin' => '11:00',
                'salle' => 'C01',
            ])
            ->assertOk()
            ->assertJsonPath('data.jour', 'mardi')
            ->assertJsonPath('data.salle', 'C01');

        $this->actingAs($this->directeur)
            ->deleteJson("/api/v1/emploi-du-temps/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('emploi_du_temps', ['id' => $id]);
    }

    // ---------------------------------------------------------------- publication

    public function test_la_publication_horodate_la_classe_et_met_en_file_les_notifications(): void
    {
        Queue::fake();

        $this->ajouter(['heure_debut' => '08:00', 'heure_fin' => '09:00'])->assertCreated();
        $this->ajouter(['heure_debut' => '09:00', 'heure_fin' => '10:00'])->assertCreated();

        $reponse = $this->actingAs($this->directeur)
            ->postJson("/api/v1/classes/{$this->classe->id}/emploi-du-temps/publier")
            ->assertStatus(202);

        $this->assertSame(2, $reponse->json('data.creneaux'));
        $this->assertSame(1, $reponse->json('data.enseignants'));
        $this->assertNotNull($this->classe->fresh()->edt_publie_le);

        Queue::assertPushed(
            PublierEdtJob::class,
            fn (PublierEdtJob $job): bool => $job->classeId === $this->classe->id && $job->avecSms === true,
        );
    }

    public function test_la_publication_est_refusee_sans_creneau_hebdomadaire(): void
    {
        Queue::fake();

        $this->ajouter(['jour' => 'lundi', 'date' => '2025-10-06'])->assertCreated();

        $this->actingAs($this->directeur)
            ->postJson("/api/v1/classes/{$this->classe->id}/emploi-du-temps/publier")
            ->assertStatus(422);

        Queue::assertNothingPushed();
        $this->assertNull($this->classe->fresh()->edt_publie_le);
    }

    public function test_le_job_notifie_une_seule_fois_un_enseignant_meme_avec_plusieurs_seances(): void
    {
        Notification::fake();

        $this->ajouter(['heure_debut' => '08:00', 'heure_fin' => '09:00'])->assertCreated();
        $this->ajouter(['heure_debut' => '09:00', 'heure_fin' => '10:00'])->assertCreated();

        (new PublierEdtJob($this->classe->id, avecSms: false))
            ->handle(app(NotificationService::class), app(SmsService::class));

        Notification::assertSentToTimes($this->profUser, CollycNotification::class, 1);
    }

    public function test_le_job_envoie_un_email_a_un_enseignant_sans_compte(): void
    {
        Notification::fake();
        Mail::fake();

        $sansCompte = Enseignant::factory()->create(['user_id' => null]);
        [$classe, $cours] = $this->nouvelleClasse($sansCompte);

        EmploiDuTemps::factory()
            ->pourCours($cours)
            ->create(['classe_id' => $classe->id]);

        (new PublierEdtJob($classe->id, avecSms: false))
            ->handle(app(NotificationService::class), app(SmsService::class));

        Mail::assertSent(
            CollycNotificationMail::class,
            fn (CollycNotificationMail $mail): bool => $mail->hasTo($sansCompte->email),
        );
    }

    public function test_le_job_envoie_un_sms_a_l_enseignant_quand_il_est_demande(): void
    {
        Notification::fake();
        Mail::fake();
        Log::spy();

        // Driver « log » : SmsService journalise au lieu d'appeler le réseau.
        config()->set('services.sms.driver', 'log');

        $this->ajouter()->assertCreated();

        (new PublierEdtJob($this->classe->id, avecSms: true))
            ->handle(app(NotificationService::class), app(SmsService::class));

        Log::shouldHaveReceived('info')
            ->withArgs(fn (string $message): bool => str_contains($message, '[SMS · mode log]'))
            ->once();
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Nouvelle classe dotée d'une matière confiée à l'enseignant fourni.
     *
     * @return array{0: Classe, 1: ClasseMatiere}
     */
    private function nouvelleClasse(?Enseignant $enseignant = null): array
    {
        $classe = Classe::factory()->create([
            'annee_scolaire_id' => $this->classe->annee_scolaire_id,
        ]);

        $cours = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'enseignant_id' => $enseignant?->id,
        ]);

        return [$classe, $cours];
    }

    private function ajouter(array $remplacements = [], ?Classe $classe = null)
    {
        $classe ??= $this->classe;

        return $this->actingAs($this->directeur)->postJson(
            "/api/v1/classes/{$classe->id}/emploi-du-temps",
            array_merge([
                'matiere_id' => $this->matiere->id,
                'jour' => 'lundi',
                'date' => null,
                'heure_debut' => '08:00',
                'heure_fin' => '09:00',
                'salle' => 'B12',
            ], $remplacements),
        );
    }
}
