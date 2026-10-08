<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Rules\ExisteDansLePerimetre;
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
            'annee_scolaire_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'annee_cible_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class), 'different:annee_scolaire_id'],
        ]);

        $annee = AnneeScolaire::query()->findOrFail($donnees['annee_scolaire_id']);
        $anneeCible = AnneeScolaire::query()->findOrFail($donnees['annee_cible_id']);

        $resultat = $this->passage->promouvoir($annee, $anneeCible);

        return response()->json([
            'message' => "{$resultat['promus']} élève(s) promu(s), {$resultat['redoublants']} redoublant(s), {$resultat['reorientes']} réorienté(s).",
            'data' => $resultat,
        ]);
    }

    /**
     * Clôture l'année scolaire une fois le passage en classe supérieure effectué.
     * Body attendu : annee_scolaire_id (année à clôturer) + annee_suivante_id.
     *
     * Refuse (422) une année qui a encore un trimestre actif, et une clôture sans
     * année suivante vers laquelle basculer. Sans effet de bord si l'année est
     * déjà clôturée.
     */
    public function cloturer(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'annee_suivante_id' => ['nullable', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class), 'different:annee_scolaire_id'],
        ]);

        $annee = AnneeScolaire::query()->findOrFail($donnees['annee_scolaire_id']);
        $anneeSuivante = isset($donnees['annee_suivante_id'])
            ? AnneeScolaire::query()->find($donnees['annee_suivante_id'])
            : null;

        $resultat = $this->passage->cloturer($annee, $anneeSuivante);

        $message = $resultat['deja_cloturee']
            ? "L'année scolaire {$resultat['annee']} était déjà clôturée."
            : "Année scolaire {$resultat['annee']} clôturée : l'année active est désormais {$resultat['annee_suivante']}.";

        return response()->json(['message' => $message, 'data' => $resultat]);
    }
}
