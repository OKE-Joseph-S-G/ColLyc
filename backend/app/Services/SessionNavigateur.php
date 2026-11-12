<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ouverture de la session navigateur du SPA.
 *
 * Sanctum ne démarre une session que pour les requêtes dont l'origine figure
 * dans `config/sanctum.php` (mode stateful). Le mobile n'envoie pas d'en-tête
 * `Origin` : `hasSession()` reste faux et le contrôleur lui renvoie un jeton
 * Bearer. Pour le web, le navigateur reçoit un cookie HttpOnly que le
 * JavaScript de la page ne peut pas lire — un XSS ne peut donc pas exfiltrer
 * la preuve de connexion pour la rejouer ailleurs.
 */
final class SessionNavigateur
{
    /** @return bool Vrai si une session a été ouverte (client navigateur). */
    public function ouvrir(Request $request, User $user): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return true;
    }
}
