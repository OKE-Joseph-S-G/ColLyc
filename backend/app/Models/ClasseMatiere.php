<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\ClasseMatiereFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClasseMatiere extends Model
{
    /** @use HasFactory<ClasseMatiereFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'classe_id',
        'matiere_id',
        'coefficient',
        'nb_interros_prevus',
        'nb_devoirs_prevus',
        'enseignant_id',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de la classe.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::viaClasse('classe_id');
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Enseignant, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    protected function casts(): array
    {
        return [];
    }
}
