<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verrouille les saisies d'un établissement dont l'abonnement ne le permet plus.
 *
 * Un établissement bloqué ou suspendu reste en lecture : une école ne peut pas
 * être tenue responsable des données qu'elle n'a plus le droit de corriger,
 * et une direction qui cherche une école pour reprendre ses archives doit
 * pouvoir les sortir. Seules les requêtes qui modifient quoi que ce soit sont
 * refusées.
 *
 * Trois échappatoires, toutes justifiées :
 *
 * - l'administration plateforme, qui doit pouvoir réactiver un client pour le
 *   lever elle-même : sans cela, bloquer une école serait définitif ;
 * - les parents et les élèves, dont l'accès n'est pas vendu. Un élève bloque
 *   de ses résultats parce que son collège n'a pas payé n'aurait aucun recours,
 *   et une famille ne doit pas être punie de la dette de son établissement ;
 * - les routes d'authentification, sans quoi un compte bloqué ne pourrait plus
 *   changer son mot de passe ni lire la raison de son blocage ;
 * - le support, dont fait partie le dépôt d'une demande de réabonnement :
 *   suspendre une école ne doit pas lui fermer la porte par laquelle elle
 *   règle sa dette, et la capture du virement est justement cette porte.
 */
final class ExigerAbonnementActif
{
    /** Méthodes qui modifient l'état du système. */
    private const MethodesEcriture = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Préfixes de routes qui restent accessibles même en lecture seule.
     *
     * Comparés à `/$request->path()`, ils portent donc la barre oblique
     * initiale : sans elle, `str_starts_with` ne matche jamais et les
     * échappatoires décrites ci-dessus resteraient lettre morte.
     *
     * @var list<string>
     */
    private const PrefixesAutorises = ['/api/v1/auth/', '/api/v1/notifications', '/api/v1/support'];

    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = Auth::user();

        if ($utilisateur === null) {
            return $next($request);
        }

        if ($utilisateur->estAdminPlateforme() || $utilisateur->estUsagerDeLEcole()) {
            return $next($request);
        }

        if (! in_array($request->method(), self::MethodesEcriture, true)) {
            return $next($request);
        }

        if ($this->estRouteAutorisee($request)) {
            return $next($request);
        }

        $etablissement = $utilisateur->etablissement;
        $raison = $etablissement?->raisonEcritureRefusee();

        if ($raison === null) {
            return $next($request);
        }

        return response()->json([
            'message' => $raison['message'],
            'code' => $raison['code'],
            'abonnement' => $etablissement->resumeAbonnement(),
        ], 403);
    }

    private function estRouteAutorisee(Request $request): bool
    {
        $chemin = '/'.ltrim($request->path(), '/');

        foreach (self::PrefixesAutorises as $prefixe) {
            if (str_starts_with($chemin, $prefixe)) {
                return true;
            }
        }

        return false;
    }
}
