<?php

namespace Tests\Feature;

use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Models\Etablissement;
use App\Models\TicketSupport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pilotage de la flotte, côté administration plateforme.
 *
 * Ces écrans agrègent des compteurs, pas des dossiers : le MRR ne se déduit
 * que des écoles actives, un essai n'est pas un client, et une école ne voit
 * jamais les tickets d'une autre. Ce sont ces frontières-là qui sont testées,
 * pas la mise en forme des réponses.
 */
class PlateformePilotageTest extends TestCase
{
    use RefreshDatabase;

    private function plateforme(): User
    {
        return User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
    }

    private function token(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('pilotage')->plainTextToken;
    }

    private function ecole(array $attributs = []): Etablissement
    {
        return Etablissement::factory()->create($attributs);
    }

    // --- Indicateurs, statistiques, facturation --------------------------

    public function test_les_indicateurs_exposent_repartitions_croissance_et_mrr(): void
    {
        $this->ecole(['statut' => StatutEtablissement::Actif, 'plan' => PlanColLyc::Standard]);
        $this->ecole(['statut' => StatutEtablissement::EnAttente, 'plan' => PlanColLyc::Decouverte]);

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/indicateurs')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'etablissements', 'eleves_actifs', 'mrr_fcfa',
                    'repartition_plan', 'repartition_statut', 'croissance',
                    'base_facturation',
                ],
            ])
            // Seule l'école active paie : l'essai ne compte pas dans le MRR.
            ->assertJsonPath('data.mrr_fcfa', 15000)
            ->assertJsonCount(12, 'data.croissance');
    }

    public function test_les_statistiques_calculent_le_taux_de_conversion(): void
    {
        $this->ecole(['statut' => StatutEtablissement::Actif, 'plan' => PlanColLyc::Standard]);
        $this->ecole(['statut' => StatutEtablissement::EnAttente]);

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/statistiques')
            ->assertOk()
            ->assertJsonPath('data.conversion.actifs', 1)
            ->assertJsonPath('data.conversion.en_attente', 1)
            ->assertJsonPath('data.conversion.taux', 50)
            ->assertJsonPath('data.totaux.arr_fcfa', 180000);
    }

    public function test_les_abonnements_ne_comptent_pas_une_ecole_bloquee_dans_le_mrr(): void
    {
        $this->ecole(['statut' => StatutEtablissement::Actif, 'plan' => PlanColLyc::Standard]);
        $bloquee = $this->ecole(['statut' => StatutEtablissement::Bloque, 'plan' => PlanColLyc::Pro, 'nom' => 'CEG Bloqué']);

        $reponse = $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/abonnements')
            ->assertOk()
            ->assertJsonPath('data.mrr_fcfa', 15000);

        $this->assertContains(
            'CEG Bloqué',
            array_column($reponse->json('data.a_relancer'), 'nom'),
        );

        // Le plan Pro est bien réparti, mais son école bloquée ne rapporte rien.
        $pro = collect($reponse->json('data.par_plan'))->firstWhere('plan', 'pro');
        $this->assertSame(1, $pro['etablissements']);
        $this->assertSame(0, $pro['revenus_mensuels_fcfa']);
    }

    public function test_les_essais_reperent_les_fins_prochaines_et_les_expires(): void
    {
        $this->ecole(['statut' => StatutEtablissement::EnAttente, 'essai_jusqua' => now()->addDays(3)->toDateString()]);
        $this->ecole(['statut' => StatutEtablissement::EnAttente, 'essai_jusqua' => now()->subDay()->toDateString()]);

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/essais')
            ->assertOk()
            ->assertJsonCount(1, 'data.expirant_bientot')
            ->assertJsonCount(1, 'data.expires');
    }

    public function test_le_journal_global_liste_les_decisions_d_abonnement(): void
    {
        $ecole = $this->ecole(['statut' => StatutEtablissement::Actif, 'plan' => PlanColLyc::Standard]);

        $this->withToken($this->token($this->plateforme()))
            ->patchJson("/api/v1/plateforme/etablissements/{$ecole->id}", [
                'statut' => 'bloque',
                'motif' => 'Impayé depuis deux mois',
            ])
            ->assertOk();

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/journal')
            ->assertOk()
            ->assertJsonPath('data.0.etablissement.id', $ecole->id)
            ->assertJsonPath('data.0.statut_apres', 'bloque')
            ->assertJsonPath('data.0.motif', 'Impayé depuis deux mois')
            ->assertJsonPath('meta.total', 1);
    }

    // --- Comptes plateforme ----------------------------------------------

    public function test_un_compte_plateforme_peut_etre_cree_puis_desactive(): void
    {
        $this->withToken($this->token($this->plateforme()))
            ->postJson('/api/v1/plateforme/utilisateurs', [
                'name' => 'Agent Support',
                'email' => 'support@collyc.bj',
                'password' => 'motdepasse8',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'support@collyc.bj');

        $compte = User::query()->where('email', 'support@collyc.bj')->firstOrFail();

        $this->withToken($this->token($this->plateforme()))
            ->patchJson("/api/v1/plateforme/utilisateurs/{$compte->id}")
            ->assertOk();

        // Le compte fermé ne doit plus pouvoir se connecter.
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'support@collyc.bj',
            'password' => 'motdepasse8',
        ])->assertForbidden()->assertJsonPath('code', 'compte_desactive');
    }

    public function test_un_administrateur_ne_peut_pas_se_desactiver_lui_meme(): void
    {
        $admin = $this->plateforme();

        $this->withToken($this->token($admin))
            ->patchJson("/api/v1/plateforme/utilisateurs/{$admin->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'auto_desactivation_interdite');
    }

    public function test_une_ecole_ne_peut_pas_atteindre_les_comptes_plateforme(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);

        $this->withToken($this->token($directeur))
            ->getJson('/api/v1/plateforme/utilisateurs')
            ->assertForbidden();
    }

    public function test_le_mot_de_passe_d_un_compte_plateforme_peut_etre_reinitialise(): void
    {
        $cible = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $admin = $this->plateforme();

        $this->withToken($this->token($admin))
            ->postJson("/api/v1/plateforme/utilisateurs/{$cible->id}/reinitialiser-mot-de-passe", [
                'password' => 'nouveaumotdepasse8',
            ])
            ->assertOk()
            ->assertJsonPath('data.email', $cible->email)
            ->assertJsonPath('message', 'Mot de passe provisoire émis. Il devra être changé à la première connexion.');

        // Le mot de passe provisoire est imposé : le compte devra le changer.
        $this->assertTrue($cible->fresh()->doit_changer_mot_de_passe);
        $this->assertTrue(Hash::check('nouveaumotdepasse8', $cible->fresh()->password));

        // La décision est tracée au journal d'audit, catégorie « comptes ».
        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/audit?categorie=comptes')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'compte_plateforme_mdp');
    }

    public function test_un_administrateur_ne_peut_pas_reinitialiser_son_propre_mot_de_passe(): void
    {
        $admin = $this->plateforme();

        $this->withToken($this->token($admin))
            ->postJson("/api/v1/plateforme/utilisateurs/{$admin->id}/reinitialiser-mot-de-passe", [
                'password' => 'nouveaumotdepasse8',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'auto_reinitialisation_interdite');
    }

    // --- Création manuelle d'école ---------------------------------------

    public function test_le_super_administrateur_cree_une_ecole_en_saisie_manuelle(): void
    {
        $this->withToken($this->token($this->plateforme()))
            ->postJson('/api/v1/plateforme/etablissements', [
                'nom' => 'Collège Privé de la Roseraie',
                'type' => 'prive',
                'ville' => 'Cotonou',
                'adresse' => 'Fidjrossè',
                'telephone' => '+229 01 23 45 67',
                'directeur_nom' => 'Aïcha Zinsou',
                'directeur_email' => 'aicha.zinsou@roseraie.bj',
                'directeur_telephone' => '+229 97 00 00 00',
                'password' => 'motdepasse8',
                'password_confirmation' => 'motdepasse8',
            ])
            ->assertCreated()
            ->assertJsonPath('data.nom', 'Collège Privé de la Roseraie')
            ->assertJsonPath('data.directeur.email', 'aicha.zinsou@roseraie.bj')
            ->assertJsonStructure(['data' => ['code', 'annee_scolaire', 'statut', 'plan', 'essai_jusqua']]);

        // L'école démarre en essai Découverte, avec année et trimestres.
        $ecole = Etablissement::query()->where('nom', 'Collège Privé de la Roseraie')->firstOrFail();
        $this->assertSame('en_attente', $ecole->statut->value);
        $this->assertSame('decouverte', $ecole->plan->value);
        $this->assertSame(now()->addDays(Etablissement::DureeEssaiJours)->toDateString(), $ecole->essai_jusqua?->toDateString());
        $this->assertNotNull($ecole->anneesScolaires()->where('active', true)->first());

        // Le directeur est rattaché et doit changer le mot de passe provisoire.
        $directeur = User::query()->where('email', 'aicha.zinsou@roseraie.bj')->firstOrFail();
        $this->assertSame((int) $ecole->id, (int) $directeur->etablissement_id);
        $this->assertTrue($directeur->doit_changer_mot_de_passe);

        // La naissance de l'école est tracée dans le journal des abonnements.
        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/audit?categorie=abonnement')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'etablissement_cree')
            ->assertJsonPath('data.0.etablissement.id', $ecole->id);
    }

    public function test_une_ecole_ne_peut_pas_se_fabriquer_une_seconde_ecole(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);

        $this->withToken($this->token($directeur))
            ->postJson('/api/v1/plateforme/etablissements', [
                'nom' => 'École pirate',
                'type' => 'public',
                'directeur_nom' => 'Pirate',
                'directeur_email' => 'pirate@exemple.bj',
                'password' => 'motdepasse8',
                'password_confirmation' => 'motdepasse8',
            ])
            ->assertForbidden();
    }

    // --- Support ----------------------------------------------------------

    public function test_une_ecole_ouvre_un_ticket_et_la_plateforme_repond(): void
    {
        $ecole = $this->ecole();
        $directeur = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecole->id]);

        $this->withToken($this->token($directeur))
            ->postJson('/api/v1/support/tickets', [
                'sujet' => 'Import des notes impossible',
                'message' => 'Le fichier CSV est refusé sans message.',
                'priorite' => 'haute',
            ])
            ->assertCreated()
            ->assertJsonPath('data.statut', 'ouvert');

        $ticket = TicketSupport::query()->firstOrFail();

        $this->withToken($this->token($this->plateforme()))
            ->getJson('/api/v1/plateforme/tickets')
            ->assertOk()
            ->assertJsonPath('data.0.id', $ticket->id)
            ->assertJsonPath('data.0.etablissement.id', $ecole->id);

        $this->withToken($this->token($this->plateforme()))
            ->postJson("/api/v1/plateforme/tickets/{$ticket->id}/repondre", [
                'reponse' => 'Utilisez le modèle fourni en pièce jointe du guide.',
            ])
            ->assertOk()
            ->assertJsonPath('data.statut', 'resolu')
            ->assertJsonPath('data.reponse', 'Utilisez le modèle fourni en pièce jointe du guide.');
    }

    public function test_une_ecole_ne_voit_pas_les_tickets_d_une_autre(): void
    {
        $ecoleA = $this->ecole();
        $ecoleB = $this->ecole();
        $directionA = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecoleA->id]);
        $directionB = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $ecoleB->id]);

        $this->withToken($this->token($directionA))
            ->postJson('/api/v1/support/tickets', [
                'sujet' => 'Problème propre à A',
                'message' => 'Détail.',
            ])
            ->assertCreated();

        $this->withToken($this->token($directionB))
            ->getJson('/api/v1/support/tickets')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
