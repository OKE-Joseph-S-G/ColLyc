<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\ClasseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classe extends Model
{
    /** @use HasFactory<ClasseFactory> */
    use AppartientAUnEtablissement, HasFactory;

    protected $fillable = [
        'nom',
        'niveau_id',
        'serie_id',
        'etablissement_id',
        'annee_scolaire_id',
        'effectif_max',
        'professeur_principal_id',
    ];

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<Serie, $this> */
    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<Enseignant, $this> */
    public function professeurPrincipal(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class, 'professeur_principal_id');
    }

    /** @return HasMany<ClasseMatiere, $this> */
    public function classeMatieres(): HasMany
    {
        return $this->hasMany(ClasseMatiere::class);
    }

    /** @return HasMany<Inscription, $this> */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /** @return HasMany<EmploiDuTemps, $this> */
    public function emploiDuTemps(): HasMany
    {
        return $this->hasMany(EmploiDuTemps::class);
    }

    protected function casts(): array
    {
        return [
            // Horodatage de la dernière publication de la grille aux enseignants.
            'edt_publie_le' => 'datetime',
        ];
    }
}
