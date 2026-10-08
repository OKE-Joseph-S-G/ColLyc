<?php

namespace App\Enums;

/**
 * Cycle de vie d'une demande de support.
 *
 * « Ouvert » attend une première réponse, « en cours » a été pris en charge,
 * « résolu » a reçu une réponse acceptée, « fermé » ne sera plus traité. La
 * distinction entre résolu et fermé autorise une réouverture : un problème
 * qu'on croyait réglé et qui revient ne doit pas forcer à créer un nouveau
 * ticket et à perdre le fil de l'échange.
 */
enum StatutTicket: string
{
    case Ouvert = 'ouvert';
    case EnCours = 'en_cours';
    case Resolu = 'resolu';
    case Ferme = 'ferme';

    public function label(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouvert',
            self::EnCours => 'En cours',
            self::Resolu => 'Résolu',
            self::Ferme => 'Fermé',
        };
    }

    /** Un ticket qui n'attend plus de réponse est-il encore « vivant » ? */
    public function estActif(): bool
    {
        return $this !== self::Resolu && $this !== self::Ferme;
    }
}
