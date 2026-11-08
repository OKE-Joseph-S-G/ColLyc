<?php

namespace App\Http\Controllers;

use App\Enums\CategorieDepense;
use App\Models\Depense;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Dépenses et sorties de caisse de l'établissement.
 *
 * Le comptable enregistre ce qu'il paie (fournitures, entretien, vacations,
 * charges), avec un justificatif et le mode de règlement. La direction garde
 * la main sur la grille des frais scolaires : une dépense ne modifie jamais ce
 * que les familles doivent.
 */
final class DepenseController extends Controller
{
    /** Modes de règlement acceptés, alignés sur l'encaissement des frais. */
    public const MODES_PAIEMENT = ['especes', 'mobile_money', 'celtiis', 'cheque', 'virement', 'banque'];

    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'categorie' => ['nullable', Rule::enum(CategorieDepense::class)],
            'mode_paiement' => ['nullable', 'string', 'max:30'],
        ]);

        $requete = Depense::query()
            ->with('auteur:id,name')
            ->when($donnees['date_debut'] ?? null, fn ($q, string $date) => $q->whereDate('date_depense', '>=', $date))
            ->when($donnees['date_fin'] ?? null, fn ($q, string $date) => $q->whereDate('date_depense', '<=', $date))
            ->when($donnees['categorie'] ?? null, fn ($q, string $categorie) => $q->where('categorie', $categorie))
            ->when($donnees['mode_paiement'] ?? null, fn ($q, string $mode) => $q->where('mode_paiement', $mode))
            ->orderByDesc('date_depense')
            ->orderByDesc('id');

        $total = (int) (clone $requete)->sum('montant');

        $parCategorie = (clone $requete)
            ->get()
            ->groupBy(fn (Depense $depense): string => $depense->categorie->value)
            ->map(fn ($groupe, string $categorie): array => [
                'categorie' => $categorie,
                'libelle' => CategorieDepense::from($categorie)->label(),
                'total' => (int) $groupe->sum('montant'),
            ])
            ->sortByDesc('total')
            ->values();

        $depenses = $requete
            ->limit(300)
            ->get()
            ->map(fn (Depense $depense): array => $this->presenter($depense));

        return response()->json([
            'data' => $depenses,
            'total' => $total,
            'par_categorie' => $parCategorie,
            'categories' => CategorieDepense::options(),
            'modes_paiement' => self::MODES_PAIEMENT,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $this->valider($request);

        $depense = Depense::query()->create([
            ...$donnees,
            'user_id' => $request->user()?->id,
        ]);

        if ($request->user()?->etablissement_id !== null) {
            $this->audit->depenseEnregistree(
                (int) $request->user()->etablissement_id,
                $request->user(),
                'Dépense de '.$depense->montant.' FCFA — « '.$depense->libelle.' » ('.$depense->categorie->label().', '.$depense->date_depense->format('d/m/Y').').',
            );
        }

        return response()->json([
            'data' => $this->presenter($depense->load('auteur:id,name')),
            'message' => 'Dépense enregistrée.',
        ], 201);
    }

    public function destroy(Request $request, Depense $depense): Response
    {
        $libelle = $depense->libelle;
        $montant = $depense->montant;

        $depense->delete();

        if ($request->user()?->etablissement_id !== null) {
            $this->audit->depenseSupprimee(
                (int) $request->user()->etablissement_id,
                $request->user(),
                'Suppression d’une dépense de '.$montant.' FCFA — « '.$libelle.' ».',
            );
        }

        return response()->noContent();
    }

    /**
     * @return array{categorie: string, libelle: string, montant: int, date_depense: string, mode_paiement: string, reference: ?string}
     */
    private function valider(Request $request): array
    {
        return $request->validate([
            'categorie' => ['required', Rule::enum(CategorieDepense::class)],
            'libelle' => ['required', 'string', 'max:150'],
            'montant' => ['required', 'integer', 'min:1'],
            'date_depense' => ['required', 'date'],
            'mode_paiement' => ['required', 'string', Rule::in(self::MODES_PAIEMENT)],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * @return array{id: int, categorie: string, categorie_libelle: string, libelle: string, montant: int, date_depense: string, mode_paiement: string, reference: ?string, auteur: ?string, cree_le: ?string}
     */
    private function presenter(Depense $depense): array
    {
        return [
            'id' => $depense->id,
            'categorie' => $depense->categorie->value,
            'categorie_libelle' => $depense->categorie->label(),
            'libelle' => $depense->libelle,
            'montant' => $depense->montant,
            'date_depense' => $depense->date_depense->toDateString(),
            'mode_paiement' => $depense->mode_paiement,
            'reference' => $depense->reference,
            'auteur' => $depense->auteur?->name,
            'cree_le' => $depense->created_at?->toDateString(),
        ];
    }
}
