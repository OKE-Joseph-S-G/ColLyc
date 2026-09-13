<?php

namespace App\Enums;

enum Cycle: string
{
    case Premier = 'premier';
    case Second = 'second';

    public function label(): string
    {
        return match ($this) {
            self::Premier => 'Premier cycle — Collège',
            self::Second => 'Second cycle — Lycée',
        };
    }
}
