<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'canal',
        'sujet',
        'contenu',
        'statut',
        'destinataires_count',
        'destinataires',
        'emetteur_id',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de le compte émetteur.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('emetteur_id', User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function emetteur(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'destinataires' => 'array',
        ];
    }
}
