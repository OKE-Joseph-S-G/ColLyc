<?php

namespace App\Models;

use App\Enums\TypeEtablissement;
use Database\Factories\EtablissementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Etablissement extends Model
{
    /** @use HasFactory<EtablissementFactory> */
    use HasFactory;

    protected $fillable = [
        'nom',
        'code',
        'type',
        'adresse',
        'telephone',
        'email',
        'logo_path',
        'ville',
        'devise',
    ];

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /** @return HasMany<Enseignant, $this> */
    public function enseignants(): HasMany
    {
        return $this->hasMany(Enseignant::class);
    }

    protected function casts(): array
    {
        return [
            'type' => TypeEtablissement::class,
        ];
    }
}
