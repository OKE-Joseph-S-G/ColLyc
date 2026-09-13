<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Services\PassageClasseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PassageClasseController extends Controller
{
    public function __construct(
        private readonly PassageClasseService $passage,
    ) {}

    /**
     * Promeut en classe supérieure les élèves ayant la moyenne annuelle >= 10.
     * Body attendu : annee_scolaire_id (année écoulée) + annee_cible_id (nouvelle année).
     */
    public function executer(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annee_scolaires,id'],
            'annee_cible_id' => ['required', 'integer', 'exists:annee_scolaires,id', 'different:annee_scolaire_id'],
        ]);

        $annee = AnneeScolaire::query()->findOrFail($donnees['annee_scolaire_id']);
        $anneeCible = AnneeScolaire::query()->findOrFail($donnees['annee_cible_id']);

        $resultat = $this->passage->promouvoir($annee, $anneeCible);

        return response()->json([
            'message' => "{$resultat['promus']} élève(s) promu(s), {$resultat['non_promus']} conservé(s).",
            'data' => $resultat,
        ]);
    }
}
