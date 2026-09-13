<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserHasRole
{
    /**
     * Vérifie que l'utilisateur authentifié possède au moins un des rôles requis.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $rolesExiges = array_map(
            fn (string $role): Role => Role::from($role),
            array_map(trim(...), $roles),
        );

        if (! in_array($request->user()?->role, $rolesExiges, true)) {
            abort(403, 'Rôle non autorisé pour cette action.');
        }

        return $next($request);
    }
}
