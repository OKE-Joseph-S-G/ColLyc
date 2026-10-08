<?php

namespace App\Models;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Encaissement d'un abonnement ColLyc, et preuve de paiement de l'école.
 *
 * Cette table est volontairement hors du périmètre d'école : l'écriture et la
 * lecture globale restent le fait de l'administration plateforme. Une école
 * consulte ses seuls reçus, via `EtablissementController::paiementsAbonnement`,
 * qui pose le filtre `etablissement_id` à la main — ce n'est pas hérité d'un
 * global scope, précisément pour que cette exception reste lisible ici.
 */
class PaiementAbonnement extends Model
{
    protected $table = 'paiements_abonnement';

    protected $fillable = [
        'etablissement_id',
        'plan',
        'periode',
        'montant_fcfa',
        'date_paiement',
        'periode_debut',
        'periode_fin',
        'mode_paiement',
        'reference',
        'recu_numero',
        'note',
        'enregistre_par',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enregistrePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enregistre_par');
    }

    protected function casts(): array
    {
        return [
            'plan' => PlanColLyc::class,
            'periode' => PeriodeFacturation::class,
            'montant_fcfa' => 'integer',
            'date_paiement' => 'date',
            'periode_debut' => 'date',
            'periode_fin' => 'date',
        ];
    }
}
