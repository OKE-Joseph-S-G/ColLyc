<?php

namespace App\Models;

use Database\Factories\AnneeScolaireFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnneeScolaire extends Model
{
    /** @use HasFactory<AnneeScolaireFactory> */
    use HasFactory;

    protected $table = 'annee_scolaires';

    protected $fillable = [
        'libelle',
        'date_debut',
        'date_fin',
        'active',
    ];

    /** @return HasMany<Trimestre, $this> */
    public function trimestres(): HasMany
    {
        return $this->hasMany(Trimestre::class)->orderBy('numero');
    }

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /** @return HasMany<Inscription, $this> */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'active' => 'boolean',
        ];
    }
}
