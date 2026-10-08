<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlerteEnvoyee extends Model
{
    use AppartientAUnEtablissementVia;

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

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'élève concerné.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('eleve_id', Eleve::class);
    }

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
