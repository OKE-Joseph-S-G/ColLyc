<?php

namespace App\Models;

use App\Enums\AudienceAnnonce;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\AnnonceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Annonce interne publiée par la direction vers les enseignants et/ou les
 * parents d'un établissement. La lecture est tracée par AnnonceLecture.
 */
class Annonce extends Model
{
    /** @use HasFactory<AnnonceFactory> */
    use AppartientAUnEtablissement, HasFactory;

    protected $fillable = [
        'etablissement_id',
        'auteur_id',
        'titre',
        'contenu',
        'audience',
        'publie_le',
    ];

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return HasMany<AnnonceLecture, $this> */
    public function lectures(): HasMany
    {
        return $this->hasMany(AnnonceLecture::class);
    }

    protected function casts(): array
    {
        return [
            'audience' => AudienceAnnonce::class,
            'publie_le' => 'datetime',
        ];
    }
}
