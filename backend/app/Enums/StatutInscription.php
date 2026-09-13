<?php

namespace App\Enums;

enum StatutInscription: string
{
    case Actif = 'actif';
    case Transfere = 'transfere';
    case Abandon = 'abandon';
}
