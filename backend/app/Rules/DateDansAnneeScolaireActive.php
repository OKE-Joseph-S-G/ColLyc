<?php

namespace App\Rules;

use App\Services\CalendrierScolaireService;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuse une date située hors de l'année scolaire active.
 *
 * Garde-fou de cohérence : une absence (ou toute autre écriture datée) ne peut
 * pas être positionnée hors des bornes de l'année active, en amont de la rentrée
 * comme après la clôture. Les bornes sont lues sur le modèle `AnneeScolaire`
 * actif, que le service de calendrier sait retrouver.
 *
 * En l'absence d'année active en base, la règle s'abstient : mieux vaut ne rien
 * bloquer dans une base sans calendrier que tout refuser.
 */
final class DateDansAnneeScolaireActive implements ValidationRule
{
    public function __construct(
        private readonly string $contexte,
    ) {}

    /**
     * @param  Closure(string): void  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $annee = app(CalendrierScolaireService::class)->anneeActive();

        if ($annee === null || $annee->date_debut === null || $annee->date_fin === null) {
            return;
        }

        $jour = $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)->startOfDay()
            : CarbonImmutable::parse((string) $value)->startOfDay();

        $debut = CarbonImmutable::instance($annee->date_debut)->startOfDay();
        $fin = CarbonImmutable::instance($annee->date_fin)->startOfDay();

        if ($jour->greaterThanOrEqualTo($debut) && $jour->lessThanOrEqualTo($fin)) {
            return;
        }

        $fail(\sprintf(
            'Le %s est hors de l\'année scolaire active (%s, du %s au %s) : aucune saisie de %s n\'y est possible.',
            $jour->format('d/m/Y'),
            $annee->libelle,
            $debut->format('d/m/Y'),
            $fin->format('d/m/Y'),
            $this->contexte,
        ));
    }
}
