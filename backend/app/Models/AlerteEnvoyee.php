<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlerteEnvoyee extends Model
{
    protected $table = 'alertes_envoyees';

    protected $fillable = [
        'eleve_id',
        'type',
        'canal',
        'periode',
        'message_id',
        'detail',
        'destinataire',
    ];

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
