<?php

namespace App\Models;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\StatutCheckoutChariow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tentative de paiement en ligne d'un abonnement ColLyc via Chariow.
 *
 * La `reference` est le fil qui relie cette intention au Pulse de vente :
 * Chariow la renvoie dans le paiement, et c'est par elle — jamais par l'email du
 * client, qui n'est pas unique — que la vente retrouve son école. Une vente
 * dont la référence est inconnue est journalisée mais n'active rien : mieux vaut
 * une école à réactiver à la main qu'un abonnement offert à un inconnu.
 */
class ChariowCheckout extends Model
{
    protected $table = 'chariow_checkouts';

    protected $fillable = [
        'etablissement_id',
        'utilisateur_id',
        'chariow_produit_id',
        'reference',
        'plan',
        'periode',
        'montant_fcfa',
        'url_paiement',
        'chariow_transaction_id',
        'statut',
        'expire_le',
        'paye_le',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }

    /** @return BelongsTo<ChariowProduit, $this> */
    public function produit(): BelongsTo
    {
        return $this->belongsTo(ChariowProduit::class, 'chariow_produit_id');
    }

    protected function casts(): array
    {
        return [
            'plan' => PlanColLyc::class,
            'periode' => PeriodeFacturation::class,
            'statut' => StatutCheckoutChariow::class,
            'montant_fcfa' => 'integer',
            'expire_le' => 'datetime',
            'paye_le' => 'datetime',
        ];
    }
}
