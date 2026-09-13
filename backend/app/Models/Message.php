<?php

namespace App\Models;

use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $fillable = [
        'canal',
        'sujet',
        'contenu',
        'statut',
        'destinataires_count',
        'destinataires',
        'emetteur_id',
    ];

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
