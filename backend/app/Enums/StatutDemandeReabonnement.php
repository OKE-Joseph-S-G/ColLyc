<?php

namespace App\Enums;

/**
 * Cycle de vie d'une demande de réabonnement d'une école.
 *
 * « En attente » signifie que la capture du virement est arrivée et attend le
 * contrôle de la plateforme : c'est l'état qui déclenche la notification, et le
 * seul depuis lequel la demande peut être traitée. « Validée » a activé
 * l'abonnement et produit un reçu ; « Refusée » a été écartée (virement non
 * reçu, capture illisible) et laisse la demande opposable si l'école revient.
 */
enum StatutDemandeReabonnement: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Rejetee = 'rejetee';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validée',
            self::Rejetee => 'Refusée',
        };
    }

    /** Une demande encore à traiter est-elle « vivante » ? */
    public function estATraiter(): bool
    {
        return $this === self::EnAttente;
    }
}
