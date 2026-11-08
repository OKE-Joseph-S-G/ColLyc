<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AnneeScolaire;
use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Paiement;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\PdfService;
use App\Services\RappelsEcheanceService;
use App\Services\TuteurCompteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class PaiementController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly PdfService $pdf,
        private readonly TuteurCompteService $tuteur,
        private readonly RappelsEcheanceService $rappelEcheances,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paiements = Paiement::query()
            ->with(['eleve:id,matricule,nom,prenoms,sexe', 'frais:id,libelle,montant'])
            ->when($request->filled('eleve_id'), fn ($q) => $q->where('eleve_id', (int) $request->query('eleve_id')))
            ->when($request->filled('classe_id'), fn ($q) => $q->whereIn('eleve_id', function ($sq) use ($request): void {
                $sq->select('eleve_id')->from('inscriptions')
                    ->where('classe_id', (int) $request->query('classe_id'))
                    ->where('statut', 'actif');
            }))
            ->orderByDesc('created_at')
            ->limit(300)
            ->get()
            ->map(fn (Paiement $paiement): array => [
                'id' => $paiement->id,
                'montant' => $paiement->montant,
                'date_paiement' => $paiement->date_paiement->toDateString(),
                'mode_paiement' => $paiement->mode_paiement,
                'statut' => $paiement->statut,
                'reference' => $paiement->reference,
                'recu_numero' => $paiement->recu_numero,
                'eleve_id' => $paiement->eleve_id,
                'eleve_nom' => trim(($paiement->eleve?->prenoms ?? '').' '.($paiement->eleve?->nom ?? '')),
                'matricule' => $paiement->eleve?->matricule,
                'frais_libelle' => $paiement->frais?->libelle,
                'frais_montant' => $paiement->frais?->montant,
            ]);

        return response()->json(['data' => $paiements]);
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'eleve_id' => ['required', 'integer'],
            'frais_id' => ['required', 'integer'],
            'montant' => ['required', 'integer', 'min:1'],
            'date_paiement' => ['required', 'date'],
            'mode_paiement' => ['required', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        // Résolution par le modèle et non par `exists:eleves,id` : la règle SQL
        // porte sur la table entière et acceptait un élève d'un autre collège,
        // dont le paiement était alors inscrit au passif de l'école intrusion.
        $eleve = Eleve::query()->findOrFail($donnees['eleve_id']);

        $frais = Frais::query()->findOrFail($donnees['frais_id']);
        $restant = $frais->montant - (int) $frais->paiements()
            ->where('eleve_id', $donnees['eleve_id'])
            ->whereIn('statut', ['paye', 'en_attente'])
            ->sum('montant');

        if ($donnees['montant'] > $restant) {
            return response()->json([
                'message' => "Versement supérieur au restant dû ({$restant} FCFA).",
            ], 422);
        }

        $paiement = DB::transaction(function () use ($donnees, $eleve): Paiement {
            $paiement = Paiement::query()->create([...$donnees, 'eleve_id' => $eleve->id, 'statut' => 'paye']);
            $paiement->update(['recu_numero' => 'R-'.now()->year.'-'.str_pad((string) $paiement->id, 4, '0', STR_PAD_LEFT)]);

            return $paiement->refresh();
        });

        if ($request->user()?->etablissement_id !== null) {
            // Détail sans nom d'élève : le journal de la plateforme consigne ce
            // qui a été encaissé et par qui, jamais pour qui.
            $this->audit->paiementEnregistre(
                (int) $request->user()->etablissement_id,
                $request->user(),
                'Encaissement de '.$paiement->montant.' FCFA — « '.$paiement->frais?->libelle.' » (reçu '.$paiement->recu_numero.').',
            );
        }

        if ($paiement->eleve !== null) {
            $this->notifications->notifierParents(
                collect([$paiement->eleve]),
                'Paiement enregistré',
                "Un paiement de {$paiement->montant} FCFA pour « {$paiement->frais?->libelle} » a été enregistré par l'administration. Reçu : {$paiement->recu_numero}.",
                'wallet',
                'succes',
                ['Reçu' => (string) $paiement->recu_numero],
            );
        }

        return response()->json([
            'data' => [
                'id' => $paiement->id,
                'recu_numero' => $paiement->recu_numero,
                'montant' => $paiement->montant,
                'statut' => $paiement->statut,
            ],
        ], 201);
    }

    /** Reçu PDF d'un paiement : accessible à la direction et aux parents de l'élève. */
    public function recu(Request $request, Paiement $paiement): Response
    {
        if ($paiement->statut !== 'paye') {
            abort(404, 'Reçu pas encore disponible.');
        }

        $this->authoriserReçu($request, $paiement);

        $paiement->load(['eleve.inscriptions' => fn ($q) => $q->with('classe.etablissement')->latest('id'), 'frais']);

        $vue = view('frais.recu', [
            'paiement' => $paiement,
            'eleve' => $paiement->eleve,
            'frais' => $paiement->frais,
            'etablissement' => $paiement->eleve?->inscriptions->first()?->classe?->etablissement,
        ]);

        return $this->pdf->depuisVue($vue, 'recu-'.($paiement->recu_numero ?? $paiement->id).'.pdf');
    }

    /** Situation de paiement par élève pour l'année en cours (filtre classe possible). */
    public function impayes(Request $request): JsonResponse
    {
        $anneeId = (int) $request->query('annee_scolaire_id', (string) $this->anneeActive());
        $parPage = min(max((int) $request->integer('par_page', 50), 1), 200);

        $fraisIds = Frais::query()->where('annee_scolaire_id', $anneeId)->pluck('id');
        $totalFraisAnnee = (int) Frais::query()->where('annee_scolaire_id', $anneeId)->sum('montant');

        $scopeClasse = static function ($q) use ($request): void {
            $q->whereIn('id', function ($sq) use ($request): void {
                $sq->select('eleve_id')->from('inscriptions')
                    ->where('classe_id', (int) $request->query('classe_id'))
                    ->where('statut', 'actif');
            });
        };

        $eleves = Eleve::query()
            ->when($request->filled('classe_id'), $scopeClasse)
            ->with(['inscriptions' => fn ($q) => $q->where('annee_scolaire_id', $anneeId)->with('classe')])
            ->withSum(
                ['paiements as montant_paye' => fn ($q) => $q->whereIn('frais_id', $fraisIds)->where('statut', 'paye')],
                'montant',
            )
            ->orderBy('nom')
            ->paginate($parPage);

        // Total restant sur l'ensemble complet (toutes pages), pour l'en-tête.
        $totalRestant = (int) Eleve::query()
            ->when($request->filled('classe_id'), $scopeClasse)
            ->withSum(
                ['paiements as montant_paye' => fn ($q) => $q->whereIn('frais_id', $fraisIds)->where('statut', 'paye')],
                'montant',
            )
            ->get()
            ->sum(fn (Eleve $eleve): int => max(0, $totalFraisAnnee - (int) ($eleve->montant_paye ?? 0)));

        return response()->json([
            'data' => $eleves->getCollection()
                ->map(function (Eleve $eleve) use ($totalFraisAnnee): array {
                    $paye = (int) ($eleve->montant_paye ?? 0);
                    $inscription = $eleve->inscriptions->first();

                    return [
                        'eleve_id' => $eleve->id,
                        'matricule' => $eleve->matricule,
                        'nom' => $eleve->nom,
                        'prenoms' => $eleve->prenoms,
                        'classe' => $inscription?->classe?->nom,
                        'total_frais' => $totalFraisAnnee,
                        'paye' => $paye,
                        'restant' => max(0, $totalFraisAnnee - $paye),
                    ];
                })
                ->values(),
            'meta' => [
                'page' => $eleves->currentPage(),
                'par_page' => $eleves->perPage(),
                'total' => $eleves->total(),
                'derniere_page' => $eleves->lastPage(),
            ],
            'total_restant' => $totalRestant,
        ]);
    }

    /**
     * Relance manuelle : la direction rappelle les familles en retard de l'année,
     * toutes ou une seule. L'automatique tourne sur le calendrier des échéances ;
     * ici, c'est le directeur qui décide — un parent venu s'expliquer, une
     * famille qu'on veut joindre le jour même.
     */
    public function rappelerImpayes(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'eleve_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        if (isset($donnees['eleve_id'])) {
            // `findOrFail` sous le scope d'établissement : relancer la famille
            // d'un élève d'un autre collège est un 404, pas un 422.
            Eleve::query()->findOrFail((int) $donnees['eleve_id']);
        }

        $resultat = $this->rappelEcheances->rappelerImpayes(
            $this->anneeActive(),
            isset($donnees['eleve_id']) ? (int) $donnees['eleve_id'] : null,
        );

        return response()->json([
            'data' => $resultat,
            'message' => $resultat['envoyes'] > 0
                ? "{$resultat['envoyes']} rappel(s) envoyé(s) à {$resultat['familles']} famille(s)."
                : 'Aucun nouveau rappel : ces familles ont déjà été relancées ou sont à jour.',
        ]);
    }

    /** Direction et comptabilité : toujours autorisés. Parent : uniquement pour ses enfants. */
    private function authoriserReçu(Request $request, Paiement $paiement): void
    {
        $user = $request->user();

        if (in_array($user?->role, [Role::SuperAdmin, Role::Directeur, Role::Censeur, Role::Comptable], true)) {
            return;
        }

        if ($user?->role === Role::Parent && $paiement->eleve !== null && $this->tuteur->estEnfant($user, $paiement->eleve)) {
            return;
        }

        abort(403, 'Accès refusé à ce reçu.');
    }

    /**
     * Année active de l'école du compte connecté.
     *
     * Passait par `DB::table`, qui ignore les scopes : la direction d'un collège
     * aurait reçu l'année active d'un autre, et donc ses frais et son planning
     * de paiements.
     */
    private function anneeActive(): int
    {
        return (int) (AnneeScolaire::query()->where('active', true)->value('id')
            ?? AnneeScolaire::query()->orderByDesc('id')->value('id'));
    }
}
