<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Directeur = 'directeur';
    case Censeur = 'censeur';
    case Comptable = 'comptable';
    case Enseignant = 'enseignant';
    case Parent = 'parent';
    case Eleve = 'eleve';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Directeur => 'Directeur',
            self::Censeur => 'Censeur / Surveillant Général',
            self::Comptable => 'Comptable',
            self::Enseignant => 'Enseignant',
            self::Parent => 'Parent d\'élève',
            self::Eleve => 'Élève',
        };
    }
}
