<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ConfigSms;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Crédits SMS : le directeur verse et déclare, la plateforme vérifie et crédite.
 *
 * La passerelle de paiement ayant disparu, deux personnes interviennent
 * nécessairement. Ce fichier mesure que la première ne peut pas se servir
 * elle-même (tarif, solde, traitement) et que la seconde crédite toujours
 * l'école du demandeur, jamais une autre.
 */
class CreditsSmsPlateformeTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecoleA;

    private Etablissement $ecoleB;

    private User $plateforme;

    private User $directionA;

    private User $directionB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecoleA = Etablissement::factory()->create(['code' => 'SMS-A', 'nom' => 'Collège Alpha']);
        $this->ecoleB = Etablissement::factory()->create(['code' => 'SMS-B', 'nom' => 'Collège Bravo']);

        $this->plateforme = User::factory()->create([
            'role' => Role::SuperAdmin,
            'etablissement_id' => null,
        ]);
        $this->directionA = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecoleA->id,
        ]);
        $this->directionB = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $this->ecoleB->id,
        ]);

        $this->tarif($this->ecoleA, 25);
        $this->tarif($this->ecoleB, 40);
    }

    /**
     * Jeton du compte donné : le garde Sanctum est partagé entre les requêtes
     * d'un même test, on le vide pour ne jamais rester identifié comme le
     * compte précédent.
     */
    private function token(User $utilisateur): string
    {
        Auth::forgetGuards();

        return $utilisateur->createToken('credits-sms')->plainTextToken;
    }

    private function tarif(Etablissement $ecole, int $prix): void
    {
        ConfigSms::deLEtablissement($ecole->getKey())->update(['prix_unitaire_fcfa' => $prix]);
    }

    private function demander(User $directeur, int $montant, string $reference = 'OM-1'): array
    {
        return $this->withToken($this->token($directeur))
            ->postJson('/api/v1/sms/rechargements', [
                'montant_fcfa' => $montant,
                'reference_versement' => $reference,
            ])
            ->assertCreated()
            ->json('data');
    }

    public function test_une_direction_ne_peut_fixer_ni_son_tarif_ni_son_solde(): void
    {
        $token = $this->token($this->directionA);

        foreach (['prix_unitaire_fcfa' => 1, 'solde_sms' => 999999, 'commission_pourcentage' => 0] as $champ => $valeur) {
            $this->withToken($token)->putJson('/api/v1/sms/configuration', [
                'driver' => 'log',
                'sender' => 'ALPHA',
                $champ => $valeur,
            ])->assertUnprocessable()->assertJsonPath('code', 'champ_reserve_plateforme');
        }

        // Le tarif de l'école n'est pas éditable depuis la console de l'école.
        $this->withToken($token)
            ->putJson("/api/v1/plateforme/sms/ecoles/{$this->ecoleA->getKey()}/tarif", [
                'prix_unitaire_fcfa' => 1,
            ])
            ->assertForbidden();

        $this->token($this->plateforme);

        $this->assertSame(25, ConfigSms::deLEtablissement($this->ecoleA->getKey())->refresh()->prix_unitaire_fcfa);
        $this->assertSame(0, ConfigSms::deLEtablissement($this->ecoleA->getKey())->refresh()->solde_sms);
    }

    public function test_seule_la_plateforme_lit_et_traite_les_demandes(): void
    {
        $demandeA = $this->demander($this->directionA, 5000);

        $direction = $this->token($this->directionA);

        $this->withToken($direction)->getJson('/api/v1/plateforme/sms/rechargements')->assertForbidden();

        // Sa propre demande : la route existe, mais seul ColLyc la traite.
        $this->withToken($direction)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demandeA['id']}/activer")
            ->assertForbidden();

        $this->withToken($direction)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demandeA['id']}/refuser", ['motif' => 'Non'])
            ->assertForbidden();

        // Celle d'une autre école n'existe même pas pour elle : répondre
        // « interdit » confirmerait que ce dossier existe ailleurs.
        $demandeB = $this->demander($this->directionB, 2000);

        $this->withToken($direction)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demandeB['id']}/activer")
            ->assertNotFound();

        $this->withToken($direction)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demandeB['id']}/refuser", ['motif' => 'Non'])
            ->assertNotFound();
    }

    public function test_une_famille_ne_peut_pas_demander_de_credit_sms(): void
    {
        foreach ([Role::Parent, Role::Enseignant, Role::Eleve] as $role) {
            $token = $this->token(User::factory()->create(['role' => $role]));

            $this->withToken($token)
                ->postJson('/api/v1/sms/rechargements', ['montant_fcfa' => 5000])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('sms_rechargements', 0);
    }

    public function test_l_attribution_credite_l_ecole_du_demandeur_et_aucune_autre(): void
    {
        // 5000 FCFA à 25 FCFA le SMS, sans commission : 200 SMS.
        $demande = $this->demander($this->directionA, 5000);

        $this->assertSame(200, $demande['quantite_sms']);
        $this->assertSame('en_attente', $demande['statut']);

        // La file plateforme mélange les écoles et dit d'où vient chaque ligne.
        $liste = $this->withToken($this->token($this->plateforme))
            ->getJson('/api/v1/plateforme/sms/rechargements')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $liste);
        $this->assertSame('Collège Alpha', $liste[0]['ecole']);
        $this->assertSame('OM-1', $liste[0]['reference_versement']);

        $this->withToken($this->token($this->plateforme))
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demande['id']}/activer")
            ->assertOk()
            ->assertJsonPath('data.statut', 'traitee')
            ->assertJsonPath('solde_sms', 200);

        $this->token($this->plateforme);

        $this->assertSame(200, ConfigSms::deLEtablissement($this->ecoleA->getKey())->refresh()->solde_sms);
        $this->assertSame(0, ConfigSms::deLEtablissement($this->ecoleB->getKey())->refresh()->solde_sms);
    }

    public function test_une_demande_ne_se_tranche_qu_une_seule_fois(): void
    {
        $demande = $this->demander($this->directionA, 5000);

        $plateforme = $this->token($this->plateforme);

        $this->withToken($plateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demande['id']}/activer")
            ->assertOk();

        $this->withToken($plateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demande['id']}/activer")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'demande_deja_traitee');

        // Un refus arrive après coup : le crédit a déjà eu lieu.
        $this->withToken($plateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demande['id']}/refuser", ['motif' => 'Trop tard'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'demande_deja_traitee');

        $this->token($this->plateforme);

        $this->assertSame(200, ConfigSms::deLEtablissement($this->ecoleA->getKey())->refresh()->solde_sms);
    }

    public function test_un_refus_requiert_un_motif_et_prévient_la_direction(): void
    {
        $demande = $this->demander($this->directionA, 5000);

        $plateforme = $this->token($this->plateforme);

        // Un refus silencieux laisserait l'école attendre des SMS qui ne
        // viendront pas : le motif est obligatoire.
        $this->withToken($plateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demande['id']}/refuser", [])
            ->assertUnprocessable();

        $this->withToken($plateforme)
            ->postJson("/api/v1/plateforme/sms/rechargements/{$demande['id']}/refuser", [
                'motif' => 'Versement introuvable sur le compte ColLyc.',
            ])
            ->assertOk()
            ->assertJsonPath('data.statut', 'rejetee');

        $this->assertDatabaseHas('sms_rechargements', [
            'id' => $demande['id'],
            'statut' => 'rejetee',
            'motif' => 'Versement introuvable sur le compte ColLyc.',
            'traite_par_id' => $this->plateforme->id,
        ]);

        $this->token($this->plateforme);
        $this->assertSame(0, ConfigSms::deLEtablissement($this->ecoleA->getKey())->refresh()->solde_sms);

        // Une notification pour ColLyc à la demande, une pour la direction au refus.
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_une_ecole_ne_lit_que_ses_propres_demandes(): void
    {
        $this->demander($this->directionA, 5000, 'OM-A');
        $this->demander($this->directionB, 3000, 'OM-B');

        $chezA = $this->withToken($this->token($this->directionA))
            ->getJson('/api/v1/sms/rechargements')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $chezA);
        $this->assertSame('OM-A', $chezA[0]['reference_versement']);

        $chezB = $this->withToken($this->token($this->directionB))
            ->getJson('/api/v1/sms/rechargements')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $chezB);
        $this->assertSame('OM-B', $chezB[0]['reference_versement']);
    }
}
