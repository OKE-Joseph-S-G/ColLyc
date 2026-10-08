<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Etablissement;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RappelsEcheancesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Monde de base : année active, classe, parent rattaché, élève inscrit.
     *
     * @return array{annee: AnneeScolaire, eleve: Eleve, parent: User}
     */
    private function monde(): array
    {
        $annee = AnneeScolaire::factory()->create(['active' => true]);
        $classe = Classe::factory()->create();
        $classe->update(['annee_scolaire_id' => $annee->id]);

        $parent = User::factory()->create(['role' => Role::Parent]);
        $eleve = Eleve::factory()->create([
            'tuteur_email' => $parent->email,
            'tuteur_telephone' => '97 00 00 00',
        ]);
        $parent->eleves()->attach($eleve->id);

        Inscription::factory()->create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => StatutInscription::Actif,
        ]);

        return ['annee' => $annee, 'eleve' => $eleve, 'parent' => $parent];
    }

    private function logSms(): void
    {
        config(['services.sms.driver' => 'log']);
    }

    public function test_le_rappel_j7_part_pour_le_tuteur_en_dette(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->addDays(7)->toDateString(),
        ]);

        // Vitesse de croisière : un SMS rapide, une notification et une trace.
        $this->artisan('frais:rappels-echeances');

        $this->assertDatabaseHas('rappels_echeances', ['delai' => 'j7', 'statut' => 'envoye']);
        $this->assertDatabaseHas('alertes_envoyees', ['type' => 'echeance_frais', 'canal' => 'sms']);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_l_eleve_qui_a_solde_ne_recue_aucun_rappel(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        $frais = Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->addDays(7)->toDateString(),
        ]);
        Paiement::factory()->create([
            'eleve_id' => $contexte['eleve']->id,
            'frais_id' => $frais->id,
            'montant' => 25000,
            'statut' => 'paye',
        ]);

        $this->artisan('frais:rappels-echeances');

        $this->assertDatabaseCount('rappels_echeances', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_un_rappel_ne_part_jamais_deux_fois(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->toDateString(),
        ]);

        $this->artisan('frais:rappels-echeances');
        $this->artisan('frais:rappels-echeances');

        $this->assertDatabaseCount('rappels_echeances', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_les_trois_delais_suivent_la_date_de_reference(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        $frais = Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->addDays(7)->toDateString(),
        ]);

        // J-7 : l'échéance est dans une semaine.
        $this->artisan('frais:rappels-echeances');

        // J-1 le lendemain, J le jour même : même élève, trois rappels ciblés.
        $this->artisan('frais:rappels-echeances', ['--date' => now()->addDays(6)->toDateString()]);

        $this->artisan('frais:rappels-echeances', ['--date' => now()->addDays(7)->toDateString()]);

        $this->assertDatabaseCount('rappels_echeances', 3);
        $this->assertDatabaseHas('rappels_echeances', ['frais_id' => $frais->id, 'delai' => 'j7']);
        $this->assertDatabaseHas('rappels_echeances', ['frais_id' => $frais->id, 'delai' => 'j1']);
        $this->assertDatabaseHas('rappels_echeances', ['frais_id' => $frais->id, 'delai' => 'j0']);
    }

    public function test_un_frais_sans_echeance_ne_declenche_rien(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => null,
        ]);
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 12000,
            'echeance' => now()->addDays(35)->toDateString(),
        ]);

        $this->artisan('frais:rappels-echeances');

        $this->assertDatabaseCount('rappels_echeances', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_le_ciblage_ignore_les_eleves_d_une_autre_annee(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->addDays(7)->toDateString(),
        ]);

        // Un élève inscrit dans une autre année ne doit pas recevoir le rappel.
        $autreAnnee = AnneeScolaire::factory()->create();
        $autreEleve = Eleve::factory()->create(['tuteur_telephone' => '96 00 00 00']);
        Inscription::factory()->create([
            'eleve_id' => $autreEleve->id,
            'classe_id' => Classe::factory()->create()->id,
            'annee_scolaire_id' => $autreAnnee->id,
            'statut' => StatutInscription::Actif,
        ]);

        $this->artisan('frais:rappels-echeances');

        $this->assertDatabaseCount('rappels_echeances', 1);
        $this->assertDatabaseHas('rappels_echeances', ['eleve_id' => $contexte['eleve']->id]);
        $this->assertMissingRappelPour($autreEleve->id);
    }

    public function test_le_rappel_sans_telephone_notifie_le_compte_parent(): void
    {
        $contexte = $this->monde();
        $contexte['eleve']->update(['tuteur_telephone' => null]);
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->addDays(1)->toDateString(),
        ]);

        $this->artisan('frais:rappels-echeances');

        $this->assertDatabaseHas('rappels_echeances', ['delai' => 'j1', 'statut' => 'sans_contact']);
        $this->assertDatabaseCount('alertes_envoyees', 0);
        // La notification dans l'application part quand même vers le compte parent.
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_la_direction_est_informee_des_familles_en_retard(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        $etablissementId = (int) $contexte['annee']->etablissement_id;
        $directeur = User::factory()->create(['role' => Role::Directeur, 'etablissement_id' => $etablissementId]);
        $censeur = User::factory()->create(['role' => Role::Censeur, 'etablissement_id' => $etablissementId]);

        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->toDateString(),
        ]);

        $this->artisan('frais:rappels-echeances');

        // Le parent reçoit son SMS ; chacune des deux têtes de l'école reçoit
        // le récap « N famille(s) restent à régler », via la cloche.
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('rappels_echeances', 1);
        $this->assertDatabaseCount('notifications', 3);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $directeur->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $censeur->id]);
    }

    public function test_le_rappel_manuel_relance_les_familles_en_retard(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        $directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $contexte['annee']->etablissement_id,
        ]);

        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
            'echeance' => now()->addDays(9)->toDateString(),
        ]);

        $reponse = $this->actingAs($directeur)->postJson('/api/v1/paiements/impayes/rappels');

        $reponse->assertOk();
        $this->assertSame(1, $reponse->json('data.envoyes'));
        $this->assertSame(1, $reponse->json('data.familles'));
        $this->assertDatabaseHas('rappels_echeances', ['delai' => 'manuel', 'statut' => 'envoye']);

        // Un second passage ne renvoie rien : la famille a déjà été relancée.
        $this->actingAs($directeur)->postJson('/api/v1/paiements/impayes/rappels')
            ->assertJsonPath('data.envoyes', 0);
        $this->assertDatabaseCount('rappels_echeances', 1);
    }

    public function test_le_rappel_manuel_ignore_les_familles_a_jour(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        $frais = Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
        ]);
        Paiement::factory()->create([
            'eleve_id' => $contexte['eleve']->id,
            'frais_id' => $frais->id,
            'montant' => 25000,
            'statut' => 'paye',
        ]);
        $directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $contexte['annee']->etablissement_id,
        ]);

        $this->actingAs($directeur)->postJson('/api/v1/paiements/impayes/rappels')
            ->assertOk()
            ->assertJsonPath('data.envoyes', 0);
        $this->assertDatabaseCount('rappels_echeances', 0);
    }

    public function test_le_rappel_manuel_cible_un_eleve_precis(): void
    {
        $this->logSms();
        $contexte = $this->monde();

        $parentB = User::factory()->create(['role' => Role::Parent]);
        $eleveB = Eleve::factory()->create([
            'tuteur_email' => $parentB->email,
            'tuteur_telephone' => '96 00 00 00',
        ]);
        $parentB->eleves()->attach($eleveB->id);
        $classeB = Classe::factory()->create();
        $classeB->update(['annee_scolaire_id' => $contexte['annee']->id]);
        Inscription::factory()->create([
            'eleve_id' => $eleveB->id,
            'classe_id' => $classeB->id,
            'annee_scolaire_id' => $contexte['annee']->id,
            'statut' => StatutInscription::Actif,
        ]);
        $directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $contexte['annee']->etablissement_id,
        ]);

        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
        ]);

        // Cibler uniquement la famille A : B ne reçoit rien à ce passage.
        $this->actingAs($directeur)->postJson('/api/v1/paiements/impayes/rappels', [
            'eleve_id' => $contexte['eleve']->id,
        ])->assertJsonPath('data.envoyes', 1);

        // Puis uniquement la famille B.
        $this->actingAs($directeur)->postJson('/api/v1/paiements/impayes/rappels', [
            'eleve_id' => $eleveB->id,
        ])->assertJsonPath('data.envoyes', 1);
        $this->assertDatabaseCount('rappels_echeances', 2);
    }

    public function test_le_rappel_manuel_est_reserve_a_la_direction(): void
    {
        $contexte = $this->monde();
        Frais::factory()->create([
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 25000,
        ]);

        $this->actingAs($contexte['parent'])
            ->postJson('/api/v1/paiements/impayes/rappels')
            ->assertForbidden();
    }

    public function test_le_rappel_manuel_ne_touche_pas_un_eleve_d_une_autre_ecole(): void
    {
        $this->logSms();
        $contexte = $this->monde();
        $directeur = User::factory()->create([
            'role' => Role::Directeur,
            'etablissement_id' => $contexte['annee']->etablissement_id,
        ]);

        $autreEcole = Etablissement::factory()->create();
        $autreEleve = Eleve::factory()->create(['etablissement_id' => $autreEcole->id, 'tuteur_telephone' => '95 00 00 00']);

        $this->actingAs($directeur)->postJson('/api/v1/paiements/impayes/rappels', [
            'eleve_id' => $autreEleve->id,
        ])->assertNotFound();
        $this->assertDatabaseCount('rappels_echeances', 0);
    }

    public function test_l_ecole_cree_un_frais_avec_echeance(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        $annee = AnneeScolaire::factory()->create(['active' => true]);

        $reponse = $this->actingAs($directeur)->postJson('/api/v1/frais', [
            'libelle' => 'Frais de rentrée',
            'montant' => 30000,
            'annee_scolaire_id' => $annee->id,
            'echeance' => now()->addDays(30)->toDateString(),
        ]);

        $reponse->assertCreated();
        $this->assertSame(now()->addDays(30)->toDateString(), $reponse->json('data.echeance'));
    }

    public function test_une_echeance_passee_est_refusee_a_la_creation(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        $annee = AnneeScolaire::factory()->create(['active' => true]);

        $this->actingAs($directeur)->postJson('/api/v1/frais', [
            'libelle' => 'Frais de rentrée',
            'montant' => 30000,
            'annee_scolaire_id' => $annee->id,
            'echeance' => now()->subDay()->toDateString(),
        ])->assertUnprocessable();
    }

    public function test_l_ecole_fixe_une_echeance_plus_tard(): void
    {
        $directeur = User::factory()->create(['role' => Role::Directeur]);
        $frais = Frais::factory()->create(['echeance' => null]);

        $this->actingAs($directeur)->putJson("/api/v1/frais/{$frais->id}", [
            'echeance' => now()->addDays(15)->toDateString(),
        ])->assertOk();

        $this->assertDatabaseHas('frais', [
            'id' => $frais->id,
            'echeance' => now()->addDays(15)->toDateString(),
        ]);
    }

    private function assertMissingRappelPour(int $eleveId): void
    {
        $this->assertSame(0, DB::table('rappels_echeances')->where('eleve_id', $eleveId)->count());
    }
}
