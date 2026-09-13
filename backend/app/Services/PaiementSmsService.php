<?php

namespace App\Services;

use App\Models\ConfigSms;
use App\Models\SmsRechargement;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class PaiementSmsService
{
    /**
     * Génère l'URL de paiement vers la passerelle configurée (FedaPay ou
     * CinetPay). En mode simulation (aucune clé), retourne null : le paiement
     * sera confirmé manuellement par la direction.
     */
    public function creerPayUrl(SmsRechargement $rechargement, ConfigSms $config): ?string
    {
        return match ($config->passeur) {
            'fedapay' => $this->fedapay($rechargement, $config),
            'cinetpay' => $this->cinetpay($rechargement, $config),
            default => null,
        };
    }

    private function fedapay(SmsRechargement $rechargement, ConfigSms $config): ?string
    {
        $cle = $config->passeur_secret ?: (string) env('FEDAPAY_SECRET_KEY');
        if ($cle === '') {
            Log::warning('[Paiement SMS · fedapay] Aucune clé secrète FEDAPAY_SECRET_KEY configurée.');

            return null;
        }

        try {
            $base = rtrim((string) env('FEDAPAY_BASE_URL', 'https://api.fedapay.com/v1'), '/');

            $transaction = Http::timeout(20)
                ->withOptions($this->optionsHttp())
                ->withToken($cle)
                ->acceptJson()
                ->post($base.'/transactions', [
                    'description' => 'Rechargement SMS ColLyc — '.$rechargement->reference,
                    'amount' => $rechargement->montant_fcfa,
                    'currency' => ['iso' => 'XOF'],
                    'callback_url' => $this->urlRetour(),
                    'customer' => [
                        'firstname' => $rechargement->demandeur?->name ?? 'Client',
                        'lastname' => '',
                        'email' => $rechargement->demandeur?->email ?? 'client@gmail.com',
                    ],
                ]);

            $id = $transaction->json('id') ?? $transaction->json('transaction.id');
            if (! $transaction->successful() || $id === null) {
                $this->journaliserEchec('fedapay', $transaction->status(), $transaction->body());

                return null;
            }

            $lien = Http::timeout(20)
                ->withOptions($this->optionsHttp())
                ->withToken($cle)
                ->acceptJson()
                ->post($base."/transactions/{$id}/token");

            $url = $lien->json('url');
            if (! $lien->successful() || ! $url) {
                $this->journaliserEchec('fedapay', $lien->status(), $lien->body());

                return null;
            }

            return $url;
        } catch (ConnectionException) {
            Log::error('[Paiement SMS · fedapay] Connexion impossible à FedaPay.');

            return null;
        }
    }

    private function cinetpay(SmsRechargement $rechargement, ConfigSms $config): ?string
    {
        if (blank($config->passeur_public) || blank($config->passeur_secret)) {
            Log::warning('[Paiement SMS · cinetpay] Identifiants CinetPay (site_id + apikey) manquants.');

            return null;
        }

        try {
            $reponse = Http::timeout(20)
                ->withOptions($this->optionsHttp())
                ->acceptJson()
                ->post('https://api.cinetpay.com/v1/?method=checkout_v2', [
                    'apikey' => $config->passeur_secret,
                    'site_id' => $config->passeur_public,
                    'transaction_id' => $rechargement->reference,
                    'amount' => $rechargement->montant_fcfa,
                    'currency' => 'XOF',
                    'notify_url' => url('/api/v1/sms/rechargements/notify'),
                    'return_url' => $this->urlRetour(),
                    'customer_name' => $rechargement->demandeur?->name ?? 'Client',
                    'customer_email' => $rechargement->demandeur?->email ?? 'client@gmail.com',
                    'channels' => 'MTN,MOOV,WAVE',
                ]);

            $donnees = $reponse->json('data');
            $url = is_array($donnees) ? ($donnees['payment_url'] ?? $donnees[0]['payment_url'] ?? null) : null;

            if (! $reponse->successful() || ! $url) {
                $this->journaliserEchec('cinetpay', $reponse->status(), $reponse->body());

                return null;
            }

            return $url;
        } catch (ConnectionException) {
            Log::error('[Paiement SMS · cinetpay] Connexion impossible à CinetPay.');

            return null;
        }
    }

    private function urlRetour(): string
    {
        return (string) env('SMS_PAYMENT_RETURN_URL', 'http://127.0.0.1:5174/communication');
    }

    private function optionsHttp(): array
    {
        $ca = storage_path('certs/cacert.pem');

        return is_file($ca) ? ['verify' => $ca] : [];
    }

    private function journaliserEchec(string $passerelle, int $statut, string $corps): void
    {
        Log::error('[Paiement SMS · {passerelle}] Réponse de la passerelle : {statut} {corps}', [
            'passerelle' => $passerelle,
            'statut' => $statut,
            'corps' => mb_substr($corps, 0, 500),
        ]);
    }
}
