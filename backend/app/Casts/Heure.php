<?php

namespace App\Casts;

use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast un champ TIME MySQL : lecture vers Carbon, écriture en "H:i:s".
 *
 * @implements CastsAttributes<mixed, string>
 */
class Heure implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        // MySQL relit un TIME en « H:i:s ». Mais une valeur écrite dans la
        // requête (« 08:00 ») reste telle quelle en mémoire tant que le modèle
        // n'a pas été relu : on accepte donc les deux formes.
        return mb_strlen((string) $value) <= 5
            ? Carbon::createFromFormat('H:i', (string) $value)
            : Carbon::createFromFormat('H:i:s', (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $heure = $value instanceof Carbon ? $value->format('H:i:s') : trim((string) $value);

        // Normalise « 8:00 » / « 08:00 » en « 08:00:00 » : la colonne TIME de
        // MySQL le ferait, mais SQLite (tests) conserverait la valeur courte.
        return preg_match('/^\d{1,2}:\d{2}$/', $heure) === 1 ? $heure.':00' : $heure;
    }
}
