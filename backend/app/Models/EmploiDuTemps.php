<?php

namespace App\Models;

use App\Casts\Heure;
use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\EmploiDuTempsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Créneau d'emploi du temps.
 *
 * Deux planning coexistent :
 *  - la GRILLE HEBDOMADAIRE (`date` nulle) : la semaine type de la classe ;
 *  - les SÉANCES DATÉES (`date` renseignée) : rattrapages et cours
 *    exceptionnels, qui s'ajoutent à la grille sans la modifier.
 *
 * Les contrôles anti-chevauchement s'appliquent à l'intérieur d'un même
 * planning (voir `App\Services\ConflitsEmploiDuTemps`).
 */
class EmploiDuTemps extends Model
{
    /** @use HasFactory<EmploiDuTempsFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'enseignant_id',
        'classe_id',
        'matiere_id',
        'jour',
        'date',
        'heure_debut',
        'heure_fin',
        'salle',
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

    /** @return BelongsTo<Enseignant, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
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

    /** Séance de la grille hebdomadaire (non datée). */
    public function estHebdomadaire(): bool
    {
        return $this->date === null;
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'heure_debut' => Heure::class,
            'heure_fin' => Heure::class,
        ];
    }
}
