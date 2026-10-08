<?php

namespace App\Models;

use App\Enums\PrioriteTicket;
use App\Enums\StatutTicket;
use App\Models\Concerns\AppartientAUnEtablissement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Demande de support d'une école, traitée par ColLyc.
 *
 * Le ticket porte l'établissement demandeur : c'est ce qui permet à la fois à
 * l'école de ne voir que ses demandes et à la plateforme de savoir pour quelle
 * école elle répond. Un ticket sans établissement n'aurait pas de sens : le
 * support existe pour un client.
 *
 * @property-read PrioriteTicket $priorite
 * @property-read StatutTicket $statut
 */
class TicketSupport extends Model
{
    use AppartientAUnEtablissement;

    protected $table = 'tickets_support';

    protected $fillable = [
        'etablissement_id',
        'auteur_id',
        'sujet',
        'message',
        'priorite',
        'statut',
        'reponse',
        'reponse_auteur_id',
        'repondu_le',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<User, $this> */
    public function repondeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reponse_auteur_id');
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id');
    }

    protected function casts(): array
    {
        return [
            'priorite' => PrioriteTicket::class,
            'statut' => StatutTicket::class,
            'repondu_le' => 'datetime',
        ];
    }
}
