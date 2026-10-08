<?php

namespace App\Enums;

enum Decision: string
{
    case Admis = 'admis';
    case Redoublant = 'redoublant';
    case Reoriente = 'reoriente';

    /** Moyenne annuelle minimale pour passer en classe supérieure (arrêté n°012). */
    public const SEUIL_ADMISSION = 10.0;

    /** Plancher de redoublement du premier cycle : 6,50/20 (arrêté n°012). */
    public const PLANCHER_PREMIER_CYCLE = 6.5;

    /** Plancher de redoublement du second cycle : 7,50/20 (arrêté n°012). */
    public const PLANCHER_SECOND_CYCLE = 7.5;

    /**
     * Plancher de redoublement applicable au cycle donné. En dessous de ce plancher,
     * l'apprenant est réorienté vers une autre structure (arrêté n°012, article 17).
     */
    public static function plancher(Cycle $cycle): float
    {
        return match ($cycle) {
            Cycle::Premier => self::PLANCHER_PREMIER_CYCLE,
            Cycle::Second => self::PLANCHER_SECOND_CYCLE,
        };
    }

    /**
     * Décision de fin d'année conforme à l'arrêté n°012 : admis à partir de 10/20,
     * redoublant entre le plancher de son cycle et 10/20, réorienté en dessous du
     * plancher du cycle.
     */
    public static function depuisMoyenne(float $moyenne, Cycle $cycle): self
    {
        return match (true) {
            $moyenne >= self::SEUIL_ADMISSION => self::Admis,
            $moyenne >= self::plancher($cycle) => self::Redoublant,
            default => self::Reoriente,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admis => 'Admis(e)',
            self::Redoublant => 'Redoublant(e)',
            self::Reoriente => 'Réorienté(e)',
        };
    }
}
