<?php

namespace Tests\Feature;

use App\Enums\NoteStatut;
use App\Enums\Role;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Paiement;
use App\Models\Trimestre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardStatistiquesTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_ignore_notes_non_validees_et_annees_passees(): void
    {
        $admin = User::factory()->create(['role' => Role::Directeur->value]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->json('token');

        // --- Année en cours ---
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1, 'actif' => true]);
        $classe = Classe::factory()->create(['annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create(['code' => 'MATHS']);
        $cm = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);
        $evaluation = Evaluation::factory()->for($cm)->create([
            'trimestre_id' => $trimestre->id,
            'type' => 'devoir',
            'numero' => 1,
        ]);

        $inscriptions = collect([1, 2, 3])->map(fn (): Inscription => Inscription::factory()
            ->for(Eleve::factory())
            ->for($classe)
            ->create(['annee_scolaire_id' => $annee->id]));

        // Une note validée (12), une rejetée (4), une en attente (2).
        Note::query()->create(['evaluation_id' => $evaluation->id, 'inscription_id' => $inscriptions[0]->id, 'valeur' => 12, 'statut' => NoteStatut::Validee->value]);
        Note::query()->create(['evaluation_id' => $evaluation->id, 'inscription_id' => $inscriptions[1]->id, 'valeur' => 4, 'statut' => NoteStatut::Rejetee->value]);
        Note::query()->create(['evaluation_id' => $evaluation->id, 'inscription_id' => $inscriptions[2]->id, 'valeur' => 2, 'statut' => NoteStatut::EnAttente->value]);

        // --- Année passée : note validée 20 + bulletin sous la moyenne ---
        $anneePassee = AnneeScolaire::factory()->create(['active' => false]);
        $trimestrePasse = Trimestre::factory()->for($anneePassee)->create(['numero' => 1, 'actif' => false]);
        $classePassee = Classe::factory()->create(['annee_scolaire_id' => $anneePassee->id]);
        $cmPasse = ClasseMatiere::factory()->create(['classe_id' => $classePassee->id, 'matiere_id' => Matiere::factory()->create()->id]);
        $evaluationPassee = Evaluation::factory()->for($cmPasse)->create([
            'trimestre_id' => $trimestrePasse->id,
            'type' => 'devoir',
            'numero' => 1,
        ]);
        $inscriptionPassee = Inscription::factory()->for(Eleve::factory())->for($classePassee)
            ->create(['annee_scolaire_id' => $anneePassee->id]);

        Note::query()->create(['evaluation_id' => $evaluationPassee->id, 'inscription_id' => $inscriptionPassee->id, 'valeur' => 20, 'statut' => NoteStatut::Validee->value]);

        Bulletin::query()->create([
            'inscription_id' => $inscriptions[0]->id,
            'trimestre_id' => $trimestre->id,
            'moyenne_generale' => 12,
            'rang' => 1,
            'effectif_classe' => 3,
        ]);
        Bulletin::query()->create([
            'inscription_id' => $inscriptionPassee->id,
            'trimestre_id' => $trimestrePasse->id,
            'moyenne_generale' => 5,
            'rang' => 1,
            'effectif_classe' => 1,
        ]);

        $data = $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk()->json();

        // Seule la note validée de l'année en cours compte.
        $this->assertSame(1, $data['stats']['notes']);
        $this->assertSame(12.0, (float) $data['stats']['moy_generale']);

        // Seul le bulletin de l'année en cours entre dans le taux (1/1 admis).
        $this->assertSame(100.0, (float) $data['stats']['taux_reussite']);

        // Mentions : la seule mention de l'année est celle du 12 (12–13,99), pas le 5 exclu.
        $this->assertSame([0, 0, 1, 0, 0], $data['graphMentionsSeries']);

        // Aucune alerte : les notes rejetées/en attente et l'année passée sont exclues.
        $this->assertSame([], $data['alertesIA']);
    }

    public function test_dashboard_expose_effectifs_par_classe_et_repartition_par_sexe(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur->value]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $directeur->email,
            'password' => 'password',
        ])->json('token');

        $annee = AnneeScolaire::factory()->create(['active' => true]);
        Trimestre::factory()->for($annee)->create(['numero' => 1, 'actif' => true]);
        $classe = Classe::factory()->create(['annee_scolaire_id' => $annee->id]);

        // Une fille et un garçon, tous deux inscrits (statut actif par défaut).
        Inscription::factory()->for(Eleve::factory()->feminin())->for($classe)
            ->create(['annee_scolaire_id' => $annee->id]);
        Inscription::factory()->for(Eleve::factory())->for($classe)
            ->create(['annee_scolaire_id' => $annee->id]);

        $data = $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk()->json();

        // Effectif : une ligne par classe, deux élèves comptés une seule fois.
        $this->assertSame([$classe->nom], $data['labelsEffectifs']);
        $this->assertSame([2], $data['graphEffectifsSeries'][0]['data']);

        // Genre : ordre imposé [Masculin, Féminin] → [1, 1].
        $this->assertSame([1, 1], $data['graphGenreSeries']);
    }

    public function test_le_tableau_de_bord_expose_le_recouvrement_de_la_scolarite(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur->value]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $directeur->email,
            'password' => 'password',
        ])->json('token');

        $annee = AnneeScolaire::factory()->create(['active' => true]);
        Trimestre::factory()->for($annee)->create(['numero' => 1, 'actif' => true]);
        $classe = Classe::factory()->create(['annee_scolaire_id' => $annee->id]);

        $frais = Frais::factory()->create(['annee_scolaire_id' => $annee->id, 'montant' => 10000]);

        $eleveA = $this->inscrire($classe, $annee);
        $eleveB = $this->inscrire($classe, $annee);

        // L'élève A a versé la totalité de ses frais ; l'élève B n'a rien payé.
        Paiement::factory()->create([
            'eleve_id' => $eleveA->id,
            'frais_id' => $frais->id,
            'montant' => 10000,
            'statut' => 'paye',
            'date_paiement' => now()->toDateString(),
        ]);

        $data = $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk()->json();

        // Chaque élève doit l'ensemble des frais de l'année (2 × 10 000).
        $this->assertSame(20000, $data['scolarite']['total_attendu']);
        $this->assertSame(10000, $data['scolarite']['total_paye']);
        $this->assertSame(10000, $data['scolarite']['total_restant']);
        $this->assertSame(2, $data['scolarite']['eleves']);
        $this->assertSame(1, $data['scolarite']['eleves_impayes']);
        $this->assertSame(50, $data['scolarite']['taux_recouvrement']);
    }

    private function inscrire(Classe $classe, AnneeScolaire $annee): Eleve
    {
        $eleve = Eleve::factory()->create();

        Inscription::factory()->for($eleve)->for($classe)->create(['annee_scolaire_id' => $annee->id]);

        return $eleve;
    }
}
