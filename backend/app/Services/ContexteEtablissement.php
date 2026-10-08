<?php

namespace App\Services;

use App\Models\User;

/**
 * Résout l'établissement du compte connecté, une seule fois par requête.
 *
 * Le garde anti-récursion est indispensable. Résoudre l'utilisateur
 * authentifié peut lui-même déclencher une requête : le garde Sanctum
 * retrouve le porteur du jeton via `PersonalAccessToken`, puis charge le
 * modèle `User` correspondant. Or le portée d'établissement s'appuie justement
 * sur l'utilisateur connecté : sans garde, le scope est réappliqué pendant sa
 * propre résolution, qui interroge la base, qui relance le scope… jusqu'à
 * l'épuisement de la pile. L'échec est un crash silencieux, sans message PHP,
 * ce qui le rend très difficile à rattacher à sa cause.
 *
 * Pendant la résolution, aucune contrainte d'établissement n'est donc posée :
 * c'est le comportement voulu, car la requête en cours est justement celle qui
 * identifie le compte.
 */
final class ContexteEtablissement
{
    private static bool $resolutionEnCours = false;

    /**
     * Compte connecté, ou null si la résolution est déjà en cours ou
     * qu'aucun compte n'est authentifié (console, artisan, seed).
     */
    public static function utilisateur(): ?User
    {
        if (self::$resolutionEnCours) {
            return null;
        }

        self::$resolutionEnCours = true;

        try {
            $user = auth()->user();
        } finally {
            self::$resolutionEnCours = false;
        }

        return $user instanceof User ? $user : null;
    }

    /** Établissement du compte connecté, ou null si le compte n'en a pas. */
    public static function etablissementId(): ?int
    {
        $id = self::utilisateur()?->etablissement_id;

        return $id === null ? null : (int) $id;
    }

    /** L'admin plateforme supervise tous les collèges et n'appartient à aucun. */
    public static function estAdminPlateforme(): bool
    {
        return self::utilisateur()?->estAdminPlateforme() ?? false;
    }

    /**
     * Remet l'état à zéro. À n'appeler que si un même processus enchaîne
     * plusieurs identités (tests), pas en usage normal.
     */
    public static function oublierResolution(): void
    {
        self::$resolutionEnCours = false;
    }
}
