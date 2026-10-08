<?php

namespace App\Enums;

/**
 * Urgence déclarée d'une demande de support.
 *
 * La priorité guide la file de traitement sans la décider à la place du
 * support : une école qui se déclare « haute » n'obtient pas un rang garanti,
 * elle signale seulement que son usage en dépend.
 */
enum PrioriteTicket: string
{
    case Basse = 'basse';
    case Normale = 'normale';
    case Haute = 'haute';

    public function label(): string
    {
        return match ($this) {
            self::Basse => 'Basse',
            self::Normale => 'Normale',
            self::Haute => 'Haute',
        };
    }
}
