<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Frais;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FraisController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $frais = Frais::query()
            ->withCount('paiements')
            ->withSum('paiements as total_encaisse', 'montant')
            ->when($request->filled('annee_scolaire_id'), fn ($q) => $q->where('annee_scolaire_id', (int) $request->query('annee_scolaire_id')))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Frais $frais): array => [
                'id' => $frais->id,
                'libelle' => $frais->libelle,
                'montant' => $frais->montant,
                'obligatoire' => (bool) $frais->obligatoire,
                'echeance' => $frais->echeance?->toDateString(),
                'annee_scolaire_id' => $frais->annee_scolaire_id,
                'trimestre_id' => $frais->trimestre_id,
                'nb_paiements' => $frais->paiements_count,
                'total_encaisse' => (int) $frais->total_encaisse,
            ]);

        return response()->json(['data' => $frais]);
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'montant' => ['required', 'integer', 'min:1'],
            'annee_scolaire_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'trimestre_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'obligatoire' => ['nullable', 'boolean'],
            // Sans échéance, aucun rappel ne part pour ce frais.
            'echeance' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $frais = Frais::query()->create($donnees);

        return response()->json([
            'data' => [
                'id' => $frais->id,
                'libelle' => $frais->libelle,
                'montant' => $frais->montant,
                'echeance' => $frais->echeance?->toDateString(),
            ],
        ], 201);
    }

    public function update(Request $request, Frais $frais): JsonResponse
    {
        $donnees = $request->validate([
            'libelle' => ['sometimes', 'required', 'string', 'max:150'],
            'montant' => ['sometimes', 'required', 'integer', 'min:1'],
            'trimestre_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'obligatoire' => ['sometimes', 'boolean'],
            'echeance' => ['nullable', 'date'],
        ]);

        $frais->fill($donnees)->save();

        return response()->json([
            'data' => [
                'id' => $frais->id,
                'libelle' => $frais->libelle,
                'montant' => $frais->montant,
                'echeance' => $frais->echeance?->toDateString(),
            ],
        ]);
    }

    public function destroy(Frais $frais): JsonResponse
    {
        if ($frais->paiements()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer ce frais : des paiements y sont déjà rattachés.',
            ], 422);
        }

        $frais->delete();

        return response()->noContent();
    }
}
