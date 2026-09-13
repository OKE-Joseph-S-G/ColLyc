<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Paiement;
use App\Services\NotificationService;
use App\Services\PdfService;
use App\Services\TuteurCompteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PaiementController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly PdfService $pdf,
        private readonly TuteurCompteService $tuteur,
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
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'frais_id' => ['required', 'integer', 'exists:frais,id'],
            'montant' => ['required', 'integer', 'min:1'],
            'date_paiement' => ['required', 'date'],
            'mode_paiement' => ['required', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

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

        $paiement = DB::transaction(function () use ($donnees): Paiement {
            $paiement = Paiement::query()->create([...$donnees, 'statut' => 'paye']);
            $paiement->update(['recu_numero' => 'R-'.now()->year.'-'.str_pad((string) $paiement->id, 4, '0', STR_PAD_LEFT)]);

            return $paiement->refresh();
        });

        if ($paiement->eleve !== null) {
            $this->notifications->notifierParents(
                collect([$paiement->eleve]),
                'Paiement enregistré',
                "Un paiement de {$paiement->montant} FCFA pour « {$paiement->frais?->libelle} » a été enregistré par la direction. Reçu : {$paiement->recu_numero}.",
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

    /**
     * Confirme un paiement en ligne (fonds reçus) : génère le n° de reçu
     * et notifie le(s) parent(s) de l'élève.
     */
    public function confirmer(Request $request, Paiement $paiement): JsonResponse
    {
        if ($paiement->statut === 'paye') {
            return response()->json(['message' => 'Ce paiement est déjà confirmé.']);
        }

        $paiement->statut = 'paye';
        $paiement->date_paiement = now()->toDateString();
        $paiement->reference = filled($paiement->reference)
            ? $paiement->reference
            : 'REF-'.strtoupper(Str::random(10));
        if (blank($paiement->recu_numero)) {
            $paiement->recu_numero = 'R-'.now()->year.'-'.str_pad((string) $paiement->id, 4, '0', STR_PAD_LEFT);
        }
        $paiement->save();

        if ($paiement->eleve !== null) {
            $this->notifications->notifierParents(
                collect([$paiement->eleve]),
                'Paiement confirmé',
                "Le paiement de {$paiement->montant} FCFA pour « {$paiement->frais?->libelle} » est confirmé. Reçu téléchargeable : {$paiement->recu_numero}.",
                'wallet',
                'succes',
                ['Reçu' => (string) $paiement->recu_numero],
            );
        }

        return response()->json([
            'message' => 'Paiement confirmé.',
            'recu_numero' => $paiement->recu_numero,
        ]);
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

        $fraisIds = Frais::query()->where('annee_scolaire_id', $anneeId)->pluck('id');
        $totalFraisAnnee = (int) Frais::query()->where('annee_scolaire_id', $anneeId)->sum('montant');

        $eleves = Eleve::query()
            ->when($request->filled('classe_id'), fn ($q) => $q->whereIn('id', function ($sq) use ($request): void {
                $sq->select('eleve_id')->from('inscriptions')
                    ->where('classe_id', (int) $request->query('classe_id'))
                    ->where('statut', 'actif');
            }))
            ->with(['inscriptions' => fn ($q) => $q->where('annee_scolaire_id', $anneeId)->with('classe')])
            ->orderBy('nom')
            ->get()
            ->map(function (Eleve $eleve) use ($fraisIds, $totalFraisAnnee): array {
                $paye = (int) $eleve->paiements()->whereIn('frais_id', $fraisIds)->where('statut', 'paye')->sum('montant');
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
            });

        return response()->json(['data' => $eleves]);
    }

    /** Direction : toujours autorisé. Parent : uniquement pour ses enfants. */
    private function authoriserReçu(Request $request, Paiement $paiement): void
    {
        $user = $request->user();

        if (in_array($user?->role, [Role::SuperAdmin, Role::Directeur, Role::Censeur], true)) {
            return;
        }

        if ($user?->role === Role::Parent && $paiement->eleve !== null && $this->tuteur->estEnfant($user, $paiement->eleve)) {
            return;
        }

        abort(403, 'Accès refusé à ce reçu.');
    }

    private function anneeActive(): int
    {
        return (int) (DB::table('annee_scolaires')->where('active', true)->value('id')
            ?? DB::table('annee_scolaires')->orderByDesc('id')->value('id'));
    }
}
