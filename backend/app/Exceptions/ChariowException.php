<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Échec d'un échange avec Chariow.
 *
 * Le message est destiné au journal et à un affichage d'erreur générique côté
 * école : il ne doit jamais contenir la clé API ni le corps d'une réponse
 * portant des données client. Appelants : traduire en 503 (« service de
 * paiement indisponible ») et proposer le circuit manuel.
 */
class ChariowException extends RuntimeException
{
    public static function nonConfigure(): self
    {
        return new self("L'intégration Chariow n'est pas configurée (clé API absente).");
    }
}
