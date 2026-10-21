<?php

namespace App\Enums;

/**
 * État d'une licence Chariow.
 *
 * La licence suit la vente : émise à l'achat, active à la première
 * activation, expirée à l'échéance, révoquée si ColLyc ou le titulaire y
 * renonce. « Proche de l'échéance » n'est pas un statut : une licence qui
 * approche de sa fin est toujours active, et l'avertissement se déduit de sa
 * date d'expiration.
 */
enum StatutLicenceChariow: string
{
    case Active = 'active';
    case Expiree = 'expiree';
    case Revoquee = 'revoquee';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Expiree => 'Expirée',
            self::Revoquee => 'Révoquée',
        };
    }

    /** La licence donne-t-elle encore droit à utiliser ColLyc ? */
    public function estActive(): bool
    {
        return $this === self::Active;
    }
}
