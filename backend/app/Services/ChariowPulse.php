<?php

namespace App\Services;

/**
 * Vérification de la signature d'un Pulse Chariow.
 *
 * Contrat (chariow.dev/fr/guides/pulse-security) : `x-chariow-signature` vaut
 * `sha256=` suivi de l'HMAC-SHA256 **du corps brut de la requête**, calculé avec
 * le secret propre au Pulse (`whsec_...`). Le corps ne doit jamais être
 * re-sérialisé : Chariow échappe les `/` (`\/`) et les caractères non-ASCII
 * (`\uXXXX`), et un `json_encode` du tableau relu produit d'autres octets — la
 * signature ne correspondrait alors jamais pour les charges contenant une URL ou
 * un accent.
 *
 * Il n'y a pas d'horodatage dans la signature : la protection contre le rejeu
 * repose sur `x-pulse-delivery-id` (clé d'idempotence), jamais sur l'heure.
 */
final class ChariowPulse
{
    /**
     * La signature correspond-elle au corps et au secret fournis ?
     *
     * `hash_equals` compare en temps constant : comparer avec `===` laisserait
     * fuiter, par le temps de réponse, combien d'octets du secret deviné sont
     * exacts. Les deux valeurs sont de nature différente (présence du préfixe
     * `sha256=`) : on reconstruit donc la chaîne attendue entière, plutôt que de
     * comparer les digestes nus et de risquer le décalage de préfixe.
     */
    public static function signatureValide(string $corpsBrut, ?string $signatureRecue, ?string $secret): bool
    {
        if (blank($secret) || blank($signatureRecue)) {
            return false;
        }

        $attendue = 'sha256='.hash_hmac('sha256', $corpsBrut, (string) $secret);

        return hash_equals($attendue, (string) $signatureRecue);
    }
}
