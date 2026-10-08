<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Matiere;
use App\Models\User;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Règle métier : un enseignant ne peut être professeur principal d'une classe que
 * s'il y porte au moins une affectation. Aucune matière ne lui est attribuée
 * automatiquement pour « justifier » la désignation.
 */
class RegleProfesseurPrincipalTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE_ERREUR = 'Cet enseignant n\'enseigne pas dans cette classe : il ne peut pas en être le professeur principal.';

    private User $admin;

    private Etablissement $etablissement;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Role::Directeur]);
        $this->etablissement = EtablissementFactory::etablissementDuScenario();
        $this->classe = Classe::factory()->for($this->etablissement)->create(['nom' => '6ème A']);
    }

    public function test_un_enseignant_deja_affecte_devient_professeur_principal(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $enseignant = $this->enseignant($matiere, 'GBAGUIDI');
        $this->ligne($matiere, $enseignant);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertOk()
            ->assertJsonPath('data.professeur_principal_id', $enseignant->id);

        $this->assertDatabaseHas('classes', [
            'id' => $this->classe->id,
            'professeur_principal_id' => $enseignant->id,
        ]);
    }

    public function test_un_enseignant_affecte_a_une_autre_classe_est_refuse(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $enseignant = $this->enseignant($matiere, 'DOSSOU');

        $autreClasse = Classe::factory()->for($this->etablissement)->create(['nom' => '6ème B']);
        $this->ligne($matiere, $enseignant, $autreClasse);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.enseignant_id.0', self::MESSAGE_ERREUR);

        $this->assertDatabaseHas('classes', ['id' => $this->classe->id, 'professeur_principal_id' => null]);
    }

    public function test_une_matiere_libre_du_programme_ne_sert_pas_de_justification_au_refus(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $enseignant = $this->enseignant($matiere, 'AKAKPO');

        // La matière est bien au programme et libre, mais le titulaire est absent.
        $ligne = $this->ligne($matiere, null);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.enseignant_id.0', self::MESSAGE_ERREUR);

        $this->assertDatabaseHas('classe_matieres', ['id' => $ligne->id, 'enseignant_id' => null]);
    }

    public function test_le_message_de_refus_nomme_l_enseignant_et_la_classe(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $enseignant = $this->enseignant($matiere, 'SOSSOU', 'Yao');

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'SOSSOU Yao n\'enseigne pas dans la classe 6ème A : il ne peut pas en être le professeur principal.',
            );
    }

    public function test_le_refus_conserve_le_professeur_principal_precedent(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $titulaire = $this->enseignant($matiere, 'GBAGUIDI');
        $this->ligne($matiere, $titulaire);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $titulaire->id])
            ->assertOk();

        $candidat = $this->enseignant(Matiere::factory()->create(['est_conduite' => false]), 'DOSSOU');

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $candidat->id])
            ->assertUnprocessable();

        $this->assertDatabaseHas('classes', [
            'id' => $this->classe->id,
            'professeur_principal_id' => $titulaire->id,
        ]);
    }

    public function test_le_retrait_du_professeur_principal_reste_possible(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $titulaire = $this->enseignant($matiere, 'GBAGUIDI');
        $this->ligne($matiere, $titulaire);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $titulaire->id])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => null])
            ->assertOk()
            ->assertJsonPath('data.professeur_principal_id', null);
    }

    public function test_le_lot_accepte_un_pp_qui_recoit_son_affectation_dans_le_meme_envoi(): void
    {
        $matierePp = Matiere::factory()->create(['est_conduite' => false]);
        $matiereAutre = Matiere::factory()->create(['est_conduite' => false]);
        $pp = $this->enseignant($matierePp, 'MENSAH');
        $autre = $this->enseignant($matiereAutre, 'AGOSSA');

        $lignePp = $this->ligne($matierePp, null);
        $ligneAutre = $this->ligne($matiereAutre, null);

        // PP et affectation arrivent ensemble : la règle est respectée.
        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/affectations-enseignants", [
                'professeur_principal_id' => $pp->id,
                'affectations' => [
                    ['matiere_id' => $matierePp->id, 'enseignant_id' => $pp->id],
                    ['matiere_id' => $matiereAutre->id, 'enseignant_id' => $autre->id],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.professeur_principal_id', $pp->id);

        $this->assertDatabaseHas('classes', ['id' => $this->classe->id, 'professeur_principal_id' => $pp->id]);
        $this->assertDatabaseHas('classe_matieres', ['id' => $lignePp->id, 'enseignant_id' => $pp->id]);
        $this->assertDatabaseHas('classe_matieres', ['id' => $ligneAutre->id, 'enseignant_id' => $autre->id]);
    }

    public function test_le_lot_refuse_un_pp_du_meme_etablissement_mais_absent_des_affectations(): void
    {
        $matierePp = Matiere::factory()->create(['est_conduite' => false]);
        $matiereAutre = Matiere::factory()->create(['est_conduite' => false]);
        $pp = $this->enseignant($matierePp, 'KESSILE');
        $autre = $this->enseignant($matiereAutre, 'AGOSSA');

        $this->ligne($matierePp, null);
        $ligneAutre = $this->ligne($matiereAutre, null);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/affectations-enseignants", [
                'professeur_principal_id' => $pp->id,
                'affectations' => [
                    ['matiere_id' => $matiereAutre->id, 'enseignant_id' => $autre->id],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.professeur_principal_id.0', self::MESSAGE_ERREUR);

        // Aucune écriture partielle.
        $this->assertDatabaseHas('classes', ['id' => $this->classe->id, 'professeur_principal_id' => null]);
        $this->assertDatabaseHas('classe_matieres', ['id' => $ligneAutre->id, 'enseignant_id' => null]);
    }

    public function test_un_enseignant_d_un_autre_etablissement_est_refuse(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $etranger = Enseignant::factory()->create([
            'etablissement_id' => Etablissement::factory()->create()->id,
            'matiere_id' => $matiere->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $etranger->id])
            ->assertUnprocessable()
            // Le message ne dit pas « il existe mais pas chez vous » : il le
            // ferait, et allowait de recenser les enseignants des autres
            // collèges en parcourant les identifiants. Il est donc le même que
            // pour un identifiant qui n'a jamais existé.
            ->assertJsonPath('message', 'L\'enseignant sélectionné est introuvable.');
    }

    public function test_la_designation_confere_automatiquement_la_matiere_de_conduite(): void
    {
        $matiere = Matiere::factory()->create(['est_conduite' => false]);
        $conduite = Matiere::factory()->create(['est_conduite' => true, 'nom' => 'Conduite']);
        $enseignant = $this->enseignant($matiere, 'GBAGUIDI');

        $this->ligne($matiere, $enseignant);
        $ligneConduite = $this->ligne($conduite, null);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$this->classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertOk();

        // Seule la Conduite est attribuée automatiquement, jamais une matière standard.
        $this->assertDatabaseHas('classe_matieres', ['id' => $ligneConduite->id, 'enseignant_id' => $enseignant->id]);
    }

    private function enseignant(Matiere $matiere, string $nom, string $prenoms = 'Jean'): Enseignant
    {
        return Enseignant::factory()->create([
            'etablissement_id' => $this->etablissement->id,
            'matiere_id' => $matiere->id,
            'nom' => $nom,
            'prenoms' => $prenoms,
        ]);
    }

    private function ligne(Matiere $matiere, ?Enseignant $enseignant, ?Classe $classe = null): ClasseMatiere
    {
        return ClasseMatiere::factory()->create([
            'classe_id' => ($classe ?? $this->classe)->id,
            'matiere_id' => $matiere->id,
            'enseignant_id' => $enseignant?->id,
        ]);
    }
}
