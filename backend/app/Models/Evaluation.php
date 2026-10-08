<?php

namespace App\Models;

use App\Enums\TypeEvaluation;
use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\EvaluationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evaluation extends Model
{
    /** @use HasFactory<EvaluationFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'classe_matiere_id',
        'trimestre_id',
        'enseignant_id',
        'type',
        'numero',
        'date_evaluation',
        'rattrapage',
        'duree_minutes',
        'note_max',
        'titre',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de la classe de la matière.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('classe_matiere_id', ClasseMatiere::class);
    }

    /** @return BelongsTo<ClasseMatiere, $this> */
    public function classeMatiere(): BelongsTo
    {
        return $this->belongsTo(ClasseMatiere::class);
    }

    /** @return BelongsTo<Trimestre, $this> */
    public function trimestre(): BelongsTo
    {
        return $this->belongsTo(Trimestre::class);
    }

    /** @return BelongsTo<Enseignant, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    protected function casts(): array
    {
        return [
            'type' => TypeEvaluation::class,
            'date_evaluation' => 'date',
            'rattrapage' => 'boolean',
        ];
    }

    /**
     * Une évaluation marquée « rattrapage » est la seule dérogation à la règle du
     * jour de cours : elle porte une séance de récupération (samedi, congé,
     * vacances). Un jour férié chômé reste interdit, même en rattrapage.
     */
    public function autoriseRattrapage(): bool
    {
        return (bool) $this->rattrapage;
    }
}
