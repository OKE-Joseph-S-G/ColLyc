<?php

namespace App\Models;

use App\Enums\TypeEvaluation;
use Database\Factories\EvaluationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evaluation extends Model
{
    /** @use HasFactory<EvaluationFactory> */
    use HasFactory;

    protected $fillable = [
        'classe_matiere_id',
        'trimestre_id',
        'enseignant_id',
        'type',
        'numero',
        'date_evaluation',
        'duree_minutes',
        'note_max',
        'titre',
    ];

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
        ];
    }
}
