<?php

namespace App\Enums;

enum AudienceAnnonce: string
{
    case Enseignants = 'enseignants';
    case Parents = 'parents';
    case Tous = 'tous';

    public function label(): string
    {
        return match ($this) {
            self::Enseignants => 'Enseignants',
            self::Parents => 'Parents d\'élèves',
            self::Tous => 'Enseignants et parents',
        };
    }

    /** @return list<Role> */
    public function roles(): array
    {
        return match ($this) {
            self::Enseignants => [Role::Enseignant],
            self::Parents => [Role::Parent],
            self::Tous => [Role::Enseignant, Role::Parent],
        };
    }

    /** Une annonce est visible par le porteur de ce rôle. */
    public function visiblePour(Role $role): bool
    {
        return in_array($role, $this->roles(), true);
    }

    /** @return list<string> */
    public static function valeurs(): array
    {
        return array_map(static fn (self $audience): string => $audience->value, self::cases());
    }
}
