<?php

namespace App\Http\Controllers;

use App\Enums\Cycle;
use App\Enums\Decision;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DeliberationController extends Controller
{
    /**
     * Liste des élèves d'une classe avec la décision de passage conforme à l'arrêté
     * n°012 : admis (≥ 10/20), redoublant (du plancher du cycle à 10/20), réorienté
     * (en dessous du plancher). Le plancher vaut 6,50 au premier cycle et 7,50 au
     * second cycle.
     */
    public function index(Request $request, Classe $classe): JsonResponse
    {
        $donnees = $request->validate([
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'seuil_admis' => ['nullable', 'numeric', 'min:0', 'max:20'],
        ]);

        $cycle = $classe->niveau?->cycle ?? Cycle::Premier;
        $seuilAdmis = (float) ($donnees['seuil_admis'] ?? Decision::SEUIL_ADMISSION);
        $plancher = Decision::plancher($cycle);

        $bulletins = Bulletin::query()
            ->where('trimestre_id', $donnees['trimestre_id'])
            ->whereIn('inscription_id', function ($sq) use ($classe): void {
                $sq->select('id')->from('inscriptions')->where('classe_id', $classe->id);
            })
            ->with('inscription.eleve')
            ->orderByDesc('moyenne_generale')
            ->get()
            ->map(fn (Bulletin $bulletin): array => [
                'eleve_id' => $bulletin->inscription?->eleve_id,
                'matricule' => $bulletin->inscription?->eleve?->matricule,
                'nom' => $bulletin->inscription?->eleve?->nom,
                'prenoms' => $bulletin->inscription?->eleve?->prenoms,
                'moyenne_generale' => (float) $bulletin->moyenne_generale,
                'rang' => $bulletin->rang,
                'decision' => $this->decision((float) $bulletin->moyenne_generale, $seuilAdmis, $plancher),
            ]);

        return response()->json([
            'data' => $bulletins,
            'comptes' => $this->comptes($bulletins),
            'seuils' => [
                'admis' => $seuilAdmis,
                'redouble' => $plancher,
                'cycle' => $cycle->value,
            ],
            'infos' => [
                'classe' => $classe->only(['id', 'nom']),
                'trimestre_id' => $donnees['trimestre_id'],
            ],
        ]);
    }

    private function decision(float $moyenne, float $seuilAdmis, float $plancher): string
    {
        if ($moyenne >= $seuilAdmis) {
            return 'admis';
        }

        if ($moyenne >= $plancher) {
            return 'redouble';
        }

        return 'reoriente';
    }

    private function comptes($bulletins): array
    {
        $parDecision = $bulletins->groupBy('decision')->map->count();

        return [
            'admis' => $parDecision['admis'] ?? 0,
            'redouble' => $parDecision['redouble'] ?? 0,
            'reoriente' => $parDecision['reoriente'] ?? 0,
            'total' => $bulletins->count(),
        ];
    }
}
