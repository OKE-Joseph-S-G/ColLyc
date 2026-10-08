<?php

namespace App\Models;

use App\Enums\PeriodeNonCoursType;
use App\Models\Concerns\AppartientAUnEtablissement;
use App\Models\Concerns\HeriteDeLAnneeScolaire;
use Carbon\Carbon;
use Database\Factories\PeriodeNonCoursFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodeNonCours extends Model
{
    /** @use HasFactory<PeriodeNonCoursFactory> */
    use AppartientAUnEtablissement, HasFactory, HeriteDeLAnneeScolaire;

    protected $table = 'periodes_non_cours';

    protected $fillable = [
        'libelle',
        'type',
        'date_debut',
        'date_fin',
        'etablissement_id',
        'annee_scolaire_id',
        'trimestre_id',
        'jours_ouvres_inclus',
    ];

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

    /**
     * Restreint aux périodes contenant la date donnée (bornes incluses).
     *
     * @param  Builder<PeriodeNonCours>  $query
     */
    public function scopeContenant(Builder $query, DateTimeInterface|string $date): Builder
    {
        $jour = $date instanceof DateTimeInterface
            ? $date->format('Y-m-d')
            : Carbon::parse($date)->toDateString();

        return $query->whereDate('date_debut', '<=', $jour)->whereDate('date_fin', '>=', $jour);
    }

    protected function casts(): array
    {
        return [
            'type' => PeriodeNonCoursType::class,
            'date_debut' => 'date',
            'date_fin' => 'date',
            'jours_ouvres_inclus' => 'boolean',
        ];
    }
}
