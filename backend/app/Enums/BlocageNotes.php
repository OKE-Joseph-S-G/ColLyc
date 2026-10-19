<?php

namespace App\Enums;

/**
 * Qui perd le droit de modifier une note après la date limite ?
 *
 * Ce comportement est configurable par la direction (espaces admin du SaaS) :
 * selon les retours d'usage, l'école peut décider de verrouiller tout le monde,
 * les enseignants seulement, ou d'ouvrir les modifications sans limite. Il vit
 * en base (année scolaire) et non dans le code, pour ne pas imposer une
 * nouvelle mise en production à chaque changement de politique.
 */
enum BlocageNotes: string
{
    case Tous = 'tous';
    case Enseignants = 'enseignants';
    case Aucun = 'aucun';

    public function label(): string
    {
        return match ($this) {
            self::Tous => 'Tout le monde',
            self::Enseignants => 'Enseignants uniquement',
            self::Aucun => 'Personne (aucun blocage)',
        };
    }
}
