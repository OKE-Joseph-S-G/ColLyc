<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité communs aux réponses de l'API.
 *
 * Ces en-têtes ne remplacent pas la configuration du serveur web (qui sert la
 * page Vue et doit poser sa propre CSP), mais ils couvrent ce que l'application
 * rend elle-même : JSON, PDF et fichiers téléchargés. Un PDF ou un reçu ouvert
 * dans un onglet ne doit jamais pouvoir être encadré par un site tiers.
 *
 * `expose_php = Off` reste la seule façon de supprimer réellement l'en-tête
 * `X-Powered-By` émis par PHP ; on le retire ici en complément, pour les
 * serveurs où l'application est seule à décider des en-têtes.
 */
final class EnTetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Symfony retire l'en-tête de la réponse, mais PHP peut le réémettre
        // au niveau du SAPI : header_remove le coupe à la source.
        $response->headers->remove('X-Powered-By');

        if (! app()->runningInConsole()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
