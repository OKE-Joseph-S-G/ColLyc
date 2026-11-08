<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Niveau;
use App\Models\User;
use App\Notifications\CollycNotification;
use Database\Factories\EtablissementFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InscriptionsElevesNotificationsTest extends TestCase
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
        $reponse = $this->postJson('/api/v1/auth/login', [
            'email' => $this->admin->email,
            'password' => 'password',
        ]);
        $reponse->assertOk();

        return $reponse->json('token');
    }

    public function test_creation_eleve_avec_classe_le_rend_visible_dans_la_classe(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $classe = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);

        // Une autre école et la plateforme ne doivent rien recevoir : une
        // inscription ne concerne que l'établissement qui la saisit.
        $autreEcole = EtablissementFactory::new()->create();
        $directionAutreEcole = User::factory()->create([
            'role' => Role::Directeur->value,
            'etablissement_id' => $autreEcole->id,
        ]);
        $plateforme = User::factory()->create([
            'role' => Role::SuperAdmin->value,
            'etablissement_id' => null,
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/eleves', [
            'matricule' => '2025-001',
            'nom' => 'KOSSOU',
            'prenoms' => 'Bénédicte',
            'sexe' => 'F',
            'date_naissance' => '2011-04-12',
            'lieu_naissance' => 'Cotonou',
            'tuteur_nom' => 'M. Agossou',
            'tuteur_telephone' => '+229 97 00 00 00',
            'classe_id' => $classe->id,
        ]);

        $reponse->assertCreated()
            ->assertJsonPath('data.nom', 'KOSSOU')
            ->assertJsonPath('data.classe_nom', $classe->nom)
            ->assertJsonPath('data.classe_id', $classe->id);

        // L'inscription est bien créée pour l'année de la classe
        $this->assertDatabaseHas('inscriptions', [
            'eleve_id' => $reponse->json('data.id'),
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif->value,
        ]);

        // L'élève apparaît dans la liste des élèves de la classe
        $liste = $this->withToken($token)->getJson("/api/v1/classes/{$classe->id}/inscriptions")
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $liste);
        $this->assertSame('Bénédicte', $liste[0]['prenoms']);

        // La direction a reçu une notification
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->admin->id,
        ]);

        // Ni l'autre école ni la plateforme ne sont prévenues.
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $directionAutreEcole->id,
        ]);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $plateforme->id,
        ]);
    }

    public function test_creation_eleve_sans_classe_est_permise_sans_inscription(): void
    {
        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/eleves', [
            'matricule' => '2025-002',
            'nom' => 'ADJOVI',
            'prenoms' => 'Sébastien',
            'sexe' => 'M',
            'date_naissance' => '2010-01-09',
        ]);

        $reponse->assertCreated()->assertJsonPath('data.classe_nom', null);
        $this->assertDatabaseCount('inscriptions', 0);
    }

    public function test_index_filtre_les_eleves_par_classe_et_sexe(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $classeA = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);
        $classeB = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);

        $eleveA = Eleve::factory()->create(['sexe' => 'M']);
        $eleveB = Eleve::factory()->create(['sexe' => 'F']);

        Inscription::factory()->for($eleveA)->for($classeA)->create(['annee_scolaire_id' => $annee->id]);
        Inscription::factory()->for($eleveB)->for($classeB)->create(['annee_scolaire_id' => $annee->id]);

        $token = $this->login();

        $listeA = $this->withToken($token)->getJson('/api/v1/eleves?classe_id='.$classeA->id)
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $listeA);
        $this->assertSame($eleveA->id, $listeA[0]['id']);
        $this->assertSame($classeA->nom, $listeA[0]['classe_nom']);

        $filles = $this->withToken($token)->getJson('/api/v1/eleves?sexe=F')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $filles);
        $this->assertSame($eleveB->id, $filles[0]['id']);
    }

    public function test_api_notifications_liste_lecture_et_tout_lire(): void
    {
        $this->admin->notify(new CollycNotification(
            titre: 'Bulletins générés',
            message: '10 bulletins générés.',
            icone: 'file-text',
            type: 'succes',
        ));
        $this->admin->notify(new CollycNotification(
            titre: 'Nouvel élève inscrit',
            message: 'Kossi a rejoint la 6ème A.',
            icone: 'user-plus',
            type: 'succes',
        ));

        $token = $this->login();

        $compte = $this->withToken($token)->getJson('/api/v1/notifications/non-lues')
            ->assertOk()
            ->json('nombre');
        $this->assertSame(2, $compte);

        $notifications = $this->withToken($token)->getJson('/api/v1/notifications')
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $notifications);
        $this->assertFalse($notifications[0]['lue']);

        $inscription = collect($notifications)->firstWhere('titre', 'Nouvel élève inscrit');
        $this->assertNotNull($inscription);

        $id = $inscription['id'];

        $this->withToken($token)->postJson("/api/v1/notifications/{$id}/lue")->assertOk();

        $compteApres = $this->withToken($token)->getJson('/api/v1/notifications/non-lues')
            ->assertOk()
            ->json('nombre');
        $this->assertSame(1, $compteApres);

        $this->withToken($token)->postJson('/api/v1/notifications/lues-toutes')->assertOk();

        $compteFinal = $this->withToken($token)->getJson('/api/v1/notifications/non-lues')
            ->assertOk()
            ->json('nombre');
        $this->assertSame(0, $compteFinal);
    }

    public function test_utilisateur_ne_peut_pas_marquer_la_notification_dun_autre(): void
    {
        $autre = User::factory()->create(['role' => 'directeur']);
        $autre->notify(new CollycNotification(
            titre: 'Information',
            message: 'Réservée.',
            icone: 'bell',
            type: 'info',
        ));

        $token = $this->login();

        $id = $autre->notifications()->first()?->id;

        $this->withToken($token)->postJson("/api/v1/notifications/{$id}/lue")->assertNotFound();
    }

    public function test_eleve_mise_a_jour_archivage_et_suppression_definitive(): void
    {
        $token = $this->login();

        $creation = $this->withToken($token)->postJson('/api/v1/eleves', [
            'matricule' => '2025-010',
            'nom' => 'NONFO',
            'prenoms' => 'Eli',
            'sexe' => 'M',
            'date_naissance' => '2010-07-07',
        ])->assertCreated();

        $id = $creation->json('data.id');

        $this->withToken($token)->getJson("/api/v1/eleves/{$id}")
            ->assertOk()
            ->assertJsonPath('data.nom', 'NONFO');

        $this->withToken($token)->patchJson("/api/v1/eleves/{$id}", ['prenoms' => 'Eliott'])
            ->assertOk()
            ->assertJsonPath('data.prenoms', 'Eliott');
        $this->assertDatabaseHas('eleves', ['id' => $id, 'prenoms' => 'Eliott']);

        $this->withToken($token)->deleteJson("/api/v1/eleves/{$id}")->assertNoContent();
        $this->assertSoftDeleted('eleves', ['id' => $id]);

        $liste = $this->withToken($token)->getJson('/api/v1/eleves')->assertOk()->json('data');
        $this->assertFalse(in_array($id, array_column($liste, 'id'), true));

        $this->withToken($token)->getJson("/api/v1/eleves/{$id}")->assertNotFound();

        $this->withToken($token)->deleteJson("/api/v1/eleves/{$id}/definitif")->assertNoContent();
        $this->assertDatabaseMissing('eleves', ['id' => $id]);
    }
}
