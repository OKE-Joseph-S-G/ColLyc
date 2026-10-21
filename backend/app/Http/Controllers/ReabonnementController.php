<?php

namespace App\Http\Controllers;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\StatutDemandeReabonnement;
use App\Http\Resources\DemandeReabonnementResource;
use App\Models\CoordonneeDepot;
use App\Models\DemandeReabonnement;
use App\Services\ChariowCheckoutService;
use App\Services\FacturationAbonnement;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Réabonnement d'une école : de la demande à l'activation.
 *
 * Le parcours tient en trois temps. L'école lit les comptes ColLyc, verse, puis
 * joint la capture de la notification de transfert — pièce obligatoire, sans
 * laquelle il n'y a rien à contrôler. La plateforme reçoit en retour une
 * notification (cloche + e-mail) et, quand le virement est vérifié, valide : la
 * demande devient un encaissement ordinaire, avec son reçu. Un refus reste
 * possible, motivé, et prévient l'école.
 *
 * Le montant est calculé au catalogue au moment du dépôt et figé sur la
 * demande : c'est l'école qui a été annoncée, un tarif qui bouge entre le
 * versement et le contrôle ne doit pas changer ce qu'on lui a promis.
 */
final class ReabonnementController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly FacturationAbonnement $facturation,
        private readonly ChariowCheckoutService $checkouts,
    ) {}

    /**
     * Offres achetables et périodes : la base d'un montant affiché à l'école.
     *
     * Les plans sans tarif catalogue (sur mesure) ou gratuits (découverte) sont
     * écartés : une demande de réabonnement doit pouvoir être chiffrée d'office.
     */
    public function offres(): JsonResponse
    {
        $plans = collect(PlanColLyc::cases())
            ->filter(fn (PlanColLyc $plan): bool => ($plan->prixMensuelFcfa() ?? 0) > 0)
            ->map(function (PlanColLyc $plan): array {
                $offre = $plan->offre();

                // Le paiement en ligne n'est proposé que pour les périodes dont
                // le produit Chariow existe. L'écran n'affiche ainsi jamais un
                // bouton qui échouerait à l'ouverture, et sait dire, pour un
                // plan donné, quelle période est réellement payable en ligne.
                $periodesPayables = collect(PeriodeFacturation::cases())
                    ->filter(fn (PeriodeFacturation $periode): bool => $this->checkouts->planVendableEnLigne($plan, $periode))
                    ->map(fn (PeriodeFacturation $periode): string => $periode->value)
                    ->values()
                    ->all();

                $offre['chariow_disponible'] = $periodesPayables !== [];
                $offre['chariow_periodes'] = $periodesPayables;

                return $offre;
            })
            ->values();

        $periodes = array_map(
            fn (PeriodeFacturation $periode): array => [
                'value' => $periode->value,
                'label' => $periode->label(),
                'mois' => $periode->mois(),
            ],
            PeriodeFacturation::cases(),
        );

        return response()->json([
            'data' => ['plans' => $plans, 'periodes' => $periodes],
        ]);
    }

    /**
     * Comptes ColLyc sur lesquels déposer le versement.
     *
     * Lue des deux côtés, même réponse : l'école doit voir exactement ce que la
     * plateforme vient de saisir, sans mise en cache à invalider.
     */
    public function depots(): JsonResponse
    {
        $coordonnees = CoordonneeDepot::query()->ordonnees()->get();

        return response()->json([
            'data' => $coordonnees->map(fn (CoordonneeDepot $coordonnee): array => [
                'id' => $coordonnee->id,
                'label' => $coordonnee->label,
                'valeur' => $coordonnee->valeur,
            ])->values(),
            'meta' => ['total' => $coordonnees->count()],
        ]);
    }

    /** Saisie des comptes de dépôt, réservée à la plateforme. */
    public function modifierDepots(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'coordonnees' => ['required', 'array', 'min:1', 'max:20'],
            'coordonnees.*.label' => ['required', 'string', 'max:100'],
            'coordonnees.*.valeur' => ['required', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($donnees): void {
            CoordonneeDepot::query()->delete();

            foreach ($donnees['coordonnees'] as $rang => $coordonnee) {
                CoordonneeDepot::query()->create([
                    'label' => $coordonnee['label'],
                    'valeur' => $coordonnee['valeur'],
                    'ordre' => $rang,
                ]);
            }
        });

        return $this->depots();
    }

    /** Liste des demandes de l'école connectée (le périmètre filtre seul). */
    public function demandes(): JsonResponse
    {
        $demandes = DemandeReabonnement::query()
            ->with(['auteur:id,name', 'traiteur:id,name'])
            ->latest('id')
            ->get();

        return response()->json([
            'data' => DemandeReabonnementResource::collection($demandes),
            'meta' => ['total' => $demandes->count()],
        ]);
    }

    /**
     * Dépôt d'une demande, avec la capture du virement.
     *
     * Une seule demande en attente à la fois : tant que la précédente n'est pas
     * traitée, une nouvelle ne ferait qu'empiler des notifications et des
     * captures que personne ne sait plus laquelle vérifier.
     */
    public function stocker(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'plan' => ['required', Rule::in([
                PlanColLyc::Standard->value,
                PlanColLyc::Pro->value,
                PlanColLyc::Premium->value,
            ])],
            'periode' => ['required', Rule::enum(PeriodeFacturation::class)],
            'mode_paiement' => ['sometimes', 'required', 'string', 'max:30'],
            // Obligatoire : tout opérateur (Moov, MTN, virement, guichet)
            // renvoie une référence après le versement, et c'est elle qui
            // permet de retrouver l'opération sur le relevé.
            'reference_transfert' => ['required', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'preuve' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if (DemandeReabonnement::query()->where('statut', StatutDemandeReabonnement::EnAttente->value)->exists()) {
            return response()->json([
                'message' => 'Une demande de réabonnement est déjà en attente de vérification.',
                'code' => 'demande_en_attente',
            ], 409);
        }

        $plan = PlanColLyc::from($donnees['plan']);
        $periode = PeriodeFacturation::from($donnees['periode']);
        $montant = $periode->montantCatalogue($plan);

        $chemin = $request->file('preuve')->store('demandes-reabonnement', 'local');

        if (! $chemin) {
            throw ValidationException::withMessages([
                'preuve' => 'Impossible d\'enregistrer la capture du virement.',
            ]);
        }

        $demande = new DemandeReabonnement([
            'plan' => $plan,
            'periode' => $periode,
            'montant_fcfa' => $montant,
            'mode_paiement' => $donnees['mode_paiement'] ?? 'mobile_money',
            'reference_transfert' => $donnees['reference_transfert'],
            'note' => $donnees['note'] ?? null,
            'preuve_path' => $chemin,
            'statut' => StatutDemandeReabonnement::EnAttente,
        ]);
        $demande->etablissement_id = $request->user()?->etablissement_id;
        $demande->auteur_id = $request->user()?->id;
        $demande->save();

        $ecole = $demande->etablissement()->first();
        $montantAffiche = number_format($montant, 0, ',', ' ').' F';

        // La plateforme doit voir la demande arriver : c'est elle qui contrôle
        // le virement. Le cloche et l'e-mail partent ensemble, sur le même texte.
        $this->notifications->notifierPlateforme(
            titre: "Nouvelle demande de réabonnement — {$ecole->nom}",
            message: "{$plan->label()} · {$periode->label()} · {$montantAffiche}. Capture du transfert reçue : vérifiez-la pour activer l'abonnement.",
            icone: 'wallet',
            type: 'alerte',
            details: [
                'École' => $ecole->nom,
                'Plan' => $plan->label(),
                'Période' => $periode->label(),
                'Montant' => $montantAffiche,
                'Référence transfert' => $demande->reference_transfert ?? '—',
            ],
        );

        $this->notifications->notifierDirectionDeLEtablissement(
            (int) $ecole->id,
            titre: 'Demande de réabonnement transmise',
            message: "Nous vérifions votre versement de {$montantAffiche} ; votre abonnement {$plan->label()} sera réactivé dès le contrôle terminé.",
            icone: 'wallet',
            type: 'info',
            details: ['Plan' => $plan->label(), 'Montant' => $montantAffiche],
        );

        return response()->json([
            'data' => new DemandeReabonnementResource($demande->load(['auteur:id,name'])),
            'message' => 'Demande transmise : la plateforme vérifie votre versement et réactive votre abonnement.',
        ], 201);
    }

    /** Liste des demandes, toutes écoles : la file de contrôle de la plateforme. */
    public function index(): JsonResponse
    {
        $demandes = DemandeReabonnement::query()
            ->with(['etablissement:id,nom,code', 'auteur:id,name', 'traiteur:id,name'])
            // Les demandes à contrôler passent en tête : c'est la file
            // d'attente de quelqu'un, pas un historique à consulter.
            ->orderByRaw("CASE statut WHEN 'en_attente' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => DemandeReabonnementResource::collection($demandes),
            'meta' => ['total' => $demandes->count()],
        ]);
    }

    /**
     * Capture du virement, servie depuis le disque privé.
     *
     * Aucune URL publique : le document porte un numéro de compte et un solde.
     * Le périmètre agit avant, une école ne pouvant atteindre que la sienne.
     */
    public function preuve(DemandeReabonnement $demande)
    {
        abort_unless($demande->preuveDeposee(), 404, 'Capture du virement introuvable.');

        return Storage::disk('local')->response(
            $demande->preuve_path,
            'capture-virement-REAB-'.sprintf('%04d', $demande->id),
            [],
            'inline',
        );
    }

    /**
     * Validation : le versement est vérifié, l'abonnement démarme.
     *
     * Le plan, la période et le montant viennent de la demande : rien n'est
     * ressaisi, et c'est le montant annoncé à l'école qui est encaissé. La
     * règle de prolongation s'applique ensuite comme pour un encaissement
     * saisi dans la console.
     */
    public function valider(Request $request, DemandeReabonnement $demande): JsonResponse
    {
        if (! $demande->statut->estATraiter()) {
            return response()->json([
                'message' => 'Cette demande a déjà été traitée.',
                'code' => 'demande_deja_traitee',
            ], 409);
        }

        $ecole = $demande->etablissement()->first();

        $paiement = $this->facturation->enregistrer(
            etablissement: $ecole,
            plan: $demande->plan,
            periode: $demande->periode,
            datePaiement: now(),
            montant: $demande->montant_fcfa,
            modePaiement: $demande->mode_paiement,
            note: $demande->notePourLeRecu(),
            auteurId: $request->user()?->id,
        );

        $demande->fill([
            'statut' => StatutDemandeReabonnement::Validee,
            'traite_par' => $request->user()?->id,
            'traite_le' => now(),
        ])->save();

        $fin = $paiement->periode_fin?->toDateString();
        $montantAffiche = number_format($demande->montant_fcfa, 0, ',', ' ').' F';

        $this->notifications->notifierDirectionDeLEtablissement(
            (int) $ecole->id,
            titre: 'Abonnement réactivé',
            message: "Versement de {$montantAffiche} vérifié : votre abonnement {$demande->plan->label()} est actif jusqu'au {$fin}. Reçu {$paiement->recu_numero}.",
            icone: 'wallet',
            type: 'succes',
            details: [
                'Plan' => $demande->plan->label(),
                'Jusqu\'au' => $fin,
                'Reçu' => (string) $paiement->recu_numero,
            ],
        );

        return response()->json([
            'data' => new DemandeReabonnementResource($demande->fresh(['etablissement:id,nom,code', 'auteur:id,name', 'traiteur:id,name'])),
            'recu_numero' => $paiement->recu_numero,
            'abonnement' => $ecole->fresh()->resumeAbonnement(),
            'message' => 'Abonnement activé. Reçu '.$paiement->recu_numero.'.',
        ]);
    }

    /** Refus motivé : le versement n'est pas arrivé ou la capture est illisible. */
    public function rejeter(Request $request, DemandeReabonnement $demande): JsonResponse
    {
        $donnees = $request->validate([
            'motif' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if (! $demande->statut->estATraiter()) {
            return response()->json([
                'message' => 'Cette demande a déjà été traitée.',
                'code' => 'demande_deja_traitee',
            ], 409);
        }

        $demande->fill([
            'statut' => StatutDemandeReabonnement::Rejetee,
            'motif_rejet' => $donnees['motif'] ?? null,
            'traite_par' => $request->user()?->id,
            'traite_le' => now(),
        ])->save();

        $ecole = $demande->etablissement()->first();

        $this->notifications->notifierDirectionDeLEtablissement(
            (int) $ecole->id,
            titre: 'Demande de réabonnement refusée',
            message: $donnees['motif'] ?? 'Le versement n\'a pas été retrouvé. Contactez ColLyc ou renvoyez une capture lisible.',
            icone: 'wallet',
            type: 'alerte',
            details: ['École' => $ecole->nom],
        );

        return response()->json([
            'data' => new DemandeReabonnementResource($demande->fresh(['etablissement:id,nom,code', 'auteur:id,name', 'traiteur:id,name'])),
            'message' => 'Demande refusée, l\'école est prévenue.',
        ]);
    }
}
