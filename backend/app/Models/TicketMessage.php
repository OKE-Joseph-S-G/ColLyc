<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message échangé sur un ticket de support.
 *
 * Le fil est le lieu de discussion entre l'école et la plateforme : chaque
 * réponse s'ajoute ici, du côté école (`role 'ecole'`) ou du côté plateforme
 * (`role 'plateforme'`). Les colonnes historiques de `tickets_support`
 * (`reponse`, `reponse_auteur_id`, `repondu_le`) restent renseignées pour ne
 * rien casser, mais le fil fait foi.
 */
class TicketMessage extends Model
{
    public const ROLES = ['ecole', 'plateforme'];

    /** Le fil est immuable : seule la date de création fait sens. */
    public const UPDATED_AT = null;

    protected $table = 'ticket_messages';

    protected $fillable = [
        'ticket_id',
        'auteur_id',
        'role_auteur',
        'contenu',
    ];

    /** @return BelongsTo<TicketSupport, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(TicketSupport::class, 'ticket_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
