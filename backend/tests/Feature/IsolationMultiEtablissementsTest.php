<?php

namespace Tests\Feature;

use App\Enums\JourFerieCategorie;
use App\Enums\Role;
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
use App\Models\Scopes\PerimetreEtablissement;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cloisonnement entre deux établissements.
 *
 * Le reste de la suite vérifie qu'une fonctionnalité marche. Ce fichier vérifie
 * qu'une école ne voit pas l'autre. Les deux sont indissociables : une
 * application scolaire multi-collèges qui laisse fuiter un nom d'élève vers un
 * autre collège n'est pas multi-collèges, elle est multi-responsables.
 *
 * Chaque test joue le rôle d'une direction qui tente de sortir de son périmètre,
 * par l'API comme par les données. Un 404 est preferable à un 403 sur une
 * donnée qui n'a pas à exister pour le demandeur : répondre « interdit »
 * confirmerait l'existence de la classe, de l'élève ou du bulletin visé.
 */
class IsolationMultiEtablissementsTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecoleA;

    private Etablissement $ecoleB;

    private AnneeScolaire $anneeA;

    private AnneeScolaire $anneeB;

    private User $directionA;

    private User $directionB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecoleA = Etablissement::factory()->create(['code' => 'COL-A', 'nom' => 'Collège Alpha']);
        $this->ecoleB = Etablissement::factory()->create(['code' => 'COL-B', 'nom' => 'Collège Bravo']);

        $this->anneeA = $this->anneeActive($this->ecoleA);
        $this->anneeB = $this->anneeActive($this->ecoleB);

        $this->directionA = $this->direction($this->ecoleA);
        $this->directionB = $this->direction($this->ecoleB);

        // Chaque école a son propre trimestre 1 actif : c'est le rythme réel
        // d'une année scolaire, et le point de départ de toute lecture de notes.
        $this->trimestre($this->anneeA);
        $this->trimestre($this->anneeB);
    }

    // ------------------------------------------------------------------ outils

    private function anneeActive(Etablissement $ecole): AnneeScolaire
    {
        return AnneeScolaire::factory()->create([
            'etablissement_id' => $ecole->id,
            'active' => true,
        ]);
    }

    private function direction(Etablissement $ecole): User
    {
        return User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $ecole->id,
        ]);
    }

    private function eleve(Etablissement $ecole, string $matricule): Eleve
    {
        return Eleve::factory()->create([
            'etablissement_id' => $ecole->id,
            'matricule' => $matricule,
        ]);
    }

    private function classe(Etablissement $ecole, AnneeScolaire $annee, string $nom): Classe
    {
        return Classe::factory()
            ->for(Niveau::factory()->create())
            ->create([
                'etablissement_id' => $ecole->id,
                'annee_scolaire_id' => $annee->id,
                'nom' => $nom,
            ]);
    }

    private function inscrire(Eleve $eleve, Classe $classe, AnneeScolaire $annee): Inscription
    {
        return Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
        ]);
    }

    private function teacher(Etablissement $ecole, string $suffixe): Enseignant
    {
        $user = User::factory()->create([
            'role' => Role::Enseignant,
            'etablissement_id' => $ecole->id,
        ]);

        return Enseignant::factory()->create([
            'etablissement_id' => $ecole->id,
            'user_id' => $user->id,
            'nom' => "PROF {$suffixe}",
        ]);
    }

    /**
     * Jeton du compte donné.
     *
     * Passer par `/auth/login` donnerait un jeton `null` à la seconde connexion
     * d'un même test : `withToken()` garde l'en-tête `Authorization` pour les
     * requêtes suivantes, la connexion de B arrivait donc encore présentée
     * comme A et son périmètre rejetait le compte. Ces tests mesurent le
     * cloisonnement, pas l'authentification : le jeton est délivré directement.
     */
    private function login(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('isolation')->plainTextToken;
    }

    /** Identifiants renvoyés par un annuaire, pour vérifier qu'une école ne se voit pas elle-même. */
    private function identifiants(array $payload): array
    {
        return collect($payload)->pluck('id')->all();
    }

    // -------------------------------------------------------------- annuaire

    public function test_l_annuaire_des_eleves_ne_renvoie_que_les_eleves_de_son_ecole(): void
    {
        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $this->eleve($this->ecoleB, 'ELV-B1');

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/eleves');

        $reponse->assertOk();
        $this->assertSame([$eleveA->id], $this->identifiants($reponse->json('data')));
    }

    public function test_la_fiche_d_un_eleve_d_une_autre_ecole_est_invisible(): void
    {
        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');

        $this->withToken($this->login($this->directionA))
            ->getJson("/api/v1/eleves/{$eleveB->id}")
            ->assertNotFound();
    }

    public function test_l_annuaire_des_classes_ne_renvoie_que_ses_classes(): void
    {
        $classeA = $this->classe($this->ecoleA, $this->anneeA, '6ème A');
        $this->classe($this->ecoleB, $this->anneeB, '6ème B');

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/classes');

        $reponse->assertOk();
        $this->assertSame([$classeA->id], $this->identifiants($reponse->json('data')));
    }

    public function test_la_grille_d_une_classe_d_une_autre_ecole_est_invisible(): void
    {
        $classeB = $this->classe($this->ecoleB, $this->anneeB, '6ème B');

        $this->withToken($this->login($this->directionA))
            ->getJson("/api/v1/classes/{$classeB->id}/emploi-du-temps")
            ->assertNotFound();
    }

    public function test_l_annuaire_des_enseignants_ne_renvoie_que_ses_enseignants(): void
    {
        $enseignantA = $this->teacher($this->ecoleA, 'A');
        $this->teacher($this->ecoleB, 'B');

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/enseignants');

        $reponse->assertOk();
        $this->assertContains($enseignantA->id, $this->identifiants($reponse->json('data')));
        $this->assertCount(1, $reponse->json('data'));
    }

    public function test_le_dashboard_compte_par_ecole(): void
    {
        $classeA = $this->classe($this->ecoleA, $this->anneeA, '6ème A');
        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $this->inscrire($eleveA, $classeA, $this->anneeA);

        $classeB = $this->classe($this->ecoleB, $this->anneeB, '6ème B');
        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');
        $this->inscrire($eleveB, $classeB, $this->anneeB);

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/dashboard');

        $reponse->assertOk();
        $stats = $reponse->json('stats');

        $this->assertSame(1, $stats['eleves'], 'Le dashboard de A ne compte que ses élèves.');
        $this->assertSame(1, $stats['classes'], 'Le dashboard de A ne compte que ses classes.');
    }

    // ------------------------------------------------------- données scolaires

    public function test_un_bulletin_d_une_autre_ecole_est_invisible(): void
    {
        $classeB = $this->classe($this->ecoleB, $this->anneeB, '6ème B');
        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');
        $inscriptionB = $this->inscrire($eleveB, $classeB, $this->anneeB);
        $bulletin = Bulletin::query()->create([
            'inscription_id' => $inscriptionB->id,
            'trimestre_id' => $this->trimestre($this->anneeB)->id,
            'moyenne_generale' => 12,
            'rang' => 1,
            'effectif_classe' => 1,
        ]);

        $this->withToken($this->login($this->directionA))
            ->getJson("/api/v1/bulletins/{$bulletin->id}")
            ->assertNotFound();
    }

    public function test_les_notes_du_calcul_de_classe_restent_visibles_pour_son_ecole(): void
    {
        // Garde-fou : le cloisonnement ne doit pas*vider* les données de son école.
        $classeA = $this->classe($this->ecoleA, $this->anneeA, '6ème A');
        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $inscriptionA = $this->inscrire($eleveA, $classeA, $this->anneeA);

        $evaluation = Evaluation::factory()->create([
            'classe_matiere_id' => $this->classeMatiere($classeA)->id,
            'trimestre_id' => $this->trimestre($this->anneeA)->id,
        ]);

        Note::query()->create([
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscriptionA->id,
            'valeur' => 15,
        ]);

        $this->assertSame(1, Note::query()->count());
        $this->assertSame(1, Note::query()->where('inscription_id', $inscriptionA->id)->count());
    }

    public function test_une_evaluation_d_une_autre_ecole_est_invisible(): void
    {
        $classeB = $this->classe($this->ecoleB, $this->anneeB, '6ème B');
        $evaluationB = Evaluation::factory()->create([
            'classe_matiere_id' => $this->classeMatiere($classeB)->id,
            'trimestre_id' => $this->trimestre($this->anneeB)->id,
        ]);

        $this->withToken($this->login($this->directionA))
            ->getJson("/api/v1/classe-matieres/{$evaluationB->classe_matiere_id}/evaluations")
            ->assertNotFound();
    }

    private function classeMatiere(Classe $classe): ClasseMatiere
    {
        return ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => Matiere::factory()->create()->id,
        ]);
    }

    /** Trimestre actif d'une année, créé une seule fois. */
    private function trimestre(AnneeScolaire $annee): Trimestre
    {
        $existant = Trimestre::query()
            ->withoutGlobalScope(PerimetreEtablissement::class)
            ->where('annee_scolaire_id', $annee->id)
            ->where('numero', 1)
            ->first();

        if ($existant !== null) {
            return $existant;
        }

        return Trimestre::factory()->create([
            'annee_scolaire_id' => $annee->id,
            'etablissement_id' => $annee->etablissement_id,
            'numero' => 1,
            'actif' => true,
        ]);
    }

    // -------------------------------------------------------------- finances

    public function test_les_paiements_ne_traversent_pas_les_ecoles(): void
    {
        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $fraisA = Frais::factory()->create(['annee_scolaire_id' => $this->anneeA->id]);

        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');
        $fraisB = Frais::factory()->create(['annee_scolaire_id' => $this->anneeB->id]);

        $paiementA = Paiement::factory()->create(['eleve_id' => $eleveA->id, 'frais_id' => $fraisA->id]);
        Paiement::factory()->create(['eleve_id' => $eleveB->id, 'frais_id' => $fraisB->id]);

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/paiements');

        $reponse->assertOk();
        $this->assertSame([$paiementA->id], $this->identifiants($reponse->json('data')));
    }

    public function test_les_frais_sont_cloisonnes_par_annee_scolaire(): void
    {
        Frais::factory()->create(['annee_scolaire_id' => $this->anneeA->id, 'montant' => 25000]);
        Frais::factory()->create(['annee_scolaire_id' => $this->anneeB->id, 'montant' => 31000]);

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/frais');

        $reponse->assertOk();
        $this->assertCount(1, $reponse->json('data'));
        $this->assertSame(25000, $reponse->json('data.0.montant'));
    }

    public function test_on_ne_peut_pas_enregistrer_un_paiement_pour_un_eleve_d_une_autre_ecole(): void
    {
        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');
        $fraisA = Frais::factory()->create(['annee_scolaire_id' => $this->anneeA->id]);

        $this->withToken($this->login($this->directionA))
            ->postJson('/api/v1/paiements', [
                'eleve_id' => $eleveB->id,
                'frais_id' => $fraisA->id,
                'montant' => 1000,
                'date_paiement' => '2025-10-07',
                'mode_paiement' => 'especes',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('paiements', ['eleve_id' => $eleveB->id]);
    }

    public function test_le_recu_d_un_paiement_d_une_autre_ecole_est_refuse(): void
    {
        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');
        $fraisB = Frais::factory()->create(['annee_scolaire_id' => $this->anneeB->id]);
        $paiementB = Paiement::factory()->create([
            'eleve_id' => $eleveB->id,
            'frais_id' => $fraisB->id,
            'statut' => 'paye',
        ]);

        // 404 et non 403 : le paiement d'une autre école n'existe pas pour cette
        // direction. Un 403 lui confirmerait qu'il a bien été enregistré ailleurs.
        $this->withToken($this->login($this->directionA))
            ->getJson("/api/v1/paiements/{$paiementB->id}/recu")
            ->assertNotFound();
    }

    // ------------------------------------------------------- configurations

    public function test_chaque_ecole_a_sa_configuration_sms(): void
    {
        // Chaque collège règle son fournisseur et son expéditeur, mais ni le
        // prix du SMS ni son propre solde : ces deux-là viennent de la
        // plateforme, faute de quoi un directeur s'offrirait des SMS à 1 FCFA
        // et se créditerait sans rien verser.
        $this->withToken($this->login($this->directionA))
            ->putJson('/api/v1/sms/configuration', [
                'driver' => 'log',
                'sender' => 'ALPHA',
            ])
            ->assertOk();

        $this->withToken($this->login($this->directionB))
            ->putJson('/api/v1/sms/configuration', [
                'driver' => 'log',
                'sender' => 'BRAVO',
            ])
            ->assertOk();

        $this->withToken($this->login($this->directionA))
            ->putJson('/api/v1/sms/configuration', [
                'driver' => 'log',
                'sender' => 'ALPHA',
                'prix_unitaire_fcfa' => 25,
                'solde_sms' => 500,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'champ_reserve_plateforme');

        $plateforme = $this->plateforme();

        $this->withToken($this->login($plateforme))
            ->putJson("/api/v1/plateforme/sms/ecoles/{$this->ecoleA->id}/tarif", ['prix_unitaire_fcfa' => 25])
            ->assertOk();

        $this->withToken($this->login($plateforme))
            ->putJson("/api/v1/plateforme/sms/ecoles/{$this->ecoleB->id}/tarif", ['prix_unitaire_fcfa' => 30])
            ->assertOk();

        // Crédit posé hors contexte : il arrive toujours après vérification
        // d'un versement, jamais depuis le compte d'une école.
        Auth::forgetGuards();
        ConfigSms::deLEtablissement($this->ecoleA->id)->increment('solde_sms', 500);
        ConfigSms::deLEtablissement($this->ecoleB->id)->increment('solde_sms', 90);

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/sms/configuration');

        $reponse->assertOk();
        $this->assertSame('ALPHA', $reponse->json('data.sender'));
        $this->assertSame(25, $reponse->json('data.prix_unitaire_fcfa'));
        $this->assertSame(500, $reponse->json('data.solde_sms'));

        $reponseB = $this->withToken($this->login($this->directionB))->getJson('/api/v1/sms/configuration');

        $reponseB->assertOk();
        $this->assertSame('BRAVO', $reponseB->json('data.sender'));
        $this->assertSame(30, $reponseB->json('data.prix_unitaire_fcfa'));
        $this->assertSame(90, $reponseB->json('data.solde_sms'));
    }

    public function test_un_envoi_sms_sans_contexte_authentifie_facture_la_bonne_ecole(): void
    {
        // Un job de file d'attente envoie un SMS sans compte connecté : le
        // périmètre d'établissement n'est alors pas posé, et une lecture sans
        // identifiant prendrait la première configuration venue. L'école passée
        // explicitement doit être celle dont le solde est débité.
        Auth::forgetGuards();

        $configA = ConfigSms::create([
            'etablissement_id' => $this->ecoleA->id,
            'driver' => 'smspartner',
            'smspartner_api_key' => 'cle-ecole-A',
            'solde_sms' => 10,
        ]);
        $configB = ConfigSms::create([
            'etablissement_id' => $this->ecoleB->id,
            'driver' => 'smspartner',
            'smspartner_api_key' => 'cle-ecole-B',
            'solde_sms' => 20,
        ]);

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $ok = app(SmsService::class)->envoyer('+22997000000', 'Message de test', $this->ecoleB->id);

        $this->assertTrue($ok);
        Http::assertSent(fn ($requete): bool => $requete['apiKey'] === 'cle-ecole-B');
        $this->assertSame(19, $configB->refresh()->solde_sms);
        $this->assertSame(10, $configA->refresh()->solde_sms);
    }

    public function test_chaque_ecole_a_ses_seuils_dalerte(): void
    {
        $this->withToken($this->login($this->directionA))
            ->putJson('/api/v1/alertes/configuration', [
                'seuil_moyenne' => 8,
                'seuil_conduite' => 9,
                'seuil_absences' => 2,
                'canal' => 'email',
            ])
            ->assertOk();

        $this->withToken($this->login($this->directionB))
            ->putJson('/api/v1/alertes/configuration', [
                'seuil_moyenne' => 14,
                'seuil_conduite' => 12,
                'seuil_absences' => 5,
                'canal' => 'sms',
            ])
            ->assertOk();

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/alertes/configuration');

        $reponse->assertOk();
        $this->assertSame(8.0, (float) $reponse->json('data.seuil_moyenne'));
        $this->assertSame('email', $reponse->json('data.canal'));
    }

    public function test_deux_ecoles_peuvent_declarer_le_meme_jour_ferie(): void
    {
        // `jours_feries.date` était unique dans toute la base : la fête d'une
        // école bloquait la même date pour toutes les autres.
        foreach ([$this->directionA, $this->directionB] as $direction) {
            $this->withToken($this->login($direction))
                ->postJson('/api/v1/calendrier-scolaire/jours-feries', [
                    'date' => '2025-11-18',
                    'libelle' => 'Rentrée décalée',
                    'categorie' => JourFerieCategorie::FeteCivique->value,
                ])
                ->assertCreated();
        }

        $this->assertDatabaseCount('jours_feries', 2);

        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/calendrier-scolaire');

        $reponse->assertOk();
        $this->assertCount(1, $reponse->json('data.jours_feries'));
    }

    public function test_chaque_ecole_a_son_annee_active(): void
    {
        $reponse = $this->withToken($this->login($this->directionA))->getJson('/api/v1/trimestres');

        $reponse->assertOk();
        $this->assertNotEmpty($reponse->json('data'));
        $this->assertSame(
            [$this->anneeA->id],
            array_values(array_unique(array_column($reponse->json('data'), 'annee_scolaire_id'))),
        );
    }

    public function test_on_ne_peut_pas_creer_un_trimestre_dans_une_autre_ecole(): void
    {
        // `exists:annee_scolaires,id` interrogeait la base entière : l'année de B
        // était acceptée, et le trimestre se retrouvait rattaché à un calendrier
        // qui n'appartenait pas à son auteur.
        $this->withToken($this->login($this->directionA))
            ->postJson('/api/v1/trimestres', [
                'annee_scolaire_id' => $this->anneeB->id,
                'numero' => 2,
                'date_debut' => '2026-01-05',
                'date_fin' => '2026-03-27',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('annee_scolaire_id');

        $this->assertDatabaseMissing('trimestres', ['annee_scolaire_id' => $this->anneeB->id, 'numero' => 2]);
    }

    public function test_un_identifiant_etranger_ressemble_a_un_identifiant_inexistant(): void
    {
        // Une règle de présence qui distingue « appartient à une autre école » de
        // « n'existe pas » se transforme en inventaire des collèges concurrents :
        // il suffit de parcourir les identifiants et de compter les réponses qui
        // diffèrent. Les deux cas doivent répondre la même chose.
        $payload = fn (int $anneeId): array => [
            'annee_scolaire_id' => $anneeId,
            'numero' => 2,
            'date_debut' => '2026-01-05',
            'date_fin' => '2026-03-27',
        ];

        $etrangere = $this->withToken($this->login($this->directionA))
            ->postJson('/api/v1/trimestres', $payload($this->anneeB->id));

        $inexistante = $this->withToken($this->login($this->directionA))
            ->postJson('/api/v1/trimestres', $payload(999999));

        $etrangere->assertStatus(422);
        $inexistante->assertStatus(422);
        $this->assertSame($inexistante->json('errors'), $etrangere->json('errors'));
    }

    // -------------------------------------------------------------- parent

    public function test_un_parent_ne_voit_que_les_enfants_de_son_ecole(): void
    {
        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $this->eleve($this->ecoleB, 'ELV-B1');

        $parent = User::factory()->create([
            'role' => Role::Parent,
            'etablissement_id' => $this->ecoleA->id,
        ]);
        $parent->eleves()->attach($eleveA->id);

        $reponse = $this->withToken($this->login($parent))->getJson('/api/v1/espace/enfants');

        $reponse->assertOk();
        $this->assertSame([$eleveA->id], $this->identifiants($reponse->json('data')));
    }

    // ------------------------------------------------------------ plateforme

    public function test_l_admin_plateforme_ne_peut_pas_lire_les_donnees_d_une_ecole(): void
    {
        $this->eleve($this->ecoleA, 'ELV-A1');
        $this->eleve($this->ecoleB, 'ELV-B1');

        // L'administration plateforme supervise la flotte, elle n'est pas le
        // compte d'une école. Lire un annuaire d'élèves lui donnerait le dossier
        // de tous les clients, ce que le contrat commercial promet de ne pas
        // faire : une fuite ici ne touche pas une école, elle les touche toutes.
        foreach ([
            '/api/v1/eleves',
            '/api/v1/classes',
            '/api/v1/enseignants',
            '/api/v1/paiements',
            '/api/v1/frais',
            '/api/v1/eleves/export/excel',
            '/api/v1/tableau-honneur',
            '/api/v1/dashboard',
            '/api/v1/trimestres',
            '/api/v1/sms/configuration',
            '/api/v1/calendrier-scolaire',
        ] as $route) {
            $this->withToken($this->login($this->plateforme()))
                ->getJson($route)
                ->assertForbidden();
        }
    }

    public function test_l_admin_plateforme_ne_peut_pas_lire_un_reçu_de_paiement(): void
    {
        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $fraisA = Frais::factory()->create(['annee_scolaire_id' => $this->anneeA->id]);
        $paiement = Paiement::factory()->create([
            'eleve_id' => $eleveA->id,
            'frais_id' => $fraisA->id,
            'statut' => 'paye',
        ]);

        // Un reçu porte le nom de l'élève et le montant versé par sa famille.
        $this->withToken($this->login($this->plateforme()))
            ->getJson("/api/v1/paiements/{$paiement->id}/recu")
            ->assertForbidden();
    }

    public function test_l_admin_plateforme_ne_peut_pas_ecrire_dans_une_ecole(): void
    {
        $this->withToken($this->login($this->plateforme()))
            ->postJson('/api/v1/eleves', [
                'nom' => 'Intrus',
                'prenom' => 'Plateforme',
                'sexe' => 'M',
                'date_naissance' => '2012-01-01',
                'classe_id' => $this->classe($this->ecoleA, $this->anneeA, '6ème A')->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('eleves', ['nom' => 'Intrus']);
    }

    public function test_l_admin_plateforme_voit_des_agregats_sans_donnee_nominative(): void
    {
        $plateforme = $this->plateforme();

        $eleveA = $this->eleve($this->ecoleA, 'ELV-A1');
        $eleveB = $this->eleve($this->ecoleB, 'ELV-B1');
        $this->inscrire($eleveA, $this->classe($this->ecoleA, $this->anneeA, '6ème A'), $this->anneeA);
        $this->inscrire($eleveB, $this->classe($this->ecoleB, $this->anneeB, '6ème B'), $this->anneeB);

        $reponse = $this->withToken($this->login($plateforme))->getJson('/api/v1/plateforme/indicateurs');

        $reponse->assertOk();
        $this->assertSame(2, $reponse->json('data.etablissements'));
        $this->assertSame(2, $reponse->json('data.eleves_actifs'));
        $this->assertCount(2, $reponse->json('data.repartition'));

        // Un agrégat qui ne serait qu'un annuaire déguisé ne vaut rien : la
        // réponse ne doit porter aucun identifiant d'élève.
        $this->assertStringNotContainsString('ELV-A1', $reponse->getContent());
        $this->assertStringNotContainsString('ELV-B1', $reponse->getContent());
    }

    public function test_la_liste_des_etablissements_de_la_plateforme_renseigne_les_compteurs(): void
    {
        $plateforme = $this->plateforme();
        $this->inscrire($this->eleve($this->ecoleA, 'ELV-A1'), $this->classe($this->ecoleA, $this->anneeA, '6ème A'), $this->anneeA);

        $reponse = $this->withToken($this->login($plateforme))->getJson('/api/v1/plateforme/etablissements');

        $reponse->assertOk();
        $this->assertSame(2, $reponse->json('meta.total'));

        $parCode = collect($reponse->json('data'))->keyBy('code');

        $this->assertSame('Collège Alpha', $parCode['COL-A']['nom']);
        $this->assertSame(1, $parCode['COL-A']['eleves_actifs']);
        $this->assertSame(0, $parCode['COL-B']['eleves_actifs']);
        $this->assertSame($this->anneeA->libelle, $parCode['COL-A']['annee_active']);

        // Aucune clé ne doit nommer un élève, un parent ou un enseignant.
        // Le statut et le plan, eux, ont toute leur place : ce sont des faits
        // commerciaux, et sans eux la flotte ne peut pas servir à relancer un
        // impayé. Cette liste est donc une liste blanche, tenue à la main.
        $this->assertSame(
            ['abonnement_jusqua', 'adresse', 'annee_active', 'classes', 'code', 'eleves', 'eleves_actifs', 'enseignants', 'essai_jusqua', 'etablissement_id', 'id', 'nom', 'plan', 'plan_libelle', 'statut', 'statut_libelle', 'type', 'type_libelle', 'ville'],
            collect(array_keys($parCode['COL-A']))->sort()->values()->all(),
        );
    }

    public function test_la_fiche_d_un_etablissement_de_la_plateforme_reste_sans_contenu(): void
    {
        $this->eleve($this->ecoleA, 'ELV-A1');

        $reponse = $this->withToken($this->login($this->plateforme()))
            ->getJson("/api/v1/plateforme/etablissements/{$this->ecoleB->id}");

        $reponse->assertOk();
        $this->assertSame('Collège Bravo', $reponse->json('data.nom'));
        $this->assertSame(0, $reponse->json('data.eleves'));
    }

    public function test_la_fiche_de_pilotage_expose_le_contact_pas_la_liste(): void
    {
        $this->ecoleB->update([
            'telephone' => '+229 01 02 03 04',
            'email' => 'contact@ecole-b.bj',
        ]);

        $fiche = $this->withToken($this->login($this->plateforme()))
            ->getJson("/api/v1/plateforme/etablissements/{$this->ecoleB->id}");

        $fiche->assertOk();
        $this->assertSame('+229 01 02 03 04', $fiche->json('data.telephone'));
        $this->assertSame('contact@ecole-b.bj', $fiche->json('data.email'));

        // La liste, elle, reste blanche : un contact qui fuit à côté de chaque
        // compteur transformerait le tableau de bord en annuaire inter-collèges.
        $liste = $this->withToken($this->login($this->plateforme()))
            ->getJson('/api/v1/plateforme/etablissements');
        $parCode = collect($liste->json('data'))->keyBy('code');
        $this->assertArrayNotHasKey('telephone', $parCode['COL-B']);
        $this->assertArrayNotHasKey('email', $parCode['COL-B']);
    }

    public function test_une_ecole_ne_peut_pat_voir_les_indicateurs_de_la_plateforme(): void
    {
        $this->withToken($this->login($this->directionA))
            ->getJson('/api/v1/plateforme/indicateurs')
            ->assertForbidden();

        $this->withToken($this->login($this->directionA))
            ->getJson('/api/v1/plateforme/etablissements')
            ->assertForbidden();
    }

    /**
     * Compte de l'administration ColLyc : aucun rattachement à une école.
     *
     * Le null n'est pas décoratif. Un compte plateforme rattaché à un collège
     * ferait passer les contrôles de périmètre pour l'école en question : les
     * tests mesureraient alors la protection d'un collège, pas celle de la
     * plateforme.
     */
    private function plateforme(): User
    {
        return User::factory()->create([
            'role' => Role::SuperAdmin,
            'etablissement_id' => null,
        ]);
    }
}
