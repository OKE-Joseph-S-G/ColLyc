<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque tout appel authentifié d'un compte dont le mot de passe provisoire
 * n'a pas encore été changé (comptes créés par la direction, mot de passe
 * initial = matricule de l'enfant). Seules les routes de changement de mot de
 * passe, de déconnexion et de lecture du profil restent accessibles.
 */
final class ExigerChangementMotDePasse
{
    /** @var list<string> */
    private const ROUTES_AUTORISEES = [
        'auth.premiere-connexion',
        'auth.mot-de-passe',
        'auth.logout',
        'auth.me',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->doit_changer_mot_de_passe) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::ROUTES_AUTORISEES, true)) {
            return $next($request);
        }

        return $this->reponseChangementExige();
    }

    private function reponseChangementExige(): JsonResponse
    {
        return response()->json([
            'erreur' => 'Changement de mot de passe requis.',
            'doit_changer_mot_de_passe' => true,
        ], Response::HTTP_FORBIDDEN);
    }
}
