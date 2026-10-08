<?php

namespace App\Enums;

enum Diplome: string
{
    case Licence = 'Licence';
    case LicenceProfessionnelle = 'Licence Professionnelle';
    case Master = 'Master';
    case Doctorat = 'Doctorat';
    case CAP = 'CAP';
    case BEPC = 'BEPC';
    case Baccalaureat = 'Baccalauréat';
    case Autre = 'Autre';

    public function label(): string
    {
        return $this->value;
    }

    /** @return array<int, string> */
    public static function valeursPossibles(): array
    {
        return array_map(static fn (self $diplome): string => $diplome->value, self::cases());
    }
}
