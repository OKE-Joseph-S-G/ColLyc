<?php

namespace App\Http\Controllers;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\StatutDemandeReabonnement;
use App\Http\Resources\DemandeReabonnementResource;
use App\Models\CoordonneeDepot;
use App\Models\DemandeReabonnement;
use App\Services\ChariowCheckoutService;
use App\Services\ConseilDevisSurMesure;
use App\Services\DevisSurMesure;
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
        private readonly DevisSurMesure $devis,
        private readonly ConseilDevisSurMesure $conseilDevis,
    ) {}

    /**
     * Offres achetables et périodes : la base d'un montant affiché à l'école.
     *
     * Découverte reste écarté (plan d'essai, non proposé au réabonnement). Les
     * plans catalogue sont chiffrables d'office ; Sur mesure est présenté en
     * « sur devis » : pas de tarif en ligne, la plateforme négocie et fixe le
     * montant à la validation de la demande.
     *
     * La réponse porte aussi la situation de l'école : son effectif actif de
     * l'année en cours et le plan minimum que cet effectif exige. C'est ce que
     * l'écran affiche avant de laisser l'école demander un devis, et ce que le
     * dépôt de la demande revérifie.
     */
    public function offres(Request $request): JsonResponse
    {
        $plans = collect(PlanColLyc::cases())
            ->filter(fn (PlanColLyc $plan): bool => $plan !== PlanColLyc::Decouverte)
            ->map(function (PlanColLyc $plan): array {
                $offre = $plan->offre();

                if ($plan === PlanColLyc::SurMesure) {
                    $offre['sur_devis'] = true;
                    $offre['chariow_disponible'] = false;
                    $offre['chariow_periodes'] = [];

                    return $offre;
                }

                // Le paiement en ligne n'est proposé que pour les périodes dont
                // le produit Chariow existe. L'écran n'affiche ainsi jamais un
                // bouton qui échouerait à l'ouverture, et sait dire, pour un
                // plan donné, quelle période est réellement payable en ligne.
                $periodesPayables = collect(PeriodeFacturation::cases())
                    ->filter(fn (PeriodeFacturation $periode): bool => $this->checkouts->planVendableEnLigne($plan, $periode))
                    ->map(fn (PeriodeFacturation $periode): string => $periode->value)
                    ->values()
                    ->all();

                $offre['sur_devis'] = false;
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
            'data' => [
                'plans' => $plans,
                'periodes' => $periodes,
                'situation' => $this->situationEcole($request),
            ],
        ]);
    }

    /**
     * Effectif actif de l'école et plan minimum que cet effectif exige.
     *
     * Le comptage se fait sur l'année scolaire active : c'est la même base que
     * celle du plafond de scolarité, donc la même règle qui governs le
     * middleware d'ajout d'élève. Un avis montre donc la même arithmétique que
     * celle qui refusera une inscription.
     *
     * @return array{eleves_actifs: int, plan_minimal: ?string, plan_minimal_libelle: ?string}
     */
    private function situationEcole(Request $request): array
    {
        $situation = $this->devis->situation($request->user()?->etablissement);

        return [
            'eleves_actifs' => $situation['eleves_actifs'],
            'plan_minimal' => $situation['plan_minimal']->value,
            'plan_minimal_libelle' => $situation['plan_minimal']->label(),
        ];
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
     * Pour un plan sur catalogue, la référence et la capture sont obligatoires.
     * Pour un devis sur mesure, aucun versement n'est demandé : la plateforme
     * négocie et fixe le montant à la validation, sans référence ni pièce.
     *
     * Une seule demande en attente à la fois : tant que la précédente n'est pas
     * traitée, une nouvelle ne ferait qu'empiler des notifications.
     */
    public function stocker(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'plan' => ['required', Rule::in([
                PlanColLyc::Standard->value,
                PlanColLyc::Pro->value,
                PlanColLyc::Premium->value,
                PlanColLyc::SurMesure->value,
            ])],
            'periode' => ['required', Rule::enum(PeriodeFacturation::class)],
            'mode_paiement' => ['sometimes', 'nullable', 'string', 'max:30'],
            // Obligatoire pour un plan chiffrable : tout opérateur renvoie une
            // référence après le versement et c'est elle qui permet de retrouver
            // l'opération sur le relevé.
            'reference_transfert' => ['required_unless:plan,sur_mesure', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'preuve' => ['required_unless:plan,sur_mesure', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if (DemandeReabonnement::query()->where('statut', StatutDemandeReabonnement::EnAttente->value)->exists()) {
            return response()->json([
                'message' => 'Une demande de réabonnement est déjà en attente de vérification.',
                'code' => 'demande_en_attente',
            ], 409);
        }

        $plan = PlanColLyc::from($donnees['plan']);
        $periode = PeriodeFacturation::from($donnees['periode']);

        if ($plan === PlanColLyc::SurMesure) {
            $situation = $this->devis->situation($request->user()?->etablissement);
            $elevesActifs = $situation['eleves_actifs'];
            $planMinimal = $situation['plan_minimal'];

            // Le sur mesure n'est pas une porte de contournement : si la grille
            // suffit à l'école, on le lui dit et on refuse la demande.
            if (! $this->devis->estJustifie($donnees['note'] ?? null, $elevesActifs)) {
                return response()->json([
                    'message' => $this->devis->messageRefus($elevesActifs, $planMinimal),
                    'code' => 'sur_mesure_non_justifie',
                    'plan_minimal' => $planMinimal->value,
                    'eleves_actifs' => $elevesActifs,
                ], 422);
            }

            $montant = null;
            $chemin = null;
            $referenceTransfert = null;
            $modePaiement = $donnees['mode_paiement'] ?? null;
        } else {
            $montant = $periode->montantCatalogue($plan);
            $chemin = $request->file('preuve')->store('demandes-reabonnement', 'local');

            if (! $chemin) {
                throw ValidationException::withMessages([
                    'preuve' => 'Impossible d\'enregistrer la capture du virement.',
                ]);
            }

            $referenceTransfert = $donnees['reference_transfert'];
            $modePaiement = $donnees['mode_paiement'] ?? 'mobile_money';
        }

        $demande = new DemandeReabonnement([
            'plan' => $plan,
            'periode' => $periode,
            'montant_fcfa' => $montant,
            'mode_paiement' => $modePaiement,
            'reference_transfert' => $referenceTransfert,
            'note' => $donnees['note'] ?? null,
            'preuve_path' => $chemin,
            'statut' => StatutDemandeReabonnement::EnAttente,
        ]);
        $demande->etablissement_id = $request->user()?->etablissement_id;
        $demande->auteur_id = $request->user()?->id;
        $demande->save();

        $ecole = $demande->etablissement()->first();

        if ($plan === PlanColLyc::SurMesure) {
            $this->notifications->notifierPlateforme(
                titre: "Demande de devis — {$ecole->nom}",
                message: "Demande de devis pour un abonnement {$plan->label()} ({$periode->label()}). La plateforme doit étudier le besoin et fixer le montant négocié.",
                icone: 'wallet',
                type: 'alerte',
                details: [
                    'École' => $ecole->nom,
                    'Plan' => $plan->label(),
                    'Période' => $periode->label(),
                    'Note' => $demande->note ?? '—',
                ],
            );

            $this->notifications->notifierDirectionDeLEtablissement(
                (int) $ecole->id,
                titre: 'Demande de devis transmise',
                message: "Votre demande de devis {$plan->label()} ({$periode->label()}) a été transmise à la plateforme. Nous vous recontacterons avec une proposition tarifaire.",
                icone: 'wallet',
                type: 'info',
                details: ['Plan' => $plan->label(), 'Période' => $periode->label()],
            );

            return response()->json([
                'data' => new DemandeReabonnementResource($demande->load(['auteur:id,name'])),
                'message' => 'Demande de devis transmise : la plateforme vous fera une proposition tarifaire.',
            ], 201);
        }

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
            ->with(['etablissement:id,nom,code', 'etablissement.anneesScolaires:id,etablissement_id,active', 'auteur:id,name', 'traiteur:id,name'])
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
     * Pour une demande de devis, la plateforme saisit le montant négocié avant
     * de valider. Le plan, la période et le montant viennent de la demande
     * après mise à jour, et la règle de prolongation s'applique comme pour un
     * encaissement saisi dans la console.
     */
    public function valider(Request $request, DemandeReabonnement $demande): JsonResponse
    {
        if (! $demande->statut->estATraiter()) {
            return response()->json([
                'message' => 'Cette demande a déjà été traitée.',
                'code' => 'demande_deja_traitee',
            ], 409);
        }

        $donnees = $request->validate([
            'montant_fcfa' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'mode_paiement' => ['sometimes', 'nullable', 'string', 'max:30'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $ecole = $demande->etablissement()->first();
        $estDevis = $demande->plan === PlanColLyc::SurMesure;

        if ($estDevis) {
            if (array_key_exists('montant_fcfa', $donnees) && $donnees['montant_fcfa'] !== null) {
                $demande->montant_fcfa = (int) $donnees['montant_fcfa'];
            }

            if (array_key_exists('mode_paiement', $donnees) && $donnees['mode_paiement'] !== null) {
                $demande->mode_paiement = $donnees['mode_paiement'];
            }

            if (array_key_exists('note', $donnees)) {
                $demande->note = $donnees['note'];
            }

            if (! $demande->montant_fcfa || $demande->montant_fcfa <= 0) {
                throw ValidationException::withMessages([
                    'montant_fcfa' => 'Indiquez le montant négocié pour activer ce devis.',
                ]);
            }

            $demande->save();
        } else {
            if (! $demande->montant_fcfa || $demande->montant_fcfa <= 0) {
                throw ValidationException::withMessages([
                    'montant_fcfa' => 'Le montant de cette demande est introuvable.',
                ]);
            }
        }

        $paiement = $this->facturation->enregistrer(
            etablissement: $ecole,
            plan: $demande->plan,
            periode: $demande->periode,
            datePaiement: now(),
            montant: (int) $demande->montant_fcfa,
            modePaiement: $demande->mode_paiement ?? DevisSurMesure::ModePaiementAccord,
            note: $demande->notePourLeRecu(),
            auteurId: $request->user()?->id,
        );

        $demande->fill([
            'statut' => StatutDemandeReabonnement::Validee,
            'traite_par' => $request->user()?->id,
            'traite_le' => now(),
        ])->save();

        $fin = $paiement->periode_fin?->toDateString();
        $montantAffiche = number_format((int) $demande->montant_fcfa, 0, ',', ' ').' F';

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

    /**
     * Conseil IA pour la plateforme sur une demande de devis sur mesure.
     * L'IA conseille, elle ne valide pas automatiquement.
     */
    public function conseilDevis(DemandeReabonnement $demande): JsonResponse
    {
        $user = auth()->user();
        abort_unless($user && $user->hasRole(Role::SuperAdmin), 403);

        if ($demande->plan !== PlanColLyc::SurMesure) {
            return response()->json([
                'message' => 'Ce conseil n\'est disponible que pour une demande de devis sur mesure.',
                'code' => 'conseil_reserve_aux_devis',
            ], 422);
        }

        return response()->json([
            'data' => $this->conseilDevis->conseiller($demande),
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
