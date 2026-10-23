<?php

namespace App\Http\Middleware;

use App\Enums\PlanColLyc;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse d'inscrire un élève au-delà du plafond prévu par l'abonnement.
 *
 * Le plafond porte sur les élèves actifs de l'année en cours. C'est le même
 * décompte que celui de la facturation et que celui affiché à l'école : trois
 * chiffres qui doivent dire la même chose, sinon la première famille qui reçoit
 * « vous avez le droit » de la base de facturation perd sa foi dans le reste.
 *
 * On refuse d'ajouter, jamais de retirer. Une école qui redescend sous son
 * plafond doit pouvoir radier un élève ou l'insérer en classeur d'archives :
 * bloquer une radiation au motif du plafond l'empêcherait de se corriger
 * elle-même.
 */
final class PlafondDeScolarite
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = Auth::user();

        if ($utilisateur === null || $utilisateur->estAdminPlateforme()) {
            return $next($request);
        }

        $etablissement = $utilisateur->etablissement;

        if ($etablissement === null || ! $etablissement->aAtteintSonPlafond()) {
            return $next($request);
        }

        $limite = $etablissement->limiteScolarite();

        // Le plan proposé doit couvrir au moins un élève de plus que l'école
        // n'en compte aujourd'hui : c'est la raison pour laquelle elle est là.
        $planSuivant = PlanColLyc::planMinimalPour($etablissement->elevesActifs() + 1);

        return response()->json([
            'message' => sprintf(
                'Votre abonnement %s est limité à %d élèves. Passez au plan %s pour inscrire un élève supplémentaire.',
                $etablissement->essaiEnCours() ? 'essai' : $etablissement->plan->label(),
                $limite,
                $planSuivant->label(),
            ),
            'code' => 'plafond_scolarite_atteint',
            'abonnement' => $etablissement->resumeAbonnement(),
            'plan_suivant' => $planSuivant->offre(),
        ], 422);
    }
}
