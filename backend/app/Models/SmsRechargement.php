<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsRechargement extends Model
{
    use AppartientAUnEtablissementVia;

    protected $table = 'sms_rechargements';

    protected $fillable = [
        'user_id',
        'reference',
        'montant_fcfa',
        'prix_unitaire_fcfa',
        'quantite_sms',
        'reference_versement',
        'statut',
        'motif',
        'payee_le',
        'traitee_le',
        'traite_par_id',
    ];

    protected function casts(): array
    {
        return [
            'montant_fcfa' => 'integer',
            'prix_unitaire_fcfa' => 'integer',
            'quantite_sms' => 'integer',
            'payee_le' => 'datetime',
            'traitee_le' => 'datetime',
        ];
    }

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de le compte.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('user_id', User::class);
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function traiteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par_id');
    }
}
