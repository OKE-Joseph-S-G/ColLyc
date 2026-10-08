<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\ConduiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Conduite extends Model
{
    /** @use HasFactory<ConduiteFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'inscription_id',
        'trimestre_id',
        'note',
        'observation',
        'saisie_par',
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

    /** @return BelongsTo<User, $this> */
    public function saisiePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }

    protected function casts(): array
    {
        return [];
    }
}
