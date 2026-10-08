<?php

namespace App\Models;

use App\Enums\PlanColLyc;
use App\Enums\StatutEtablissement;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\ChangementAbonnementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace d'un changement d'abonnement : qui, quand, et pourquoi.
 *
 * Demander un motif sans le conserver serait une formalité. Cette table est ce
 * qui permet, six mois plus tard, de répondre à une école qui demande « qui a
 * bloqué mon établissement, et sur quel fondement ».
 *
 * Les colonnes sont en snake_case et se lisent donc sous cette forme :
 * Eloquent ne résout pas `$changement->statutAvant`.
 *
 * @property-read StatutEtablissement $statut_avant
 * @property-read StatutEtablissement $statut_apres
 * @property-read PlanColLyc $plan_avant
 * @property-read PlanColLyc $plan_apres
 */
class ChangementAbonnement extends Model
{
    /** @use HasFactory<ChangementAbonnementFactory> */
    use AppartientAUnEtablissement, HasFactory;

    /**
     * « Changements d'abonnement » : seul « changements » se met au pluriel,
     * et Laravel pluraliserait sinon un nom de table que personne ne devinerait.
     */
    protected $table = 'changements_abonnement';

    protected $fillable = [
        'statut_avant',
        'statut_apres',
        'plan_avant',
        'plan_apres',
        'essai_jusqua_avant',
        'essai_jusqua_apres',
        'motif',
        'auteur_id',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /**
     * L'état du compte change-t-il vraiment ?
     *
     * Sans cette question, réémettre un PATCH identique enregistrerait une
     * ligne d'historique pour rien, et l'historique cesserait de raconter quoi
     * que ce soit.
     */
    public function aChangeQuelqueChose(): bool
    {
        return $this->statut_avant !== $this->statut_apres
            || $this->plan_avant !== $this->plan_apres
            || $this->essai_jusqua_avant?->toDateString() !== $this->essai_jusqua_apres?->toDateString();
    }

    protected function casts(): array
    {
        return [
            'statut_avant' => StatutEtablissement::class,
            'statut_apres' => StatutEtablissement::class,
            'plan_avant' => PlanColLyc::class,
            'plan_apres' => PlanColLyc::class,
            'essai_jusqua_avant' => 'date',
            'essai_jusqua_apres' => 'date',
        ];
    }
}
