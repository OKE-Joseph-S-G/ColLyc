<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\PaiementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Paiement extends Model
{
    /** @use HasFactory<PaiementFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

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

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'élève concerné.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('eleve_id', Eleve::class);
    }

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
