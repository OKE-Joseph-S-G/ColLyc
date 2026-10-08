<?php

namespace App\Models;

use App\Enums\NoteStatut;
use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $fillable = [
        'evaluation_id',
        'inscription_id',
        'valeur',
        'absent',
        'note_precedente',
        'justificatif',
        'statut',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'élève inscrit.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::viaInscription('inscription_id');
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    protected function casts(): array
    {
        return [
            'absent' => 'boolean',
            'statut' => NoteStatut::class,
        ];
    }
}
