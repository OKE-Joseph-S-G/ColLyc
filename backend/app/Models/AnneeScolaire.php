<?php

namespace App\Models;

use App\Enums\BlocageNotes;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\AnneeScolaireFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnneeScolaire extends Model
{
    /** @use HasFactory<AnneeScolaireFactory> */
    use AppartientAUnEtablissement, HasFactory;

    protected $table = 'annee_scolaires';

    protected $fillable = [
        'etablissement_id',
        'libelle',
        'date_debut',
        'date_fin',
        'delai_modification_notes_semaines',
        'date_limite_modification_notes',
        'blocage_notes',
        'active',
    ];

    /** @return HasMany<Trimestre, $this> */
    public function trimestres(): HasMany
    {
        return $this->hasMany(Trimestre::class)->orderBy('numero');
    }

    /** @return HasMany<JourFerie, $this> */
    public function joursFeries(): HasMany
    {
        return $this->hasMany(JourFerie::class)->orderBy('date');
    }

    /** @return HasMany<PeriodeNonCours, $this> */
    public function periodesNonCours(): HasMany
    {
        return $this->hasMany(PeriodeNonCours::class)->orderBy('date_debut');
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
            'delai_modification_notes_semaines' => 'integer',
            'date_limite_modification_notes' => 'date',
            'blocage_notes' => BlocageNotes::class,
            'active' => 'boolean',
        ];
    }
}
