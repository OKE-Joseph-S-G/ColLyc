<?php

namespace App\Http\Controllers;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Exceptions\ChariowException;
use App\Services\ChariowCheckoutService;
use App\Services\ChariowLicenceService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;

/**
 * Paiement en ligne d'un abonnement par la direction.
 *
 * La direction choisit un plan et une période ; ColLyc ouvre un paiement chez
 * Chariow et renvoie le lien à suivre. L'activation ne se fait pas ici : elle
 * est déclenchée par le Pulse de vente, côté serveur. Cette route se contente
 * donc de préparer le paiement — un retour d'écran ne vaut pas un encaissement.
 *
 * Le circuit manuel (dépôt de capture de virement) reste disponible en
 * parallèle : pour une vente en espèces, rien ne remplace la vérification
 * humaine.
 */
final class ChariowCheckoutController extends Controller
{
    public function __construct(
        private readonly ChariowCheckoutService $checkouts,
        private readonly ChariowLicenceService $licences,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Ouvre un paiement Chariow pour l'école de la direction connectée.
     *
     * Le montant n'est jamais accepté du client : il est lu du catalogue pour le
     * plan et la période choisis. Accepter un montant fourni reviendrait à
     * laisser l'école décider du prix de son abonnement.
     */
    public function ouvrir(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'plan' => ['required', new Enum(PlanColLyc::class)],
            'periode' => ['required', new Enum(PeriodeFacturation::class)],
        ]);

        $plan = PlanColLyc::from($donnees['plan']);
        $periode = PeriodeFacturation::from($donnees['periode']);

        if (($periode->montantCatalogue($plan) ?? 0) <= 0) {
            return response()->json([
                'message' => 'Ce plan ne peut pas être réglé en ligne. Contactez ColLyc.',
                'code' => 'plan_non_payant',
            ], 422);
        }

        if (! $this->checkouts->planVendableEnLigne($plan, $periode)) {
            return response()->json([
                'message' => 'Le paiement en ligne est momentanément indisponible pour ce plan. '
                    .'Vous pouvez régler par virement depuis cet écran.',
                'code' => 'paiement_en_ligne_indisponible',
            ], 503);
        }

        $etablissement = $request->user()->etablissement()->first();

        if (! $this->checkouts->telephonePayeurDisponible($etablissement, $request->user())) {
            return response()->json([
                'message' => 'Le paiement en ligne nécessite un numéro mobile de la direction, '
                    .'au format 01 XX XX XX XX. Ajoutez-le à votre profil puis réessayez.',
                'code' => 'telephone_mobile_requis',
            ], 422);
        }

        try {
            $checkout = $this->checkouts->ouvrir(
                etablissement: $etablissement,
                plan: $plan,
                periode: $periode,
                utilisateur: $request->user(),
            );
        } catch (ChariowException $e) {
            return response()->json([
                'message' => 'Le paiement en ligne est momentanément indisponible. '
                    .'Vous pouvez régler par virement depuis cet écran.',
                'code' => 'paiement_en_ligne_indisponible',
            ], 503);
        }

        return response()->json([
            'data' => [
                'reference' => $checkout->reference,
                'plan' => $checkout->plan->value,
                'periode' => $checkout->periode->value,
                'montant_fcfa' => $checkout->montant_fcfa,
                'url_paiement' => $checkout->url_paiement,
                'expire_le' => $checkout->expire_le?->toIso8601String(),
            ],
            'message' => 'Paiement ouvert : suivez le lien pour régler.',
        ]);
    }

    /**
     * Derniers paiements en ligne de l'école, pour que la direction suive ce
     * qu'elle a initié sans dépendre d'un écran Chariow.
     */
    public function index(Request $request): JsonResponse
    {
        $etablissement = $request->user()->etablissement()->first();

        $checkouts = $etablissement->chariowCheckouts()
            ->limit(20)
            ->get()
            ->map(fn ($checkout): array => [
                'reference' => $checkout->reference,
                'plan' => $checkout->plan->value,
                'plan_libelle' => $checkout->plan->label(),
                'periode' => $checkout->periode->value,
                'periode_libelle' => $checkout->periode->label(),
                'montant_fcfa' => $checkout->montant_fcfa,
                'statut' => $checkout->statut->value,
                'statut_libelle' => $checkout->statut->label(),
                'url_paiement' => $checkout->url_paiement,
                'cree_le' => $checkout->created_at?->toIso8601String(),
                'paye_le' => $checkout->paye_le?->toIso8601String(),
            ]);

        return response()->json(['data' => $checkouts]);
    }

    /**
     * Licence Chariow de l'école : la clé que l'acheteur présente, et son état.
     *
     * La clé n'apparaît que dans les événements de licence de Chariow : tant
     * qu'aucun n'est arrivé, l'école n'a pas de licence à présenter. `null` est
     * donc une réponse normale, pas une erreur.
     */
    public function licence(Request $request): JsonResponse
    {
        $etablissement = $request->user()->etablissement()->first();
        $licence = $this->licences->licenceCourante($etablissement);

        return response()->json([
            'data' => $licence === null ? null : [
                'cle' => $licence->chariow_license_key,
                'statut' => $licence->statut->value,
                'statut_libelle' => $licence->statut->label(),
                'expire_le' => $licence->expire_le?->toIso8601String(),
                'active_le' => $licence->active_le?->toIso8601String(),
                'activation_count' => $licence->activation_count,
                'max_activations' => $licence->max_activations,
            ],
        ]);
    }
}
