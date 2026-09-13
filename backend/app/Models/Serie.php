<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Serie extends Model
{
    protected $fillable = [
        'code',
        'nom',
        'enseignement_general',
        'dominante',
    ];

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    protected function casts(): array
    {
        return [
            'enseignement_general' => 'boolean',
        ];
    }
}
