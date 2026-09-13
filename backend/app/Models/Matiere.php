<?php

namespace App\Models;

use Database\Factories\MatiereFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Matiere extends Model
{
    /** @use HasFactory<MatiereFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'nom',
        'abreviation',
        'est_conduite',
    ];

    /** @return BelongsToMany<Niveau, $this> */
    public function niveaux(): BelongsToMany
    {
        return $this->belongsToMany(Niveau::class, 'matiere_niveau')
            ->withPivot(['coefficient', 'nb_interros_prevus', 'nb_devoirs_prevus'])
            ->withTimestamps();
    }

    /** @return HasMany<ClasseMatiere, $this> */
    public function classeMatieres(): HasMany
    {
        return $this->hasMany(ClasseMatiere::class);
    }

    protected function casts(): array
    {
        return [
            'est_conduite' => 'boolean',
        ];
    }
}
