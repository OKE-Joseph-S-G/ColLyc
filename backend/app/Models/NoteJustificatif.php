<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Pièce justificative d'une modification de note (photo de la feuille d'interro
 * ou du devoir, scan, PDF). Elle est rattachée à une évaluation : une même
 * feuille couvre tous les élèves dont la note a été corrigée dessus.
 */
class NoteJustificatif extends Model
{
    use AppartientAUnEtablissementVia;

    protected $fillable = [
        'evaluation_id',
        'depose_par',
        'chemin',
        'nom_original',
        'mime',
        'taille',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'évaluation.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('evaluation_id', Evaluation::class);
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'depose_par');
    }

    /** Le fichier est-il toujours présent sur le disque privé ? */
    public function estPresent(): bool
    {
        return filled($this->chemin) && Storage::disk('local')->exists($this->chemin);
    }
}
