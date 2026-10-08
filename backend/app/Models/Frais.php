<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\FraisFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Frais extends Model
{
    /** @use HasFactory<FraisFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'libelle',
        'montant',
        'annee_scolaire_id',
        'trimestre_id',
        'obligatoire',
        'echeance',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'année scolaire.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::viaAnnee('annee_scolaire_id');
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<Trimestre, $this> */
    public function trimestre(): BelongsTo
    {
        return $this->belongsTo(Trimestre::class);
    }

    /** @return HasMany<Paiement, $this> */
    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'echeance' => 'date',
        ];
    }
}
