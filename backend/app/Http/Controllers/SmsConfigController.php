<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ConfigSms;
use App\Models\SmsRechargement;
use App\Services\AuditService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Crédits SMS d'une école : le directeur déclare un versement, la plateforme
 * attribue les SMS.
 *
 * Il n'y a plus d'achat en ligne : ni passerelle, ni webhook, ni confirmation
 * par l'école elle-même. Le prix du SMS et le solde sont fixés par ColLyc —
 * un directeur qui choisirait son tarif recevrait le SMS le moins cher du
 * marché, et un directeur qui créditerait son solde n'aurait rien à payer.
 */
final class SmsConfigController extends Controller
{
    /** Champs que seule la plateforme peut écrire, même envoyés par erreur. */
    private const ChampsReserves = ['solde_sms', 'prix_unitaire_fcfa', 'commission_pourcentage'];

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function configuration(Request $request): JsonResponse
    {
        $config = ConfigSms::configuration();

        $donnees = $config->only([
            'id', 'driver', 'sender', 'onoff_token', 'routesms_token',
            'smspartner_api_key', 'prix_unitaire_fcfa', 'solde_sms',
        ]);

        // Tous les connectés voient le prix et le solde (le directeur doit
        // annoncer ce qu'il coûte), mais les jetons fournisseurs restent à la
        // direction.
        if (! $this->estDirection($request)) {
            $donnees['onoff_token'] = '';
            $donnees['routesms_token'] = '';
            $donnees['smspartner_api_key'] = '';
        }

        return response()->json(['data' => $donnees]);
    }

    public function mettreAJourConfiguration(Request $request): JsonResponse
    {
        $reserves = array_intersect(array_keys($request->all()), self::ChampsReserves);
        if ($reserves !== []) {
            return response()->json([
                'message' => 'Le tarif et le solde SMS sont fixés par la plateforme ColLyc.',
                'code' => 'champ_reserve_plateforme',
            ], 422);
        }

        $donnees = $request->validate([
            'driver' => ['required', Rule::in(['log', 'onoff', 'routesms', 'smspartner'])],
            'sender' => ['required', 'string', 'max:30'],
            'onoff_token' => ['nullable', 'string'],
            'routesms_token' => ['nullable', 'string'],
            'smspartner_api_key' => ['nullable', 'string'],
        ]);

        $config = ConfigSms::configuration();
        $config->update($donnees);

        return response()->json(['data' => $config->refresh()]);
    }

    /**
     * Déclaration d'un versement. Aucune somme ne circule ici : le directeur
     * verse sur l'un des comptes ColLyc, puis signale l'opération pour que la
     * plateforme vérifie et crédite.
     */
    public function creerRechargement(Request $request): JsonResponse
    {
        $config = ConfigSms::configuration();

        if ($config->prix_unitaire_fcfa <= 0) {
            return response()->json([
                'message' => "ColLyc n'a pas encore fixé le tarif du SMS pour votre école. Contactez votre équipe ColLyc pour activer les crédits.",
                'code' => 'tarif_absent',
            ], 422);
        }

        $donnees = $request->validate([
            'montant_fcfa' => ['required', 'integer', 'min:100'],
            'reference_versement' => ['nullable', 'string', 'max:60'],
        ]);

        $rechargement = SmsRechargement::query()->create([
            'user_id' => $request->user()->id,
            'reference' => 'SMS-'.strtoupper(Str::random(10)),
            'montant_fcfa' => $donnees['montant_fcfa'],
            'prix_unitaire_fcfa' => $config->prix_unitaire_fcfa,
            'quantite_sms' => intdiv($donnees['montant_fcfa'], $config->prix_unitaire_fcfa),
            'reference_versement' => $donnees['reference_versement'] ?? null,
            'statut' => 'en_attente',
        ]);

        $this->audit->demandeCredits($request->user(), "Réf. {$rechargement->reference} · {$rechargement->quantite_sms} SMS · {$rechargement->montant_fcfa} FCFA");

        $this->notifications->notifierPlateforme(
            'Demande de crédit SMS',
            "Une école demande {$rechargement->quantite_sms} SMS pour {$rechargement->montant_fcfa} FCFA (réf. {$rechargement->reference}"
            .($rechargement->reference_versement !== null ? ", versement {$rechargement->reference_versement}" : '').'). '
            .'Vérifiez le versement puis attribuez les crédits depuis la console ColLyc.',
            'bell',
            'info',
            ['reference' => $rechargement->reference],
        );

        return response()->json([
            'data' => $rechargement->load('demandeur:id,name,email'),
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

    /** Historique des demandes de l'école (périmètre appliqué par le scope). */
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
            'reference_versement' => $r->reference_versement,
            'demandeur' => $r->demandeur?->name,
            'email' => $r->demandeur?->email,
            'montant_fcfa' => $r->montant_fcfa,
            'prix_unitaire_fcfa' => $r->prix_unitaire_fcfa,
            'quantite_sms' => $r->quantite_sms,
            'statut' => $r->statut,
            'motif' => $r->motif,
            'crea_le' => $r->created_at?->diffForHumans(),
            'crea_le_date' => $r->created_at?->toDateTimeString(),
            'traitee_le' => $r->traitee_le?->toDateTimeString(),
        ]);

        return response()->json(['data' => $rechargements]);
    }
}
