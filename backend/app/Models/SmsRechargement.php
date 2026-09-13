<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsRechargement extends Model
{
    protected $table = 'sms_rechargements';

    protected $fillable = [
        'user_id',
        'reference',
        'montant_fcfa',
        'prix_unitaire_fcfa',
        'quantite_sms',
        'passeur',
        'statut',
        'pay_url',
        'transaction_id',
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

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function traiteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par_id');
    }
}
