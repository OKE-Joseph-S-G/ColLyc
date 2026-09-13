<?php

namespace App\Models;

use App\Enums\Cycle;
use Database\Factories\NiveauFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Niveau extends Model
{
    /** @use HasFactory<NiveauFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'nom',
        'cycle',
        'ordre',
    ];

    /** @return BelongsToMany<Matiere, $this> */
    public function matieres(): BelongsToMany
    {
        return $this->belongsToMany(Matiere::class, 'matiere_niveau')
            ->withPivot(['coefficient', 'nb_interros_prevus', 'nb_devoirs_prevus'])
            ->withTimestamps();
    }

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    protected function casts(): array
    {
        return [
            'cycle' => Cycle::class,
        ];
    }
}
