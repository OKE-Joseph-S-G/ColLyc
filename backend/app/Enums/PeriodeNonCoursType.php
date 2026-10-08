<?php

namespace App\Enums;

enum PeriodeNonCoursType: string
{
    case PreRentree = 'pre_rentree';
    case CongeFinTrimestre = 'conge_fin_trimestre';
    case CongeDetente = 'conge_detente';
    case GrandesVacances = 'grandes_vacances';
    case Reprise = 'reprise';

    public function label(): string
    {
        return match ($this) {
            self::PreRentree => 'Pré-rentrée',
            self::CongeFinTrimestre => 'Congé de fin de trimestre',
            self::CongeDetente => 'Congé de détente',
            self::GrandesVacances => 'Grandes vacances',
            self::Reprise => 'Reprise des activités pédagogiques',
        };
    }
}
