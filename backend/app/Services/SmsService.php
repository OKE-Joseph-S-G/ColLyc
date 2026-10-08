<?php

namespace App\Services;

use App\Models\ConfigSms;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class SmsService
{
    /**
     * Envoie un SMS au tuteur. Retourne false en cas d'échec.
     *
     * `$etablissementId` doit être fourni dès qu'on n'est pas dans une requête
     * authentifiée (job en file d'attente, commande planifiée) : hors de ce
     * contexte, le périmètre d'établissement ne s'applique pas et la lecture
     * retomberait sur la configuration d'une autre école — solde et jetons
     * compris. Le passer explicitement rattache l'envoi à son école.
     */
    public function envoyer(string $telephone, string $message, ?int $etablissementId = null): bool
    {
        $message = $this->normaliser($message);
        $telephone = $this->normaliserTelephone($telephone);

        $config = $this->configBdd($etablissementId);
        $driver = $this->driver($config);

        // Le solde n'est vérifié que lorsque la configuration est passée en base
        // (via l'interface) ; sinon on retombe sur le comportement .env d'origine.
        if ($config !== null && $config->solde_sms <= 0 && $driver !== 'log') {
            Log::warning('[SMS] Crédit SMS épuisé (solde 0) — rechargez SMSPartner puis traitez la demande.');

            return false;
        }

        $ok = match ($driver) {
            'onoff' => $this->envoyerViaOnoff($telephone, $message, $config),
            'routesms' => $this->envoyerViaRouteSms($telephone, $message, $config),
            'smspartner' => $this->envoyerViaSmsPartner($telephone, $message, $config),
            default => $this->modeLog($telephone, $message),
        };

        if ($ok && $config !== null && $driver !== 'log') {
            $config->decrement('solde_sms');
        }

        return $ok;
    }

    /**
     * Config SMS passée en base (interface) ; null si elle n'existe pas encore.
     *
     * Un établissement explicite l'emporte : c'est le seul moyen d'être sûr de
     * lire la bonne ligne quand l'appel vient d'un traitement sans compte
     * connecté. Sans identifiant, on s'en remet au périmètre ambiant, qui ne
     * restreint la requête que dans une requête authentifiée.
     */
    private function configBdd(?int $etablissementId = null): ?ConfigSms
    {
        try {
            if (! Schema::hasTable('config_sms')) {
                return null;
            }

            if ($etablissementId !== null) {
                return ConfigSms::query()->deLEtablissement($etablissementId)->first();
            }

            return ConfigSms::query()->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Driver effectif : base d'abord (hors mode log) sinon .env. */
    private function driver(?ConfigSms $config): string
    {
        if ($config !== null && $config->driver !== 'log') {
            return $config->driver;
        }

        return (string) config('services.sms.driver');
    }

    /** Convertit un numéro au format international (+229 …). */
    public static function normaliserTelephone(string $numero): string
    {
        $numero = preg_replace('/[\s.\-()]/', '', trim($numero)) ?? '';

        if (str_starts_with($numero, '+')) {
            // +229 01XXXXXXXX (numéro béninois avec indicatif local) → +229 + 8 derniers chiffres
            if (preg_match('/^\+22901\d{8}$/', $numero)) {
                return '+229'.mb_substr($numero, -8);
            }

            return $numero;
        }

        if (str_starts_with($numero, '00')) {
            return self::normaliserTelephone('+'.mb_substr($numero, 2));
        }

        // Format local béninois : 01XXXXXXXX (10 chiffres) ou XXXXXXXX (8 chiffres).
        if (preg_match('/^01\d{8}$/', $numero)) {
            return '+229'.mb_substr($numero, -8);
        }

        if (preg_match('/^\d{8}$/', $numero)) {
            return '+229'.$numero;
        }

        if (preg_match('/^22901\d{8}$/', $numero)) {
            return '+229'.mb_substr($numero, -8);
        }

        return $numero;
    }

    /** Nettoie et limite le contenu d'un SMS (160 caractères GSMA). */
    private function normaliser(string $message): string
    {
        return mb_substr(trim($message), 0, 160);
    }

    /** Mode développement : aucun envoi réel, le SMS est journalisé et considéré envoyé. */
    private function modeLog(string $telephone, string $message): bool
    {
        Log::info('[SMS · mode log] Envoi simulé à {telephone} : {message}', [
            'telephone' => $telephone,
            'message' => $message,
        ]);

        return true;
    }

    /** Options HTTP : bundle CA embarqué quand PHP n'en fournit pas (certificats locaux). */
    private function optionsHttp(): array
    {
        $ca = storage_path('certs/cacert.pem');

        return is_file($ca) ? ['verify' => $ca] : [];
    }

    /** Envoi réel via RouteSMS (token HTTP GET) — disponible au Bénin. */
    private function envoyerViaRouteSms(string $telephone, string $message, ?ConfigSms $config = null): bool
    {
        $token = $config?->routesms_token ?: (string) config('services.sms.routesms.token');
        if (blank($token)) {
            Log::warning('[SMS · routesms] Aucun jeton ROUTESMS_TOKEN configuré.');

            return false;
        }

        try {
            $reponse = Http::timeout(15)->withOptions($this->optionsHttp())->get((string) config('services.sms.routesms.base_url'), [
                'token' => $token,
                'sender' => config('services.sms.sender'),
                'phone' => $telephone,
                'msg' => $message,
                'type' => 1,
            ]);
        } catch (ConnectionException) {
            Log::error('[SMS · routesms] Connexion impossible au fournisseur.');

            return false;
        }

        $corps = mb_strtolower(trim($reponse->body()));
        if (! $reponse->successful() || ! str_contains($corps, 'success')) {
            Log::error('[SMS · routesms] Réponse du fournisseur : {statut} {corps}', [
                'statut' => $reponse->status(),
                'corps' => mb_substr($corps, 0, 500),
            ]);
        }

        return $reponse->successful() && str_contains($corps, 'success');
    }

    /** Envoi réel via SMS Partner Bénin (JSON POST). */
    private function envoyerViaSmsPartner(string $telephone, string $message, ?ConfigSms $config = null): bool
    {
        $apiKey = $config?->smspartner_api_key ?: (string) config('services.sms.smspartner.api_key');
        if (blank($apiKey)) {
            Log::warning('[SMS · smspartner] Aucune clé SMSPARTNER_API_KEY configurée.');

            return false;
        }

        try {
            $reponse = Http::timeout(15)->withOptions($this->optionsHttp())->acceptJson()->post((string) config('services.sms.smspartner.base_url'), [
                'apiKey' => $apiKey,
                'phoneNumbers' => $telephone,
                'sender' => config('services.sms.sender'),
                'gamme' => 1,
                'message' => $message,
            ]);
        } catch (ConnectionException) {
            Log::error('[SMS · smspartner] Connexion impossible au fournisseur.');

            return false;
        }

        $ok = $reponse->successful() && $reponse->json('success') === true;
        if (! $ok) {
            Log::error('[SMS · smspartner] Réponse du fournisseur : {statut} {corps}', [
                'statut' => $reponse->status(),
                'corps' => mb_substr($reponse->body(), 0, 500),
            ]);
        }

        return $ok;
    }

    /** Envoi réel via Onoff (Bearer token, JSON). Endpoint configurable via ONOFF_API_BASE_URL. */
    private function envoyerViaOnoff(string $telephone, string $message, ?ConfigSms $config = null): bool
    {
        $token = $config?->onoff_token ?: (string) config('services.sms.onoff.token');
        if ($token === '') {
            Log::warning('[SMS · onoff] Aucun jeton ONOFF_API_TOKEN configuré.');

            return false;
        }

        try {
            $reponse = Http::timeout(15)
                ->withOptions($this->optionsHttp())
                ->withToken($token)
                ->acceptJson()
                ->post(rtrim((string) config('services.sms.onoff.base_url'), '/').'/v1/sms', [
                    'from' => config('services.sms.sender'),
                    'to' => $telephone,
                    'text' => mb_substr($message, 0, 160),
                ]);
        } catch (ConnectionException) {
            Log::error('[SMS · onoff] Connexion impossible au fournisseur.');

            return false;
        }

        if (! $reponse->successful()) {
            Log::error('[SMS · onoff] Réponse du fournisseur : {statut} {corps}', [
                'statut' => $reponse->status(),
                'corps' => mb_substr($reponse->body(), 0, 500),
            ]);
        }

        return $reponse->successful();
    }
}
