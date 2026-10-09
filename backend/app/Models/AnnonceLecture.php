<?php

namespace App\Models;

use Database\Factories\AnnonceLectureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Accusé de lecture d'une annonce par un destinataire. L'isolation par
 * établissement est garantie par la relation vers l'annonce (scopée).
 */
class AnnonceLecture extends Model
{
    /** @use HasFactory<AnnonceLectureFactory> */
    use HasFactory;

    protected $fillable = [
        'annonce_id',
        'user_id',
        'lu_le',
    ];

    /** @return BelongsTo<Annonce, $this> */
    public function annonce(): BelongsTo
    {
        return $this->belongsTo(Annonce::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'lu_le' => 'datetime',
        ];
    }
}
