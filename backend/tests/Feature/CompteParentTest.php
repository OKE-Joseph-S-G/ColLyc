<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le compte parent, de sa création à la première connexion de la famille.
 *
 * Un parent arrive par trois portes : l'inscription publique (aucune école),
 * la saisie des coordonnées sur la fiche élève (l'école crée le compte), ou la
 * rencontre d'un compte déjà existant. Dans les trois cas, la famille doit
 * finir par voir son enfant — sinon le produit a perdu le seul utilisateur qui
 * ne coûte rien à servir et qui juge l'école.
 */
class CompteParentTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private AnneeScolaire $annee;

    private Classe $classe;

    /** Compteur de matricules saisis, pour ne pas buter sur l'unicité. */
    private int $compteur = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['code' => 'COL-PARENT']);
        $this->annee = AnneeScolaire::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'active' => true,
        ]);
        $this->classe = Classe::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'annee_scolaire_id' => $this->annee->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $surcharge
     * @return array<string, mixed>
     */
    private function eleve(string $matricule, ?string $emailTuteur, array $surcharge = []): Eleve
    {
        return Eleve::factory()->create(array_merge([
            'etablissement_id' => $this->ecole->id,
            'matricule' => $matricule,
            'tuteur_email' => $emailTuteur,
            'tuteur_nom' => 'Awa DOSSOU',
            'tuteur_telephone' => '+229 97 00 00 00',
        ], $surcharge));
    }

    public function test_un_parent_inscrit_seul_est_informe_de_la_maniere_de_se_rattacher(): void
    {
        $reponse = $this->postJson('/api/v1/auth/register', [
            'nom' => 'Awa DOSSOU',
            'email' => 'awa.dossou@famille.bj',
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
        ])->assertCreated();

        $jeton = (string) $reponse->json('token');

        // L'écran « mes enfants » est vide et le resterait : sans explication,
        // la seule issue que la famille trouve est d'appeler le support.
        $this->withToken($jeton)
            ->getJson('/api/v1/espace/enfants')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($jeton)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.rattachement.complete', false)
            ->assertJsonPath('data.rattachement.enfants_lies', 0);

        $this->assertStringContainsString(
            'école',
            (string) $this->withToken($jeton)->getJson('/api/v1/auth/me')->json('data.rattachement.message'),
        );
    }

    public function test_l_ecole_qui_saisit_les_coordonnees_rattache_le_parent_et_lui_donne_acces(): void
    {
        $parentExistant = $this->postJson('/api/v1/auth/register', [
            'nom' => 'Awa DOSSOU',
            'email' => 'awa.dossou@famille.bj',
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
        ])->assertCreated();

        $direction = $this->loginDirection();

        // Le geste de l'école : créer l'élève en y saisissant l'email du parent
        // déjà inscrit. C'est ce geste, et lui seul, qui ouvre l'accès.
        $this->withToken($direction)
            ->postJson('/api/v1/eleves', [
                'nom' => 'BOSSO',
                'prenoms' => 'Hinda',
                'sexe' => 'F',
                'date_naissance' => '2015-04-02',
                'matricule' => 'ELV-0000'.$this->compteur,
                'classe_id' => $this->classe->id,
                'tuteur_nom' => 'Awa DOSSOU',
                'tuteur_email' => 'awa.dossou@famille.bj',
                'tuteur_telephone' => '+229 97 00 00 00',
            ])
            ->assertCreated();

        $jeton = $this->login(User::query()->where('email', 'awa.dossou@famille.bj')->sole(), 'motdepasse123');

        // Sans rattachement à l'école, le périmètre du parent vide ses
        // lectures : il se connectait et ne voyait toujours rien.
        $rep = $this->withToken($jeton)->getJson('/api/v1/espace/enfants');
        file_put_contents('C:/Users/Joseph/AppData/Local/Temp/opencode/d2.json', json_encode([$rep->status(), $rep->json()]), FILE_APPEND);
        $reponse = $rep->assertOk();

        $this->assertCount(1, $reponse->json('data'));
        $this->assertSame('BOSSO', $reponse->json('data.0.nom'));

        $compte = User::query()->where('email', 'awa.dossou@famille.bj')->sole();
        $this->assertSame($this->ecole->id, $compte->etablissement_id);

        $this->withToken($jeton)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.rattachement.complete', true);
    }

    public function test_le_parent_cree_par_l_ecole_utilise_le_matricule_comme_mot_de_passe(): void
    {
        $eleve = $this->withToken($this->loginDirection())
            ->postJson('/api/v1/eleves', [
                'nom' => 'BOSSO',
                'prenoms' => 'Hinda',
                'sexe' => 'F',
                'date_naissance' => '2015-04-02',
                'matricule' => 'ELV-0000'.$this->compteur,
                'classe_id' => $this->classe->id,
                'tuteur_nom' => 'Awa DOSSOU',
                'tuteur_email' => 'awa.dossou@famille.bj',
                'tuteur_telephone' => '+229 97 00 00 00',
            ])
            ->assertCreated()
            ->json('data');

        // Première connexion : matricule de l'enfant, accès limité jusqu'au
        // changement de mot de passe. C'est le parcours que la fiche.parent
        // annonce aux familles.
        $reponse = $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'awa.dossou@famille.bj',
            'password' => $eleve['matricule'],
        ])->assertStatus(403);

        $this->assertTrue($reponse->json('doit_changer_mot_de_passe'));

        $this->withToken((string) $reponse->json('token'))
            ->postJson('/api/v1/auth/premiere-connexion', [
                'password' => 'motdepasse123',
                'password_confirmation' => 'motdepasse123',
            ])
            ->assertOk();

        $this->withToken((string) $reponse->json('token'))
            ->getJson('/api/v1/espace/enfants')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_un_parent_ne_voit_pas_un_enfant_d_une_autre_ecole(): void
    {
        $autreEcole = Etablissement::factory()->create(['code' => 'COL-AUTRE']);
        $autreAnnee = AnneeScolaire::factory()->create(['etablissement_id' => $autreEcole->id, 'active' => true]);
        Classe::factory()->create([
            'etablissement_id' => $autreEcole->id,
            'annee_scolaire_id' => $autreAnnee->id,
        ]);

        $monEnfant = $this->eleve('ELV-MIEN', null);
        $eleveEtranger = Eleve::factory()->create([
            'etablissement_id' => $autreEcole->id,
            'matricule' => 'ELV-AUTR',
        ]);

        $parent = User::factory()->create([
            'role' => Role::Parent,
            'etablissement_id' => $this->ecole->id,
        ]);
        $parent->eleves()->attach($monEnfant->id);

        $jeton = $this->login($parent);

        // Le lien existe, mais pas pour cet élève : la réponse doit être
        // indiscernable d'un identifiant inexistant.
        $this->withToken($jeton)
            ->getJson("/api/v1/espace/enfants/{$eleveEtranger->id}/bulletins")
            ->assertNotFound();

        $this->withToken($jeton)
            ->getJson("/api/v1/espace/enfants/{$monEnfant->id}/bulletins")
            ->assertOk();
    }

    public function test_un_parent_ne_peut_pas_rattacher_lui_meme_un_enfant(): void
    {
        $eleve = $this->eleve('ELV-00001', null);

        $parent = User::factory()->create([
            'role' => Role::Parent,
            'etablissement_id' => $this->ecole->id,
        ]);

        $jeton = $this->login($parent);

        // Connaître un matricule ne donne aucun droit : sinon n'importe quel
        // parent pourrait ouvrir le dossier de n'importe quel élève de l'école.
        $this->withToken($jeton)
            ->getJson("/api/v1/espace/enfants/{$eleve->id}/bulletins")
            ->assertNotFound();

        $this->withToken($jeton)
            ->getJson('/api/v1/espace/enfants')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    private function loginDirection(): string
    {
        $direction = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
        ]);

        return $this->login($direction);
    }

    private function login(User $user, string $password = 'password'): string
    {
        $reponse = $this->postJson('/api/v1/auth/login', [
            'identifiant' => $user->email,
            'password' => $password,
        ]);

        $reponse->assertOk();

        return (string) $reponse->json('token');
    }
}
