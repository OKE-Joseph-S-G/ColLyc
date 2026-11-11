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
 * Matrice d'accès de l'API.
 *
 * Les autres tests vérifient qu'un rôle peut faire ce qu'il doit faire. Ce
 * fichier vérifie le contraire : ce qu'aucun rôle ne doit pouvoir faire. Une
 * autorisation accordée par erreur ne casse aucun écran, aucun test métier ;
 * elle ne se voit que si on la cherche. C'est le rôle de cette suite.
 *
 * Trois familles de contrôles :
 * - sans jeton, aucune route métier ne répond ;
 * - avec un jeton, chaque rôle reste dans son périmètre ;
 * - un parent ne lit que les enfants rattachés à son compte, même dans la
 *   même école, et ne peut pas élever son rôle depuis son profil.
 */
class SecuriteAccesTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private AnneeScolaire $annee;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['code' => 'COL-SECU']);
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
     * @return array<int, string>
     */
    private function routesProtegees(): array
    {
        return [
            '/api/v1/auth/me',
            '/api/v1/dashboard',
            '/api/v1/eleves',
            '/api/v1/notes/en-attente',
            '/api/v1/espace/enfants',
            '/api/v1/espace/palmares',
            '/api/v1/espace-comptable',
            '/api/v1/espace-prof/apercu',
            '/api/v1/comptes-ecole',
            '/api/v1/etablissement',
            '/api/v1/paiements',
        ];
    }

    private function utilisateur(Role $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'etablissement_id' => $this->ecole->id,
        ]);
    }

    private function jeton(User $user): string
    {
        return (string) $this->postJson('/api/v1/auth/login', [
            'identifiant' => $user->email,
            'password' => 'password',
        ])->assertOk()->json('token');
    }

    private function eleve(string $matricule): Eleve
    {
        return Eleve::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'matricule' => $matricule,
        ]);
    }

    // --------------------------------------------------------------- sans jeton

    public function test_sans_jeton_aucune_route_metier_ne_repond(): void
    {
        foreach ($this->routesProtegees() as $route) {
            $this->getJson($route)->assertUnauthorized();
        }
    }

    // ------------------------------------------------------------ mauvais role

    public function test_un_parent_n_atteint_aucun_ecran_de_gestion(): void
    {
        $parent = $this->utilisateur(Role::Parent);
        $jeton = $this->jeton($parent);

        $routesInterdites = [
            '/api/v1/eleves',
            '/api/v1/notes/en-attente',
            '/api/v1/comptes-ecole',
            '/api/v1/etablissement',
            '/api/v1/paiements',
            '/api/v1/espace-comptable',
            '/api/v1/espace-prof/apercu',
        ];

        foreach ($routesInterdites as $route) {
            $this->withToken($jeton)->getJson($route)->assertForbidden();
        }
    }

    public function test_les_personnels_n_atteignent_pas_l_espace_famille(): void
    {
        $roles = [Role::Directeur, Role::Censeur, Role::Comptable, Role::Enseignant, Role::Eleve];

        foreach ($roles as $role) {
            $jeton = $this->jeton($this->utilisateur($role));

            $this->withToken($jeton)->getJson('/api/v1/espace/enfants')->assertForbidden();
            $this->withToken($jeton)->getJson('/api/v1/espace/palmares')->assertForbidden();
        }
    }

    public function test_le_comptable_n_atteint_pas_les_ecrans_pedagogiques(): void
    {
        $jeton = $this->jeton($this->utilisateur(Role::Comptable));

        // La caisse lui est ouverte : le refus ne doit viser que la pédagogie.
        $this->withToken($jeton)->getJson('/api/v1/espace-comptable')->assertOk();
        $this->withToken($jeton)->getJson('/api/v1/dashboard')->assertForbidden();
        $this->withToken($jeton)->getJson('/api/v1/espace-prof/apercu')->assertForbidden();
        $this->withToken($jeton)->getJson('/api/v1/notes/en-attente')->assertForbidden();
    }

    public function test_la_plateforme_n_atteint_pas_les_donnees_d_une_ecole(): void
    {
        $jeton = $this->jeton($this->utilisateur(Role::SuperAdmin));

        $this->withToken($jeton)->getJson('/api/v1/eleves')->assertForbidden();
        $this->withToken($jeton)->getJson('/api/v1/espace/enfants')->assertForbidden();
        $this->withToken($jeton)->getJson('/api/v1/espace-comptable')->assertForbidden();
    }

    // -------------------------------------------------------------- cloisonnement

    public function test_un_parent_ne_lit_que_les_enfants_rattaches_a_son_compte(): void
    {
        $parent = $this->utilisateur(Role::Parent);
        $sien = $this->eleve('ELV-SECU-001');
        $autre = $this->eleve('ELV-SECU-002');
        $parent->eleves()->attach($sien);
        $this->eleve('ELV-SECU-003');

        $enfants = $this->withToken($this->jeton($parent))
            ->getJson('/api/v1/espace/enfants')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $enfants);
        $this->assertSame($sien->id, $enfants[0]['id']);
        $this->assertNotSame($autre->id, $enfants[0]['id']);
    }

    public function test_un_parent_ne_lit_pas_les_donnees_d_un_enfant_d_un_autre_parent(): void
    {
        $parent = $this->utilisateur(Role::Parent);
        $enfantDuParent = $this->eleve('ELV-SECU-010');
        $enfantDauteParent = $this->eleve('ELV-SECU-011');
        $parent->eleves()->attach($enfantDuParent);

        $jeton = $this->jeton($parent);
        $routes = [
            'bulletins',
            'frais',
            'alertes',
            'recap',
            'recap/pdf',
        ];

        foreach ($routes as $route) {
            // 404 et non 403 : répondre « interdit » confirmerait l'existence
            // de l'élève, ce qui est déjà une fuite d'information.
            $this->withToken($jeton)
                ->getJson("/api/v1/espace/enfants/{$enfantDauteParent->id}/{$route}")
                ->assertNotFound();
        }

        // Contrôle positif : le même appel sur son propre enfant ne fuit pas
        // par excès de zèle du contrôle d'accès.
        $this->withToken($jeton)
            ->getJson("/api/v1/espace/enfants/{$enfantDuParent->id}/alertes")
            ->assertOk();
    }

    public function test_un_parent_ne_lit_pas_les_donnees_d_une_autre_ecole(): void
    {
        $autreEcole = Etablissement::factory()->create(['code' => 'COL-SECU-B']);
        $enfantExterne = Eleve::factory()->create([
            'etablissement_id' => $autreEcole->id,
            'matricule' => 'ELV-SECU-020',
        ]);

        $parent = $this->utilisateur(Role::Parent);
        $parent->eleves()->attach($this->eleve('ELV-SECU-021'));

        $this->withToken($this->jeton($parent))
            ->getJson("/api/v1/espace/enfants/{$enfantExterne->id}/frais")
            ->assertNotFound();
    }

    // ---------------------------------------------------------- élévation de privilèges

    public function test_un_parent_ne_peut_pas_elever_son_role_depuis_son_profil(): void
    {
        $parent = $this->utilisateur(Role::Parent);

        $this->withToken($this->jeton($parent))
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Parent Curieux',
                'email' => $parent->email,
                'role' => Role::Directeur->value,
                'etablissement_id' => 999999,
            ])
            ->assertOk();

        $parent->refresh();

        $this->assertSame(Role::Parent, $parent->role);
        $this->assertSame($this->ecole->id, $parent->etablissement_id);
    }

    // ------------------------------------------------------------- fuites de secrets

    public function test_le_profil_ne_divulgue_jamais_le_mot_de_passe_ni_le_jeton(): void
    {
        $parent = $this->utilisateur(Role::Parent);

        $this->withToken($this->jeton($parent))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
    }

    // ------------------------------------------------------------------ anti-bruteforce

    public function test_le_login_est_limite_en_debit(): void
    {
        for ($tentative = 1; $tentative <= 10; $tentative++) {
            $this->postJson('/api/v1/auth/login', [
                'identifiant' => 'inconnu@collyc.bj',
                'password' => 'mauvais-'.$tentative,
            ])->assertStatus(422);
        }

        // La 11e tentative doit être coupée par le throttle, sinon un mot de
        // passe court se devine en quelques secondes.
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'inconnu@collyc.bj',
            'password' => 'mauvais-11',
        ])->assertStatus(429);
    }

    // ------------------------------------------------------- en-têtes de sécurité

    public function test_les_reponses_de_l_api_portent_les_entetes_de_securite(): void
    {
        // Réponse authentifiée : c'est celle qui transporte le plus de données.
        $parent = $this->utilisateur(Role::Parent);
        $reponse = $this->withToken($this->jeton($parent))->getJson('/api/v1/auth/me');

        $reponse->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertStringContainsString(
            'camera=()',
            (string) $reponse->headers->get('Permissions-Policy'),
        );

        // Le moteur PHP ne doit pas annoncer sa version : c'est le premier
        // renseignement que cherche un attaquant pour cibler un CVE.
        $this->assertFalse($reponse->headers->has('X-Powered-By'));
    }

    public function test_les_reponses_d_erreur_portent_aussi_les_entetes_de_securite(): void
    {
        // Un 401 est rendu par le middleware d'authentification, donc après
        // l'entrée dans le groupe : le contrôle doit tenir même sans jeton.
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        // Une URL inconnue n'entre dans aucun groupe de routes : sans ce cas,
        // la 404 continuerait d'annoncer la version de PHP (constat ZAP).
        $this->getJson('/api/v1/route-qui-n-existe-pas')
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }
}
