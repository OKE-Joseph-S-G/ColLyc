<?php

namespace App\Enums;

enum Mention: string
{
    case TresBien = 'TB';
    case Bien = 'B';
    case AssezBien = 'AB';
    case Passable = 'P';

    public static function depuisMoyenne(float $moyenne): ?self
    {
        return match (true) {
            $moyenne >= 16 => self::TresBien,
            $moyenne >= 14 => self::Bien,
            $moyenne >= 12 => self::AssezBien,
            $moyenne >= 10 => self::Passable,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::TresBien => 'Très Bien',
            self::Bien => 'Bien',
            self::AssezBien => 'Assez Bien',
            self::Passable => 'Passable',
        };
    }
}
