<?php

namespace App\Models;

use App\Enums\Decision;
use App\Enums\Mention;
use Database\Factories\BulletinFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bulletin extends Model
{
    /** @use HasFactory<BulletinFactory> */
    use HasFactory;

    protected $fillable = [
        'inscription_id',
        'trimestre_id',
        'total_coefficients',
        'total_pondere',
        'moyenne_generale',
        'moyenne_semestre_precedent',
        'moyenne_annuelle',
        'rang',
        'rang_annuel',
        'effectif_classe',
        'mention',
        'decision',
        'decision_annuelle',
        'appreciation_direction',
        'genere_le',
    ];

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Trimestre, $this> */
    public function trimestre(): BelongsTo
    {
        return $this->belongsTo(Trimestre::class);
    }

    /** @return HasMany<BulletinMatiere, $this> */
    public function bulletinMatieres(): HasMany
    {
        return $this->hasMany(BulletinMatiere::class);
    }

    protected function casts(): array
    {
        return [
            'mention' => Mention::class,
            'decision' => Decision::class,
            'genere_le' => 'datetime',
        ];
    }
}
