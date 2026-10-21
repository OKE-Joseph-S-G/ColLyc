<?php

namespace App\Models;

use App\Enums\ChariowEvenement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pulse reçu de Chariow, conservé comme journal d'audit.
 *
 * `delivery_id` est unique en base : c'est ce qui garantit qu'un Pulse rejoué
 * par Chariow (tant qu'il n'a pas reçu de 200) ne soit pas traité deux fois.
 * Le payload brut reste stocké pour pouvoir rejouer un événement à la main si
 * un bug de traitement l'a laissé `traite_le` à null.
 */
class ChariowWebhookEvent extends Model
{
    protected $table = 'chariow_webhook_events';

    protected $fillable = [
        'delivery_id',
        'pulse_id',
        'event',
        'payload',
        'etablissement_id',
        'traite_le',
        'erreur',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** L'événement a-t-il déjà reçu un traitement abouti ? */
    public function estTraite(): bool
    {
        return $this->traite_le !== null;
    }

    protected function casts(): array
    {
        return [
            'event' => ChariowEvenement::class,
            'payload' => 'array',
            'traite_le' => 'datetime',
        ];
    }
}
