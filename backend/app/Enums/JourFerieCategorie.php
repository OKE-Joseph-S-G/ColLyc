<?php

namespace App\Enums;

enum JourFerieCategorie: string
{
    case FeteNationale = 'fete_nationale';
    case FeteReligieuse = 'fete_religieuse';
    case FeteCivique = 'fete_civique';
    case JourFerieJuridique = 'jour_ferie_juridique';

    public function label(): string
    {
        return match ($this) {
            self::FeteNationale => 'Fête nationale',
            self::FeteReligieuse => 'Fête religieuse',
            self::FeteCivique => 'Fête civique',
            self::JourFerieJuridique => 'Jour férié juridique',
        };
    }
}
