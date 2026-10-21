<?php

namespace App\Models;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produit-licence de la boutique Chariow, mis en correspondance avec un plan
 * ColLyc.
 *
 * Le prix vit chez Chariow ; ColLyc ne garde ici que le lien « ce plan, cette
 * période, c'est ce produit ». C'est une donnée de plateforme, au même titre que
 * la grille `PlanColLyc` : elle n'appartient à aucune école et n'est donc pas
 * filtrée par établissement.
 */
class ChariowProduit extends Model
{
    protected $table = 'chariow_produits';

    protected $fillable = [
        'plan',
        'periode',
        'chariow_product_id',
        'nom_boutique',
        'actif',
    ];

    /** @return HasMany<ChariowCheckout, $this> */
    public function checkouts(): HasMany
    {
        return $this->hasMany(ChariowCheckout::class);
    }

    protected function casts(): array
    {
        return [
            'plan' => PlanColLyc::class,
            'periode' => PeriodeFacturation::class,
            'actif' => 'boolean',
        ];
    }
}
