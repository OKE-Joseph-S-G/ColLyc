<?php

namespace App\Enums;

enum Decision: string
{
    case Admis = 'admis';
    case Jury = 'jury';
    case Redoublant = 'redoublant';

    public static function depuisMoyenne(float $moyenne): self
    {
        return match (true) {
            $moyenne >= 10 => self::Admis,
            $moyenne >= 8 => self::Jury,
            default => self::Redoublant,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admis => 'Admis(e)',
            self::Jury => 'Jury / Délibération',
            self::Redoublant => 'Redoublant(e)',
        };
    }
}
