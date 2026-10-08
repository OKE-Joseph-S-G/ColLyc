<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Preuve qu'un rappel d'échéance est déjà parti pour un (frais, élève, délai).
 * La table sert d'anti-doublon : la commande repasse tous les jours.
 */
class RappelEcheance extends Model
{
    use AppartientAUnEtablissementVia;

    protected $table = 'rappels_echeances';

    protected $fillable = [
        'frais_id',
        'eleve_id',
        'delai',
        'canal',
        'statut',
        'destinataire',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'élève rappelé.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('eleve_id', Eleve::class);
    }

    /** @return BelongsTo<Frais, $this> */
    public function frais(): BelongsTo
    {
        return $this->belongsTo(Frais::class);
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }
}
