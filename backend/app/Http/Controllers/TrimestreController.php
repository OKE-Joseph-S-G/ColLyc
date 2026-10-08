<?php

namespace App\Http\Controllers;

use App\Http\Resources\TrimestreResource;
use App\Models\AnneeScolaire;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TrimestreController extends Controller
{
    /** Liste des trimestres (par année scolaire, ou de l'année active par défaut). */
    public function index(): JsonResponse
    {
        $trimestres = Trimestre::query()
            ->with('anneeScolaire:id,libelle,active')
            ->orderByDesc('annee_scolaire_id')
            ->orderBy('numero')
            ->get()
            ->map(fn (Trimestre $t): array => [
                'id' => $t->id,
                'numero' => $t->numero,
                'libelle' => "T{$t->numero}",
                'actif' => $t->actif,
                'date_debut' => $t->date_debut?->toDateString(),
                'date_fin' => $t->date_fin?->toDateString(),
                'annee_scolaire_id' => $t->annee_scolaire_id,
                'annee_scolaire_libelle' => $t->anneeScolaire?->libelle,
            ]);

        return response()->json(['data' => $trimestres]);
    }

    /**
     * Crée un trimestre. Un seul trimestre peut être actif par année scolaire :
     * activer un trimestre désactive automatiquement ses voisins de la même année.
     */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate($this->regles($request));

        $trimestre = DB::transaction(function () use ($donnees): Trimestre {
            if ($donnees['actif'] ?? false) {
                Trimestre::query()
                    ->where('annee_scolaire_id', $donnees['annee_scolaire_id'])
                    ->update(['actif' => false]);
            }

            return Trimestre::query()->create($donnees);
        });

        return (new TrimestreResource($trimestre))->response()->setStatusCode(201);
    }

    public function update(Request $request, Trimestre $trimestre): TrimestreResource
    {
        $donnees = $request->validate($this->regles($request, $trimestre));

        DB::transaction(function () use ($trimestre, $donnees): void {
            if ($donnees['actif'] ?? false) {
                Trimestre::query()
                    ->where('annee_scolaire_id', $trimestre->annee_scolaire_id)
                    ->whereKeyNot($trimestre->getKey())
                    ->update(['actif' => false]);
            }

            $trimestre->update($donnees);
        });

        return new TrimestreResource($trimestre->fresh());
    }

    public function destroy(Trimestre $trimestre): JsonResponse
    {
        $dependances = $trimestre->evaluations()->exists()
            || $trimestre->conduites()->exists()
            || $trimestre->bulletins()->exists();

        if ($dependances) {
            return response()->json([
                'message' => 'Impossible de supprimer ce trimestre : des évaluations, conduites ou bulletins y sont rattachés.',
            ], 422);
        }

        $trimestre->delete();

        return response()->json([], 204);
    }

    /** @return array<string, mixed> */
    private function regles(Request $request, ?Trimestre $trimestre = null): array
    {
        return [
            'annee_scolaire_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'numero' => [
                'required',
                'integer',
                'between:1,3',
                Rule::unique('trimestres', 'numero')
                    ->where(fn ($query) => $query->where('annee_scolaire_id', $request->input('annee_scolaire_id')))
                    ->ignore($trimestre?->getKey()),
            ],
            'date_debut' => ['required', 'date_format:Y-m-d'],
            'date_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'actif' => ['sometimes', 'boolean'],
        ];
    }
}
