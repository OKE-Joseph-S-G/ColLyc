<?php

namespace App\Http\Controllers;

use App\Models\ConfigSms;
use App\Models\Etablissement;
use App\Models\SmsRechargement;
use App\Services\AuditService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Console ColLyc des crédits SMS.
 *
 * Les paiements en ligne ayant disparu, quelqu'un doit vérifier un versement
 * Orange Money / Moov / banque avant de créditer : c'est la plateforme. Le
 * crédit vise l'école du demandeur, jamais « l'école courante » — un compte
 * plateforme n'a pas d'école, et résoudre le contexte donnerait la première
 * ligne de la table, donc un client payerait pour un autre.
 */
final class PlateformeSmsController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    /** Toutes les demandes, toutes écoles, du plus récent au plus ancien. */
    public function rechargements(): JsonResponse
    {
        $lignes = SmsRechargement::query()
            ->with(['demandeur:id,name,email,etablissement_id', 'traiteur:id,name'])
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (SmsRechargement $rechargement): array => [
                'id' => $rechargement->id,
                'reference' => $rechargement->reference,
                'reference_versement' => $rechargement->reference_versement,
                'ecole_id' => $rechargement->demandeur?->etablissement_id,
                'ecole' => $rechargement->demandeur?->etablissement?->nom,
                'demandeur' => $rechargement->demandeur?->name,
                'email' => $rechargement->demandeur?->email,
                'montant_fcfa' => $rechargement->montant_fcfa,
                'prix_unitaire_fcfa' => $rechargement->prix_unitaire_fcfa,
                'quantite_sms' => $rechargement->quantite_sms,
                'statut' => $rechargement->statut,
                'motif' => $rechargement->motif,
                'traite_par' => $rechargement->traiteur?->name,
                'crea_le' => $rechargement->created_at?->toDateTimeString(),
                'traitee_le' => $rechargement->traitee_le?->toDateTimeString(),
            ])
            ->values();

        return response()->json([
            'data' => $lignes,
            'meta' => ['total' => $lignes->count()],
        ]);
    }

    /** Grille des soldes et tarifs : une ligne par collège, même sans configuration. */
    public function soldes(): JsonResponse
    {
        $configs = ConfigSms::query()->get()->keyBy('etablissement_id');

        $lignes = Etablissement::query()
            ->orderBy('nom')
            ->get()
            ->map(function (Etablissement $etablissement) use ($configs): array {
                $config = $configs->get($etablissement->getKey());

                return [
                    'etablissement_id' => $etablissement->getKey(),
                    'ecole' => $etablissement->nom,
                    'solde_sms' => $config?->solde_sms ?? 0,
                    'prix_unitaire_fcfa' => $config?->prix_unitaire_fcfa ?? 0,
                    'driver' => $config?->driver,
                    'configure' => $config !== null,
                ];
            })
            ->values();

        return response()->json([
            'data' => $lignes,
            'meta' => ['total' => $lignes->count()],
        ]);
    }

    /**
     * Versement constaté : les SMS sont crédités à l'école du demandeur.
     *
     * `payee_le` garde la trace du moment où le versement a été reconnu, même
     * si l'attribution suit immédiatement — c'est la même personne, au même
     * moment, qui regarde son Orange Money et clique.
     */
    public function activer(Request $request, SmsRechargement $rechargement): JsonResponse
    {
        $refus = $this->verifierEnAttente($rechargement);
        if ($refus !== null) {
            return $refus;
        }

        $etablissementId = $rechargement->demandeur?->etablissement_id;

        if ($etablissementId === null) {
            return response()->json([
                'message' => 'Ce demandeur n\'est rattaché à aucune école : créditation impossible.',
                'code' => 'demandeur_sans_ecole',
            ], 422);
        }

        DB::transaction(function () use ($rechargement, $etablissementId, $request): void {
            ConfigSms::deLEtablissement($etablissementId)
                ->increment('solde_sms', $rechargement->quantite_sms);

            $rechargement->update([
                'statut' => 'traitee',
                'payee_le' => now(),
                'traitee_le' => now(),
                'traite_par_id' => $request->user()?->id,
            ]);
        });

        $solde = (int) ConfigSms::query()
            ->deLEtablissement($etablissementId)
            ->value('solde_sms');

        $this->notifications->notifierDirectionDeLEtablissement(
            $etablissementId,
            'Crédit SMS activé',
            "{$rechargement->quantite_sms} SMS viennent d'être crédités pour {$rechargement->montant_fcfa} FCFA (réf. {$rechargement->reference}). Solde actuel : {$solde} SMS.",
            'bell',
            'success',
            ['reference' => $rechargement->reference],
        );

        $this->audit->creditsActives($etablissementId, $request->user(), "Réf. {$rechargement->reference} · {$rechargement->quantite_sms} SMS · {$rechargement->montant_fcfa} FCFA · solde {$solde}");

        return response()->json([
            'data' => $rechargement->refresh(),
            'solde_sms' => $solde,
        ]);
    }

    /**
     * Versement non retrouvé : la demande est refusée et le motif part chez
     * le directeur. Une demande ignorée laisserait une école compter sur des
     * SMS qu'elle n'aura jamais.
     */
    public function refuser(Request $request, SmsRechargement $rechargement): JsonResponse
    {
        $refus = $this->verifierEnAttente($rechargement);
        if ($refus !== null) {
            return $refus;
        }

        $donnees = $request->validate([
            'motif' => ['required', 'string', 'max:255'],
        ]);

        $rechargement->update([
            'statut' => 'rejetee',
            'motif' => $donnees['motif'],
            'traite_par_id' => $request->user()?->id,
        ]);

        $etablissementId = $rechargement->demandeur?->etablissement_id;

        if ($etablissementId !== null) {
            $this->notifications->notifierDirectionDeLEtablissement(
                $etablissementId,
                'Demande de crédit SMS refusée',
                "Votre demande {$rechargement->reference} ({$rechargement->quantite_sms} SMS) n'a pas été activée : {$donnees['motif']}.",
                'bell',
                'error',
                ['reference' => $rechargement->reference],
            );

            $this->audit->creditsRefuses($etablissementId, $request->user(), "Réf. {$rechargement->reference} · Motif : {$donnees['motif']}");
        }

        return response()->json(['data' => $rechargement->refresh()]);
    }

    /** Tarif du SMS, école par école : c'est le prix que ColLyc pratique. */
    public function mettreAJourTarif(Request $request, Etablissement $etablissement): JsonResponse
    {
        $donnees = $request->validate([
            'prix_unitaire_fcfa' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $config = ConfigSms::deLEtablissement($etablissement->getKey());
        $avant = (int) $config->prix_unitaire_fcfa;
        $config->update(['prix_unitaire_fcfa' => $donnees['prix_unitaire_fcfa']]);
        $apres = (int) $config->prix_unitaire_fcfa;

        $this->audit->tarifModifie($etablissement->getKey(), $request->user(), "{$avant} → {$apres} FCFA/SMS");

        return response()->json([
            'data' => [
                'etablissement_id' => $etablissement->getKey(),
                'ecole' => $etablissement->nom,
                'prix_unitaire_fcfa' => $config->prix_unitaire_fcfa,
                'solde_sms' => $config->solde_sms,
            ],
        ]);
    }

    /** Une demande ne se tranche qu'une fois : pas de double crédit. */
    private function verifierEnAttente(SmsRechargement $rechargement): ?JsonResponse
    {
        if ($rechargement->statut !== 'en_attente') {
            return response()->json([
                'message' => 'Cette demande a déjà été traitée.',
                'code' => 'demande_deja_traitee',
            ], 422);
        }

        return null;
    }
}
