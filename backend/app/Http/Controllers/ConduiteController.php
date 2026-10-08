<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Conduite;
use App\Models\Inscription;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use App\Services\AccesEnseignantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ConduiteController extends Controller
{
    public function __construct(private readonly AccesEnseignantService $accesEnseignant) {}

    /**
     * Liste des élèves d'une classe avec leur note de conduite pour le trimestre actif
     * (professeur principal de la classe ou censeur/direction).
     */
    public function index(Request $request, Classe $classe): JsonResponse
    {
        $this->autoriserClasse($request, $classe);

        $trimestre = $request->input('trimestre_id')
            ? Trimestre::query()->find($request->integer('trimestre_id'))
            : Trimestre::query()->where('actif', true)->first();

        if ($trimestre === null) {
            return response()->json(['message' => 'Aucun trimestre actif.'], 422);
        }

        // Tri géré côté frontend.
        $inscriptions = Inscription::query()
            ->with(['eleve:id,nom,prenoms,matricule', 'conduites'])
            ->where('classe_id', $classe->getKey())
            ->where('statut', 'actif')
            ->get();

        return response()->json([
            'trimestre' => [
                'id' => $trimestre->getKey(),
                'numero' => $trimestre->numero,
            ],
            'inscriptions' => $inscriptions->map(fn (Inscription $i): array => [
                'id' => $i->getKey(),
                'inscription_id' => $i->getKey(),
                'eleve_id' => $i->eleve_id,
                'nom' => $i->eleve?->nom,
                'prenoms' => $i->eleve?->prenoms,
                'matricule' => $i->eleve?->matricule,
                'conduite' => $i->conduites
                    ->firstWhere('trimestre_id', $trimestre->getKey())
                    ?->only(['note', 'observation']) ?? null,
            ]),
        ]);
    }

    /**
     * Saisie groupée des notes de conduite d'un trimestre
     * (professeur principal de la classe ou censeur/direction).
     * Chaque ligne : inscription_id + note (/20) + observation facultative.
     */
    public function enregistrer(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'conduites' => ['required', 'array', 'min:1'],
            'conduites.*.inscription_id' => ['required', 'integer', new ExisteDansLePerimetre(Inscription::class)],
            'conduites.*.note' => ['required', 'numeric', 'min:0', 'max:20'],
            'conduites.*.observation' => ['nullable', 'string', 'max:1000'],
        ]);

        foreach ($donnees['conduites'] as $ligne) {
            Conduite::query()->updateOrCreate(
                [
                    'inscription_id' => $ligne['inscription_id'],
                    'trimestre_id' => $donnees['trimestre_id'],
                ],
                [
                    'note' => $ligne['note'],
                    'observation' => $ligne['observation'] ?? null,
                    'saisie_par' => $request->user()?->getKey(),
                ],
            );
        }

        return response()->json([
            'message' => 'Conduites enregistrées.',
            'total_conduites' => count($donnees['conduites']),
        ]);
    }

    /** Seul le professeur principal de la classe (ou censeur/direction) a accès. */
    private function autoriserClasse(Request $request, Classe $classe): void
    {
        if (! $this->accesEnseignant->classeAccessible($request->user(), $classe)) {
            abort(403, 'Accès réservé au professeur principal de la classe ou à la direction.');
        }
    }
}
