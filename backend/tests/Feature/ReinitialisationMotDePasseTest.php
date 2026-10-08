<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\CollycNotificationMail;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Réinitialisation du mot de passe par code (e-mail / SMS), côté public.
 *
 * Le parcours ne doit jamais révéler si un identifiant existe : la réponse à
 * la demande de code est identique qu'il y ait un compte ou non. Le code est
 * limité dans le temps et dans le nombre de tentatives, et une réussite coupe
 * toutes les sessions actives.
 */
class ReinitialisationMotDePasseTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_demande_envoie_le_code_par_email_et_par_sms(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);
        config(['services.sms.smspartner.api_key' => 'cle-smspartner-test']);
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $user = $this->ecoleAvecCompte();

        $this->postJson('/api/v1/auth/oubli-mdp', ['identifiant' => $user->email])
            ->assertOk()
            ->assertJsonPath('message', $this->reponseGenerique());

        $user->refresh();

        $this->assertNotNull($user->code_reinitialisation);
        $this->assertSame(6, mb_strlen((string) $user->code_reinitialisation));
        $this->assertTrue($user->code_reinitialisation_expire_le->isFuture());
        $this->assertSame(0, $user->code_reinitialisation_tentatives);

        Mail::assertSent(
            CollycNotificationMail::class,
            fn (CollycNotificationMail $mail): bool => $mail->hasTo($user->email)
                && str_contains($mail->message, (string) $user->code_reinitialisation),
        );

        Http::assertSent(fn ($requete): bool => str_contains($requete->url(), 'api.smspartner.fr')
            && $requete['phoneNumbers'] === '+22959885734'
            && str_contains($requete['message'], (string) $user->code_reinitialisation));
    }

    public function test_un_parent_sans_etablissement_recoit_le_code_par_email_seulement(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);
        config(['services.sms.smspartner.api_key' => 'cle-smspartner-test']);

        $user = User::factory()->create([
            'role' => Role::Parent,
            'telephone' => '+229 01 59 88 57 34',
            'etablissement_id' => null,
        ]);

        $this->postJson('/api/v1/auth/oubli-mdp', ['identifiant' => $user->telephone])->assertOk();

        $user->refresh();
        $this->assertNotNull($user->code_reinitialisation);

        Mail::assertSent(CollycNotificationMail::class);
        Http::assertNothingSent();
    }

    public function test_la_reponse_ne_revele_pas_un_identifiant_inconnu(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $connue = $this->ecoleAvecCompte();

        $inconnue = $this->postJson('/api/v1/auth/oubli-mdp', ['identifiant' => 'inconnu@collyc.bj'])->assertOk();

        $connueResponse = $this->postJson('/api/v1/auth/oubli-mdp', ['identifiant' => $connue->email])->assertOk();

        $this->assertSame($connueResponse->json('message'), $inconnue->json('message'));
        $this->assertSame(1, User::query()->whereNotNull('code_reinitialisation')->count());
    }

    public function test_un_code_valide_reinitialise_le_mot_de_passe(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $user = $this->ecoleAvecCompte();
        $user->createToken('session-actuelle');

        $code = $this->demanderCode($user->email, $user);

        $this->postJson('/api/v1/auth/reinitialiser-mot-de-passe', [
            'identifiant' => $user->email,
            'code' => $code,
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'nouveau_mot_de_passe_confirmation' => 'nouveau-secret',
        ])->assertOk()->assertJsonPath('message', 'Mot de passe réinitialisé. Connectez-vous avec votre nouveau mot de passe.');

        $user->refresh();

        $this->assertTrue(Hash::check('nouveau-secret', $user->password));
        $this->assertFalse($user->doit_changer_mot_de_passe);
        $this->assertNull($user->code_reinitialisation);
        $this->assertNull($user->code_reinitialisation_expire_le);
        $this->assertSame(0, $user->code_reinitialisation_tentatives);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_la_confirmation_du_nouveau_mot_de_passe_est_exigee(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $user = $this->ecoleAvecCompte();
        $code = $this->demanderCode($user->email, $user);

        $this->postJson('/api/v1/auth/reinitialiser-mot-de-passe', [
            'identifiant' => $user->email,
            'code' => $code,
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'nouveau_mot_de_passe_confirmation' => 'autre-secret',
        ])->assertUnprocessable();
    }

    public function test_un_code_errone_compte_une_tentative(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $user = $this->ecoleAvecCompte();
        $this->demanderCode($user->email, $user);

        $this->postJson('/api/v1/auth/reinitialiser-mot-de-passe', [
            'identifiant' => $user->email,
            'code' => '000000',
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'nouveau_mot_de_passe_confirmation' => 'nouveau-secret',
        ])->assertUnprocessable()->assertJsonPath('errors.code.0', 'Code invalide ou expiré. Vérifiez le code reçu ou demandez-en un nouveau.');

        $user->refresh();

        $this->assertSame(1, $user->code_reinitialisation_tentatives);
        $this->assertFalse(Hash::check('nouveau-secret', $user->password));
    }

    public function test_apres_cinq_tentatives_le_code_est_revoque(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $user = $this->ecoleAvecCompte();
        $code = $this->demanderCode($user->email, $user);
        $user->code_reinitialisation_tentatives = 4;
        $user->save();

        $this->postJson('/api/v1/auth/reinitialiser-mot-de-passe', [
            'identifiant' => $user->email,
            'code' => '000000',
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'nouveau_mot_de_passe_confirmation' => 'nouveau-secret',
        ])->assertUnprocessable();

        $user->refresh();
        $this->assertNull($user->code_reinitialisation);

        // Le bon code lui-même est désormais refusé.
        $this->postJson('/api/v1/auth/reinitialiser-mot-de-passe', [
            'identifiant' => $user->email,
            'code' => $code,
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'nouveau_mot_de_passe_confirmation' => 'nouveau-secret',
        ])->assertUnprocessable();
    }

    public function test_un_code_expire_est_refuse(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $user = $this->ecoleAvecCompte();
        $this->demanderCode($user->email, $user);
        $user->code_reinitialisation_expire_le = now()->subMinute();
        $user->save();

        $this->postJson('/api/v1/auth/reinitialiser-mot-de-passe', [
            'identifiant' => $user->email,
            'code' => (string) $user->code_reinitialisation,
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'nouveau_mot_de_passe_confirmation' => 'nouveau-secret',
        ])->assertUnprocessable();

        $user->refresh();
        $this->assertFalse(Hash::check('nouveau-secret', $user->password));
    }

    public function test_une_demande_par_telephone_retrouve_le_compte(): void
    {
        Mail::fake();
        config(['services.sms.driver' => 'smspartner']);

        $user = $this->ecoleAvecCompte();
        $this->postJson('/api/v1/auth/oubli-mdp', ['identifiant' => $user->telephone])->assertOk();

        $user->refresh();
        $this->assertNotNull($user->code_reinitialisation);
    }

    private function ecoleAvecCompte(): User
    {
        $ecole = Etablissement::factory()->create();

        return User::factory()->create([
            'role' => Role::Directeur,
            'email' => 'directeur@ecole.bj',
            'telephone' => '+229 01 59 88 57 34',
            'etablissement_id' => $ecole->id,
        ]);
    }

    private function demanderCode(string $identifiant, User $user): string
    {
        $this->postJson('/api/v1/auth/oubli-mdp', ['identifiant' => $identifiant])->assertOk();
        $user->refresh();

        return (string) $user->code_reinitialisation;
    }

    private function reponseGenerique(): string
    {
        return 'Si un compte correspond à cet identifiant, un code vient d\'être envoyé. Consultez votre messagerie et vos SMS, puis saisissez-le.';
    }
}
