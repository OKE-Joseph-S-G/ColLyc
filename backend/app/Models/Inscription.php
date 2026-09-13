<?php

namespace App\Models;

use App\Enums\StatutInscription;
use Database\Factories\InscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inscription extends Model
{
    /** @use HasFactory<InscriptionFactory> */
    use HasFactory;

    protected $fillable = [
        'eleve_id',
        'classe_id',
        'annee_scolaire_id',
        'date_inscription',
        'statut',
    ];

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @return HasMany<Conduite, $this> */
    public function conduites(): HasMany
    {
        return $this->hasMany(Conduite::class);
    }

    /** @return HasMany<Bulletin, $this> */
    public function bulletins(): HasMany
    {
        return $this->hasMany(Bulletin::class);
    }

    protected function casts(): array
    {
        return [
            'date_inscription' => 'date',
            'statut' => StatutInscription::class,
        ];
    }
}
