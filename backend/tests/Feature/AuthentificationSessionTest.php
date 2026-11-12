<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Authentification du SPA par cookie de session.
 *
 * Le frontend ne stocke plus de jeton : Sanctum ouvre une session pour les
 * requêtes dont l'en-tête Origin correspond à un domaine stateful, et le
 * navigateur reçoit un cookie HttpOnly. Les clients sans Origin — mobile,
 * scripts — conservent le jeton Bearer. Ces tests verrouillent les deux
 * chemins : si l'un régresse, l'autre doit continuer de fonctionner.
 */
class AuthentificationSessionTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGINE_SPA = 'http://localhost:5174';

    private function utilisateur(): User
    {
        return User::factory()->create([
            'role' => Role::Parent->value,
            'password' => 'password',
        ]);
    }

    /**
     * Rejoue le cookie de session posé par une réponse précédente.
     *
     * Le client de test Laravel ne conserve pas les cookies entre deux appels :
     * on récupère la valeur déjà chiffrée et on l'envoie telle quelle.
     */
    private function avecCookieDeSession(TestResponse $reponse): self
    {
        $cookie = $reponse->getCookie((string) config('session.cookie'));

        $this->assertNotNull($cookie, 'La connexion stateful doit poser un cookie de session.');

        return $this->withUnencryptedCookie((string) config('session.cookie'), $cookie->getValue());
    }

    public function test_connexion_du_spa_ouvre_une_session_sans_livrer_de_jeton(): void
    {
        $user = $this->utilisateur();

        $reponse = $this->withHeader('Origin', self::ORIGINE_SPA)
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $reponse
            ->assertOk()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('user.email', $user->email)
            ->assertCookie((string) config('session.cookie'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_le_cookie_de_session_suffit_pour_lire_le_profil(): void
    {
        $user = $this->utilisateur();

        $connexion = $this->withHeader('Origin', self::ORIGINE_SPA)
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $this->avecCookieDeSession($connexion)
            ->withHeader('Origin', self::ORIGINE_SPA)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_deconnexion_du_spa_ferme_la_session(): void
    {
        $user = $this->utilisateur();

        $connexion = $this->withHeader('Origin', self::ORIGINE_SPA)
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $this->avecCookieDeSession($connexion)
            ->withHeader('Origin', self::ORIGINE_SPA)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }

    public function test_le_mobile_sans_origine_recoit_un_jeton_et_pas_de_session(): void
    {
        $user = $this->utilisateur();

        $reponse = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $reponse
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['email', 'role']])
            ->assertCookieMissing((string) config('session.cookie'));

        $this->withToken((string) $reponse->json('token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_un_jeton_mobile_expire_apres_trente_jours(): void
    {
        $user = $this->utilisateur();

        $jeton = $user->createToken('mobile');
        $jeton->accessToken->forceFill(['created_at' => now()->subDays(31)])->save();

        $this->withToken($jeton->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_inscription_ecole_depuis_le_spa_ouvre_aussi_une_session(): void
    {
        Notification::fake();

        $reponse = $this->withHeader('Origin', self::ORIGINE_SPA)
            ->postJson('/api/v1/inscription-ecole', [
                'nom' => 'Collège Saint-Jean Bosco',
                'type' => 'public',
                'ville' => 'Cotonou',
                'adresse' => 'Rue des Pêches, Cadjèhoun',
                'telephone' => '+229 21 30 12 34',
                'directeur_nom' => 'Awa DOSSOU',
                'directeur_email' => 'awa.dossou@ecole.bj',
                'directeur_telephone' => '+229 97 12 34 56',
                'password' => 'motdepasse123',
                'password_confirmation' => 'motdepasse123',
            ]);

        $reponse
            ->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertCookie((string) config('session.cookie'));
    }
}
