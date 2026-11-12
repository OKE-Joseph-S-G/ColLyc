<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnTetesSecurite;
use App\Http\Middleware\ExigerAbonnementActif;
use App\Http\Middleware\ExigerChangementMotDePasse;
use App\Http\Middleware\PlafondDeScolarite;
use App\Http\Middleware\RefuserDonneesScolairesAuPlateforme;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Authentification du SPA : quand l'appel vient du frontend
        // (en-tête Origin connu), Sanctum ouvre une session et pose un cookie
        // HttpOnly. Les clients sans Origin — mobile, tests, scripts — gardent
        // le jeton Bearer, inchangé.
        $middleware->statefulApi();

        // Global plutôt que limité au groupe « api » : une URL inconnue
        // n'entre dans aucun groupe, et c'est justement la réponse 404 qui
        // annonçait la version de PHP à un attaquant.
        $middleware->append(EnTetesSecurite::class);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'mot-de-passe-change' => ExigerChangementMotDePasse::class,
            'donnees-scolaires' => RefuserDonneesScolairesAuPlateforme::class,
            'abonnement' => ExigerAbonnementActif::class,
            'plafond-scolarite' => PlafondDeScolarite::class,
        ]);
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
