<?php

namespace App\Rules;

use App\Services\CalendrierScolaireService;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuse une date saisisse qui n'est pas un jour de cours officiel.
 *
 * La raison est toujours celle de `CalendrierScolaireService::motifRefus()` :
 * cette règle ne redéfinit aucun vocabulaire, elle ne fait que le relayer.
 *
 * La dérogation « séance de rattrapage » (samedi, congé, vacances) s'obtient en
 * passant `autoriserRattrapage: true` : elle reste alors ouverte sur ces jours,
 * jamais sur un jour férié chômé.
 */
final class JourDeCours implements ValidationRule
{
    public function __construct(
        private readonly string $contexte,
        private readonly bool $autoriserRattrapage = false,
    ) {}

    /**
     * @param  Closure(string): void  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $jour = $value instanceof DateTimeInterface
            ? $value
            : CarbonImmutable::parse((string) $value)->startOfDay();

        $calendrier = app(CalendrierScolaireService::class);

        if ($calendrier->estJourCours($jour)) {
            return;
        }

        if ($this->autoriserRattrapage && $calendrier->estAutoriseRattrapage($jour)) {
            return;
        }

        $motif = (string) $calendrier->motifRefus($jour);

        $fail(\sprintf(
            'Le %s n\'est pas un jour de cours%s : aucune saisie de %s n\'est possible ce jour-là.',
            $jour->format('d/m/Y'),
            $motif === '' ? '' : " ({$motif})",
            $this->contexte,
        ));
    }
}
