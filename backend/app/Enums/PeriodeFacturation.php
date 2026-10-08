<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * Durée facturée pour un abonnement ColLyc.
 *
 * Deux formules seulement : au mois ou à l'année. Toute autre durée négociée
 * passe par le plan `SurMesure`, dont le prix se saisit à la main — on n'ajoute
 * pas un cas d'énumération pour chaque contrat signé.
 */
enum PeriodeFacturation: string
{
    case Mensuel = 'mensuel';
    case Annuel = 'annuel';

    public function label(): string
    {
        return match ($this) {
            self::Mensuel => 'Mensuel',
            self::Annuel => 'Annuel',
        };
    }

    /** Nombre de mois couverts par la période. */
    public function mois(): int
    {
        return match ($this) {
            self::Mensuel => 1,
            self::Annuel => 12,
        };
    }

    /**
     * Montant catalogue du plan pour cette période, `null` si le tarif se
     * négocie. C'est la base d'un montant de reçu, pas un prix imposé :
     * l'administrateur peut toujours corriger pour honorer un accord.
     */
    public function montantCatalogue(PlanColLyc $plan): ?int
    {
        return match ($this) {
            self::Mensuel => $plan->prixMensuelFcfa(),
            self::Annuel => $plan->prixAnnuelFcfa(),
        };
    }

    /** Dernier jour couvert par une période qui démarre à `$debut`. */
    public function fin(CarbonInterface $debut): CarbonInterface
    {
        return $debut->copy()->addMonths($this->mois())->subDay();
    }
}
