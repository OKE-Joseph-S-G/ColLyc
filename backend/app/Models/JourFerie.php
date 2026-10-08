<?php

namespace App\Models;

use App\Enums\JourFerieCategorie;
use App\Models\Concerns\AppartientAUnEtablissement;
use App\Models\Concerns\HeriteDeLAnneeScolaire;
use Database\Factories\JourFerieFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JourFerie extends Model
{
    /** @use HasFactory<JourFerieFactory> */
    use AppartientAUnEtablissement, HasFactory, HeriteDeLAnneeScolaire;

    protected $table = 'jours_feries';

    protected $fillable = [
        'date',
        'libelle',
        'categorie',
        'etablissement_id',
        'annee_scolaire_id',
        'chome',
    ];

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'categorie' => JourFerieCategorie::class,
            'chome' => 'boolean',
        ];
    }
}
