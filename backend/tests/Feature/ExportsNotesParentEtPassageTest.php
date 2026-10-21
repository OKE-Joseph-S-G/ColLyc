<?php

namespace Tests\Feature;

use App\Enums\NoteStatut;
use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Evaluation;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Paiement;
use App\Models\Trimestre;
use App\Models\User;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExportsNotesParentEtPassageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Role::Directeur->value]);
    }

    private function login(): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $this->admin->email,
            'password' => 'password',
        ])->json('token');
    }

    /**
     * Connecte un ENSEIGNANT affecté à la classe-matière : lui seul est soumis
     * au seuil du +2 (la direction en est exemptée et auto-valide).
     */
    private function loginEnseignant(ClasseMatiere $classeMatiere): string
    {
        $compte = User::factory()->create([
            'role' => Role::Enseignant->value,
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ]);

        $enseignant = Enseignant::factory()->create([
            'user_id' => $compte->id,
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ]);

        $classeMatiere->update(['enseignant_id' => $enseignant->id]);

        return $this->postJson('/api/v1/auth/login', [
            'email' => $compte->email,
            'password' => 'password',
        ])->json('token');
    }

    private function classeSur(Niveau $niveau, AnneeScolaire $annee, Etablissement $etablissement, string $nom): Classe
    {
        return Classe::factory()
            ->for($niveau)
            ->for($etablissement)
            ->create(['nom' => $nom, 'annee_scolaire_id' => $annee->id]);
    }

    private function inscrire(Eleve $eleve, Classe $classe): Inscription
    {
        return Inscription::factory()
            ->for($eleve)
            ->for($classe)
            ->create(['annee_scolaire_id' => $classe->annee_scolaire_id]);
    }

    public function test_export_excel_des_eleves(): void
    {
        $eleve = Eleve::factory()->create(['matricule' => 'EXP-001', 'nom' => 'ADJOVI', 'prenoms' => 'Emile']);
        $this->inscrire($eleve, $this->classeSur(
            Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]),
            AnneeScolaire::factory()->create(),
            EtablissementFactory::etablissementDuScenario(),
            '6ème A',
        ));

        $reponse = $this->withToken($this->login())->getJson('/api/v1/eleves/export/excel');

        $reponse->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="eleves.xlsx"');

        // Un .xlsx est un zip : l'octet-magique PK est présent.
        $this->assertStringStartsWith('PK', $reponse->getContent());
    }

    public function test_export_pdf_des_eleves(): void
    {
        $eleve = Eleve::factory()->create(['matricule' => 'EXP-002', 'nom' => 'BADOU', 'prenoms' => 'Bella']);
        $this->inscrire($eleve, $this->classeSur(
            Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]),
            AnneeScolaire::factory()->create(),
            EtablissementFactory::etablissementDuScenario(),
            '6ème A',
        ));

        $reponse = $this->withToken($this->login())->getJson('/api/v1/eleves/export/pdf');

        $reponse->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="eleves.pdf"');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
    }

    public function test_hausse_note_au_dela_de_2_points_exige_justificatif(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'SEC-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        // Note initiale : 8/20 (aucune référence, pas de contrôle).
        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 8]],
        ])->assertOk();

        // Hausse de +5 (8 -> 13) sans justificatif : refus 422, aucune note créée.
        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 13]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('justificatif');

        $this->assertDatabaseMissing('notes', [
            'evaluation_id' => $eval2->id,
            'inscription_id' => $inscription->id,
        ]);

        // Avec justificatif ET capture : la note passe en « en_attente » de validation.
        $this->withToken($token)->post("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 13, 'justificatif' => 'Révision complète avant le devoir']],
            'captures' => [UploadedFile::fake()->image('feuille-interro.jpg', 800, 600)],
        ])->assertOk();

        $noteId = Note::query()
            ->where('evaluation_id', $eval2->id)
            ->where('inscription_id', $inscription->id)
            ->value('id');

        $this->assertDatabaseHas('notes', [
            'id' => $noteId,
            'note_precedente' => 8,
            'justificatif' => 'Révision complète avant le devoir',
            'statut' => NoteStatut::EnAttente->value,
        ]);

        // La direction voit la note en attente, puis la valide.
        $tokenDirection = $this->login();
        $enAttente = $this->withToken($tokenDirection)->getJson('/api/v1/notes/en-attente')->assertOk()->json('data');
        $this->assertCount(1, $enAttente);
        $this->assertSame(13.0, (float) $enAttente[0]['note']);
        $this->assertSame(8.0, (float) $enAttente[0]['note_precedente']);
        $this->assertSame(5.0, (float) $enAttente[0]['hausse']);

        $this->withToken($tokenDirection)->postJson("/api/v1/notes/{$noteId}/valider")->assertOk();
        $this->assertDatabaseHas('notes', ['id' => $noteId, 'statut' => NoteStatut::Validee->value]);
    }

    public function test_hausse_au_dela_de_2_points_saisie_par_la_direction_est_auto_validee(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'DIR-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        $token = $this->login();

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 8]],
        ])->assertOk();

        // 8 -> 16 = +8, sans justificatif : le directeur auto-valide (200, statut validee).
        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 16]],
        ])->assertOk();

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $eval2->id,
            'inscription_id' => $inscription->id,
            'valeur' => 16,
            'statut' => NoteStatut::Validee->value,
        ]);

        // Aucune note en attente : la direction ne s'auto-notifie pas.
        $enAttente = $this->withToken($token)->getJson('/api/v1/notes/en-attente')->assertOk()->json('data');
        $this->assertCount(0, $enAttente);
    }

    public function test_hausse_en_attente_notifie_la_direction(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'NOT-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 8]],
        ])->assertOk();

        $this->withToken($token)->post("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 13, 'justificatif' => 'Révision']],
            'captures' => [UploadedFile::fake()->image('feuille.jpg', 800, 600)],
        ])->assertOk();

        // Le directeur a reçu une notification (cloche) : au moins une ligne en base.
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->admin->id,
        ]);
    }

    public function test_hausse_en_attente_ne_previent_que_la_direction_de_l_etablissement(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'NOT-002']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        // Ni la plateforme, ni la direction d'un autre collège : une note à
        // valider est une affaire interne à l'établissement concerné.
        $adminPlateforme = User::factory()->create(['role' => Role::SuperAdmin->value, 'etablissement_id' => null]);
        $directionAutreEcole = User::factory()->create([
            'role' => Role::Directeur->value,
            'etablissement_id' => Etablissement::factory()->create()->id,
        ]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 8]],
        ])->assertOk();

        $this->withToken($token)->post("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 13, 'justificatif' => 'Révision']],
            'captures' => [UploadedFile::fake()->image('feuille.jpg', 800, 600)],
        ])->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->admin->id]);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $adminPlateforme->id]);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $directionAutreEcole->id]);
    }

    public function test_import_csv_rejette_une_hausse_non_justifiee(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $classe = $this->classeSur(Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]), $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'CSV-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'devoir', 'numero' => 1, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 7]],
        ])->assertOk();

        // 7 -> 16 = +9 sans justificatif : la ligne est ignorée, aucun import possible (422).
        $csv = "matricule;valeur\nCSV-001;16\n";
        $reponse = $this->withToken($token)
            ->post("/api/v1/evaluations/{$eval2->id}/notes/import", [
                'fichier' => UploadedFile::fake()->createWithContent('notes.csv', $csv),
            ])
            ->assertUnprocessable()
            ->json();

        $this->assertStringContainsString('Aucune note', $reponse['message']);
        $this->assertSame(1, $inscription->notes()->count());

        // Avec l'encodage CSV à 3 colonnes (justificatif) + capture, la note passe en attente.
        $csv2 = "matricule;valeur;justificatif\nCSV-001;16;RAS\n";
        $this->withToken($token)
            ->post("/api/v1/evaluations/{$eval2->id}/notes/import", [
                'fichier' => UploadedFile::fake()->createWithContent('notes.csv', $csv2),
                'captures' => [UploadedFile::fake()->image('feuille.jpg', 800, 600)],
            ])
            ->assertOk();

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $eval2->id,
            'inscription_id' => $inscription->id,
            'valeur' => 16,
            'statut' => NoteStatut::EnAttente->value,
        ]);
    }

    public function test_baisse_de_plus_de_2_points_exige_une_capture(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'BAI-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 15]],
        ])->assertOk();

        // Baisse de 15 -> 9 (-6) sans capture : refus 422.
        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 9, 'justificatif' => 'Erreur de report']],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('captures');

        // Avec capture : la baisse est enregistrée en attente de validation.
        $this->withToken($token)->post("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 9, 'justificatif' => 'Erreur de report']],
            'captures' => [UploadedFile::fake()->image('copie.jpg', 800, 600)],
        ])->assertOk();

        $this->assertDatabaseHas('note_justificatifs', [
            'evaluation_id' => $eval2->id,
        ]);
    }

    public function test_capture_obligatoire_par_evaluation_et_telechargeable(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'CAP-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval1 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $eval2 = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval1->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 8]],
        ])->assertOk();

        // PDF accepté comme capture au même titre qu'une image.
        $this->withToken($token)->post("/api/v1/evaluations/{$eval2->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 13, 'justificatif' => 'Scan signé']],
            'captures' => [UploadedFile::fake()->create('feuille.pdf', 200, 'application/pdf')],
        ])->assertOk()->assertJsonPath('captures', 1);

        $pieceId = DB::table('note_justificatifs')->where('evaluation_id', $eval2->id)->value('id');
        $this->assertNotNull($pieceId);

        // La direction peut télécharger la pièce ; un enseignant n'y a pas accès.
        $this->withToken($this->login())->getJson("/api/v1/notes/justificatifs/{$pieceId}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->withToken($token)->getJson("/api/v1/notes/justificatifs/{$pieceId}")
            ->assertForbidden();
    }

    public function test_delai_de_modification_verrouille_une_note_ancienne(): void
    {
        $annee = AnneeScolaire::factory()->create(['delai_modification_notes_semaines' => 2, 'blocage_notes' => 'tous']);
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'DEL-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 10]],
        ])->assertOk();

        // La saisie date de 3 semaines : au-delà du délai de 2 semaines.
        DB::table('notes')
            ->where('evaluation_id', $eval->id)
            ->where('inscription_id', $inscription->id)
            ->update(['created_at' => now()->subWeeks(3)]);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 11]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('date_limite');

        // Dans le délai (1 semaine), la modification repasse.
        DB::table('notes')
            ->where('evaluation_id', $eval->id)
            ->where('inscription_id', $inscription->id)
            ->update(['created_at' => now()->subWeek()]);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 11]],
        ])->assertOk();
    }

    public function test_date_limite_annuelle_verrouille_meme_dans_le_delai(): void
    {
        $annee = AnneeScolaire::factory()->create([
            'delai_modification_notes_semaines' => 8,
            'date_limite_modification_notes' => now()->subDay()->toDateString(),
            'blocage_notes' => 'tous',
        ]);
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $classe = $this->classeSur(Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]), $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'LIM-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);

        $token = $this->loginEnseignant($classeMatiere);

        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 10]],
        ])->assertOk();

        // Note très récente (dans le délai de 8 semaines) mais date limite passée.
        $this->withToken($token)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 12]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('date_limite');
    }

    public function test_mode_blocage_enseignants_laisse_la_direction_libre_hors_delai(): void
    {
        $annee = AnneeScolaire::factory()->create(['delai_modification_notes_semaines' => 2, 'blocage_notes' => 'enseignants']);
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $classe = $this->classeSur(Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]), $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'MOD-001']);
        $inscription = $this->inscrire($eleve, $classe);

        $eval = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);

        $tokenEnseignant = $this->loginEnseignant($classeMatiere);

        $this->withToken($tokenEnseignant)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 10]],
        ])->assertOk();

        DB::table('notes')->where('evaluation_id', $eval->id)->update(['created_at' => now()->subWeeks(3)]);

        // L'enseignant est bloqué…
        $this->withToken($tokenEnseignant)->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 11]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('date_limite');

        // …mais la direction garde la main.
        $this->withToken($this->login())->postJson("/api/v1/evaluations/{$eval->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 11]],
        ])->assertOk();
    }

    public function test_parent_bloque_tant_que_les_frais_sont_impayes(): void
    {
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $classe = $this->classeSur(Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]), $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $eleve = Eleve::factory()->create(['matricule' => 'PAR-001'])->fresh();
        $inscription = $this->inscrire($eleve, $classe);

        $frais = Frais::factory()->create([
            'libelle' => 'Frais annuels',
            'montant' => 50000,
            'annee_scolaire_id' => $annee->id,
            'obligatoire' => true,
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        $parent->eleves()->attach($eleve->id);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $parent->email,
            'password' => 'password',
        ])->json('token');

        // Frais obligatoires non réglés : tout accès aux documents est bloqué.
        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$eleve->id}/bulletins")
            ->assertForbidden();
        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$eleve->id}/recap")
            ->assertForbidden();
        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$eleve->id}/recap/pdf")
            ->assertForbidden();

        // Bulletin PDF par id : aussi bloqué.
        $bulletin = Bulletin::query()->create([
            'inscription_id' => $inscription->id,
            'trimestre_id' => Trimestre::factory()->for($annee)->create(['numero' => 1])->id,
            'moyenne_generale' => 12,
            'rang' => 1,
            'effectif_classe' => 1,
        ]);
        $this->withToken($token)->getJson("/api/v1/bulletins/{$bulletin->id}/pdf")
            ->assertForbidden();

        // La page de paiement reste accessible : le parent voit son restant.
        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$eleve->id}/frais")
            ->assertOk()
            ->assertJsonPath('data.frais.0.restant', 50000);

        // Règlement intégral : les documents redeviennent accessibles.
        Paiement::factory()->create([
            'eleve_id' => $eleve->id,
            'frais_id' => $frais->id,
            'montant' => 50000,
            'statut' => 'paye',
        ]);

        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$eleve->id}/bulletins")
            ->assertOk();
        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$eleve->id}/recap/pdf")
            ->assertOk();
        $this->withToken($token)->getJson("/api/v1/bulletins/{$bulletin->id}/pdf")
            ->assertOk();
    }

    public function test_passage_en_classe_superieure_selon_moyenne_annuelle(): void
    {
        $anneeA = AnneeScolaire::factory()->create(['libelle' => '2024-2025']);
        $anneeB = AnneeScolaire::factory()->create(['libelle' => '2025-2026']);
        $etablissement = EtablissementFactory::etablissementDuScenario();

        $sixieme = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $cinquieme = Niveau::factory()->create(['nom' => '5ème', 'ordre' => 2]);

        $classe6A = $this->classeSur($sixieme, $anneeA, $etablissement, '6ème A');
        $classe5A = $this->classeSur($cinquieme, $anneeB, $etablissement, '5ème A');

        $promu = Eleve::factory()->create(['matricule' => 'PAS-001']);
        $redouble = Eleve::factory()->create(['matricule' => 'PAS-002']);
        $inscPromu = $this->inscrire($promu, $classe6A);
        $inscRedouble = $this->inscrire($redouble, $classe6A);

        $trimestreA = Trimestre::factory()->for($anneeA)->create(['numero' => 2]);

        // Bulletins de l'année A : le promu a 12,5 >= 10 ; le redoublant 8,75 < 10.
        Bulletin::query()->create([
            'inscription_id' => $inscPromu->id,
            'trimestre_id' => $trimestreA->id,
            'moyenne_generale' => 12.5,
            'moyenne_annuelle' => 12.5,
            'rang' => 1,
            'effectif_classe' => 2,
            'decision_annuelle' => 'admis',
        ]);
        Bulletin::query()->create([
            'inscription_id' => $inscRedouble->id,
            'trimestre_id' => $trimestreA->id,
            'moyenne_generale' => 8.75,
            'moyenne_annuelle' => 8.75,
            'rang' => 2,
            'effectif_classe' => 2,
            'decision_annuelle' => 'redoublant',
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/promotions/executer', [
            'annee_scolaire_id' => $anneeA->id,
            'annee_cible_id' => $anneeB->id,
        ])->assertOk()->json('data');

        $this->assertSame(1, $reponse['promus']);
        $this->assertSame(1, $reponse['non_promus']);
        $this->assertSame(1, $reponse['redoublants']);
        $this->assertSame(0, $reponse['reorientes']);
        $this->assertSame(0, $reponse['non_affectes']);

        // Le promu a une inscription active en 5ème A pour l'année B.
        $this->assertDatabaseHas('inscriptions', [
            'eleve_id' => $promu->id,
            'classe_id' => $classe5A->id,
            'annee_scolaire_id' => $anneeB->id,
            'statut' => StatutInscription::Actif->value,
        ]);
        $this->assertDatabaseMissing('inscriptions', [
            'eleve_id' => $redouble->id,
            'annee_scolaire_id' => $anneeB->id,
        ]);

        // Nouvelle exécution : pas de doublon (déjà inscrits détectés).
        $reponse2 = $this->withToken($token)->postJson('/api/v1/promotions/executer', [
            'annee_scolaire_id' => $anneeA->id,
            'annee_cible_id' => $anneeB->id,
        ])->assertOk()->json('data');
        $this->assertSame(0, $reponse2['promus']);
        $this->assertSame(1, $reponse2['deja_inscrits']);
    }

    /**
     * Construit une inscription et une évaluation pour tester le contrôle de hausse.
     *
     * @return array{trimestre: Trimestre, classeMatiere: ClasseMatiere, inscription: Inscription, token: string}
     */
    private function contexteHausse(): array
    {
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1]);
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 1]);
        $classe = $this->classeSur($niveau, $annee, EtablissementFactory::etablissementDuScenario(), '6ème A');
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $classeMatiere = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $eleve = Eleve::factory()->create(['matricule' => 'SEC-'.uniqid()]);
        $inscription = $this->inscrire($eleve, $classe);

        return [
            'trimestre' => $trimestre,
            'classeMatiere' => $classeMatiere,
            'inscription' => $inscription,
            'token' => $this->loginEnseignant($classeMatiere),
        ];
    }

    private function noteAvecDate(Inscription $inscription, Evaluation $evaluation, float $valeur, int $minutes): Note
    {
        $note = Note::query()->create([
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscription->id,
            'valeur' => $valeur,
            'statut' => NoteStatut::Validee->value,
        ]);

        DB::table('notes')->where('id', $note->id)->update([
            'created_at' => now()->subMinutes($minutes),
            'updated_at' => now()->subMinutes($minutes),
        ]);

        return $note->refresh();
    }

    public function test_hausse_utilise_la_date_de_saisie_de_la_note_comme_reference(): void
    {
        $contexte = $this->contexteHausse();
        $inscription = $contexte['inscription'];
        $classeMatiere = $contexte['classeMatiere'];
        $trimestre = $contexte['trimestre'];

        $evalA = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $evalB = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);
        $evalC = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 3, 'note_max' => 20]);

        // Note 13 saisie la plus récemment, mais son évaluation a été créée avant.
        $this->noteAvecDate($inscription, $evalA, 13.0, 1);
        // Note 10 saisie plus tôt, mais son évaluation a été créée plus récemment.
        $this->noteAvecDate($inscription, $evalB, 10.0, 5);

        DB::table('evaluations')->where('id', $evalA->id)->update(['created_at' => now()->subMinutes(10)]);
        DB::table('evaluations')->where('id', $evalB->id)->update(['created_at' => now()->subMinutes(1)]);

        // 15 face à la référence de saisie 13 : hausse de +2, autorisée sans justificatif.
        $this->withToken($contexte['token'])->postJson("/api/v1/evaluations/{$evalC->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 15]],
        ])->assertOk();

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evalC->id,
            'inscription_id' => $inscription->id,
            'valeur' => 15,
            'note_precedente' => 13,
            'statut' => NoteStatut::Validee->value,
        ]);
    }

    public function test_hausse_exclut_la_note_de_levaluation_en_cours_de_saisie(): void
    {
        $contexte = $this->contexteHausse();
        $inscription = $contexte['inscription'];
        $classeMatiere = $contexte['classeMatiere'];
        $trimestre = $contexte['trimestre'];

        $evalA = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);
        $evalB = Evaluation::factory()->for($classeMatiere)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 2, 'note_max' => 20]);

        // Seule référence valable pour A : la note de B (10), car la note de A est exclue.
        $this->noteAvecDate($inscription, $evalA, 13.0, 1);
        $this->noteAvecDate($inscription, $evalB, 10.0, 5);

        // 15 comparé à 13 (sa propre note) serait +2 ; comparé à 10, c'est +5 → justificatif requis.
        $this->withToken($contexte['token'])->postJson("/api/v1/evaluations/{$evalA->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 15]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('justificatif');

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evalA->id,
            'inscription_id' => $inscription->id,
            'valeur' => 13,
        ]);
    }

    public function test_note_sans_valeur_ni_absence_est_rejetee(): void
    {
        $contexte = $this->contexteHausse();
        $classeMatiere = $contexte['classeMatiere'];
        $trimestre = $contexte['trimestre'];
        $evaluation = Evaluation::factory()->for($classeMatiere)
            ->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1, 'note_max' => 20]);

        // Ni valeur ni absence → rejetée par la validation.
        $this->withToken($contexte['token'])->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
            'notes' => [['inscription_id' => $contexte['inscription']->id]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('notes.0.valeur');

        $this->assertDatabaseMissing('notes', [
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $contexte['inscription']->id,
        ]);

        // L'absence déclarée reste acceptée sans valeur.
        $this->withToken($contexte['token'])->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
            'notes' => [['inscription_id' => $contexte['inscription']->id, 'absent' => true]],
        ])->assertOk();

        $this->assertDatabaseHas('notes', [
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $contexte['inscription']->id,
            'valeur' => null,
            'absent' => true,
        ]);
    }
}
