<?php

namespace App\Http\Controllers;

use App\Models\Bulletin;
use App\Models\Classe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DeliberationController extends Controller
{
    /** Liste des élèves d'une classe avec décision pour le jury (CFEPD / BEPC / classique). */
    public function index(Request $request, Classe $classe): JsonResponse
    {
        $donnees = $request->validate([
            'trimestre_id' => ['required', 'integer', 'exists:trimestres,id'],
            'seuil_admis' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'seuil_jury' => ['nullable', 'numeric', 'min:0', 'max:20'],
        ]);

        $seuilAdmis = (float) ($donnees['seuil_admis'] ?? 10);
        $seuilJury = (float) ($donnees['seuil_jury'] ?? 8);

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
                'decision' => $this->decision((float) $bulletin->moyenne_generale, $seuilAdmis, $seuilJury),
            ]);

        $decision = $this->comptes($bulletins);

        return response()->json([
            'data' => $bulletins,
            'comptes' => $decision,
            'seuils' => [
                'admis' => $seuilAdmis,
                'jury' => $seuilJury,
            ],
            'infos' => [
                'classe' => $classe->only(['id', 'nom']),
                'trimestre_id' => $donnees['trimestre_id'],
            ],
        ]);
    }

    private function decision(float $moyenne, float $seuilAdmis, float $seuilJury): string
    {
        if ($moyenne >= $seuilAdmis) {
            return 'admis';
        }

        if ($moyenne >= $seuilJury) {
            return 'conseil';
        }

        return 'redouble';
    }

    private function comptes($bulletins): array
    {
        $parDecision = $bulletins->groupBy('decision')->map->count();

        return [
            'admis' => $parDecision['admis'] ?? 0,
            'conseil' => $parDecision['conseil'] ?? 0,
            'redouble' => $parDecision['redouble'] ?? 0,
            'total' => $bulletins->count(),
        ];
    }
}
