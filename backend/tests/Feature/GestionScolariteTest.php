<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\AlerteEnvoyee;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\ConfigSms;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GestionScolariteTest extends TestCase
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

        return $reponse->json('token');
    }

    private function classe(string $nom): Classe
    {
        $annee = AnneeScolaire::factory()->create();

        return Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => $nom, 'annee_scolaire_id' => $annee->id]);
    }

    private function inscrire(Eleve $eleve, Classe $classe): Inscription
    {
        return Inscription::factory()
            ->for($eleve)
            ->for($classe)
            ->create(['annee_scolaire_id' => $classe->annee_scolaire_id]);
    }

    public function test_modifier_une_classe(): void
    {
        $classe = $this->classe('5ème A');
        $token = $this->login();

        $reponse = $this->withToken($token)->putJson("/api/v1/classes/{$classe->id}", [
            'nom' => '5ème B',
            'effectif_max' => 45,
        ]);

        $reponse->assertOk()->assertJsonPath('data.nom', '5ème B');
        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'nom' => '5ème B', 'effectif_max' => 45]);
    }

    public function test_une_direction_ne_peut_pas_creer_une_classe_dans_un_autre_etablissement(): void
    {
        $direction = User::factory()->create([
            'role' => 'directeur',
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ]);
        $etablissementEtranger = Etablissement::factory()->create();
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();

        $reponse = $this->actingAs($direction)->postJson('/api/v1/classes', [
            'nom' => '6ème Z',
            'niveau_id' => $niveau->id,
            'etablissement_id' => $etablissementEtranger->id,
            'annee_scolaire_id' => $annee->id,
        ]);

        $reponse->assertCreated();

        $this->assertDatabaseHas('classes', [
            'nom' => '6ème Z',
            'etablissement_id' => $direction->etablissement_id,
        ]);
        $this->assertDatabaseMissing('classes', [
            'nom' => '6ème Z',
            'etablissement_id' => $etablissementEtranger->id,
        ]);
    }

    public function test_une_direction_ne_peut_pas_deplacer_une_classe_hors_de_son_etablissement(): void
    {
        $direction = User::factory()->create([
            'role' => 'directeur',
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ]);
        $classeEtrangere = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(Etablissement::factory())
            ->create(['nom' => '5ème A', 'annee_scolaire_id' => AnneeScolaire::factory()->create()->id]);

        $this->actingAs($direction)->putJson("/api/v1/classes/{$classeEtrangere->id}", [
            'etablissement_id' => $direction->etablissement_id,
        ])->assertNotFound();

        $this->assertDatabaseHas('classes', [
            'id' => $classeEtrangere->id,
            'etablissement_id' => $classeEtrangere->etablissement_id,
        ]);
    }

    public function test_une_direction_ne_peut_pas_modifier_une_classe_d_une_autre_etablissement(): void
    {
        $direction = User::factory()->create([
            'role' => 'directeur',
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ]);
        $classeEtrangere = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(Etablissement::factory())
            ->create(['nom' => '4ème A', 'annee_scolaire_id' => AnneeScolaire::factory()->create()->id]);

        // 404 et non 403 : la classe est hors périmètre, donc invisible. Répondre
        // « interdit » confirmerait au directeur qu'elle existe ailleurs.
        $this->actingAs($direction)->putJson("/api/v1/classes/{$classeEtrangere->id}", [
            'nom' => '4ème B',
        ])->assertNotFound();

        $this->assertDatabaseHas('classes', ['id' => $classeEtrangere->id, 'nom' => '4ème A']);
    }

    public function test_la_direction_ne_peut_pas_gerer_la_classe_d_une_autre_ecole(): void
    {
        // Le compte de direction appartient à une école : il ne gère que ses
        // classes. L'administration plateforme ne les gère pas non plus, elle
        // supervise par des compteurs. Personne, dans ColLyc, n'a de compte
        // capable d'écrire dans le dossier d'un autre collège.
        $autre = Etablissement::factory()->create();
        $classe = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for($autre)
            ->create([
                'nom' => '3ème A',
                'annee_scolaire_id' => AnneeScolaire::factory()->create(['etablissement_id' => $autre->id])->id,
            ]);

        // 404 et non 403 pour la direction : la classe n'existe pas dans son
        // périmètre, et confirmer qu'elle existe ailleurs serait déjà une fuite.
        $this->withToken($this->login())
            ->putJson("/api/v1/classes/{$classe->id}", ['nom' => '3ème B'])
            ->assertNotFound();

        // 403 pour l'administration plateforme : elle n'est pas dans le périmètre
        // de cette école, mais elle n'est pas censée rien ignorer de son parc.
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin]);
        Auth::forgetGuards();

        $this->actingAs($plateforme)
            ->putJson("/api/v1/classes/{$classe->id}", ['nom' => '3ème B'])
            ->assertForbidden();

        $this->assertDatabaseHas('classes', [
            'id' => $classe->id,
            'nom' => '3ème A',
            'etablissement_id' => $autre->id,
        ]);
    }

    public function test_supprimer_une_classe_vide(): void
    {
        $classe = $this->classe('6ème A');
        $token = $this->login();

        $this->withToken($token)->deleteJson("/api/v1/classes/{$classe->id}")->assertNoContent();
        $this->assertDatabaseMissing('classes', ['id' => $classe->id]);
    }

    public function test_impossible_de_supprimer_une_classe_avec_eleves(): void
    {
        $classe = $this->classe('6ème B');
        $eleve = Eleve::factory()->create();
        $this->inscrire($eleve, $classe);
        $token = $this->login();

        $this->withToken($token)->deleteJson("/api/v1/classes/{$classe->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', function (string $message): bool {
                return str_contains($message, 'scrit');
            });
        $this->assertDatabaseHas('classes', ['id' => $classe->id]);
    }

    public function test_changement_de_classe_en_cours_dannee(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $classeA = Classe::factory()->for(Niveau::factory()->create())->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '6ème A', 'annee_scolaire_id' => $annee->id]);
        $classeB = Classe::factory()->for(Niveau::factory()->create())->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '6ème B', 'annee_scolaire_id' => $annee->id]);
        $eleve = Eleve::factory()->create();
        $inscription = $this->inscrire($eleve, $classeA);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson("/api/v1/eleves/{$eleve->id}/changer-classe", [
            'classe_id' => $classeB->id,
        ]);

        $reponse->assertOk()->assertJsonPath('data.classe_nom', $classeB->nom);

        $this->assertDatabaseHas('inscriptions', [
            'id' => $inscription->id,
            'classe_id' => $classeB->id,
            'statut' => StatutInscription::Actif->value,
        ]);
    }

    public function test_restauration_dun_eleve_archive(): void
    {
        $eleve = Eleve::factory()->create();
        $eleve->delete();

        $token = $this->login();

        $corbeille = $this->withToken($token)->getJson('/api/v1/eleves/archives')->assertOk()->json('data');
        $this->assertCount(1, $corbeille);
        $this->assertSame($eleve->id, $corbeille[0]['id']);

        $this->withToken($token)->postJson("/api/v1/eleves/{$eleve->id}/restaurer")->assertNoContent();
        $this->assertNotSoftDeleted('eleves', ['id' => $eleve->id]);
    }

    public function test_import_notes_csv(): void
    {
        $classeMatiere = ClasseMatiere::factory()->for($this->classe('4ème A'))->create();
        $evaluation = Evaluation::factory()->for($classeMatiere)->create(['note_max' => 20]);

        $eleveA = Eleve::factory()->create(['matricule' => 'IMP-001', 'prenoms' => 'Alain', 'nom' => 'ADJOVI']);
        $eleveB = Eleve::factory()->create(['matricule' => 'IMP-002', 'prenoms' => 'Bella', 'nom' => 'BADOU']);
        $this->inscrire($eleveA, $classeMatiere->classe);
        $this->inscrire($eleveB, $classeMatiere->classe);

        $csv = "matricule;valeur\nIMP-001;15,5\nIMP-002;A\nINCONNU;12\n";

        $token = $this->login();

        $reponse = $this->withToken($token)
            ->post("/api/v1/evaluations/{$evaluation->id}/notes/import", [
                'fichier' => UploadedFile::fake()->createWithContent('notes.csv', $csv),
            ])
            ->assertOk()
            ->json();

        $this->assertSame(1, $reponse['importees']);
        $this->assertSame(1, $reponse['absents']);
        $this->assertCount(1, $reponse['ignores']);

        $this->assertDatabaseHas('notes', ['valeur' => 15.5, 'absent' => false]);
        $this->assertDatabaseHas('notes', ['valeur' => null, 'absent' => true]);
    }

    public function test_frais_paiement_et_impayes(): void
    {
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $classe = $this->classe('3ème A');
        $classe->update(['annee_scolaire_id' => $annee->id]);
        $eleve = Eleve::factory()->create();
        $this->inscrire($eleve, $classe);

        $token = $this->login();

        $frais = $this->withToken($token)->postJson('/api/v1/frais', [
            'libelle' => 'Frais annuels',
            'montant' => 50000,
            'annee_scolaire_id' => $annee->id,
        ])->assertCreated()->json('data');

        $this->assertDatabaseHas('frais', ['id' => $frais['id'], 'montant' => 50000]);

        $paiement = $this->withToken($token)->postJson('/api/v1/paiements', [
            'eleve_id' => $eleve->id,
            'frais_id' => $frais['id'],
            'montant' => 30000,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'especes',
        ])->assertCreated()->json('data');

        $this->assertNotNull($paiement['recu_numero']);
        $this->assertDatabaseHas('paiements', ['id' => $paiement['id'], 'montant' => 30000]);

        $this->withToken($token)->postJson('/api/v1/paiements', [
            'eleve_id' => $eleve->id,
            'frais_id' => $frais['id'],
            'montant' => 25000,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'mobile_money',
        ])->assertUnprocessable();

        $impayes = $this->withToken($token)->getJson("/api/v1/paiements/impayes?annee_scolaire_id={$annee->id}&classe_id={$classe->id}")
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $impayes);
        $this->assertSame(50000, $impayes[0]['total_frais']);
        $this->assertSame(30000, $impayes[0]['paye']);
        $this->assertSame(20000, $impayes[0]['restant']);
        $this->assertSame($classe->nom, $impayes[0]['classe']);
    }

    public function test_impayes_agrege_en_une_requete_sans_boucle(): void
    {
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $classe = $this->classe('3ème B');
        $classe->update(['annee_scolaire_id' => $annee->id]);
        Frais::factory()->create(['annee_scolaire_id' => $annee->id, 'montant' => 50000]);

        $this->inscrire(Eleve::factory()->create(), $classe);

        $token = $this->login();

        // Requête d'échauffement (jeton / middleware) hors mesure.
        $this->withToken($token)->getJson("/api/v1/paiements/impayes?annee_scolaire_id={$annee->id}")->assertOk();

        $compterRequetes = function () use ($annee, $token): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->withToken($token)
                ->getJson("/api/v1/paiements/impayes?annee_scolaire_id={$annee->id}")
                ->assertOk();

            $nombre = $this->requetesMetier();
            DB::disableQueryLog();

            return $nombre;
        };

        $requetesAvecUnEleve = $compterRequetes();

        // Cinq élèves supplémentaires : le nombre de requêtes doit rester constant.
        foreach (range(1, 5) as $index) {
            $this->inscrire(Eleve::factory()->create(), $classe);
        }

        $this->assertSame($requetesAvecUnEleve, $compterRequetes());
    }

    /**
     * Requêtes déclenchées par la fonctionnalité, hors authentification.
     *
     * Sanctum résout le porteur du jeton, puis le scope d'établissement recharge
     * parfois le même utilisateur : ce coût est identique à chaque requête et ne
     * dit rien du nombre de requêtes dues aux données.
     */
    private function requetesMetier(): int
    {
        return count(array_filter(
            DB::getQueryLog(),
            static fn (array $requete): bool => ! str_contains($requete['query'], 'personal_access_tokens')
                && ! str_starts_with($requete['query'], 'select * from `users` where `users`.`id` = ?'),
        ));
    }

    public function test_communication_email_aux_tuteurs(): void
    {
        Mail::fake();

        $eleve = Eleve::factory()->create([
            'prenoms' => 'Kossi',
            'nom' => 'MENSAH',
            'tuteur_nom' => 'M. Mensah',
            'tuteur_email' => 'tuteur@example.com',
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'email',
            'sujet' => 'Convocation',
            'contenu' => 'Un conseil de classe est prévu jeudi.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        $this->assertSame('envoye', $reponse->json('data.statut'));
        $this->assertDatabaseHas('messages', ['canal' => 'email', 'destinataires_count' => 1]);
        Mail::assertSentCount(1);

        $liste = $this->withToken($token)->getJson('/api/v1/communications')->assertOk()->json('data');
        $this->assertCount(1, $liste);
    }

    public function test_communication_email_sans_tuteur_email(): void
    {
        Mail::fake();

        $eleve = Eleve::factory()->create([
            'prenoms' => 'Kossi',
            'nom' => 'MENSAH',
            'tuteur_nom' => 'M. Mensah',
            'tuteur_email' => null,
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'email',
            'sujet' => 'Convocation',
            'contenu' => 'Un conseil de classe est prévu jeudi.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        $this->assertSame('aucun_destinataire_email', $reponse->json('data.statut'));
        Mail::assertNothingSent();
    }

    public function test_communication_sms_aux_tuteurs(): void
    {
        config(['services.sms.driver' => 'onoff']);
        config(['services.sms.onoff.token' => 'jeton-test']);
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $eleve = Eleve::factory()->create([
            'prenoms' => 'Kossi',
            'nom' => 'MENSAH',
            'tuteur_nom' => 'M. Mensah',
            'tuteur_telephone' => '+22997000000',
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'sms',
            'sujet' => '',
            'contenu' => 'Bonjour, les bulletins sont disponibles.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        $this->assertSame('envoye', $reponse->json('data.statut'));
        Http::assertSent(fn ($requete) => str_contains($requete->url(), '/v1/sms'));
    }

    public function test_communication_sms_via_sms_partner_benin(): void
    {
        config(['services.sms.driver' => 'smspartner']);
        config(['services.sms.smspartner.api_key' => 'cle-smspartner-test']);
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $eleve = Eleve::factory()->create([
            'prenoms' => 'Kossi',
            'nom' => 'MENSAH',
            'tuteur_nom' => 'M. Mensah',
            'tuteur_telephone' => '0159885734',
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'sms',
            'sujet' => '',
            'contenu' => 'Bonjour, les bulletins sont disponibles.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        $this->assertSame('envoye', $reponse->json('data.statut'));
        Http::assertSent(function ($requete) {
            return str_contains($requete->url(), 'api.smspartner.fr')
                && $requete['apiKey'] === 'cle-smspartner-test'
                && $requete['phoneNumbers'] === '+22959885734'
                && $requete['sender'] === 'ColLyc';
        });
    }

    public function test_communication_sms_sans_token_routesms(): void
    {
        config(['services.sms.driver' => 'routesms']);
        config(['services.sms.routesms.token' => null]);

        $eleve = Eleve::factory()->create([
            'nom' => 'MENSAH',
            'tuteur_telephone' => '+22997000000',
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'sms',
            'sujet' => '',
            'contenu' => 'Bonjour, les bulletins sont disponibles.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        $this->assertSame('erreur', $reponse->json('data.statut'));
        Http::assertNothingSent();
    }

    public function test_communication_sms_sans_telephone_tuteur(): void
    {
        config(['services.sms.driver' => 'onoff']);

        $eleve = Eleve::factory()->create([
            'nom' => 'MENSAH',
            'tuteur_telephone' => null,
        ]);

        $token = $this->login();

        $reponse = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'sms',
            'sujet' => '',
            'contenu' => 'Bonjour, les bulletins sont disponibles.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        $this->assertSame('aucun_destinataire_sms', $reponse->json('data.statut'));
    }

    public function test_flux_complet_de_demande_et_attribution_de_credits_sms(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);
        Http::clearResolvedInstances();
        app()->forgetInstance('illuminate.http.client.factory');

        $token = $this->login();

        // L'école règle son fournisseur : ni le prix du SMS ni son solde ne
        // sortent de ses mains.
        $config = $this->withToken($token)->putJson('/api/v1/sms/configuration', [
            'driver' => 'smspartner',
            'sender' => 'ColLyc',
            'smspartner_api_key' => 'cle-smspartner-test',
        ])->assertOk()->json('data');

        $this->assertSame(0, $config['prix_unitaire_fcfa']);

        // Sans tarif, la demande n'a aucun sens : 5000 FCFA de quoi ?
        $this->withToken($token)->postJson('/api/v1/sms/rechargements', [
            'montant_fcfa' => 5000,
        ])->assertUnprocessable()->assertJsonPath('code', 'tarif_absent');

        $plateforme = User::factory()->create([
            'role' => Role::SuperAdmin->value,
            'etablissement_id' => null,
        ]);
        $tokenPlateforme = $this->postJson('/api/v1/auth/login', [
            'email' => $plateforme->email,
            'password' => 'password',
        ])->json('token');

        Auth::forgetGuards();
        $this->withToken($tokenPlateforme)
            ->putJson("/api/v1/plateforme/sms/ecoles/{$this->admin->etablissement_id}/tarif", [
                'prix_unitaire_fcfa' => 25,
            ])
            ->assertOk();

        // Le directeur verse sur un compte ColLyc, puis déclare l'opération.
        Auth::forgetGuards();
        $recharge = $this->withToken($token)->postJson('/api/v1/sms/rechargements', [
            'montant_fcfa' => 5000,
            'reference_versement' => 'OM-2610-7788',
        ])->assertCreated()->json('data');

        // 5000 / 25, sans commission : le montant achète des SMS, pas un bonus.
        $this->assertSame(200, $recharge['quantite_sms']);
        $this->assertSame('en_attente', $recharge['statut']);
        $this->assertSame('OM-2610-7788', $recharge['reference_versement']);
        $this->assertDatabaseHas('sms_rechargements', [
            'id' => $recharge['id'],
            'statut' => 'en_attente',
        ]);
        $this->assertDatabaseCount('notifications', 1);

        // Une direction déclare, elle ne crédite pas : c'est la plateforme qui
        // regarde l'Orange Money avant d'ouvrir les SMS.
        $this->withToken($token)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$recharge['id']}/activer")
            ->assertForbidden();

        $credit = $this->withToken($tokenPlateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$recharge['id']}/activer")
            ->assertOk()
            ->assertJsonPath('solde_sms', 200)
            ->assertJsonPath('data.statut', 'traitee');

        $this->assertSame(200, $credit->json('solde_sms'));
        $this->assertDatabaseHas('config_sms', [
            'etablissement_id' => $this->admin->etablissement_id,
            'solde_sms' => 200,
        ]);
        $this->assertDatabaseHas('sms_rechargements', [
            'id' => $recharge['id'],
            'statut' => 'traitee',
            'traite_par_id' => $plateforme->id,
        ]);

        // Un deuxième appui ne crédite pas deux fois le même versement.
        $this->withToken($tokenPlateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$recharge['id']}/activer")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'demande_deja_traitee');

        $this->assertDatabaseHas('config_sms', [
            'etablissement_id' => $this->admin->etablissement_id,
            'solde_sms' => 200,
        ]);

        // ColLyc a été prévenu de la demande, la direction de l'attribution.
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_configuration_sms_affiche_le_tarif_et_masque_les_jetons(): void
    {
        config(['services.sms.driver' => 'smspartner']);
        Http::clearResolvedInstances();
        app()->forgetInstance('illuminate.http.client.factory');

        $token = $this->login();

        $this->withToken($token)->putJson('/api/v1/sms/configuration', [
            'driver' => 'smspartner',
            'sender' => 'ColLyc',
            'smspartner_api_key' => 'cle-smspartner-test',
        ])->assertOk();

        // Le tarif vient de la plateforme : c'est elle qui dit ce que vaut un SMS.
        $plateforme = User::factory()->create([
            'role' => Role::SuperAdmin->value,
            'etablissement_id' => null,
        ]);
        $tokenPlateforme = $this->postJson('/api/v1/auth/login', [
            'email' => $plateforme->email,
            'password' => 'password',
        ])->json('token');

        Auth::forgetGuards();
        $this->withToken($tokenPlateforme)
            ->putJson("/api/v1/plateforme/sms/ecoles/{$this->admin->etablissement_id}/tarif", [
                'prix_unitaire_fcfa' => 25,
            ])
            ->assertOk();

        // Un parent lit la configuration : prix et solde sont publics (c'est
        // l'école qui annonce ce que coûte un SMS), la clé du fournisseur ne
        // l'est jamais — et une famille ne déclare aucun versement.
        $parent = User::factory()->create(['role' => 'parent']);
        $reponse = $this->postJson('/api/v1/auth/login', [
            'email' => $parent->email,
            'password' => 'password',
        ]);
        $parentToken = $reponse->json('token');

        // Le garde Sanctum est partagé entre les requêtes d'un même test : on le vide
        // pour que la requête suivante s'authentifie réellement en tant que parent.
        Auth::forgetGuards();

        $configVisible = $this->withToken($parentToken)->getJson('/api/v1/sms/configuration')->assertOk()->json('data');
        $this->assertSame(25, $configVisible['prix_unitaire_fcfa']);
        $this->assertSame('', $configVisible['smspartner_api_key']);
        $this->assertSame('', $configVisible['onoff_token']);

        $this->withToken($parentToken)->postJson('/api/v1/sms/rechargements', [
            'montant_fcfa' => 3000,
        ])->assertForbidden();

        // La direction, elle, voit les jetons du fournisseur qu'elle a choisi.
        Auth::forgetGuards();
        $configDirection = $this->withToken($token)->getJson('/api/v1/sms/configuration')->assertOk()->json('data');
        $this->assertSame('cle-smspartner-test', $configDirection['smspartner_api_key']);
        $this->assertSame(25, $configDirection['prix_unitaire_fcfa']);
    }

    public function test_envoi_sms_verifie_le_solde_base(): void
    {
        config(['services.sms.driver' => 'smspartner']);
        Http::clearResolvedInstances();
        app()->forgetInstance('illuminate.http.client.factory');

        $token = $this->login();

        $configId = $this->withToken($token)->putJson('/api/v1/sms/configuration', [
            'driver' => 'smspartner',
            'sender' => 'ColLyc',
            'smspartner_api_key' => 'cle-smspartner-test',
        ])->assertOk()->json('data.id');

        $eleve = Eleve::factory()->create([
            'nom' => 'MENSAH',
            'tuteur_telephone' => '+22997000000',
        ]);

        $envoi = $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'sms',
            'sujet' => '',
            'contenu' => 'Bonjour, les bulletins sont disponibles.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated();

        // solde = 0 → envoi refusé sans consulter le fournisseur
        $this->assertSame('erreur', $envoi->json('data.statut'));
        Http::assertNothingSent();

        // Le solde ne se règle pas dans le formulaire de l'école : il arrive
        // après un versement vérifié par la plateforme. Le test le pose en
        // base, comme le ferait une attribution.
        ConfigSms::query()->whereKey($configId)->update(['solde_sms' => 3]);

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $this->withToken($token)->postJson('/api/v1/communications/envoyer', [
            'canal' => 'sms',
            'sujet' => '',
            'contenu' => 'Bonjour, les bulletins sont disponibles.',
            'eleve_ids' => [$eleve->id],
        ])->assertCreated()->assertJsonPath('data.statut', 'envoye');

        Http::assertSent(fn ($requete) => str_contains($requete->url(), 'api.smspartner.fr'));
        $this->assertDatabaseHas('config_sms', ['id' => $configId, 'solde_sms' => 2]);
    }

    public function test_alertes_ia_configuration_et_execution(): void
    {
        config(['services.sms.driver' => 'log']);

        $annee = AnneeScolaire::factory()->create(['active' => true, 'libelle' => '2025-2026']);
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1, 'actif' => true]);
        $classe = $this->classe('6ème A');
        $classe->update(['annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create();
        $cm = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => 1,
        ]);
        $eleve = Eleve::factory()->create(['nom' => 'DOSSOU', 'prenoms' => '', 'tuteur_telephone' => '+22997000000']);
        $inscription = $this->inscrire($eleve, $classe);
        $inscription->update(['annee_scolaire_id' => $annee->id]);
        $evaluation = Evaluation::factory()->create([
            'classe_matiere_id' => $cm->id,
            'trimestre_id' => $trimestre->id,
        ]);
        Note::query()->create([
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscription->id,
            'valeur' => 6.5,
            'absent' => false,
        ]);

        $token = $this->login();

        $config = $this->withToken($token)->getJson('/api/v1/alertes/configuration')->assertOk()->json('data');
        $this->assertFalse($config['actif']);

        // Désactivée : rien n'est envoyé.
        $initial = $this->withToken($token)->postJson('/api/v1/alertes/executer')->assertOk()->json('data');
        $this->assertSame(0, $initial['envoyees']);

        $this->withToken($token)->putJson('/api/v1/alertes/configuration', [
            'seuil_moyenne' => 10,
            'seuil_conduite' => 8,
            'seuil_absences' => 3,
            'notifier_absences' => true,
            'notifier_decrochage' => true,
            'canal' => 'sms',
            'actif' => true,
        ])->assertOk();

        $execution = $this->withToken($token)->postJson('/api/v1/alertes/executer')->assertOk()->json('data');
        $this->assertSame(1, $execution['envoyees']);
        $this->assertDatabaseHas('alertes_envoyees', [
            'eleve_id' => $eleve->id,
            'type' => 'moyenne',
            'periode' => '2025-2026-T1',
        ]);
        $this->assertDatabaseHas('messages', ['canal' => 'sms', 'statut' => 'envoye']);

        // Dé-duplication : une 2e exécution ne renvoie pas la même alerte.
        $seconde = $this->withToken($token)->postJson('/api/v1/alertes/executer')->assertOk()->json('data');
        $this->assertSame(0, $seconde['envoyees']);
        $this->assertCount(1, AlerteEnvoyee::query()->where('eleve_id', $eleve->id)->get());

        $historique = $this->withToken($token)->getJson('/api/v1/alertes/historique')->assertOk()->json('data');
        $this->assertCount(1, $historique);
        $this->assertSame('DOSSOU', $historique[0]['eleve']);
    }

    public function test_deliberation_avec_decisions(): void
    {
        $classe = $this->classe('3ème A');
        $trimestre = Trimestre::factory()->for($classe->anneeScolaire)->create(['numero' => 1]);
        $etablissement = EtablissementFactory::etablissementDuScenario();

        $eleveAdmis = Eleve::factory()->create(['matricule' => 'DEL-001']);
        $eleveRedouble = Eleve::factory()->create(['matricule' => 'DEL-002']);
        $eleveReoriente = Eleve::factory()->create(['matricule' => 'DEL-003']);

        $lignes = [
            [$eleveAdmis, 12.5],
            [$eleveRedouble, 9.2],
            [$eleveReoriente, 6.2],
        ];

        foreach ($lignes as [$eleve, $moyenne]) {
            $inscription = $this->inscrire($eleve, $classe);
            Bulletin::query()->create([
                'inscription_id' => $inscription->id,
                'trimestre_id' => $trimestre->id,
                'moyenne_generale' => $moyenne,
                'rang' => 1,
                'effectif_classe' => 3,
            ]);
        }

        $token = $this->login();

        $reponse = $this->withToken($token)->getJson("/api/v1/classes/{$classe->id}/deliberation?trimestre_id={$trimestre->id}")
            ->assertOk()
            ->json();

        $this->assertCount(3, $reponse['data']);
        $this->assertSame(1, $reponse['comptes']['admis']);
        $this->assertSame(1, $reponse['comptes']['redouble']);
        $this->assertSame(1, $reponse['comptes']['reoriente']);

        $decisions = collect($reponse['data'])->pluck('decision')->all();
        $this->assertContains('admis', $decisions);
        $this->assertContains('redouble', $decisions);
        $this->assertContains('reoriente', $decisions);
    }

    public function test_orchestrateur_liste_les_coefficients_par_niveau(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create(['nom' => '6ème', 'ordre' => 6]);
        $classe = Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '6ème A', 'annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $niveau->matieres()->attach($matiere, [
            'coefficient' => 2,
            'nb_interros_prevus' => 2,
            'nb_devoirs_prevus' => 2,
        ]);
        ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => 2,
        ]);

        $reponse = $this->withToken($this->login())->getJson('/api/v1/orchestrateur')
            ->assertOk()
            ->json();

        $sixieme = collect($reponse['niveaux'])->firstWhere('id', $niveau->id);
        $this->assertNotNull($sixieme);
        $this->assertSame(['6ème A'], $sixieme['classes']);
        $this->assertSame('Français', $sixieme['matieres'][0]['nom']);
        $this->assertSame(2, $sixieme['matieres'][0]['coefficient']);
    }

    public function test_modifier_un_coefficient_propage_aux_classes_du_niveau(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();
        $classe = Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create();
        $niveau->matieres()->attach($matiere, [
            'coefficient' => 1,
            'nb_interros_prevus' => 2,
            'nb_devoirs_prevus' => 2,
        ]);
        $cm = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => 1,
        ]);

        $this->withToken($this->login())
            ->putJson("/api/v1/orchestrateur/niveaux/{$niveau->id}/matieres/{$matiere->id}", ['coefficient' => 5])
            ->assertOk()
            ->assertJsonPath('data.coefficient', 5);

        $this->assertDatabaseHas('matiere_niveau', [
            'matiere_id' => $matiere->id,
            'niveau_id' => $niveau->id,
            'coefficient' => 5,
        ]);
        $this->assertDatabaseHas('classe_matieres', ['id' => $cm->id, 'coefficient' => 5]);
    }

    public function test_ajouter_une_nouvelle_matiere_a_un_niveau(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();
        $classe = Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);

        $this->withToken($this->login())
            ->postJson("/api/v1/orchestrateur/niveaux/{$niveau->id}/matieres", [
                'nom' => 'Physique-Chimie',
                'abreviation' => 'PCT',
                'coefficient' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nom', 'Physique-Chimie')
            ->assertJsonPath('data.coefficient', 2);

        $this->assertDatabaseHas('matieres', ['code' => 'PCT', 'nom' => 'Physique-Chimie']);
        $this->assertDatabaseHas('matiere_niveau', ['niveau_id' => $niveau->id, 'coefficient' => 2]);
        $this->assertDatabaseHas('classe_matieres', ['classe_id' => $classe->id, 'coefficient' => 2]);
    }

    public function test_ajouter_une_matiere_existante_a_un_niveau(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();
        $classe = Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create(['code' => 'LV2']);

        $this->withToken($this->login())
            ->postJson("/api/v1/orchestrateur/niveaux/{$niveau->id}/matieres", [
                'matiere_id' => $matiere->id,
                'coefficient' => 3,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('matiere_niveau', ['niveau_id' => $niveau->id, 'matiere_id' => $matiere->id, 'coefficient' => 3]);
        $this->assertDatabaseHas('classe_matieres', ['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);
    }

    public function test_retirer_une_matiere_d_un_niveau(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();
        $classe = Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create();
        $niveau->matieres()->attach($matiere, [
            'coefficient' => 2,
            'nb_interros_prevus' => 2,
            'nb_devoirs_prevus' => 2,
        ]);
        ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => 2,
        ]);

        $this->withToken($this->login())
            ->deleteJson("/api/v1/orchestrateur/niveaux/{$niveau->id}/matieres/{$matiere->id}")
            ->assertOk();

        $this->assertDatabaseMissing('matiere_niveau', ['niveau_id' => $niveau->id, 'matiere_id' => $matiere->id]);
        $this->assertDatabaseMissing('classe_matieres', ['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);
        $this->assertDatabaseHas('matieres', ['id' => $matiere->id]);
    }

    public function test_impossible_de_retirer_une_matiere_avec_des_notes(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();
        $classe = Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);
        $matiere = Matiere::factory()->create();
        $niveau->matieres()->attach($matiere, [
            'coefficient' => 2,
            'nb_interros_prevus' => 2,
            'nb_devoirs_prevus' => 2,
        ]);
        $cm = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => 2,
        ]);
        $trimestre = Trimestre::factory()->create();
        Evaluation::factory()->create([
            'classe_matiere_id' => $cm->id,
            'trimestre_id' => $trimestre->id,
        ]);

        $this->withToken($this->login())
            ->deleteJson("/api/v1/orchestrateur/niveaux/{$niveau->id}/matieres/{$matiere->id}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('matiere_niveau', ['niveau_id' => $niveau->id, 'matiere_id' => $matiere->id]);
        $this->assertDatabaseHas('classe_matieres', ['id' => $cm->id]);
    }

    public function test_supprimer_une_matiere_du_referentiel(): void
    {
        $libre = Matiere::factory()->create();
        $this->withToken($this->login())
            ->deleteJson("/api/v1/matieres/{$libre->id}")
            ->assertNoContent();
        $this->assertDatabaseMissing('matieres', ['id' => $libre->id]);

        $annee = AnneeScolaire::factory()->create();
        $niveau = Niveau::factory()->create();
        Classe::factory()
            ->for($niveau)
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['annee_scolaire_id' => $annee->id]);
        $utilisee = Matiere::factory()->create();
        $niveau->matieres()->attach($utilisee, ['coefficient' => 1]);

        $this->withToken($this->login())
            ->deleteJson("/api/v1/matieres/{$utilisee->id}")
            ->assertUnprocessable();
        $this->assertDatabaseHas('matieres', ['id' => $utilisee->id]);
    }

    public function test_creer_une_annee_scolaire_avec_ses_trimestres(): void
    {
        $data = $this->withToken($this->login())
            ->postJson('/api/v1/annees-scolaires', [
                'libelle' => '2026-2027',
                'active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.annee', '2026-2027')
            ->assertJsonPath('data.statut', 'En cours')
            ->json('data');

        $this->assertDatabaseHas('annee_scolaires', ['id' => $data['id'], 'libelle' => '2026-2027', 'active' => true]);
        foreach ([1, 2, 3] as $numero) {
            $this->assertDatabaseHas('trimestres', ['annee_scolaire_id' => $data['id'], 'numero' => $numero]);
        }
    }

    public function test_activer_une_annee_desactive_les_autres(): void
    {
        $premiere = AnneeScolaire::factory()->create(['libelle' => '2024-2025', 'active' => true]);
        $deuxieme = AnneeScolaire::factory()->create(['libelle' => '2025-2026', 'active' => false]);

        $this->withToken($this->login())
            ->putJson("/api/v1/annees-scolaires/{$deuxieme->id}", ['active' => true])
            ->assertOk()
            ->assertJsonPath('data.statut', 'En cours');

        $this->assertDatabaseHas('annee_scolaires', ['id' => $deuxieme->id, 'active' => true]);
        $this->assertDatabaseHas('annee_scolaires', ['id' => $premiere->id, 'active' => false]);
    }

    public function test_modifier_le_libelle_d_une_annee_scolaire(): void
    {
        $annee = AnneeScolaire::factory()->create(['libelle' => '2025-2026']);

        $this->withToken($this->login())
            ->putJson("/api/v1/annees-scolaires/{$annee->id}", ['libelle' => '2025-2027'])
            ->assertOk();

        $this->assertDatabaseHas('annee_scolaires', ['id' => $annee->id, 'libelle' => '2025-2027']);
    }

    public function test_inscription_eleve_provisionne_un_compte_parent_login_par_matricule(): void
    {
        $classe = $this->classe('6ème A');
        $token = $this->login();

        $this->withToken($token)->postJson('/api/v1/eleves', [
            'matricule' => 'TUT-2026-001',
            'nom' => 'DOSSOU',
            'prenoms' => 'Kossi',
            'sexe' => 'M',
            'date_naissance' => '2012-04-01',
            'tuteur_nom' => 'M. DOSSOU',
            'tuteur_email' => 'tuteur.dossou@example.com',
            'tuteur_telephone' => '+22997000111',
            'classe_id' => $classe->id,
        ])->assertCreated();

        // Compte parent auto-créé, mot de passe = matricule, changement imposé
        $compte = User::query()->where('email', 'tuteur.dossou@example.com')->first();
        $this->assertNotNull($compte);
        $this->assertSame(Role::Parent, $compte->role);
        $this->assertTrue($compte->doit_changer_mot_de_passe);
        $this->assertDatabaseHas('tuteur_eleves', ['user_id' => $compte->id]);

        // 1re connexion via le matricule de l'enfant : aucun accès complet n'est accordé
        $login = $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'tuteur.dossou@example.com',
            'password' => 'TUT-2026-001',
        ])->assertForbidden();

        $this->assertTrue($login->json('doit_changer_mot_de_passe'));
        $this->assertTrue($login->json('user.doit_changer_mot_de_passe'));

        // Le jeton restreint ne permet que le changement de mot de passe
        Auth::forgetGuards();
        $this->withToken($login->json('token'))
            ->getJson('/api/v1/eleves')
            ->assertForbidden()
            ->assertJsonPath('doit_changer_mot_de_passe', true);

        // Changement de mot de passe obligatoire
        Auth::forgetGuards();
        $this->withToken($login->json('token'))
            ->postJson('/api/v1/auth/premiere-connexion', [
                'password' => 'NouveauMotDePasse1',
                'password_confirmation' => 'NouveauMotDePasse1',
            ])->assertOk();

        // L'ancien matricule ne fonctionne plus, le nouveau mot de passe oui.
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'tuteur.dossou@example.com',
            'password' => 'TUT-2026-001',
        ])->assertStatus(422);

        $reconnexion = $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'tuteur.dossou@example.com',
            'password' => 'NouveauMotDePasse1',
        ])->assertOk();

        $this->assertFalse($reconnexion->json('user.doit_changer_mot_de_passe'));
    }

    public function test_login_parent_par_telephone(): void
    {
        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'telephone.parent@example.com',
            'telephone' => '+22997033333',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'identifiant' => '01 97 03 33 33',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('user.email', $parent->email);
    }

    public function test_inscription_parent_cree_compte_et_session(): void
    {
        $reponse = $this->postJson('/api/v1/auth/register', [
            'nom' => 'KOFFI Jeanne',
            'email' => 'Jeanne.Koffi@Example.com',
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
            'telephone' => '01 97 55 44 33',
        ])->assertCreated();

        // Le rôle est imposé par le serveur et le mot de passe n'est jamais renvoyé
        $reponse->assertJsonPath('user.role', 'parent')
            ->assertJsonPath('user.email', 'jeanne.koffi@example.com')
            ->assertJsonPath('user.role_libelle', Role::Parent->label())
            ->assertJsonPath('user.telephone', '+22997554433')
            ->assertJsonPath('user.doit_changer_mot_de_passe', false)
            ->assertJsonMissingPath('user.password')
            ->assertJsonStructure(['token']);

        $user = User::query()->where('email', 'jeanne.koffi@example.com')->firstOrFail();
        $this->assertSame(Role::Parent, $user->role);
        $this->assertSame('KOFFI Jeanne', $user->name);
        $this->assertFalse($user->doit_changer_mot_de_passe);
        $this->assertTrue(Hash::check('motdepasse123', $user->password));

        // Un client ne peut pas s'attribuer un autre rôle
        $this->postJson('/api/v1/auth/register', [
            'nom' => 'USURPATEUR',
            'email' => 'usurpateur@example.com',
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
            'role' => Role::Directeur->value,
        ])->assertCreated()->assertJsonPath('user.role', 'parent');

        $this->assertSame(Role::Parent, User::query()->where('email', 'usurpateur@example.com')->value('role'));

        // Le jeton délivré ouvre immédiatement la session (aucune première connexion imposée)
        $token = $reponse->json('token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_inscription_refuse_email_deja_prise(): void
    {
        User::factory()->create(['email' => 'deja.prise@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'nom' => 'DOUBLON',
            'email' => 'deja.prise@example.com',
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertSame(1, User::query()->where('email', 'deja.prise@example.com')->count());
    }

    public function test_inscription_refuse_mot_de_passe_trop_court(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nom' => 'COURT',
            'email' => 'court@example.com',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'court@example.com']);
    }

    public function test_inscription_refuse_confirmation_non_identique(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nom' => 'CONFIRMATION',
            'email' => 'confirmation@example.com',
            'password' => 'motdepasse123',
            'password_confirmation' => 'autre12345',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'confirmation@example.com']);
    }

    public function test_parent_ne_voit_pas_les_enfants_d_un_tuteur_partageant_le_meme_email(): void
    {
        $parent = User::factory()->create(['role' => Role::Parent, 'email' => 'partage@example.com']);

        // Même email de tuteur, mais AUCUNE liaison explicite dans le pivot
        $eleveLiPivot = Eleve::factory()->create(['matricule' => 'PIV-001', 'tuteur_email' => 'partage@example.com']);
        $eleveSansPivot = Eleve::factory()->create(['matricule' => 'PIV-002', 'tuteur_email' => 'partage@example.com']);
        $parent->eleves()->attach($eleveLiPivot->id);

        $this->actingAs($parent)->getJson('/api/v1/espace/enfants')->assertOk()
            ->assertJsonPath('data.0.matricule', 'PIV-001')
            ->assertJsonCount(1, 'data');

        // Ni fiche élève, ni espace enfant, ni dashboard d'établissement
        // L'annuaire `/eleves` est désormais fermé aux parents (défense en profondeur) :
        // le parent n'accède qu'à SES enfants via /espace/*, où le pivot fait foi.
        $this->actingAs($parent)->getJson("/api/v1/eleves/{$eleveLiPivot->id}")->assertForbidden();
        $this->actingAs($parent)->getJson("/api/v1/eleves/{$eleveSansPivot->id}")->assertForbidden();
        $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleveLiPivot->id}/alertes")->assertOk();
        $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleveSansPivot->id}/alertes")->assertNotFound();
        $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleveSansPivot->id}/bulletins")->assertNotFound();
    }

    public function test_login_par_telephone_deux_comptes_meme_numero(): void
    {
        User::factory()->create([
            'role' => 'parent',
            'email' => 'a.meme.numero@example.com',
            'telephone' => '+22997011111',
            'password' => 'mot-de-passe-a',
        ]);

        User::factory()->create([
            'role' => 'parent',
            'email' => 'b.meme.numero@example.com',
            'telephone' => '01 97 01 11 11',
            'password' => 'mot-de-passe-b',
        ]);

        // Chaque compte se connecte avec SON mot de passe malgré le numéro partagé.
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => '97 01 11 11',
            'password' => 'mot-de-passe-a',
        ])->assertOk()->assertJsonPath('user.email', 'a.meme.numero@example.com');

        $this->postJson('/api/v1/auth/login', [
            'identifiant' => '97 01 11 11',
            'password' => 'mot-de-passe-b',
        ])->assertOk()->assertJsonPath('user.email', 'b.meme.numero@example.com');
    }

    public function test_profil_met_a_jour_nom_email_et_telephone(): void
    {
        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'ancien.parent@example.com',
            'telephone' => '+22997033333',
        ]);

        $jeton = $parent->createToken('test')->plainTextToken;

        $this->withToken($jeton)
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Nouveau Nom',
                'email' => 'nouveau.parent@example.com',
                'telephone' => '01 97 04 44 44',
            ])
            ->assertOk()
            ->assertJsonPath('user.nom_complet', 'Nouveau Nom')
            ->assertJsonPath('user.email', 'nouveau.parent@example.com')
            ->assertJsonPath('user.telephone', '+22997044444');

        $this->assertDatabaseHas('users', [
            'id' => $parent->id,
            'name' => 'Nouveau Nom',
            'email' => 'nouveau.parent@example.com',
            'telephone' => '+22997044444',
        ]);

        // Le nouveau téléphone doit permettre la connexion.
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => '97 04 44 44',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('user.email', 'nouveau.parent@example.com');
    }

    public function test_profil_refuse_email_deja_utilise(): void
    {
        $courant = User::factory()->create(['role' => 'parent', 'email' => 'courant@example.com']);
        User::factory()->create(['role' => 'parent', 'email' => 'occupe@example.com']);

        $this->withToken($courant->createToken('test')->plainTextToken)
            ->postJson('/api/v1/auth/profile', [
                'name' => 'Courant',
                'email' => 'occupe@example.com',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_changer_mot_de_passe_avec_verification_ancien(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'password' => 'ancien-mot-de-passe']);

        $jeton = $parent->createToken('test')->plainTextToken;

        $this->withToken($jeton)
            ->postJson('/api/v1/auth/mot-de-passe', [
                'actuel' => 'ancien-mot-de-passe',
                'nouveau' => 'nouveau-mot-de-passe',
                'nouveau_confirmation' => 'nouveau-mot-de-passe',
            ])
            ->assertOk();

        // L'ancien mot de passe ne fonctionne plus, le nouveau oui.
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => $parent->email,
            'password' => 'ancien-mot-de-passe',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', [
            'identifiant' => $parent->email,
            'password' => 'nouveau-mot-de-passe',
        ])->assertOk();

        // Un mauvais mot de passe actuel est refusé.
        $this->withToken($jeton)
            ->postJson('/api/v1/auth/mot-de-passe', [
                'actuel' => 'faux',
                'nouveau' => 'encore-un-mdp',
                'nouveau_confirmation' => 'encore-un-mdp',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['actuel']);
    }

    public function test_espace_parent_enfants_bulletins_et_scope(): void
    {
        $classe = $this->classe('6ème A');
        $trimestre = Trimestre::factory()->for($classe->anneeScolaire)->create(['numero' => 1]);

        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'maman@example.com',
            'telephone' => '+22997022222',
        ]);

        $enfantA = Eleve::factory()->create(['matricule' => 'ESP-001', 'tuteur_email' => 'maman@example.com']);
        $enfantB = Eleve::factory()->create(['matricule' => 'ESP-002', 'tuteur_email' => 'maman@example.com']);
        $autre = Eleve::factory()->create(['matricule' => 'ESP-003', 'tuteur_email' => 'autre@example.com']);

        // Le périmètre d'un parent = pivot tuteur_eleves : un email de tuteur partagé
        // ne rattache PAS automatiquement un élève au compte.
        $parent->eleves()->attach([$enfantA->id, $enfantB->id]);

        $inscriptionA = $this->inscrire($enfantA, $classe);
        $inscriptionB = $this->inscrire($enfantB, $classe);
        $inscriptionAutre = $this->inscrire($autre, $classe);

        $bulletinA = Bulletin::query()->create([
            'inscription_id' => $inscriptionA->id,
            'trimestre_id' => $trimestre->id,
            'moyenne_generale' => 14.5,
            'rang' => 1,
            'effectif_classe' => 3,
        ]);
        Bulletin::query()->create([
            'inscription_id' => $inscriptionB->id,
            'trimestre_id' => $trimestre->id,
            'moyenne_generale' => 12.0,
            'rang' => 2,
            'effectif_classe' => 3,
        ]);
        $bulletinAutre = Bulletin::query()->create([
            'inscription_id' => $inscriptionAutre->id,
            'trimestre_id' => $trimestre->id,
            'moyenne_generale' => 9.0,
            'rang' => 3,
            'effectif_classe' => 3,
        ]);

        $reponse = $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'maman@example.com',
            'password' => 'password',
        ]);
        $token = $reponse->json('token');

        // Les enfants du parent, avec le résumé du dernier bulletin
        $enfants = $this->withToken($token)->getJson('/api/v1/espace/enfants')->assertOk()->json('data');
        $this->assertCount(2, $enfants);
        $this->assertSame(['ESP-001', 'ESP-002'], collect($enfants)->pluck('matricule')->sort()->values()->all());
        $premier = collect($enfants)->firstWhere('matricule', 'ESP-001');
        $this->assertSame(14.5, (float) $premier['dernier_bulletin']['moyenne_generale']);
        $this->assertSame(1, $premier['dernier_bulletin']['rang']);

        // Bulletin de son enfant, et pas celui d'un autre élève
        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$enfantA->id}/bulletins")
            ->assertOk()
            ->assertJsonPath('data.0.id', $bulletinA->id);

        $this->withToken($token)->getJson("/api/v1/espace/enfants/{$autre->id}/bulletins")->assertNotFound();

        // Accès direct au bulletin / PDF : uniquement pour ses enfants
        $this->withToken($token)->getJson("/api/v1/bulletins/{$bulletinA->id}")->assertOk();
        $this->withToken($token)->getJson("/api/v1/bulletins/{$bulletinAutre->id}")->assertNotFound();
    }

    public function test_espace_parent_palmares_top3_premiers_promotions_et_etablissement(): void
    {
        $annee = AnneeScolaire::factory()->create();
        $classeA = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '6ème A', 'annee_scolaire_id' => $annee->id]);
        $classeB = Classe::factory()
            ->for(Niveau::factory()->create())
            ->for(EtablissementFactory::etablissementDuScenario())
            ->create(['nom' => '5ème A', 'annee_scolaire_id' => $annee->id]);
        $trimestre = Trimestre::factory()->for($annee)->create(['numero' => 1, 'actif' => true]);

        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'pere@example.com',
            'telephone' => '+22997044444',
        ]);

        $enfant = Eleve::factory()->create(['matricule' => 'PAL-001', 'tuteur_email' => 'pere@example.com']);
        $camarade = Eleve::factory()->create(['matricule' => 'PAL-002', 'tuteur_email' => 'x@example.com']);
        $premierB = Eleve::factory()->create(['matricule' => 'PAL-003', 'tuteur_email' => 'y@example.com']);

        $parent->eleves()->attach($enfant->id);

        $inscriptions = [
            $this->inscrire($enfant, $classeA),
            $this->inscrire($camarade, $classeA),
            $this->inscrire($premierB, $classeB),
        ];

        $bulletins = [
            'enfant.15.5.r2' => [$inscriptions[0]->id, 15.5, 2],
            'camarade.17.r1' => [$inscriptions[1]->id, 17.0, 1],
            'premierB.18.r1' => [$inscriptions[2]->id, 18.0, 1],
        ];

        foreach ($bulletins as [$inscriptionId, $moyenne, $rang]) {
            Bulletin::query()->create([
                'inscription_id' => $inscriptionId,
                'trimestre_id' => $trimestre->id,
                'moyenne_generale' => $moyenne,
                'rang' => $rang,
                'effectif_classe' => 2,
            ]);
        }

        $reponse = $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'pere@example.com',
            'password' => 'password',
        ]);
        $token = $reponse->json('token');

        $palmares = $this->withToken($token)->getJson('/api/v1/espace/palmares')
            ->assertOk()
            ->json('data');

        // Sa position dans sa classe
        $this->assertSame('PAL-001', $palmares['enfants'][0]['eleve']['matricule']);
        $this->assertSame(2, $palmares['enfants'][0]['rang']);

        // Top 3 de SA classe (le camarade qui est 1er)
        $topClasse = $palmares['top_classes'];
        $this->assertCount(2, $topClasse);
        $this->assertSame('PAL-002', $topClasse[0]['eleve']['matricule']);
        $this->assertSame('PAL-001', $topClasse[1]['eleve']['matricule']);

        // 1er de chaque promotion + 1er de l'établissement (meilleure MG des premiers)
        $this->assertCount(2, $palmares['premiers_classes']);
        $premiers = collect($palmares['premiers_classes'])->pluck('eleve.matricule')->all();
        $this->assertContains('PAL-002', $premiers);
        $this->assertContains('PAL-003', $premiers);
        $this->assertSame('PAL-003', $palmares['premier_etablissement']['eleve']['matricule']);
    }

    public function test_espace_prof_apercu_classes_et_cours(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        Auth::login($directeur);

        $etablissement = EtablissementFactory::etablissementDuScenario();

        $prof = User::factory()->create([
            'role' => Role::Enseignant,
            'email' => 'prof-test@example.com',
        ]);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'user_id' => $prof->id,
        ]);

        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 1, 'actif' => true]);

        $classe = Classe::factory()->create([
            'etablissement_id' => $etablissement->id,
            'professeur_principal_id' => $enseignant->id,
        ]);
        ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'coefficient' => 4,
            'enseignant_id' => $enseignant->id,
        ]);

        $eleve = Eleve::factory()->create();
        $inscription = Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif,
        ]);
        Bulletin::query()->create([
            'inscription_id' => $inscription->id,
            'trimestre_id' => $trimestre->id,
            'moyenne_generale' => 12.50,
            'rang' => 1,
            'effectif_classe' => 1,
        ]);

        $reponse = $this->actingAs($prof)->getJson('/api/v1/espace-prof/apercu');
        $reponse->assertOk();
        $data = $reponse->json('data');

        $this->assertSame($enseignant->matricule, $data['enseignant']['matricule']);
        $this->assertSame($annee->libelle, $data['annee_scolaire']);
        $this->assertSame($classe->nom, $data['classes_principales'][0]['classe']);
        $this->assertSame(1, $data['classes_principales'][0]['effectif']);
        $this->assertSame(1, $data['classes_principales'][0]['nb_bulletins']);
        $this->assertEqualsWithDelta(12.50, (float) $data['classes_principales'][0]['moyenne_generale'], 0.01);
        $this->assertSame(100.0, (float) $data['classes_principales'][0]['taux_reussite']);
        $this->assertCount(1, $data['cours']);
        $this->assertSame($classe->id, $data['cours'][0]['classe_id']);
    }

    public function test_parent_situation_financiere_et_recu_edite_par_l_ecole(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        Auth::login($directeur);
        $etablissement = EtablissementFactory::etablissementDuScenario();

        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 1, 'actif' => true]);
        $classe = Classe::factory()->create(['etablissement_id' => $etablissement->id]);

        $parent = User::factory()->create(['role' => Role::Parent]);
        $eleve = Eleve::factory()->create(['tuteur_email' => $parent->email, 'tuteur_telephone' => '97 00 00 00']);
        $parent->eleves()->attach($eleve->id);
        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif,
        ]);
        $frais = Frais::factory()->create(['annee_scolaire_id' => $annee->id, 'montant' => 25000, 'trimestre_id' => $trimestre->id]);

        // Situation financière : frais non payé
        $reponse = $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleve->id}/frais");
        $reponse->assertOk();
        $this->assertSame(25000, $reponse->json('data.frais.0.restant'));
        $this->assertSame(0, $reponse->json('data.frais.0.paye'));

        // Un autre parent n'a pas accès
        $autre = User::factory()->create(['role' => Role::Parent]);
        $this->actingAs($autre)->getJson("/api/v1/espace/enfants/{$eleve->id}/frais")->assertNotFound();

        // La famille ne paie pas depuis son compte : l'école encaisse à la
        // comptabilité, le reçu est aussitôt visible par le parent.
        $paiement = $this->actingAs($directeur)->postJson('/api/v1/paiements', [
            'eleve_id' => $eleve->id,
            'frais_id' => $frais->id,
            'montant' => 25000,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'especes',
        ]);
        $paiement->assertCreated();
        $paiementId = $paiement->json('data.id');
        $this->assertSame('paye', $paiement->json('data.statut'));

        // Le parent voit le frais payé
        $reponse = $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleve->id}/frais");
        $reponse->assertOk();
        $this->assertSame(25000, $reponse->json('data.frais.0.paye'));
        $this->assertSame(0, $reponse->json('data.frais.0.restant'));

        // Le parent peut télécharger son reçu
        $recu = $this->actingAs($parent)->getJson("/api/v1/paiements/{$paiementId}/recu");
        $recu->assertOk();
        $this->assertStringContainsString('application/pdf', $recu->headers->get('content-type'));
    }

    public function test_paiement_impayes_filtre_statut_paye(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        Auth::login($directeur);
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 1, 'actif' => true]);
        $classe = Classe::factory()->create();

        $eleve = Eleve::factory()->create();
        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif,
        ]);
        $frais = Frais::factory()->create(['annee_scolaire_id' => $annee->id, 'trimestre_id' => $trimestre->id]);

        // Une écriture au statut « en_attente » (données d'avant le retrait du
        // paiement en ligne) ne doit pas compter comme payée
        $paiementEnAttente = Paiement::query()->create([
            'eleve_id' => $eleve->id,
            'frais_id' => $frais->id,
            'montant' => $frais->montant,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'carte_ou_mobile',
            'reference' => 'REF-TEST1234',
            'statut' => 'en_attente',
        ]);

        $reponse = $this->actingAs($directeur)->getJson('/api/v1/paiements/impayes');
        $reponse->assertOk();
        $impaye = collect($reponse->json('data'))->firstWhere('matricule', $eleve->matricule);
        $this->assertNotEmpty($impaye);
        $this->assertSame($frais->montant, $impaye['restant']);

        // Une fois réglé à la comptabilité, plus rien n'est dû
        $paiementEnAttente->update(['statut' => 'paye']);
        $reponse = $this->actingAs($directeur)->getJson('/api/v1/paiements/impayes');
        $reponse->assertOk();
        $impaye = collect($reponse->json('data'))->firstWhere('matricule', $eleve->matricule);
        $this->assertSame(0, $impaye['restant']);
    }

    public function test_parent_recap_annuel_et_pdf(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        Auth::login($directeur);
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 1, 'actif' => true]);

        $classe = Classe::factory()->create();
        $parent = User::factory()->create(['role' => Role::Parent]);
        $eleve = Eleve::factory()->create(['tuteur_email' => $parent->email]);
        $parent->eleves()->attach($eleve->id);
        $inscription = Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif,
        ]);
        Bulletin::query()->create([
            'inscription_id' => $inscription->id,
            'trimestre_id' => $trimestre->id,
            'moyenne_generale' => 11.00,
            'rang' => 1,
            'effectif_classe' => 1,
        ]);

        $reponse = $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleve->id}/recap");
        $reponse->assertOk();
        $this->assertCount(1, $reponse->json('data.trimestres'));

        $pdf = $this->actingAs($parent)->get("/api/v1/espace/enfants/{$eleve->id}/recap/pdf");
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
    }

    public function test_parent_alertes_enfant(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        Auth::login($directeur);
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $classe = Classe::factory()->create();
        $parent = User::factory()->create(['role' => Role::Parent]);
        $eleve = Eleve::factory()->create(['tuteur_email' => $parent->email]);
        $parent->eleves()->attach($eleve->id);
        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif,
        ]);
        AlerteEnvoyee::query()->create([
            'eleve_id' => $eleve->id,
            'type' => 'absence',
            'canal' => 'email',
            'periode' => '2025-2026',
            'destinataire' => $parent->email,
        ]);

        $reponse = $this->actingAs($parent)->getJson("/api/v1/espace/enfants/{$eleve->id}/alertes");
        $reponse->assertOk();
        $this->assertCount(1, $reponse->json('data'));
    }

    public function test_direction_liste_les_enseignants(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $prof = User::factory()->create(['role' => Role::Enseignant, 'email' => 'prof1@example.com']);
        Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'user_id' => $prof->id,
            'email' => $prof->email,
            'nom' => 'AGOSSA',
            'prenoms' => 'Koffi',
        ]);

        $reponse = $this->actingAs($this->admin)->getJson('/api/v1/enseignants')->assertOk()->json('data');

        $this->assertCount(1, $reponse);
        $this->assertSame('AGOSSA', $reponse[0]['nom']);
        $this->assertSame('AGOSSA Koffi', $reponse[0]['nom_complet']);
        $this->assertSame('prof1@example.com', $reponse[0]['email']);
        $this->assertSame(0, $reponse[0]['nb_matieres']);
    }

    public function test_affecter_un_enseignant_a_une_matiere_d_une_classe(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème A']);
        $matiere = Matiere::factory()->create(['code' => 'MATHS', 'nom' => 'Mathématiques']);
        $cm = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
        ]);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $classe->etablissement_id,
            'nom' => 'HOUNSOU',
            'matiere_id' => $matiere->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $matiere->id,
                'enseignant_id' => $enseignant->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.enseignant_nom', 'HOUNSOU '.$enseignant->prenoms);

        $this->assertDatabaseHas('classe_matieres', ['id' => $cm->id, 'enseignant_id' => $enseignant->id]);

        $programme = $this->actingAs($this->admin)->getJson("/api/v1/classes/{$classe->id}/programme")->assertOk()->json('data');
        $ligne = collect($programme)->firstWhere('matiere_id', $matiere->id);
        $this->assertSame($enseignant->id, $ligne['enseignant_id']);

        // Un même enseignant ne peut pas enseigner une 2e matière dans la même classe.
        $matiere2 = Matiere::factory()->create(['code' => 'PCT']);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere2->id]);
        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $matiere2->id,
                'enseignant_id' => $enseignant->id,
            ])
            ->assertUnprocessable();
    }

    public function test_detacher_un_enseignant_d_une_matiere(): void
    {
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '3ème A']);
        $matiere = Matiere::factory()->create();
        $enseignant = Enseignant::factory()->create(['etablissement_id' => $classe->etablissement_id]);
        $cm = ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'enseignant_id' => $enseignant->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $matiere->id,
                'enseignant_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.enseignant_nom', null);

        $this->assertDatabaseHas('classe_matieres', ['id' => $cm->id, 'enseignant_id' => null]);
    }

    public function test_affecter_un_professeur_principal(): void
    {
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '5ème A']);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $classe->etablissement_id,
            'nom' => 'GBAGUIDI',
        ]);
        $matiere = Matiere::factory()->create();
        ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'enseignant_id' => $enseignant->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertOk()
            ->assertJsonPath('data.professeur_principal_nom', 'GBAGUIDI '.$enseignant->prenoms);

        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'professeur_principal_id' => $enseignant->id]);

        // Retrait du professeur principal
        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/professeur-principal", ['enseignant_id' => null])
            ->assertOk()
            ->assertJsonPath('data.professeur_principal_nom', null);

        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'professeur_principal_id' => null]);
    }

    public function test_le_professeur_principal_sans_matiere_est_refuse_et_aucune_matiere_libre_non_attribuee(): void
    {
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '4ème A']);
        $matiere = Matiere::factory()->create();
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $classe->etablissement_id,
            'nom' => 'DOSSOU',
            'matiere_id' => $matiere->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.enseignant_id.0',
                'Cet enseignant n\'enseigne pas dans cette classe : il ne peut pas en être le professeur principal.',
            );

        // Refus sans effet de bord : ni désignation, ni matière récupérée automatiquement.
        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'professeur_principal_id' => null]);
        $this->assertDatabaseHas('classe_matieres', [
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'enseignant_id' => null,
        ]);
    }

    public function test_le_professeur_principal_sans_matiere_libre_est_refuse(): void
    {
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '4ème A']);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $classe->etablissement_id,
            'nom' => 'DOSSOU',
        ]);
        $titulaire = Enseignant::factory()->create([
            'etablissement_id' => $classe->etablissement_id,
            'nom' => 'HOUNSOU',
        ]);
        $matiere = Matiere::factory()->create();
        ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'enseignant_id' => $titulaire->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/professeur-principal", ['enseignant_id' => $enseignant->id])
            ->assertUnprocessable();

        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'professeur_principal_id' => null]);
    }

    public function test_direction_cree_un_enseignant_avec_compte_prenom_nom(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $matiere = Matiere::factory()->create();

        $reponse = $this->actingAs($this->admin)
            ->postJson('/api/v1/enseignants', [
                'nom' => 'ADJOVI',
                'prenoms' => 'Djigbé',
                'sexe' => 'F',
                'telephone' => '+229 95 00 00 00',
                'diplome' => 'Master',
                'matiere_id' => $matiere->id,
                'etablissement_id' => $etablissement->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nom_complet', 'ADJOVI Djigbé')
            ->assertJsonPath('data.compte_email', 'djigbe.adjovi@gmail.com')
            ->assertJsonPath('data.a_compte', true);

        $email = $reponse->json('data.compte_email');
        $this->assertDatabaseHas('users', ['email' => $email, 'role' => Role::Enseignant->value]);
        $this->assertDatabaseHas('enseignants', [
            'id' => $reponse->json('data.id'),
            'email' => $email,
            'etablissement_id' => $etablissement->id,
        ]);
    }

    public function test_direction_modifie_les_coordonnees_d_un_enseignant(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $prof = User::factory()->create(['role' => Role::Enseignant, 'email' => 'koffi.agossa@gmail.com']);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'user_id' => $prof->id,
            'email' => $prof->email,
            'nom' => 'AGOSSA',
            'prenoms' => 'Koffi',
        ]);

        $this->actingAs($this->admin)
            ->putJson("/api/v1/enseignants/{$enseignant->id}", [
                'telephone' => '+229 96 12 12 12',
                'email' => 'koffi.agossa@gmail.com',
                'diplome' => 'Licence',
            ])
            ->assertOk()
            ->assertJsonPath('data.telephone', '+229 96 12 12 12');

        $this->assertDatabaseHas('users', ['id' => $prof->id, 'telephone' => '+229 96 12 12 12']);
        $this->assertDatabaseHas('enseignants', ['id' => $enseignant->id, 'diplome' => 'Licence']);
    }

    public function test_lot_avec_un_meme_prof_sur_deux_matieres_est_refuse(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => '3ème A']);
        $matiereA = Matiere::factory()->create();
        $matiereB = Matiere::factory()->create();
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'HOUNSOU',
            'matiere_id' => $matiereA->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiereA->id]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiereB->id]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/affectations-enseignants", [
                'professeur_principal_id' => null,
                'affectations' => [
                    ['matiere_id' => $matiereA->id, 'enseignant_id' => $enseignant->id],
                    ['matiere_id' => $matiereB->id, 'enseignant_id' => $enseignant->id],
                ],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('classe_matieres', ['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id]);
    }

    public function test_choisir_un_pp_qui_n_enseigne_pas_dans_le_lot_est_refuse(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => '3ème A']);
        $matiereLibre = Matiere::factory()->create();
        $matierePrise = Matiere::factory()->create();
        $pp = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'MENSAH',
            'matiere_id' => $matiereLibre->id,
        ]);
        $autre = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'AGOSSA',
            'matiere_id' => $matierePrise->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiereLibre->id]);
        ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matierePrise->id,
            'enseignant_id' => $autre->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/affectations-enseignants", [
                'professeur_principal_id' => $pp->id,
                'affectations' => [
                    ['matiere_id' => $matierePrise->id, 'enseignant_id' => $autre->id],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.professeur_principal_id.0',
                'Cet enseignant n\'enseigne pas dans cette classe : il ne peut pas en être le professeur principal.',
            );

        // Aucune écriture partielle : la matière libre reste vacante et aucun PP n'est désigné.
        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'professeur_principal_id' => null]);
        $this->assertDatabaseHas('classe_matieres', ['classe_id' => $classe->id, 'matiere_id' => $matiereLibre->id, 'enseignant_id' => null]);
    }

    public function test_un_pp_inclus_dans_le_lot_du_meme_envoi_est_accepte(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => '3ème B']);
        $matierePp = Matiere::factory()->create();
        $matiereAutre = Matiere::factory()->create();
        $pp = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'MENSAH',
            'matiere_id' => $matierePp->id,
        ]);
        $autre = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'AGOSSA',
            'matiere_id' => $matiereAutre->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matierePp->id]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiereAutre->id]);

        // Le PP et son affectation arrivent ensemble : la règle est respectée.
        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/affectations-enseignants", [
                'professeur_principal_id' => $pp->id,
                'affectations' => [
                    ['matiere_id' => $matierePp->id, 'enseignant_id' => $pp->id],
                    ['matiere_id' => $matiereAutre->id, 'enseignant_id' => $autre->id],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.professeur_principal_id', $pp->id);

        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'professeur_principal_id' => $pp->id]);
        $this->assertDatabaseHas('classe_matieres', [
            'classe_id' => $classe->id,
            'matiere_id' => $matierePp->id,
            'enseignant_id' => $pp->id,
        ]);
    }

    public function test_le_prof_est_notifie_de_son_affectation(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $prof = User::factory()->create(['role' => Role::Enseignant, 'email' => 'fidele.tchibozo@gmail.com']);
        $classe = Classe::factory()->for($etablissement)->create(['nom' => '2nde A']);
        $matiere = Matiere::factory()->create(['nom' => 'Mathématiques']);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'user_id' => $prof->id,
            'email' => $prof->email,
            'nom' => 'TCHIBOZO',
            'prenoms' => 'Fidèle',
            'matiere_id' => $matiere->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $matiere->id]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $matiere->id,
                'enseignant_id' => $enseignant->id,
            ])
            ->assertOk();

        $notification = $prof->notifications()->first();
        $this->assertNotNull($notification);
        $this->assertSame('Nouvelle affectation', $notification->data['titre']);
        $this->assertStringContainsString('Mathématiques', $notification->data['message']);
    }

    public function test_un_enseignant_ne_peut_s_etre_affecte_qu_a_sa_matiere_standard(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => 'Terminale A']);
        $maths = Matiere::factory()->create(['code' => 'MATHS', 'nom' => 'Mathématiques']);
        $svt = Matiere::factory()->create(['code' => 'SVT', 'nom' => 'SVT']);
        $profMaths = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'ADJOVI',
            'matiere_id' => $maths->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $maths->id]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $svt->id]);

        // Maths → ok car c'est sa matière standard.
        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $maths->id,
                'enseignant_id' => $profMaths->id,
            ])
            ->assertOk();

        // SVT → refusé : il ne peut enseigner que les Mathématiques.
        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/enseignants", [
                'matiere_id' => $svt->id,
                'enseignant_id' => $profMaths->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('enseignant_id');
    }

    public function test_le_lot_refuse_toute_affectation_hors_matiere_standard(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $classe = Classe::factory()->for($etablissement)->create(['nom' => 'Terminale A']);
        $maths = Matiere::factory()->create(['code' => 'MATHS', 'nom' => 'Mathématiques']);
        $svt = Matiere::factory()->create(['code' => 'SVT', 'nom' => 'SVT']);
        $profMaths = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'nom' => 'ADJOVI',
            'matiere_id' => $maths->id,
        ]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $maths->id]);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $svt->id]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/classes/{$classe->id}/affectations-enseignants", [
                'professeur_principal_id' => null,
                'affectations' => [
                    ['matiere_id' => $svt->id, 'enseignant_id' => $profMaths->id],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('enseignant_id');

        $this->assertDatabaseMissing('classe_matieres', [
            'classe_id' => $classe->id,
            'matiere_id' => $svt->id,
            'enseignant_id' => $profMaths->id,
        ]);
    }

    public function test_la_creation_d_un_enseignant_impose_une_matiere_standard(): void
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();

        $this->actingAs($this->admin)
            ->postJson('/api/v1/enseignants', [
                'nom' => 'ADJOVI',
                'prenoms' => 'Djigbé',
                'sexe' => 'F',
                'diplome' => 'Master',
                'etablissement_id' => $etablissement->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('matiere_id');
    }

    public function test_la_direction_consulte_la_liste_des_diplomes(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/v1/enseignants/diplomes')
            ->assertOk()
            ->assertJsonPath('data.0', 'Licence');
    }

    private function profEtEnseignant(string $email = 'prof-scope@example.com'): array
    {
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $prof = User::factory()->create(['role' => Role::Enseignant, 'email' => $email]);
        $enseignant = Enseignant::factory()->create([
            'etablissement_id' => $etablissement->id,
            'user_id' => $prof->id,
            'email' => $email,
        ]);

        return [$prof, $enseignant, $etablissement];
    }

    public function test_prof_professeur_principal_voir_les_eleves_de_sa_classe_ok(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();

        $classe = Classe::factory()->create([
            'etablissement_id' => $etablissement->id,
            'professeur_principal_id' => $enseignant->id,
        ]);
        $eleve = Eleve::factory()->create();
        $this->inscrire($eleve, $classe);

        // Le prof principal n'enseigne pas forcément : sa classe est quand même accessible
        $classes = $this->actingAs($prof)->getJson('/api/v1/classes')->assertOk()->json('data');
        $this->assertCount(1, $classes);
        $this->assertSame($classe->id, $classes[0]['id']);

        $inscriptions = $this->actingAs($prof)->getJson("/api/v1/classes/{$classe->id}/inscriptions")->assertOk()->json('data');
        $this->assertCount(1, $inscriptions);
        $this->assertSame($eleve->id, $inscriptions[0]['eleve_id']);
    }

    public function test_prof_voit_uniquement_ses_classes_et_ses_eleves(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();

        $annee = AnneeScolaire::factory()->create();
        $classeA = Classe::factory()->for(Niveau::factory())->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème A', 'annee_scolaire_id' => $annee->id]);
        $classeB = Classe::factory()->for(Niveau::factory())->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème B', 'annee_scolaire_id' => $annee->id]);
        $autreProf = Enseignant::factory()->create(['etablissement_id' => $etablissement->id]);

        // Le prof enseigne en 6ème A uniquement
        ClasseMatiere::factory()->create(['classe_id' => $classeA->id, 'enseignant_id' => $enseignant->id]);
        ClasseMatiere::factory()->create(['classe_id' => $classeB->id, 'enseignant_id' => $autreProf->id]);

        $eleveA = Eleve::factory()->create();
        $eleveB = Eleve::factory()->create();
        $this->inscrire($eleveA, $classeA);
        $this->inscrire($eleveB, $classeB);

        // Liste des classes : uniquement 6ème A
        $classes = $this->actingAs($prof)->getJson('/api/v1/classes')->assertOk()->json('data');
        $this->assertCount(1, $classes);
        $this->assertSame($classeA->id, collect($classes)->first()['id']);

        // Programme et inscriptions de SA classe : OK
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classeA->id}/programme")->assertOk();
        $inscriptions = $this->actingAs($prof)->getJson("/api/v1/classes/{$classeA->id}/inscriptions")->assertOk()->json('data');
        $this->assertCount(1, $inscriptions);

        // Classe d'un autre : refusé
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classeB->id}")->assertForbidden();
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classeB->id}/programme")->assertForbidden();
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classeB->id}/inscriptions")->assertForbidden();

        // Élèves : uniquement ceux de la classe A
        $eleves = $this->actingAs($prof)->getJson('/api/v1/eleves?per_page=5')->assertOk()->json('data');
        $this->assertCount(1, $eleves);
        $this->assertSame($eleveA->id, $eleves[0]['id']);

        // Fiche d'un élève d'une autre classe : refusé
        $this->actingAs($prof)->getJson("/api/v1/eleves/{$eleveB->id}")->assertForbidden();
        $this->actingAs($prof)->getJson("/api/v1/eleves/{$eleveA->id}")->assertOk();
    }

    public function test_prof_professeur_principal_de_sa_classe_peut_voir_les_eleves(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();

        $classe = Classe::factory()->for(Niveau::factory())->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '5ème A']);
        $classe->update(['professeur_principal_id' => $enseignant->id]);

        $eleve = Eleve::factory()->create();
        $this->inscrire($eleve, $classe);

        // Le principal voit les élèves de sa classe même sans enseigner
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classe->id}/inscriptions")->assertOk();
        $this->actingAs($prof)->getJson("/api/v1/eleves/{$eleve->id}")->assertOk();
    }

    public function test_saisir_evaluation_pour_une_autre_matiere_interdit(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['annee_scolaire_id' => AnneeScolaire::factory()->create()->id]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $classe->annee_scolaire_id, 'numero' => 1]);

        $autreProf = Enseignant::factory()->create(['etablissement_id' => $etablissement->id]);
        $cmProf = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id]);
        $cmAutre = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $autreProf->id]);

        // Sa propre matière : OK
        $this->actingAs($prof)->postJson('/api/v1/evaluations', [
            'classe_matiere_id' => $cmProf->id,
            'trimestre_id' => $trimestre->id,
            'type' => 'interrogation',
            'numero' => 1,
        ])->assertCreated();

        // La matière d'un autre prof : refusé
        $this->actingAs($prof)->postJson('/api/v1/evaluations', [
            'classe_matiere_id' => $cmAutre->id,
            'trimestre_id' => $trimestre->id,
            'type' => 'devoir',
            'numero' => 1,
        ])->assertForbidden();
    }

    public function test_saisir_notes_pour_une_evaluation_d_une_autre_matiere_interdit(): void
    {
        [$prof, , $etablissement] = $this->profEtEnseignant();
        $autreProf = Enseignant::factory()->create(['etablissement_id' => $etablissement->id]);
        $cmAutre = ClasseMatiere::factory()->create(['enseignant_id' => $autreProf->id]);
        $trimestre = Trimestre::factory()->create();

        $evaluation = Evaluation::factory()->for($cmAutre)->for($trimestre, 'trimestre')->create();

        $this->actingAs($prof)
            ->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
                'notes' => [['inscription_id' => 1, 'valeur' => 12]],
            ])
            ->assertForbidden();
    }

    public function test_lire_evaluations_et_notes_d_une_classe_matiere(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['annee_scolaire_id' => AnneeScolaire::factory()->create()->id]);
        $cm = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $classe->annee_scolaire_id, 'numero' => 1]);
        $eleve = Eleve::factory()->create();
        $inscription = $this->inscrire($eleve, $classe);

        $interro1 = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1]);
        $devoir1 = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre->id, 'type' => 'devoir', 'numero' => 2]);
        Note::query()->create(['evaluation_id' => $interro1->id, 'inscription_id' => $inscription->id, 'valeur' => 12.5, 'absent' => false]);

        $data = $this->actingAs($prof)
            ->getJson("/api/v1/classe-matieres/{$cm->id}/evaluations?trimestre_id={$trimestre->id}")
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $data);
        $this->assertSame('interrogation', $data[0]['type']);
        $this->assertSame(1, $data[0]['numero']);
        $this->assertCount(1, $data[0]['notes']);
        $this->assertSame($inscription->id, $data[0]['notes'][0]['inscription_id']);
        $this->assertSame(12.5, (float) $data[0]['notes'][0]['valeur']);
        $this->assertSame('devoir', $data[1]['type']);
        $this->assertSame(2, $data[1]['numero']);
    }

    public function test_prof_ne_peut_pas_lire_les_evaluations_d_une_autre_matiere(): void
    {
        [$prof, , $etablissement] = $this->profEtEnseignant();
        $autreProf = Enseignant::factory()->create(['etablissement_id' => $etablissement->id]);
        $cmAutre = ClasseMatiere::factory()->create(['classe_id' => Classe::factory()->create(['etablissement_id' => $etablissement->id])->id, 'enseignant_id' => $autreProf->id]);
        $trimestre = Trimestre::factory()->create();

        $this->actingAs($prof)
            ->getJson("/api/v1/classe-matieres/{$cmAutre->id}/evaluations?trimestre_id={$trimestre->id}")
            ->assertForbidden();
    }

    public function test_direction_peut_lire_evaluations_et_notes_de_n_importe_quelle_matiere(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        $etablissement = EtablissementFactory::etablissementDuScenario();
        $enseignant = Enseignant::factory()->create(['etablissement_id' => $etablissement->id]);
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['annee_scolaire_id' => AnneeScolaire::factory()->create()->id]);
        $cm = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $classe->annee_scolaire_id, 'numero' => 1]);
        $eleve = Eleve::factory()->create();
        $inscription = $this->inscrire($eleve, $classe);

        $evaluation = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1]);
        Note::query()->create(['evaluation_id' => $evaluation->id, 'inscription_id' => $inscription->id, 'valeur' => 14]);

        $data = $this->actingAs($directeur)
            ->getJson("/api/v1/classe-matieres/{$cm->id}/evaluations?trimestre_id={$trimestre->id}")
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $data);
        $this->assertCount(1, $data[0]['notes']);
        $this->assertEquals(14.0, (float) $data[0]['notes'][0]['valeur']);
    }

    public function test_prof_peut_saisir_notes_pour_sa_classe(): void
    {
        [$prof, $enseignant] = $this->profEtEnseignant();
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['annee_scolaire_id' => AnneeScolaire::factory()->create()->id]);
        $cm = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id]);
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $classe->annee_scolaire_id, 'numero' => 1]);
        $eleve = Eleve::factory()->create();
        $inscription = $this->inscrire($eleve, $classe);
        $evaluation = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre->id, 'type' => 'interrogation', 'numero' => 1]);

        $this->actingAs($prof)->postJson("/api/v1/evaluations/{$evaluation->id}/notes", [
            'notes' => [['inscription_id' => $inscription->id, 'valeur' => 12.5]],
        ])->assertOk();

        $this->assertDatabaseHas('notes', ['evaluation_id' => $evaluation->id, 'inscription_id' => $inscription->id, 'valeur' => 12.5]);
    }

    public function test_prof_accede_pas_a_scolarite_communication_deliberation(): void
    {
        [$prof, , $etablissement] = $this->profEtEnseignant();
        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème C']);

        $request = fn (string $methode, string $uri) => $this->actingAs($prof)->json($methode, $uri);

        foreach ([['GET', '/api/v1/frais'], ['GET', '/api/v1/paiements'], ['GET', '/api/v1/paiements/impayes'], ['GET', '/api/v1/communications']] as [$methode, $uri]) {
            $request($methode, $uri)->assertForbidden();
        }

        $request('GET', "/api/v1/classes/{$classe->id}/deliberation")->assertForbidden();
    }

    public function test_prof_accede_a_la_fiche_de_notes_de_ses_cours(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();

        $annee = AnneeScolaire::factory()->create();
        $trimestre1 = Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 1, 'actif' => true]);
        Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 2]);

        $classe = Classe::factory()->for(Niveau::factory())->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '1ère A', 'annee_scolaire_id' => $annee->id]);
        $cm = ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id, 'coefficient' => 3]);

        $eleve = Eleve::factory()->create();
        $inscription = $this->inscrire($eleve, $classe);

        // 2 interros + 1 devoir au T1
        $interro1 = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre1->id, 'type' => 'interrogation', 'numero' => 1]);
        $interro2 = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre1->id, 'type' => 'interrogation', 'numero' => 2]);
        $devoir1 = Evaluation::factory()->for($cm)->create(['trimestre_id' => $trimestre1->id, 'type' => 'devoir', 'numero' => 1]);

        Note::query()->create(['evaluation_id' => $interro1->id, 'inscription_id' => $inscription->id, 'valeur' => 11]);
        Note::query()->create(['evaluation_id' => $interro2->id, 'inscription_id' => $inscription->id, 'valeur' => 13]);
        Note::query()->create(['evaluation_id' => $devoir1->id, 'inscription_id' => $inscription->id, 'valeur' => 14]);

        $data = $this->actingAs($prof)->getJson('/api/v1/espace-prof/fiche-de-notes')->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame($classe->id, $data[0]['classe_id']);
        $this->assertCount(2, $data[0]['trimestres']);
        $this->assertCount(1, $data[0]['eleves']);

        $eleveLigne = $data[0]['eleves'][0];
        $this->assertSame($eleve->id, $eleveLigne['eleve_id']);

        $t1 = $eleveLigne['par_trimestre'][$trimestre1->id];
        $this->assertSame(2, $t1['nb_interros']);
        $this->assertSame(1, $t1['nb_devoirs']);
        $this->assertEqualsWithDelta(12.0, $t1['moy_interro'], 0.001);
        $this->assertEqualsWithDelta(14.0, $t1['moy_devoir'], 0.001);
        // Moyenne matière officielle : (12×1 + 14×2) / 3 = 13.33
        $this->assertEqualsWithDelta(13.33, round($t1['moyenne'], 2), 0.001);

        // T2 : aucune note
        $t2 = $eleveLigne['par_trimestre'][$data[0]['trimestres'][1]['id']];
        $this->assertSame(0, $t2['nb_interros']);
        $this->assertNull($t2['moyenne']);
    }

    public function test_prof_voit_pas_les_bulletins_d_une_autre_classe(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();
        $annee = AnneeScolaire::factory()->create();
        $trimestre = Trimestre::factory()->create(['annee_scolaire_id' => $annee->id, 'numero' => 1]);

        $classeA = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème A', 'annee_scolaire_id' => $annee->id]);
        $classeB = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème B', 'annee_scolaire_id' => $annee->id]);
        ClasseMatiere::factory()->create(['classe_id' => $classeA->id, 'enseignant_id' => $enseignant->id]);

        $eleveA = Eleve::factory()->create();
        $inscriptionA = $this->inscrire($eleveA, $classeA);
        $eleveB = Eleve::factory()->create();
        $inscriptionB = $this->inscrire($eleveB, $classeB);

        $bulletinA = Bulletin::factory()->for($inscriptionA, 'inscription')->for($trimestre, 'trimestre')->create(['moyenne_generale' => 11, 'rang' => 1]);
        $bulletinB = Bulletin::factory()->for($inscriptionB, 'inscription')->for($trimestre, 'trimestre')->create(['moyenne_generale' => 9, 'rang' => 1]);

        // Bulletin de SA classe : OK ; bulletin d'une autre classe : 404
        $this->actingAs($prof)->getJson("/api/v1/bulletins/{$bulletinA->id}")->assertOk();
        $this->actingAs($prof)->getJson("/api/v1/bulletins/{$bulletinB->id}")->assertNotFound();

        // Classement : pareil
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classeA->id}/classement")->assertOk();
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classeB->id}/classement")->assertForbidden();
    }

    public function test_annuaire_classe_et_palmares_refuses_aux_roles_hors_annuaire(): void
    {
        [$prof, $enseignant, $etablissement] = $this->profEtEnseignant();

        $classe = Classe::factory()->for(EtablissementFactory::etablissementDuScenario())->create(['nom' => '6ème A']);
        ClasseMatiere::factory()->create(['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id]);
        $eleve = Eleve::factory()->create();
        $this->inscrire($eleve, $classe);

        // Un parent est authentifié mais n'a aucun rôle de l'annuaire
        $parent = User::factory()->create(['role' => Role::Parent]);
        $parent->eleves()->attach($eleve->id);

        $uris = [
            '/api/v1/eleves',
            "/api/v1/eleves/{$eleve->id}",
            '/api/v1/classes',
            "/api/v1/classes/{$classe->id}",
            "/api/v1/classes/{$classe->id}/programme",
            "/api/v1/classes/{$classe->id}/inscriptions",
            "/api/v1/classes/{$classe->id}/classement",
            "/api/v1/classes/{$classe->id}/palmares",
            '/api/v1/tableau-honneur',
        ];

        foreach ($uris as $uri) {
            $this->actingAs($parent)->getJson($uri)->assertForbidden();
        }

        // Ses routes dédiées /espace/* restent ouvertes
        $this->actingAs($parent)->getJson('/api/v1/espace/enfants')->assertOk();

        // L'enseignant fait partie des rôles autorisés sur l'annuaire
        $this->actingAs($prof)->getJson('/api/v1/eleves')->assertOk();
        $this->actingAs($prof)->getJson('/api/v1/classes')->assertOk();
        $this->actingAs($prof)->getJson("/api/v1/classes/{$classe->id}/inscriptions")->assertOk();
    }

    public function test_orchestrateur_reserve_a_la_direction(): void
    {
        [$prof] = $this->profEtEnseignant();
        $censeur = User::factory()->create(['role' => Role::Censeur]);

        // L'enseignant accède à ses classes mais pas à la configuration de pilotage
        $this->actingAs($prof)->getJson('/api/v1/classes')->assertOk();
        $this->actingAs($prof)->getJson('/api/v1/orchestrateur')->assertForbidden();

        $this->actingAs($censeur)->getJson('/api/v1/orchestrateur')->assertOk();
        $this->actingAs($this->admin)->getJson('/api/v1/orchestrateur')->assertOk();
    }
}
