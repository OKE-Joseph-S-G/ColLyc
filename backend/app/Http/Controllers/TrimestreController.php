<?php

namespace App\Http\Controllers;

use App\Models\Trimestre;
use Illuminate\Http\JsonResponse;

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
}
