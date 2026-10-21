<?php

namespace App\Enums;

/**
 * État d'une tentative de paiement en ligne Chariow.
 *
 * L'état est mis à jour par deux voies : la création du lien (EnAttente) et
 * l'arrivée du Pulse de vente (Paye). Le passage à Expire n'est qu'un confort
 * d'affichage — une tentative que Chariow n'a jamais confirmée ne doit jamais
 * activer un abonnement, quel que soit son état local.
 */
enum StatutCheckoutChariow: string
{
    case EnAttente = 'en_attente';
    case Paye = 'paye';
    case Expire = 'expire';
    case Annule = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Paye => 'Payé',
            self::Expire => 'Expiré',
            self::Annule => 'Annulé',
        };
    }
}
