<?php

namespace App\Models;

use App\Enums\NoteStatut;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory;

    protected $fillable = [
        'evaluation_id',
        'inscription_id',
        'valeur',
        'absent',
        'note_precedente',
        'justificatif',
        'statut',
    ];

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
