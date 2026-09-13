<?php

namespace App\Models;

use Database\Factories\PaiementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Paiement extends Model
{
    /** @use HasFactory<PaiementFactory> */
    use HasFactory;

    protected $fillable = [
        'eleve_id',
        'frais_id',
        'montant',
        'date_paiement',
        'mode_paiement',
        'reference',
        'recu_numero',
        'statut',
    ];

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Frais, $this> */
    public function frais(): BelongsTo
    {
        return $this->belongsTo(Frais::class);
    }

    protected function casts(): array
    {
        return [
            'date_paiement' => 'date',
        ];
    }
}
