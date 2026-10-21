<?php

namespace App\Models;

use App\Enums\StatutLicenceChariow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Licence Chariow délivrée pour un abonnement ColLyc.
 *
 * La clé est ce que l'acheteur conserve : c'est elle qui rattache une école à
 * sa licence, et elle est unique — deux lignes portant la même clé signifieraient
 * que la même licence a été comptée deux fois.
 *
 * L'école n'est pas renseignée d'emblée : Chariow émet la licence au moment de
 * la vente, et son événement peut arriver avant le Pulse de vente. Le
 * rapprochement se fait alors sur l'email du client, que nous avons nous-mêmes
 * fourni à l'ouverture du paiement.
 */
class ChariowLicence extends Model
{
    protected $table = 'chariow_licences';

    protected $fillable = [
        'chariow_license_id',
        'chariow_license_key',
        'chariow_customer_id',
        'chariow_product_id',
        'etablissement_id',
        'chariow_checkout_id',
        'statut',
        'activation_count',
        'max_activations',
        'expire_le',
        'active_le',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<ChariowCheckout, $this> */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(ChariowCheckout::class, 'chariow_checkout_id');
    }

    /** La licence donne-t-elle encore droit à utiliser ColLyc ? */
    public function estActive(): bool
    {
        return $this->statut->estActive();
    }

    protected function casts(): array
    {
        return [
            'statut' => StatutLicenceChariow::class,
            'activation_count' => 'integer',
            'max_activations' => 'integer',
            'expire_le' => 'datetime',
            'active_le' => 'datetime',
        ];
    }
}
