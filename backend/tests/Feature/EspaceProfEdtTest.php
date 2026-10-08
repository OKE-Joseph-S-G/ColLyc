<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\Absence;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\User;
use App\Notifications\CollycNotification;
use App\Services\CalendrierScolaireService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EspaceProfEdtTest extends TestCase
{
    use RefreshDatabase;

    /** Mardi de l'année scolaire active, jour de cours garanti. */
    private const JOUR_DE_COURS = '2025-10-07';

    private ?Enseignant $enseignant = null;

    private ?Enseignant $collegueCree = null;

    private ?Classe $classe = null;

    private ?Matiere $matiere = null;

    private function creeEnseignant(): User
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::factory()->create(['role' => 'enseignant']);

        $this->enseignant = Enseignant::factory()->create([
            'user_id' => $user->id,
            'etablissement_id' => Etablissement::query()->firstOrFail()->id,
        ]);

        $this->classe = Classe::factory()->create();
        $this->matiere = Matiere::query()->firstOrFail();

        ClasseMatiere::factory()->create([
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'enseignant_id' => $this->enseignant->id,
        ]);

        return $user;
    }

    private function creeAbsence(): Absence
    {
        $eleve = Eleve::factory()->create();

        return Absence::query()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => null,
            'date_absence' => now()->toDateString(),
            'justifiee' => false,
        ]);
    }

    private function inscritDansLaClasse(): Eleve
    {
        $eleve = Eleve::factory()->create();

        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'statut' => StatutInscription::Actif,
        ]);

        return $eleve;
    }

    /** @return array<string, mixed> */
    private function chargeAbsence(Eleve $eleve, ?int $classeId = null): array
    {
        return [
            'eleve_id' => $eleve->id,
            'classe_id' => $classeId ?? $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'date_absence' => self::JOUR_DE_COURS,
            'observations' => 'Maladie',
        ];
    }

    private function classeMatiere(): ClasseMatiere
    {
        return ClasseMatiere::query()
            ->where('classe_id', $this->classe->id)
            ->where('matiere_id', $this->matiere->id)
            ->where('enseignant_id', $this->enseignant->id)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function chargeRattrapage(?string $date = null, ?int $classeMatiereId = null): array
    {
        return [
            'classe_matiere_id' => $classeMatiereId ?? $this->classeMatiere()->id,
            'date' => $date ?? self::JOUR_DE_COURS,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ];
    }

    /** @return array<string, mixed> */
    private function chargeRattrapageSansDate(): array
    {
        return [
            'classe_matiere_id' => $this->classeMatiere()->id,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ];
    }

    private function creeRattrapage(?string $date = null): EmploiDuTemps
    {
        return EmploiDuTemps::query()->create([
            'enseignant_id' => $this->enseignant->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'jour' => 'mardi',
            'date' => $date ?? self::JOUR_DE_COURS,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ]);
    }

    /** Rattrapage d'un collègue : sert à prouver le cloisonnement enseignant. */
    private function creeRattrapageDUnCollegue(): EmploiDuTemps
    {
        return EmploiDuTemps::query()->create([
            'enseignant_id' => $this->collegue()->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'jour' => 'mardi',
            'date' => self::JOUR_DE_COURS,
            'heure_debut' => '10:00',
            'heure_fin' => '11:00',
            'salle' => 'B13',
        ]);
    }

    private function collegue(): Enseignant
    {
        if ($this->collegueCree !== null) {
            return $this->collegueCree;
        }

        return $this->collegueCree = Enseignant::factory()->create([
            'user_id' => User::factory()->create(['role' => 'enseignant'])->id,
            'etablissement_id' => Etablissement::query()->firstOrFail()->id,
        ]);
    }

    /** Cours porté par un collègue : inaccessible à l'enseignant connecté. */
    private function creeCoursDUnCollegue(): ClasseMatiere
    {
        return ClasseMatiere::factory()->create([
            'classe_id' => Classe::factory()->create()->id,
            'matiere_id' => $this->matiere->id,
            'enseignant_id' => $this->collegue()->id,
        ]);
    }

    public function test_emploie_du_temps_renvoie_les_seances_de_l_enseignant(): void
    {
        $user = $this->creeEnseignant();

        EmploiDuTemps::query()->create([
            'enseignant_id' => $this->enseignant->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'jour' => 'lundi',
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ]);

        Sanctum::actingAs($user, ['*']);

        $reponse = $this->getJson('/api/v1/espace-prof/emploi-du-temps');

        $reponse
            ->assertOk()
            ->assertJsonStructure(['data' => ['seances' => [['id', 'jour', 'heure_debut', 'heure_fin', 'salle']]]])
            ->assertJsonPath('data.seances.0.jour', 'lundi')
            ->assertJsonPath('data.seances.0.salle', 'B12');
    }

    public function test_enseignant_planifie_un_rattrapage_et_la_direction_est_notifiee(): void
    {
        $user = $this->creeEnseignant();

        $direction = User::factory()->create(['role' => Role::Directeur]);

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', $this->chargeRattrapage())
            ->assertCreated()
            ->assertJsonPath('data.creneau.date', self::JOUR_DE_COURS.'T00:00:00.000000Z');

        $this->assertDatabaseHas('emploi_du_temps', [
            'enseignant_id' => $this->enseignant->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'jour' => 'mardi',
            'date' => self::JOUR_DE_COURS,
            'salle' => 'B12',
        ]);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $direction->id,
            'notifiable_type' => (new User)->getMorphClass(),
            'type' => CollycNotification::class,
        ]);

        $notification = $direction->notifications()->firstOrFail();

        $this->assertSame('Nouveau rattrapage planifié', $notification->data['titre']);
        $this->assertStringContainsString(
            trim("{$this->enseignant->nom} {$this->enseignant->prenoms}"),
            $notification->data['message'],
        );
        $this->assertStringContainsString($this->classe->nom, $notification->data['message']);
        $this->assertStringContainsString($this->matiere->nom, $notification->data['message']);
    }

    public function test_enseignant_ne_peut_pas_planifier_un_creneau_non_date(): void
    {
        $user = $this->creeEnseignant();

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', $this->chargeRattrapageSansDate())
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');

        $this->assertDatabaseMissing('emploi_du_temps', ['enseignant_id' => $this->enseignant->id]);
    }

    public function test_enseignant_ne_peut_pas_planifier_sur_un_cours_non_affecte(): void
    {
        $user = $this->creeEnseignant();

        $autreCours = $this->creeCoursDUnCollegue();

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', $this->chargeRattrapage(self::JOUR_DE_COURS, $autreCours->id))
            ->assertStatus(403)
            ->assertJsonPath('erreur', 'Ce cours ne vous est pas affecté.');

        $this->assertDatabaseMissing('emploi_du_temps', ['matiere_id' => $autreCours->matiere_id]);
    }

    public function test_enseignant_ne_peut_pas_planifier_un_creneau_qui_chevauche_son_propre_rattrapage(): void
    {
        $user = $this->creeEnseignant();
        $this->creeRattrapage();

        Sanctum::actingAs($user, ['*']);

        $reponse = $this->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', $this->chargeRattrapage());

        $reponse->assertStatus(422)->assertJsonStructure(['erreur', 'conflits']);
        $this->assertNotEmpty($reponse->json('conflits'));

        $this->assertSame(1, EmploiDuTemps::query()->count());
    }

    public function test_enseignant_peut_modifier_son_propre_rattrapage(): void
    {
        $user = $this->creeEnseignant();
        $rattrapage = $this->creeRattrapage();

        Sanctum::actingAs($user, ['*']);

        $this->putJson("/api/v1/espace-prof/emploi-du-temps/creneaux/{$rattrapage->id}", [
            'date' => '2025-10-08',
            'heure_debut' => '14:00',
            'heure_fin' => '15:30',
            'salle' => 'B21',
        ])->assertOk();

        $this->assertDatabaseHas('emploi_du_temps', [
            'id' => $rattrapage->id,
            'jour' => 'mercredi',
            'date' => '2025-10-08',
            'heure_debut' => '14:00',
            'heure_fin' => '15:30',
            'salle' => 'B21',
        ]);
    }

    public function test_enseignant_ne_peut_pas_modifier_le_rattrapage_d_un_collegue(): void
    {
        $user = $this->creeEnseignant();
        $collegue = $this->creeRattrapageDUnCollegue();

        Sanctum::actingAs($user, ['*']);

        $this->putJson("/api/v1/espace-prof/emploi-du-temps/creneaux/{$collegue->id}", [
            'date' => self::JOUR_DE_COURS,
            'heure_debut' => '15:00',
            'heure_fin' => '16:00',
            'salle' => null,
        ])
            ->assertStatus(403)
            ->assertJsonPath('erreur', 'Ce créneau ne vous appartient pas.');

        $this->assertDatabaseHas('emploi_du_temps', [
            'id' => $collegue->id,
            'heure_debut' => '10:00',
            'heure_fin' => '11:00',
        ]);
    }

    public function test_enseignant_ne_peut_pas_modifier_la_grille_hebdomadaire(): void
    {
        $user = $this->creeEnseignant();

        $hebdomadaire = EmploiDuTemps::query()->create([
            'enseignant_id' => $this->enseignant->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'jour' => 'mardi',
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
            'salle' => 'B12',
        ]);

        Sanctum::actingAs($user, ['*']);

        $this->putJson("/api/v1/espace-prof/emploi-du-temps/creneaux/{$hebdomadaire->id}", [
            'date' => self::JOUR_DE_COURS,
            'heure_debut' => '10:00',
            'heure_fin' => '11:00',
            'salle' => null,
        ])->assertStatus(403);

        $this->assertNull($hebdomadaire->fresh()->date);
    }

    public function test_enseignant_peut_supprimer_son_propre_rattrapage(): void
    {
        $user = $this->creeEnseignant();
        $rattrapage = $this->creeRattrapage();

        Sanctum::actingAs($user, ['*']);

        $this->deleteJson("/api/v1/espace-prof/emploi-du-temps/creneaux/{$rattrapage->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('emploi_du_temps', ['id' => $rattrapage->id]);
    }

    public function test_enseignant_ne_peut_pas_supprimer_le_rattrapage_d_un_collegue(): void
    {
        $user = $this->creeEnseignant();
        $collegue = $this->creeRattrapageDUnCollegue();

        Sanctum::actingAs($user, ['*']);

        $this->deleteJson("/api/v1/espace-prof/emploi-du-temps/creneaux/{$collegue->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('emploi_du_temps', ['id' => $collegue->id]);
    }

    public function test_direction_ne_peut_pas_utiliser_les_routes_rattrapage_de_l_enseignant(): void
    {
        $this->creeEnseignant();

        $direction = User::factory()->create(['role' => Role::Directeur]);

        Sanctum::actingAs($direction, ['*']);

        $this->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', $this->chargeRattrapage())
            ->assertStatus(403);
    }

    public function test_enseignant_ne_peut_pas_planifier_un_rattrapage_un_jour_ferie(): void
    {
        $user = $this->creeEnseignant();

        $jourFerie = $this->jourFerieDeLAnneeScolaire();

        if ($jourFerie === null) {
            $this->markTestSkipped('Aucun jour férié n’est déclaré pour cette année scolaire.');
        }

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/emploi-du-temps/creneaux', $this->chargeRattrapage($jourFerie))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');

        $this->assertDatabaseMissing('emploi_du_temps', ['date' => $jourFerie]);
    }

    /** Premier jour férié chômé déclaré dans le calendrier officiel. */
    private function jourFerieDeLAnneeScolaire(): ?string
    {
        $reference = now()->addDays(3);

        while ($reference->year === now()->year) {
            if (! app(CalendrierScolaireService::class)->estJourCours($reference)
                && ! app(CalendrierScolaireService::class)->estAutoriseRattrapage($reference)) {
                return $reference->toDateString();
            }

            $reference->addDay();
        }

        return null;
    }

    public function test_absences_renvoie_la_liste_avec_statut_non_justifie(): void
    {
        $user = $this->creeEnseignant();
        $this->creeAbsence();

        Sanctum::actingAs($user, ['*']);

        $reponse = $this->getJson('/api/v1/espace-prof/absences');

        $reponse
            ->assertOk()
            ->assertJsonStructure(['data' => ['absences' => [['id', 'date_absence', 'justifiee']]]])
            ->assertJsonPath('data.absences.0.justifiee', false);
    }

    public function test_justifier_absence_marque_l_absence_justifiee(): void
    {
        $user = $this->creeEnseignant();
        $absence = $this->creeAbsence();

        Sanctum::actingAs($user, ['*']);

        $reponse = $this->postJson("/api/v1/espace-prof/absences/{$absence->id}/justifier");

        $reponse->assertOk();
        $this->assertTrue($absence->fresh()->justifiee);
    }

    public function test_justifier_absence_notifie_le_parent_de_l_eleve(): void
    {
        $user = $this->creeEnseignant();

        $emailTuteur = 'tuteur.eleve@example.test';

        $eleve = Eleve::factory()->create([
            'tuteur_email' => $emailTuteur,
            'tuteur_telephone' => '+229 97 12 34 56',
        ]);

        $parent = User::factory()->create([
            'role' => Role::Parent,
            'email' => $emailTuteur,
        ]);

        $absence = Absence::query()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $this->matiere->id,
            'date_absence' => now()->toDateString(),
            'justifiee' => false,
        ]);

        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/v1/espace-prof/absences/{$absence->id}/justifier")->assertOk();

        $this->assertTrue($absence->fresh()->justifiee);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $parent->id,
            'notifiable_type' => (new User)->getMorphClass(),
            'type' => CollycNotification::class,
        ]);

        $notification = $parent->notifications()->firstOrFail();

        $this->assertSame(CollycNotification::class, $notification->type);
        $this->assertSame('Absence justifiée', $notification->data['titre']);
        $this->assertStringContainsString($eleve->prenoms.' '.$eleve->nom, $notification->data['message']);
        $this->assertStringContainsString($this->matiere->nom, $notification->data['message']);
    }

    public function test_declarer_absence_eleve_inscrit_actif(): void
    {
        $user = $this->creeEnseignant();
        $eleve = $this->inscritDansLaClasse();

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/absences', $this->chargeAbsence($eleve))
            ->assertCreated()
            ->assertJsonPath('data.absence.justifiee', false)
            ->assertJsonPath('data.absence.observations', 'Maladie');

        $this->assertDatabaseHas('absences', [
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'date_absence' => self::JOUR_DE_COURS,
        ]);
    }

    public function test_declarer_absence_refusee_pour_un_eleve_non_inscrit(): void
    {
        $user = $this->creeEnseignant();
        $eleve = Eleve::factory()->create();

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/absences', $this->chargeAbsence($eleve))
            ->assertStatus(422)
            ->assertJsonPath('erreur', 'Cet élève n’est pas inscrit et actif dans la classe choisie.');

        $this->assertDatabaseMissing('absences', ['eleve_id' => $eleve->id]);
    }

    public function test_declarer_absence_refusee_pour_une_classe_non_affectee(): void
    {
        $user = $this->creeEnseignant();
        $eleve = $this->inscritDansLaClasse();

        $autreClasse = Classe::factory()->create();

        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $autreClasse->id,
            'statut' => StatutInscription::Actif,
        ]);

        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/espace-prof/absences', $this->chargeAbsence($eleve, $autreClasse->id))
            ->assertStatus(403);

        $this->assertDatabaseMissing('absences', [
            'eleve_id' => $eleve->id,
            'classe_id' => $autreClasse->id,
        ]);
    }

    public function test_justifier_absence_refusee_hors_classe_de_l_enseignant(): void
    {
        $user = $this->creeEnseignant();

        $autreClasse = Classe::factory()->create();
        $eleve = Eleve::factory()->create();

        $absence = Absence::query()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $autreClasse->id,
            'matiere_id' => $this->matiere->id,
            'date_absence' => now()->toDateString(),
            'justifiee' => false,
        ]);

        Sanctum::actingAs($user, ['*']);

        $this->postJson("/api/v1/espace-prof/absences/{$absence->id}/justifier")
            ->assertStatus(403)
            ->assertJsonPath('erreur', 'Cette absence ne vous est pas accessible.');

        $this->assertFalse($absence->fresh()->justifiee);
    }
}
