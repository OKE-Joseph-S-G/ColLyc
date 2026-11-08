<?php

namespace App\Enums;

/**
 * Nature d'une dépense de l'établissement.
 *
 * Les catégories reprennent ce qu'un comptable de collège ou de lycée doit
 * ventiler dans son livre de caisse : achats pédagogiques, entretien,
 * vacations, charges courantes et frais bancaires. Une catégorie « autre »
 * reste ouverte pour les cas qui ne rentrent nulle part, mais elle ne doit pas
 * devenir la réponse par défaut : une caisse illisible ne se contrôle plus.
 */
enum CategorieDepense: string
{
    case Fournitures = 'fournitures';
    case Entretien = 'entretien';
    case Transport = 'transport';
    case Salaires = 'salaires';
    case ElectriciteEau = 'electricite_eau';
    case Communication = 'communication';
    case Cantine = 'cantine';
    case Examens = 'examens';
    case FraisBancaires = 'frais_bancaires';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Fournitures => 'Fournitures et manuels',
            self::Entretien => 'Entretien et réparations',
            self::Transport => 'Transport',
            self::Salaires => 'Salaires et vacations',
            self::ElectriciteEau => 'Électricité et eau',
            self::Communication => 'Téléphone et internet',
            self::Cantine => 'Cantine',
            self::Examens => 'Examens et concours',
            self::FraisBancaires => 'Frais bancaires',
            self::Autre => 'Autres charges',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $categorie): array => [
                'value' => $categorie->value,
                'label' => $categorie->label(),
            ],
            self::cases(),
        );
    }
}
