<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne du journal d'audit de la plateforme.
 *
 * Le journal est un registre, pas une donnée métier : il ne doit jamais
 * passer par le périmètre d'établissement (aucun `AppartientAUnEtablissement`),
 * sinon un directeur pourrait lire les connexions d'une autre école. Le
 * portage d'établissement n'est qu'une colonne, une convention de lecture
 * réservée à la console.
 */
class AuditLog extends Model
{
    /** Le registre est immuable : on consigne à l'instant T, rien de plus. */
    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $fillable = [
        'code',
        'etablissement_id',
        'utilisateur_id',
        'email',
        'detail',
        'ip',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
