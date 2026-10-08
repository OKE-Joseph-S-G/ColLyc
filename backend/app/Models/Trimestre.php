<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissement;
use App\Models\Concerns\HeriteDeLAnneeScolaire;
use Database\Factories\TrimestreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trimestre extends Model
{
    /** @use HasFactory<TrimestreFactory> */
    use AppartientAUnEtablissement, HasFactory, HeriteDeLAnneeScolaire;

    protected $fillable = [
        'etablissement_id',
        'annee_scolaire_id',
        'numero',
        'date_debut',
        'date_fin',
        'actif',
    ];

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /** @return HasMany<Conduite, $this> */
    public function conduites(): HasMany
    {
        return $this->hasMany(Conduite::class);
    }

    /** @return HasMany<Bulletin, $this> */
    public function bulletins(): HasMany
    {
        return $this->hasMany(Bulletin::class);
    }

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'actif' => 'boolean',
        ];
    }
}
