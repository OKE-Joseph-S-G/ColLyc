<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ConfigSms;
use App\Models\SmsRechargement;
use App\Services\NotificationService;
use App\Services\PaiementSmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class SmsConfigController extends Controller
{
    public function __construct(
        private readonly PaiementSmsService $paiement,
        private readonly NotificationService $notifications,
    ) {}

    public function configuration(Request $request): JsonResponse
    {
        $config = ConfigSms::configuration();

        $donnees = $config->only([
            'id', 'driver', 'sender', 'onoff_token', 'routesms_token', 'smspartner_api_key',
            'prix_unitaire_fcfa', 'commission_pourcentage', 'solde_sms', 'passeur', 'passeur_public', 'passeur_secret',
        ]);

        // Tous les utilisateurs connectés peuvent voir le prix et le solde pour recharger,
        // mais les jetons fournisseurs, la clé secrète de passerelle et la marge restent réservés à la direction.
        if (! $this->estDirection($request)) {
            $donnees['onoff_token'] = '';
            $donnees['routesms_token'] = '';
            $donnees['smspartner_api_key'] = '';
            $donnees['passeur_secret'] = '';
            $donnees['commission_pourcentage'] = '';
        }

        return response()->json(['data' => $donnees]);
    }

    public function mettreAJourConfiguration(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'driver' => ['required', Rule::in(['log', 'onoff', 'routesms', 'smspartner'])],
            'sender' => ['required', 'string', 'max:30'],
            'onoff_token' => ['nullable', 'string'],
            'routesms_token' => ['nullable', 'string'],
            'smspartner_api_key' => ['nullable', 'string'],
            'prix_unitaire_fcfa' => ['required', 'integer', 'min:0'],
            'commission_pourcentage' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'solde_sms' => ['sometimes', 'integer', 'min:0'],
            'passeur' => ['required', Rule::in(['simulation', 'cinetpay', 'fedapay'])],
            'passeur_public' => ['nullable', 'string'],
            'passeur_secret' => ['nullable', 'string'],
        ]);

        $config = ConfigSms::configuration();
        $config->update($donnees);

        return response()->json(['data' => $config->refresh()]);
    }

    public function creerRechargement(Request $request): JsonResponse
    {
        $config = ConfigSms::configuration();

        if ($config->prix_unitaire_fcfa <= 0) {
            return response()->json(['message' => 'Définissez d\'abord le prix unitaire SMS (en FCFA) dans la configuration.'], 422);
        }

        $donnees = $request->validate([
            'montant_fcfa' => ['required', 'integer', 'min:100'],
        ]);

        // Marge de la direction : déduite du montant client avant conversion en SMS
        // (10% par défaut, configurable en base — invisible pour le client).
        $net = $donnees['montant_fcfa']
            - (int) round($donnees['montant_fcfa'] * $config->commission_pourcentage / 100);

        $rechargement = SmsRechargement::query()->create([
            'user_id' => $request->user()->id,
            'reference' => 'SMS-'.strtoupper(Str::random(10)),
            'montant_fcfa' => $donnees['montant_fcfa'],
            'prix_unitaire_fcfa' => $config->prix_unitaire_fcfa,
            'quantite_sms' => intdiv($net, $config->prix_unitaire_fcfa),
            'passeur' => $config->passeur,
            'statut' => 'en_attente',
        ]);

        $payUrl = $this->paiement->creerPayUrl($rechargement, $config);
        if ($payUrl !== null) {
            $rechargement->update(['pay_url' => $payUrl]);
        }

        return response()->json([
            'data' => $rechargement->load('demandeur:id,name,email'),
            'pay_url' => $payUrl,
        ], 201);
    }

    private function estDirection(Request $request): bool
    {
        return in_array($request->user()?->role?->value, [
            Role::SuperAdmin->value,
            Role::Directeur->value,
            Role::Censeur->value,
        ], true);
    }

    public function listeRechargements(Request $request): JsonResponse
    {
        $estDirection = $this->estDirection($request);

        $query = SmsRechargement::query()->with('demandeur:id,name,email');

        if (! $estDirection) {
            $query->where('user_id', $request->user()->id);
        }

        $rechargements = $query->latest()->limit(100)->get()->map(fn (SmsRechargement $r): array => [
            'id' => $r->id,
            'reference' => $r->reference,
            'demandeur' => $r->demandeur?->name,
            'email' => $r->demandeur?->email,
            'montant_fcfa' => $r->montant_fcfa,
            'prix_unitaire_fcfa' => $r->prix_unitaire_fcfa,
            'quantite_sms' => $r->quantite_sms,
            'passeur' => $r->passeur,
            'statut' => $r->statut,
            'pay_url' => $r->pay_url,
            'crea_le' => $r->created_at?->diffForHumans(),
            'payee_le' => $r->payee_le?->toDateTimeString(),
            'traitee_le' => $r->traitee_le?->toDateTimeString(),
        ]);

        return response()->json(['data' => $rechargements]);
    }

    /** Webhook des passerelles (FedaPay / CinetPay) — sans authentification. */
    public function notifierPaiement(Request $request): JsonResponse
    {
        $reference = $request->input('reference')
            ?? $request->input('cpm_trans_id')
            ?? $request->input('transaction.reference')
            ?? $request->input('data.reference');

        $rechargement = SmsRechargement::query()->where('reference', $reference)->first();
        if ($rechargement === null) {
            return response()->json(['rejected' => 'reference inconnue'], 404);
        }

        $statut = mb_strtoupper((string) ($request->input('status') ?? $request->input('payment_status') ?? $request->input('event') ?? $request->input('name') ?? ''));
        $accepte = str_contains($statut, 'APPROVED')
            || str_contains($statut, 'ACCEPTED')
            || str_contains($statut, 'COMPLETE')
            || str_contains($statut, 'PAID');

        if (! $accepte) {
            return response()->json(['rejected' => 'paiement non accepté']);
        }

        $this->marquerPaye($rechargement, (string) ($request->input('transaction_id') ?? $request->input('trans_id') ?? $request->input('id') ?? $rechargement->reference));

        return response()->json(['received' => true]);
    }

    /** Confirmation manuelle du paiement (mode simulation ou rattrapage). */
    public function confirmerPaiement(SmsRechargement $rechargement): JsonResponse
    {
        if ($rechargement->statut !== 'en_attente') {
            return response()->json(['message' => 'Ce rechargement est déjà confirmé ou traité.'], 422);
        }

        $this->marquerPaye($rechargement, $rechargement->reference);

        return response()->json(['data' => $rechargement->refresh()]);
    }

    /** Après la recharge manuelle sur SMSPartner : crédite le solde de l'application. */
    public function traiterRechargement(Request $request, SmsRechargement $rechargement): JsonResponse
    {
        if ($rechargement->statut !== 'payee') {
            return response()->json(['message' => 'Le paiement doit être confirmé avant de traiter le rechargement.'], 422);
        }

        $config = ConfigSms::configuration();
        $config->increment('solde_sms', $rechargement->quantite_sms);

        $rechargement->update([
            'statut' => 'traitee',
            'traitee_le' => now(),
            'traite_par_id' => $request->user()->id,
        ]);

        return response()->json([
            'data' => $rechargement->refresh(),
            'solde_sms' => $config->refresh()->solde_sms,
        ]);
    }

    private function marquerPaye(SmsRechargement $rechargement, string $transactionId): void
    {
        if ($rechargement->statut !== 'en_attente') {
            return;
        }

        $rechargement->update([
            'statut' => 'payee',
            'transaction_id' => $transactionId,
            'payee_le' => now(),
        ]);

        $this->notifications->notifierDirection(
            'Recharge SMS payée',
            "Un paiement de {$rechargement->montant_fcfa} FCFA (réf. {$rechargement->reference}, {$rechargement->quantite_sms} SMS) est arrivé sur ton compte FedaPay. Recharge SMSPartner puis marque la demande comme traitée.",
            'bell',
            'success',
            ['reference' => $rechargement->reference]
        );
    }
}
