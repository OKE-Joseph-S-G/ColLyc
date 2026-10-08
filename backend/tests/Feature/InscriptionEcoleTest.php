<?php

namespace Tests\Feature;

use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Etablissement;
use App\Models\Niveau;
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ce que reçoit une école qui vient de s'inscrire.
 *
 * L'inscription est la seule opération de ColLyc qui crée un client depuis
 * l'extérieur : elle doit donc livrer une école prête à travailler — année
 * scolaire, trimestres, directeur connecté, essai qui expire — ou ne rien
 * laisser du tout. Une école à moitié créée ne se voit pas et ne se répare pas
 * toute seule.
 */
class InscriptionEcoleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $surcharge
     * @return array<string, mixed>
     */
    private function inscription(array $surcharge = []): array
    {
        return array_merge([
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
        ], $surcharge);
    }

    private function etablissement(string $code): Etablissement
    {
        return Etablissement::query()->where('code', $code)->sole();
    }

    /** Identifiant de l'année active, tel que l'école la découvre dans l'application. */
    private function anneeActiveDuDirecteur(string $jeton): int
    {
        return (int) $this->withToken($jeton)
            ->getJson('/api/v1/calendrier-scolaire')
            ->assertOk()
            ->json('data.annee.id');
    }

    public function test_une_inscription_cree_une_ecole_prete_a_travailler(): void
    {
        Notification::fake();

        $reponse = $this->postJson('/api/v1/inscription-ecole', $this->inscription())
            ->assertCreated()
            ->assertJsonPath('abonnement.acces_ecriture', true)
            ->assertJsonPath('abonnement.jours_essai_restants', 30);

        $code = (string) $reponse->json('etablissement.code');

        // Le code est renvoyé dans le corps ET dans le message : c'est par lui
        // qu'une école se fait reconnaître au téléphone et sur ses factures.
        $this->assertStringStartsWith('COL-', $code);
        $this->assertStringContainsString($code, (string) $reponse->json('message'));

        $etablissement = $this->etablissement($code);

        $this->assertSame(StatutEtablissement::EnAttente, $etablissement->statut);
        $this->assertSame(PlanColLyc::Decouverte, $etablissement->plan);
        $this->assertTrue($etablissement->essaiEnCours());
        $this->assertSame(now()->addDays(30)->toDateString(), $etablissement->essai_jusqua?->toDateString());
    }

    public function test_une_inscription_livre_une_annee_scolaire_avec_ses_trimestres(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/inscription-ecole', $this->inscription())->assertCreated();

        $etablissement = Etablissement::query()->sole();
        $annee = AnneeScolaire::query()->where('etablissement_id', $etablissement->id)->sole();

        $this->assertTrue($annee->active);
        $this->assertSame(config('calendrier.annee_scolaire.libelle'), $annee->libelle);

        // Une année sans trimestre actif ne produit aucun bulletin : le premier
        // trimestre doit donc être actif dès la première connexion.
        $trimestres = $annee->trimestres()->orderBy('numero')->get();

        $this->assertCount(3, $trimestres);
        $this->assertCount(1, $trimestres->where('actif', true));
        $this->assertSame(1, $trimestres->firstWhere('actif', true)?->numero);
    }

    public function test_le_directeur_recoit_un_compte_connecte_et_rattache_a_son_ecole(): void
    {
        Notification::fake();

        $jeton = $this->postJson('/api/v1/inscription-ecole', $this->inscription())
            ->assertCreated()
            ->json('token');

        // Une école livrée avec un compte déconnecté perdrait son premier client
        // entre l'écran de confirmation et la page de connexion.
        $this->withToken($jeton)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', Role::Directeur->value)
            ->assertJsonPath('data.abonnement.statut', StatutEtablissement::EnAttente->value);

        $utilisateur = User::query()->where('email', 'awa.dossou@ecole.bj')->sole();

        $this->assertNotNull($utilisateur->etablissement_id);
        $this->assertFalse($utilisateur->doit_changer_mot_de_passe);
    }

    public function test_le_nouveau_directeur_peut_creer_sa_premiere_classe(): void
    {
        Notification::fake();

        $niveau = Niveau::factory()->create();
        $reponse = $this->postJson('/api/v1/inscription-ecole', $this->inscription())->assertCreated();
        $jeton = (string) $reponse->json('token');

        // Le premier geste d'une direction. S'il échoue, l'inscription n'avait
        // rien livré de utilisable.
        $classe = $this->withToken($jeton)
            ->postJson('/api/v1/classes', [
                'nom' => '6e A',
                'niveau_id' => $niveau->id,
                'annee_scolaire_id' => $this->anneeActiveDuDirecteur($jeton),
            ])
            ->assertCreated()
            ->json('data');

        $this->assertSame(
            $this->etablissement((string) $reponse->json('etablissement.code'))->id,
            Classe::query()->whereKey($classe['id'])->sole()->etablissement_id,
        );
    }

    public function test_le_role_du_directeur_est_impose_et_non_choisi(): void
    {
        Notification::fake();

        $jeton = (string) $this->postJson('/api/v1/inscription-ecole', $this->inscription([
            // Une inscription qui choisirait son propre rôle offrirait un accès
            // administrateur à quiconque frappe la route.
            'role' => Role::SuperAdmin->value,
            'etablissement_id' => 999,
        ]))
            ->assertCreated()
            ->json('token');

        $this->withToken($jeton)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', Role::Directeur->value);

        // Et surtout : aucune route de pilotage n'est accessible.
        $this->withToken($jeton)
            ->getJson('/api/v1/plateforme/etablissements')
            ->assertForbidden();
    }

    public function test_un_email_deja_utilise_ne_laisse_aucune_ecole_orpheline(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'awa.dossou@ecole.bj', 'role' => Role::Directeur]);

        // La fabrique d'utilisateur crée déjà une école de scénario : on compte
        // ce qui existe avant, pas ce qui devrait manquer après.
        $ecolesAvant = Etablissement::query()->count();

        $this->postJson('/api/v1/inscription-ecole', $this->inscription())
            ->assertStatus(422)
            ->assertJsonValidationErrors('directeur_email');

        // Une école sans directeur ne sert à rien et n'apparaît dans aucun
        // tableau de bord : mieux vaut ne pas l'avoir créée.
        $this->assertSame($ecolesAvant, Etablissement::query()->count());
        $this->assertDatabaseCount('annee_scolaires', 0);
    }

    public function test_deux_ecoles_recoivent_des_codes_differents(): void
    {
        Notification::fake();

        $premier = $this->postJson('/api/v1/inscription-ecole', $this->inscription())
            ->assertCreated()
            ->json('etablissement.code');

        $second = $this->postJson('/api/v1/inscription-ecole', $this->inscription([
            'nom' => 'Lycée Jean Zera',
            'directeur_email' => 'pierre.kponsi@ecole.bj',
        ]))
            ->assertCreated()
            ->json('etablissement.code');

        $this->assertNotSame($premier, $second);
    }

    public function test_une_ecole_ne_voit_pas_les_donnees_d_une_autre_ecole(): void
    {
        Notification::fake();

        $jeton = (string) $this->postJson('/api/v1/inscription-ecole', $this->inscription())
            ->assertCreated()
            ->json('token');

        $autre = Etablissement::factory()->create(['code' => 'COL-AUTRE']);
        Classe::factory()->create(['etablissement_id' => $autre->id]);

        $this->withToken($jeton)
            ->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_le_directeur_est_prevenu_de_la_duree_de_son_essai(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/inscription-ecole', $this->inscription())->assertCreated();

        $utilisateur = User::query()->where('email', 'awa.dossou@ecole.bj')->sole();

        // Sans ce message, le premier jour où l'école ne peut plus saisir, elle
        // appelle le support au lieu de commander un abonnement.
        Notification::assertSentTo(
            $utilisateur,
            CollycNotification::class,
            fn (CollycNotification $notification): bool => $notification->type === 'succes'
                && str_contains($notification->message, '30 jours'),
        );
    }
}
