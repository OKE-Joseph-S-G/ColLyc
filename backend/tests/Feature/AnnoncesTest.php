<?php

namespace Tests\Feature;

use App\Enums\AudienceAnnonce;
use App\Enums\Role;
use App\Models\Annonce;
use App\Models\Etablissement;
use App\Models\User;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Messagerie interne : annonces de la direction vers les enseignants et/ou les
 * parents, avec accusés de lecture et compteur de non-lus.
 */
class AnnoncesTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private User $directeur;

    private User $enseignant;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = EtablissementFactory::etablissementDuScenario();

        $this->directeur = $this->utilisateur(Role::Directeur);
        $this->utilisateur(Role::Censeur);
        $this->enseignant = $this->utilisateur(Role::Enseignant);
        $this->parent = $this->utilisateur(Role::Parent);
    }

    public function test_direction_publie_une_annonce_et_la_voit_dans_sa_liste(): void
    {
        $this->actingAs($this->directeur)
            ->postJson('/api/v1/annonces', [
                'titre' => 'Réunion des parents',
                'contenu' => 'La réunion aura lieu samedi à 9h.',
                'audience' => AudienceAnnonce::Tous->value,
            ])
            ->assertCreated()
            ->assertJsonPath('data.titre', 'Réunion des parents')
            ->assertJsonPath('data.destinataires_count', 2);

        $this->assertDatabaseHas('annonces', [
            'titre' => 'Réunion des parents',
            'audience' => AudienceAnnonce::Tous->value,
            'auteur_id' => $this->directeur->id,
            'etablissement_id' => $this->ecole->id,
        ]);

        $data = $this->actingAs($this->directeur)
            ->getJson('/api/v1/annonces')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $data);
        $this->assertSame(2, $data[0]['destinataires_count']);
        $this->assertSame(0, $data[0]['lectures_count']);
    }

    public function test_chaque_destinataire_ne_voit_que_les_annonces_qui_le_ciblent(): void
    {
        $auxEnseignants = $this->annonce(AudienceAnnonce::Enseignants, 'Conseil pédagogique');
        $auxParents = $this->annonce(AudienceAnnonce::Parents, 'Sortie scolaire');
        $auxTous = $this->annonce(AudienceAnnonce::Tous, 'Vacances');

        $vuesParEnseignant = $this->titres($this->enseignant);
        $this->assertContains($auxEnseignants->titre, $vuesParEnseignant);
        $this->assertContains($auxTous->titre, $vuesParEnseignant);
        $this->assertNotContains($auxParents->titre, $vuesParEnseignant);

        $vuesParParent = $this->titres($this->parent);
        $this->assertContains($auxParents->titre, $vuesParParent);
        $this->assertContains($auxTous->titre, $vuesParParent);
        $this->assertNotContains($auxEnseignants->titre, $vuesParParent);

        $this->assertCount(3, $this->titres($this->directeur));
    }

    public function test_une_annonce_hors_audience_est_introuvable_pour_un_destinataire(): void
    {
        $auxEnseignants = $this->annonce(AudienceAnnonce::Enseignants, 'Conseil pédagogique');

        $this->actingAs($this->parent)
            ->getJson("/api/v1/annonces/{$auxEnseignants->id}")
            ->assertNotFound();

        $this->actingAs($this->enseignant)
            ->getJson("/api/v1/annonces/{$auxEnseignants->id}")
            ->assertOk()
            ->assertJsonPath('data.titre', 'Conseil pédagogique');
    }

    public function test_la_lecture_est_tracee_et_visible_par_la_direction(): void
    {
        $annonce = $this->annonce(AudienceAnnonce::Tous, 'Information importante');

        $this->actingAs($this->enseignant)
            ->postJson("/api/v1/annonces/{$annonce->id}/lue")
            ->assertOk();

        $this->assertDatabaseHas('annonce_lectures', [
            'annonce_id' => $annonce->id,
            'user_id' => $this->enseignant->id,
        ]);

        $detail = $this->actingAs($this->directeur)
            ->getJson("/api/v1/annonces/{$annonce->id}")
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $detail['lectures_count']);
        $this->assertSame(2, $detail['destinataires_count']);

        $accuses = collect($detail['destinataires'])->keyBy('id');
        $this->assertTrue($accuses[$this->enseignant->id]['lue']);
        $this->assertFalse($accuses[$this->parent->id]['lue']);

        $vueParEnseignant = $this->actingAs($this->enseignant)
            ->getJson('/api/v1/annonces')
            ->json('data');
        $this->assertTrue($vueParEnseignant[0]['lue']);
    }

    public function test_le_compteur_de_non_lues_diminue_apres_lecture(): void
    {
        $auxEnseignants = $this->annonce(AudienceAnnonce::Enseignants, 'Conseil pédagogique');
        $this->annonce(AudienceAnnonce::Tous, 'Vacances');

        $this->actingAs($this->enseignant)
            ->getJson('/api/v1/annonces/non-lues')
            ->assertOk()
            ->assertJsonPath('nombre', 2);

        $this->actingAs($this->enseignant)
            ->postJson("/api/v1/annonces/{$auxEnseignants->id}/lue")
            ->assertOk();

        $this->actingAs($this->enseignant)
            ->getJson('/api/v1/annonces/non-lues')
            ->assertOk()
            ->assertJsonPath('nombre', 1);

        // Le parent n'est ciblé que par l'annonce « tous ».
        $this->actingAs($this->parent)
            ->getJson('/api/v1/annonces/non-lues')
            ->assertOk()
            ->assertJsonPath('nombre', 1);
    }

    public function test_la_publication_est_reservee_a_la_direction(): void
    {
        $charge = [
            'titre' => 'Interdit',
            'contenu' => 'Un enseignant ne publie pas.',
            'audience' => AudienceAnnonce::Tous->value,
        ];

        $this->actingAs($this->enseignant)->postJson('/api/v1/annonces', $charge)->assertForbidden();
        $this->actingAs($this->parent)->postJson('/api/v1/annonces', $charge)->assertForbidden();
    }

    public function test_la_publication_valide_les_champs_obligatoires(): void
    {
        $this->actingAs($this->directeur)
            ->postJson('/api/v1/annonces', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['titre', 'contenu', 'audience']);

        $this->actingAs($this->directeur)
            ->postJson('/api/v1/annonces', [
                'titre' => 'Audience invalide',
                'contenu' => 'Les élèves ne sont pas destinataires.',
                'audience' => 'eleves',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['audience']);
    }

    public function test_une_annonce_d_une_autre_ecole_est_introuvable_et_absente_de_la_liste(): void
    {
        $autreEcole = Etablissement::factory()->create();
        $auteurEtranger = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $autreEcole->id,
        ]);
        $annonceEtrangere = Annonce::factory()->create([
            'etablissement_id' => $autreEcole->id,
            'auteur_id' => $auteurEtranger->id,
            'audience' => AudienceAnnonce::Tous,
        ]);

        $local = $this->annonce(AudienceAnnonce::Tous, 'Annonce locale');

        $this->actingAs($this->directeur)
            ->getJson("/api/v1/annonces/{$annonceEtrangere->id}")
            ->assertNotFound();

        $titres = $this->titres($this->directeur);
        $this->assertContains($local->titre, $titres);
        $this->assertNotContains($annonceEtrangere->titre, $titres);
    }

    private function utilisateur(Role $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'etablissement_id' => $this->ecole->id,
            'doit_changer_mot_de_passe' => false,
        ]);
    }

    private function annonce(AudienceAnnonce $audience, string $titre): Annonce
    {
        return Annonce::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'auteur_id' => $this->directeur->id,
            'audience' => $audience,
            'titre' => $titre,
        ]);
    }

    /** @return list<string> */
    private function titres(User $utilisateur): array
    {
        return collect(
            $this->actingAs($utilisateur)->getJson('/api/v1/annonces')->assertOk()->json('data'),
        )->pluck('titre')->all();
    }
}
