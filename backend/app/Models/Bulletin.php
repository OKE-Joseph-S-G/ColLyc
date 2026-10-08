<?php

namespace App\Models;

use App\Enums\Decision;
use App\Enums\Mention;
use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\BulletinFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bulletin extends Model
{
    /** @use HasFactory<BulletinFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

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

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'élève inscrit.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::viaInscription('inscription_id');
    }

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
