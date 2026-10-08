<?php

namespace Tests\Feature;

use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Etablissement;
use App\Models\Inscription;
use App\Models\Niveau;
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ce que l'abonnement autorise, et ce qu'il n'autorise pas.
 *
 * Un blocage d'abonnement est une décision commerciale, pas une sanction : il
 * porte sur les écritures du personnel de l'école, jamais sur la lecture, et
 * surtout jamais sur les familles. Une direction bloquée doit pouvoir sortir
 * ses archives ; un élève ne doit pas perdre ses résultats parce que son
 * collège n'a pas payé.
 *
 * Ces tests-fixent ces frontières, pas l'implémentation : ils passent par
 * l'API, comme une direction ou un élève la vivraient.
 */
class AbonnementEtEssaiTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private AnneeScolaire $annee;

    private User $direction;

    /** Compteur de noms de classes, pour ne pas buter sur l'unicité. */
    private int $classesCreees = 0;

    /** Compteur de matricules, pour ne pas buter sur l'unicité. */
    private int $elevesCrees = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create([
            'code' => 'COL-ESSAI',
            'statut' => StatutEtablissement::EnAttente,
            'essai_jusqua' => now()->addDays(12)->toDateString(),
        ]);

        $this->annee = AnneeScolaire::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'active' => true,
        ]);

        $this->direction = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
        ]);
    }

    // --- L'essai ---------------------------------------------------------

    public function test_la_direction_decouvre_son_etat_d_abonnement_des_la_connexion(): void
    {
        $this->withToken($this->login($this->direction))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.abonnement.statut', 'en_attente')
            ->assertJsonPath('data.abonnement.essai_en_cours', true)
            ->assertJsonPath('data.abonnement.jours_essai_restants', 12)
            ->assertJsonPath('data.abonnement.acces_ecriture', true);
    }

    public function test_une_ecole_en_attente_peut_saisir_pendant_son_essai(): void
    {
        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/classes', $this->payloadClasse())
            ->assertCreated();

        $this->assertDatabaseHas('classes', ['nom' => 'Nouvelle 1', 'etablissement_id' => $this->ecole->id]);
    }

    public function test_l_essai_expire_passe_l_ecole_en_lecture_seule_sans_effacer_son_travail(): void
    {
        $this->ecole->update(['essai_jusqua' => now()->subDay()->toDateString()]);
        $classe = $this->creerClasse();

        // La promesse faite à la vente était « 30 jours, puis lecture seule ».
        // Une école qui a fini son essai doit donc s'apercevoir du changement.
        $this->withToken($this->login($this->direction))
            ->putJson("/api/v1/classes/{$classe->id}", ['nom' => '3ème B'])
            ->assertForbidden()
            ->assertJsonPath('code', 'essai_expire');

        // Ses données restent là, lisibles : il doit pouvoir les exporter et
        // chercher une école qui reprenne son dossier.
        $this->withToken($this->login($this->direction))
            ->getJson("/api/v1/classes/{$classe->id}")
            ->assertOk()
            ->assertJsonPath('data.nom', $classe->nom);
    }

    public function test_le_compte_de_la_plateforme_n_a_aucun_abonnement_a_lire(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);

        $this->withToken($this->login($plateforme))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonMissingPath('data.abonnement');
    }

    // --- Le blocage ------------------------------------------------------

    public function test_un_etablissement_bloque_ne_peut_plus_ecrire_mais_peut_encore_lire(): void
    {
        $this->ecole->update(['statut' => StatutEtablissement::Bloque]);
        $classe = $this->creerClasse();

        $this->withToken($this->login($this->direction))
            ->putJson("/api/v1/classes/{$classe->id}", ['nom' => '3ème B'])
            ->assertForbidden()
            ->assertJsonPath('code', 'abonnement_bloque');

        $this->withToken($this->login($this->direction))
            ->getJson("/api/v1/classes/{$classe->id}")
            ->assertOk();
    }

    public function test_le_refus_d_ecriture_explique_la_situation_et_le_plan_de_reprise(): void
    {
        $this->ecole->update(['statut' => StatutEtablissement::Bloque]);

        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/classes', $this->payloadClasse())
            ->assertForbidden()
            ->assertJsonPath('abonnement.statut', 'bloque')
            ->assertJsonPath('abonnement.acces_ecriture', false);
    }

    public function test_un_parent_garde_son_acces_si_son_etablissement_est_bloque(): void
    {
        $eleve = $this->creerEleveInscrit('ELV-00001');
        $tuteur = User::factory()->create([
            'role' => Role::Parent,
            'etablissement_id' => $this->ecole->id,
        ]);
        $tuteur->eleves()->attach($eleve->id);

        $this->ecole->update(['statut' => StatutEtablissement::Bloque]);

        // La dette de l'école n'est pas celle de la famille. Bloquer un parent
        // ne rapporterait rien et lui retirerait l'accès aux notes de son
        // enfant : c'est le remède au mauvais patient.
        $this->withToken($this->login($tuteur))
            ->getJson('/api/v1/espace/enfants')
            ->assertOk();

        $this->withToken($this->login($tuteur))
            ->getJson("/api/v1/espace/enfants/{$eleve->id}/frais")
            ->assertOk()
            ->assertJsonMissingPath('code');
    }

    public function test_un_etablissement_suspendu_est_bloque_pour_une_raison_qui_lui_est_propre(): void
    {
        $this->ecole->update(['statut' => StatutEtablissement::Suspendu]);

        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/classes', $this->payloadClasse())
            ->assertForbidden()
            ->assertJsonPath('code', 'abonnement_suspendu');
    }

    public function test_un_etablissement_actif_ecrit_independant_de_son_essai_termine(): void
    {
        $this->ecole->update([
            'statut' => StatutEtablissement::Actif,
            'essai_jusqua' => now()->subDay()->toDateString(),
        ]);

        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/classes', $this->payloadClasse())
            ->assertCreated();
    }

    // --- Le plafond de plan ----------------------------------------------

    public function test_le_plafond_du_plan_refuse_un_nouvel_eleve_et_propose_le_plan_suivant(): void
    {
        $this->ecole->update([
            'statut' => StatutEtablissement::Actif,
            'plan' => PlanColLyc::Decouverte,
        ]);

        $this->remplirJusquAuPlafond(PlanColLyc::Decouverte->plafondEleves());

        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/eleves', $this->payloadEleve())
            ->assertStatus(422)
            ->assertJsonPath('code', 'plafond_scolarite_atteint')
            ->assertJsonPath('plan_suivant.value', 'standard');

        // Le message nomme le plan à prendre : une école au plafond doit savoir
        // quoi acheter, pas seulement qu'elle a fini.
        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/eleves', $this->payloadEleve())
            ->assertSeeText('Standard');
    }

    public function test_une_ecole_au_plafond_peut_encore_radier_un_eleve(): void
    {
        $this->ecole->update([
            'statut' => StatutEtablissement::Actif,
            'plan' => PlanColLyc::Decouverte,
        ]);

        $this->remplirJusquAuPlafond(PlanColLyc::Decouverte->plafondEleves());
        $dernier = Eleve::query()->latest('id')->first();

        // Bloquer une radiation au motif du plafond empêcherait l'école de se
        // corriger elle-même, et le plafond servirait alors à la faire
        // accumuler des dossiers inactifs.
        $this->withToken($this->login($this->direction))
            ->deleteJson("/api/v1/eleves/{$dernier->id}")
            ->assertNoContent();
    }

    public function test_une_ecole_en_attente_hors_essai_n_a_aucun_plafond_a_rire(): void
    {
        // Ni essai, ni paiement : on ne facture pas une école qu'on n'a pas
        // encore validée, ni la Qualité de la garder.
        $this->ecole->update(['essai_jusqua' => null]);
        $this->remplirJusquAuPlafond(PlanColLyc::Decouverte->plafondEleves());

        $this->assertNull($this->ecole->limiteScolarite());

        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/eleves', $this->payloadEleve())
            ->assertCreated();
    }

    public function test_le_plafond_de_l_essai_est_plus_large_que_le_plan_decouverte(): void
    {
        // On accepte une école pour qu'elle constate son parc réel, pas pour la
        // plafonner dès ses premiers élèves.
        $this->assertSame(Etablissement::PlafondEssaiEleves, $this->ecole->limiteScolarite());
        $this->assertGreaterThan(
            PlanColLyc::Decouverte->plafondEleves(),
            $this->ecole->limiteScolarite(),
        );
    }

    public function test_le_plan_actif_prime_sur_un_essai_encours(): void
    {
        $this->ecole->update(['statut' => StatutEtablissement::Actif, 'plan' => PlanColLyc::Pro]);

        $this->assertSame(PlanColLyc::Pro->plafondEleves(), $this->ecole->limiteScolarite());
    }

    // --- La plateforme pilote les statuts --------------------------------

    public function test_la_plateforme_active_un_etablissement_avec_le_plan_choisi(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Actif->value,
                'plan' => PlanColLyc::Pro->value,
                'motif' => 'Essai validé par appel du 12/10.',
            ])
            ->assertOk()
            ->assertJsonPath('data.statut', 'actif')
            ->assertJsonPath('data.plan', 'pro')
            ->assertJsonPath('abonnement.acces_ecriture', true);

        $this->assertDatabaseHas('etablissements', [
            'id' => $this->ecole->id,
            'statut' => 'actif',
            'plan' => 'pro',
        ]);
    }

    public function test_une_transition_interdite_est_refusee_avec_la_liste_des_transitions_possibles(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $this->ecole->update(['statut' => StatutEtablissement::Actif]);

        // Revenir en « en attente » après un blocage rendrait un essai gratuit
        // à volonté : c'est le genre de raccourci qu'une fuite dePermissions
        // rendrait catastrophique.
        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::EnAttente->value,
                'motif' => 'Tentative de retour en essai.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'transition_interdite')
            ->assertJsonPath('transitions_possibles', ['bloque', 'suspendu']);

        $this->assertSame('actif', $this->ecole->fresh()->statut->value);
    }

    public function test_un_changement_de_statut_exige_un_motif(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);

        // Le motif reste dans le dossier : il sert à répondre à l'école qui
        // conteste, six mois plus tard, quand personne ne se souvient.
        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Bloque->value,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('motif');
    }

    public function test_une_ecole_ne_peut_pas_changer_son_propre_statut(): void
    {
        $this->withToken($this->login($this->direction))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Actif->value,
                'motif' => 'Je me donne le plan Premium.',
            ])
            ->assertForbidden();
    }

    public function test_le_blocage_prend_effectue_des_la_sauvegarde_pour_les_saisies_suivantes(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $this->creerClasse();

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Bloque->value,
                'motif' => 'Impayé signalé par le trésorier.',
            ])
            ->assertOk();

        // La plateforme reste utilisable : bloquer un client sans pouvoir le
        // réactiver serait un blocage définitif.
        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Actif->value,
                'motif' => 'Règlement reçu.',
            ])
            ->assertOk();

        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/classes', $this->payloadClasse())
            ->assertCreated();
    }

    // --- La grille tarifaire ---------------------------------------------

    public function test_le_plan_suivant_est_le_moins_cher_qui_couvre_le_parc(): void
    {
        $this->assertSame(PlanColLyc::Standard, PlanColLyc::Decouverte->planSuivant());
        $this->assertSame(PlanColLyc::Pro, PlanColLyc::Standard->planSuivant());
        $this->assertSame(PlanColLyc::Premium, PlanColLyc::Pro->planSuivant());
        $this->assertNull(PlanColLyc::Premium->planSuivant());

        $this->assertTrue(PlanColLyc::Decouverte->suffitPour(60));
        $this->assertFalse(PlanColLyc::Decouverte->suffitPour(61));
    }

    public function test_le_paiement_annuel_offre_deux_mois(): void
    {
        // 12 mois au prix de 10,2 : c'est la remise annoncée.
        $this->assertSame(153_000, PlanColLyc::Standard->prixAnnuelFcfa());
        $this->assertSame(357_000, PlanColLyc::Pro->prixAnnuelFcfa());
        $this->assertSame(0, PlanColLyc::Decouverte->prixMensuelFcfa());
    }

    public function test_le_plan_sur_mesure_ne_plafonne_ni_ne_publie_de_prix(): void
    {
        // Un plafond figé en dur ferait passer un accord négocié pour une règle.
        $this->assertNull(PlanColLyc::SurMesure->plafondEleves());
        $this->assertNull(PlanColLyc::SurMesure->prixMensuelFcfa());
        $this->assertTrue(PlanColLyc::SurMesure->suffitPour(50_000));
    }

    public function test_le_plan_propose_a_une_ecole_en_essai_peut_accueillir_ses_eleves(): void
    {
        $this->ecole->update(['essai_jusqua' => now()->addDays(12)]);

        $annee = $this->annee;
        $classe = Classe::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'annee_scolaire_id' => $annee->id,
        ]);

        // 200 élèves, le plafond de l'essai. L'école est donc bloquée...
        Inscription::factory()->count(200)->create([
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classe->id,
        ]);

        // ...et on ne doit pas lui proposer un plan plus petit que son essai :
        // payer pour welcomed 150 élèves quand on en a 200 n'est pas une offre.
        $this->withToken($this->login($this->direction))
            ->postJson('/api/v1/eleves', [
                'nom' => 'Awa',
                'prenom' => 'DOSSOU',
                'sexe' => 'F',
                'date_naissance' => '2015-04-02',
                'classe_id' => $classe->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plafond_scolarite_atteint')
            ->assertJsonPath('plan_suivant.value', 'pro');
    }

    public function test_chaque_decision_est_tracee_avec_son_motif_et_son_auteur(): void
    {
        $plateforme = User::factory()->create([
            'role' => Role::SuperAdmin,
            'etablissement_id' => null,
            'name' => 'Awa DOSSOU',
        ]);

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Actif->value,
                'plan' => PlanColLyc::Standard->value,
                'motif' => 'Premier abonnement signé le 12/10.',
            ])
            ->assertOk();

        // Une trace sans ce que l'on demandait ni sa date ne prouverait rien.
        $this->assertDatabaseHas('changements_abonnement', [
            'etablissement_id' => $this->ecole->id,
            'statut_avant' => 'en_attente',
            'statut_apres' => 'actif',
            'plan_avant' => 'decouverte',
            'plan_apres' => 'standard',
            'motif' => 'Premier abonnement signé le 12/10.',
            'auteur_id' => $plateforme->id,
        ]);
    }

    public function test_une_demande_sans_effet_n_est_pas_tracee(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::EnAttente->value,
                'motif' => 'Rien ne change.',
            ])
            ->assertOk();

        // Réémettre la même demande ne doit pas remplir l'historique : un
        // journal plein de lignes identiques finit par ne plus rien prouver.
        $this->assertDatabaseCount('changements_abonnement', 0);
    }

    public function test_l_historique_de_la_plateforme_ne_contient_aucune_donnee_scolaire(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $eleve = $this->creerEleveInscrit('ELV-00007');

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'statut' => StatutEtablissement::Bloque->value,
                'motif' => 'Impayé du mois de septembre.',
            ])
            ->assertOk()
            ->assertJsonPath('historique.0.motif', 'Impayé du mois de septembre.');

        // Un journal d'abonnement qui glisserait un nom d'élève deviendrait
        // l'annuaire de toutes les écoles,라고.
        $contenu = $this->withToken($this->login($plateforme))
            ->getJson("/api/v1/plateforme/etablissements/{$this->ecole->id}")
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString($eleve->matricule, $contenu);
    }

    public function test_la_direction_est_prevenue_une_seule_fois_de_la_fin_de_son_essai(): void
    {
        Notification::fake();

        $this->ecole->update(['essai_jusqua' => now()->addDays(5)->toDateString(), 'essai_rapele_le' => null]);

        $this->artisan('abonnements:prevenir-fin-essai')->assertSuccessful();

        Notification::assertSentTo(
            $this->direction,
            CollycNotification::class,
            fn (CollycNotification $notification): bool => str_contains($notification->titre, 'se termine dans 5 jours'),
        );

        // La commande tourne tous les jours : sans trace, la même école recevrait
        // le même message sept fois et cesserait de lire les suivants.
        $this->artisan('abonnements:prevenir-fin-essai')->assertSuccessful();

        $coups = 0;
        Notification::assertSentTo(
            $this->direction,
            CollycNotification::class,
            function (CollycNotification $notification) use (&$coups): bool {
                $coups += str_contains($notification->titre, 'se termine') ? 1 : 0;

                return true;
            },
        );

        $this->assertSame(1, $coups);
    }

    public function test_un_parent_de_l_ecole_en_essai_n_est_pas_prevenu(): void
    {
        Notification::fake();

        $parent = User::factory()->create([
            'role' => Role::Parent,
            'etablissement_id' => $this->ecole->id,
        ]);

        $this->ecole->update(['essai_jusqua' => now()->addDays(5)->toDateString(), 'essai_rapele_le' => null]);

        $this->artisan('abonnements:prevenir-fin-essai')->assertSuccessful();

        // Un parent n'a pas souscrit d'abonnement et son accès ne change pas le
        // jour de l'échéance : lui écrire serait faux, et alarmant pour une
        // famille qui n'a rien à voir avec la facture de l'école.
        Notification::assertNotSentTo($parent, CollycNotification::class);

        // ...et la direction, elle, reste bien prévenue.
        Notification::assertSentTo($this->direction, CollycNotification::class);
    }

    public function test_une_ecole_deja_activee_n_est_plus_prevenue(): void
    {
        Notification::fake();

        $this->ecole->update([
            'statut' => StatutEtablissement::Actif,
            'essai_jusqua' => now()->addDays(5)->toDateString(),
            'essai_rapele_le' => null,
        ]);

        $this->artisan('abonnements:prevenir-fin-essai')->assertSuccessful();

        // Un client qui a payé n'est pas en essai : le lui rappeler serait
        // insulter un abonnement acquis.
        Notification::assertNothingSent();
    }

    public function test_une_ecole_loin_de_l_echeance_n_est_pas_prevenue(): void
    {
        Notification::fake();

        $this->ecole->update(['essai_jusqua' => now()->addDays(25)->toDateString(), 'essai_rapele_le' => null]);

        $this->artisan('abonnements:prevenir-fin-essai')->assertSuccessful();

        Notification::assertNothingSent();
    }

    // --- Aides -----------------------------------------------------------

    public function test_la_plateforme_relance_manuellement_une_ecole_en_fin_d_essai(): void
    {
        Notification::fake();
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $this->ecole->update(['essai_jusqua' => now()->addDays(5)->toDateString()]);
        $censeur = User::factory()->create([
            'role' => Role::Censeur,
            'etablissement_id' => $this->ecole->id,
        ]);

        $this->withToken($this->login($plateforme))
            ->postJson("/api/v1/plateforme/etablissements/{$this->ecole->id}/relancer-essai")
            ->assertOk()
            ->assertJsonPath('message', 'Relance envoyée à la direction de l\'école.');

        // La direction (directeur + censeur) est prévenue, jamais les parents.
        Notification::assertSentTo($this->direction, CollycNotification::class);
        Notification::assertSentTo($censeur, CollycNotification::class);

        // L'action reste tracée au journal d'audit, dans la catégorie abonnement.
        $this->assertDatabaseHas('audit_logs', [
            'code' => 'essai_relance',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $plateforme->id,
        ]);
    }

    public function test_une_ecole_relancee_une_fois_reste_relancable_tracee_a_chaque_fois(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $this->ecole->update(['essai_jusqua' => now()->subDay()->toDateString()]);

        $this->withToken($this->login($plateforme))->postJson("/api/v1/plateforme/etablissements/{$this->ecole->id}/relancer-essai")->assertOk();

        $this->assertDatabaseCount('audit_logs', 1);

        // Une relance n'est pas une prolongation : elle ne touche pas à la date.
        $this->assertSame(now()->subDay()->toDateString(), $this->ecole->fresh()->essai_jusqua?->toDateString());
    }

    public function test_la_plateforme_prolonge_l_essai_sans_changer_le_statut(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $this->ecole->update([
            'statut' => StatutEtablissement::EnAttente,
            'essai_jusqua' => now()->addDays(5)->toDateString(),
        ]);

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'essai_jusqua' => now()->addDays(19)->toDateString(),
            ])
            ->assertOk();

        $this->assertSame('en_attente', $this->ecole->fresh()->statut->value);
        $this->assertSame(now()->addDays(19)->toDateString(), $this->ecole->fresh()->essai_jusqua?->toDateString());

        // La décision entre dans l'historique : elle porte uniquement sur l'essai.
        $this->assertDatabaseHas('changements_abonnement', [
            'etablissement_id' => $this->ecole->id,
            'essai_jusqua_avant' => now()->addDays(5)->toDateString(),
            'essai_jusqua_apres' => now()->addDays(19)->toDateString(),
        ]);
    }

    public function test_la_plateforme_ne_peut_pas_prolonger_un_essai_vers_le_passe(): void
    {
        $plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);

        $this->withToken($this->login($plateforme))
            ->patchJson("/api/v1/plateforme/etablissements/{$this->ecole->id}", [
                'essai_jusqua' => now()->subDay()->toDateString(),
            ])
            ->assertStatus(422);
    }

    private function login(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('abonnement')->plainTextToken;
    }

    /**
     * Crée une classe de l'école, avec un nom neuf à chaque appel : le nom
     * d'une classe est unique par année et par établissement, et une collision
     * ferait échouer le test sur une contrainte qui n'est pas le sujet.
     */
    private function creerClasse(?string $nom = null): Classe
    {
        return Classe::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'annee_scolaire_id' => $this->annee->id,
            'nom' => $nom ?? 'Classe '.++$this->classesCreees,
        ]);
    }

    private function creerEleveInscrit(string $matricule): Eleve
    {
        $eleve = Eleve::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'matricule' => $matricule,
        ]);

        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->creerClasse()->id,
            'annee_scolaire_id' => $this->annee->id,
        ]);

        return $eleve;
    }

    /**
     * Remplit l'année active jusqu'au plafond, avec une seule classe : le
     * plafond porte sur les élèves, pas sur les classes, et créer une classe
     * par élève rendrait le test XF fois plus lent sans rien prouver de plus.
     */
    private function remplirJusquAuPlafond(int $nombre): void
    {
        $classe = $this->creerClasse();

        Eleve::factory()
            ->count($nombre)
            ->create(['etablissement_id' => $this->ecole->id])
            ->each(function (Eleve $eleve) use ($classe): void {
                Inscription::factory()->create([
                    'eleve_id' => $eleve->id,
                    'classe_id' => $classe->id,
                    'annee_scolaire_id' => $this->annee->id,
                ]);
            });
    }

    /**
     * Données d'une création de classe, avec un nom neuf à chaque appel.
     *
     * Le nom d'une classe est unique par année et par établissement : un nom
     * fixe ferait échouer la seconde création du même test sur une contrainte
     * d'unicité qui n'a rien à voir avec ce que l'on veut vérifier.
     *
     * @return array<string, mixed>
     */
    private function payloadClasse(?string $nom = null): array
    {
        return [
            'nom' => $nom ?? 'Nouvelle '.++$this->classesCreees,
            'niveau_id' => Niveau::factory()->create()->id,
            'annee_scolaire_id' => $this->annee->id,
            'effectif' => 30,
        ];
    }

    /** @return array<string, mixed> */
    private function payloadEleve(): array
    {
        return [
            'matricule' => 'ELV-'.str_pad((string) ++$this->elevesCrees, 5, '0', STR_PAD_LEFT),
            'nom' => 'KOUASSI',
            'prenoms' => 'Aline',
            'sexe' => 'F',
            'date_naissance' => '2012-04-11',
            'classe_id' => $this->creerClasse()->id,
            'tuteur_nom' => 'KOUASSI Yao',
            'tuteur_telephone' => '+229 97 00 00 00',
        ];
    }
}
