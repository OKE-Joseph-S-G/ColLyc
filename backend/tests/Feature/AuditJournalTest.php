<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AnneeScolaire;
use App\Models\AuditLog;
use App\Models\Classe;
use App\Models\ConfigSms;
use App\Models\Eleve;
use App\Models\Etablissement;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Journal d'audit de la plateforme : connexions aux comptes et crédits SMS.
 *
 * Le journal répond à « qui a fait quoi » et rien d'autre : aucune donnée
 * scolaire, une seule famille d'événements par opération, et un accès
 * réservé à la console ColLyc.
 */
class AuditJournalTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    private User $plateforme;

    private User $direction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['code' => 'AUD', 'nom' => 'Collège Aubaine']);
        $this->plateforme = User::factory()->create(['role' => Role::SuperAdmin, 'etablissement_id' => null]);
        $this->direction = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecole->id,
            'email' => 'direction@aubaine.bj',
        ]);
        ConfigSms::deLEtablissement($this->ecole->getKey())->update(['prix_unitaire_fcfa' => 25]);
    }

    /** Idées de séparation des identités : voir CreditsSmsPlateformeTest. */
    private function token(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('audit-journal')->plainTextToken;
    }

    private function demander(int $montant): array
    {
        return $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/sms/rechargements', [
                'montant_fcfa' => $montant,
                'reference_versement' => 'OM-77',
            ])
            ->assertCreated()
            ->json('data');
    }

    public function test_une_connexion_reussie_est_consignee_avec_son_adresse(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'direction@aubaine.bj',
            'password' => 'password',
        ])->assertOk();

        $ligne = AuditLog::query()->where('code', 'connexion_reussie')->firstOrFail();

        $this->assertSame($this->direction->id, $ligne->utilisateur_id);
        $this->assertSame('direction@aubaine.bj', $ligne->email);
        $this->assertSame('127.0.0.1', $ligne->ip);
        $this->assertSame($this->ecole->id, $ligne->etablissement_id);
    }

    public function test_une_connexion_echouee_est_consignee(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'direction@aubaine.bj',
            'password' => 'mauvais',
        ])->assertUnprocessable();

        $ligne = AuditLog::query()->where('code', 'connexion_echouee')->firstOrFail();

        $this->assertSame('direction@aubaine.bj', $ligne->email);
        $this->assertSame('127.0.0.1', $ligne->ip);
        $this->assertSame(null, $ligne->utilisateur_id);
    }

    public function test_la_deconnexion_est_consignee(): void
    {
        $jeton = $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'direction@aubaine.bj',
            'password' => 'password',
        ])->json('token');

        $this->withToken($jeton)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'deconnexion',
            'utilisateur_id' => $this->direction->id,
        ]);
    }

    public function test_les_mouvements_de_credits_sms_sont_consignes(): void
    {
        $rechargement = $this->demander(2000);

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'sms_credits_demandes',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->direction->id,
        ]);

        $this->withToken($this->token($this->plateforme))
            ->postJson("/api/v1/plateforme/sms/rechargements/{$rechargement['id']}/activer")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'sms_credits_actives',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->plateforme->id,
        ]);

        $this->withToken($this->token($this->plateforme))
            ->putJson("/api/v1/plateforme/sms/ecoles/{$this->ecole->getKey()}/tarif", ['prix_unitaire_fcfa' => 30])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'sms_tarif_modifie',
            'etablissement_id' => $this->ecole->id,
        ]);
    }

    public function test_le_refus_de_credits_est_consigne_avec_son_motif(): void
    {
        $rechargement = $this->demander(2000);

        $this->withToken($this->token($this->plateforme))
            ->postJson("/api/v1/plateforme/sms/rechargements/{$rechargement['id']}/refuser", [
                'motif' => 'Versement introuvable sur le compte Mobile Money.',
            ])
            ->assertOk();

        $ligne = AuditLog::query()->where('code', 'sms_credits_refuses')->firstOrFail();

        $this->assertSame($this->ecole->id, $ligne->etablissement_id);
        $this->assertStringContainsString('Versement introuvable', $ligne->detail);
    }

    public function test_seule_la_plateforme_lit_le_journal_et_se_filtre_par_categorie(): void
    {
        $this->demander(2000);

        $this->postJson('/api/v1/auth/login', [
            'identifiant' => 'direction@aubaine.bj',
            'password' => 'password',
        ])->assertOk();

        // L'école n'accède pas au journal : il est à ColLyc, pas aux clients.
        $this->withToken($this->token($this->direction))
            ->getJson('/api/v1/plateforme/audit')
            ->assertForbidden();

        $this->withToken($this->token($this->plateforme))
            ->getJson('/api/v1/plateforme/audit?categorie=sms')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'sms_credits_demandes')
            ->assertJsonPath('meta.total', 1);

        $this->withToken($this->token($this->plateforme))
            ->getJson('/api/v1/plateforme/audit?categorie=connexions')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_un_encaissement_scolaire_est_consigne_sans_nom_d_eleve(): void
    {
        [$eleve, $frais] = array_values($this->preparerScolarite());

        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/paiements', [
                'eleve_id' => $eleve->id,
                'frais_id' => $frais->id,
                'montant' => 25000,
                'date_paiement' => now()->toDateString(),
                'mode_paiement' => 'especes',
            ])
            ->assertCreated();

        $ligne = AuditLog::query()->where('code', 'paiement_enregistre')->firstOrFail();

        $this->assertSame($this->ecole->id, $ligne->etablissement_id);
        $this->assertSame($this->direction->id, $ligne->utilisateur_id);

        // Le détail dit combien a été encaissé et pour quoi, jamais pour qui.
        $this->assertStringContainsString('25000', $ligne->detail);
        $this->assertStringNotContainsString('ZINSOU', $ligne->detail);
        $this->assertStringNotContainsString($eleve->matricule, $ligne->detail);
    }

    public function test_la_vie_des_comptes_de_l_ecole_est_consignee(): void
    {
        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/comptes-ecole', [
                'name' => 'Conseiller Ben',
                'email' => 'censeur@aubaine.bj',
                'password' => 'motdepasse1',
            ])
            ->assertCreated();

        $censeur = User::query()->where('email', 'censeur@aubaine.bj')->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'compte_ecole_cree',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->direction->id,
        ]);

        $this->withToken($this->token($this->direction))
            ->postJson("/api/v1/comptes-ecole/{$censeur->id}/mot-de-passe", ['password' => 'nouveaumdp1'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'compte_ecole_mdp',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->direction->id,
        ]);

        $this->withToken($this->token($this->direction))
            ->patchJson("/api/v1/comptes-ecole/{$censeur->id}")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'compte_ecole_bascule',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->direction->id,
        ]);
    }

    public function test_la_gestion_des_comptes_plateforme_est_consignee(): void
    {
        $compte = $this->withToken($this->token($this->plateforme))
            ->postJson('/api/v1/plateforme/utilisateurs', [
                'name' => 'Ops ColLyc',
                'email' => 'ops@collyc.com',
                'password' => 'motdepasse1',
            ])
            ->assertCreated()
            ->json('data');

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'compte_plateforme_cree',
            'utilisateur_id' => $this->plateforme->id,
        ]);

        $this->withToken($this->token($this->plateforme))
            ->patchJson("/api/v1/plateforme/utilisateurs/{$compte['id']}")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'compte_plateforme_bascule',
            'utilisateur_id' => $this->plateforme->id,
        ]);
    }

    public function test_les_demandes_support_sont_consignees_des_deux_cotes(): void
    {
        $ticket = $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/support/tickets', [
                'sujet' => 'Le reçu PDF ne se télécharge pas',
                'message' => 'Le bouton reçu renvoie une erreur.',
            ])
            ->assertCreated()
            ->json('data');

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'ticket_ouvert',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->direction->id,
        ]);

        // La réponse de l'école rouvre un fil considéré réglé.
        $this->withToken($this->token($this->direction))
            ->postJson("/api/v1/support/tickets/{$ticket['id']}/messages", ['message' => 'Cela arrive encore.'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'ticket_reponse',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->direction->id,
        ]);

        // La plateforme répond puis pilote le statut.
        $this->withToken($this->token($this->plateforme))
            ->postJson("/api/v1/plateforme/tickets/{$ticket['id']}/repondre", ['reponse' => 'Cache vidé, réessayez.'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'ticket_reponse',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->plateforme->id,
        ]);

        $this->withToken($this->token($this->plateforme))
            ->patchJson("/api/v1/plateforme/tickets/{$ticket['id']}/statut", ['statut' => 'en_cours'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'code' => 'ticket_statut',
            'etablissement_id' => $this->ecole->id,
            'utilisateur_id' => $this->plateforme->id,
        ]);
    }

    public function test_le_journal_complet_ne_fuit_aucune_donnee_d_eleve(): void
    {
        [$eleve] = array_values($this->preparerScolarite());

        $this->withToken($this->token($this->direction))
            ->postJson('/api/v1/paiements', [
                'eleve_id' => $eleve->id,
                'montant' => 25000,
                'frais_id' => Frais::query()->firstOrFail()->id,
                'date_paiement' => now()->toDateString(),
                'mode_paiement' => 'especes',
            ])
            ->assertCreated();

        $contenu = $this->withToken($this->token($this->plateforme))
            ->getJson('/api/v1/plateforme/audit')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'paiement_enregistre')
            ->getContent();

        $this->assertStringNotContainsString('ZINSOU', $contenu);
        $this->assertStringNotContainsString($eleve->matricule, $contenu);
    }

    /**
     * Un élève et un frais de l'école du test, prêts pour un encaissement.
     *
     * @return array{eleve: Eleve, frais: Frais}
     */
    private function preparerScolarite(): array
    {
        $annee = AnneeScolaire::factory()->create(['etablissement_id' => $this->ecole->id, 'active' => true]);
        $classe = Classe::factory()->create(['etablissement_id' => $this->ecole->id, 'annee_scolaire_id' => $annee->id]);
        $eleve = Eleve::factory()->create([
            'etablissement_id' => $this->ecole->id,
            'nom' => 'ZINSOU',
            'prenoms' => 'Michaël',
        ]);
        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
        ]);
        $frais = Frais::factory()->create(['annee_scolaire_id' => $annee->id, 'montant' => 25000]);

        return ['eleve' => $eleve, 'frais' => $frais];
    }
}
