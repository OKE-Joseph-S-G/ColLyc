<?php

namespace App\Models;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\StatutDemandeReabonnement;
use App\Models\Concerns\AppartientAUnEtablissement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Demande de réabonnement déposée par une école, avec la capture du virement.
 *
 * L'école choisit son plan et sa période, verse sur un compte ColLyc, puis
 * joint la notification de transfert : sans cette pièce, la demande n'existe
 * pas. La validation de la plateforme transforme la demande en encaissement
 * (`PaiementAbonnement`), ce qui active l'école et produit le reçu.
 *
 * Le périmètre d'établissement s'applique : une école ne lit que ses propres
 * demandes, la plateforme les lit toutes.
 *
 * @property-read PlanColLyc $plan
 * @property-read PeriodeFacturation $periode
 * @property-read StatutDemandeReabonnement $statut
 */
class DemandeReabonnement extends Model
{
    use AppartientAUnEtablissement;

    protected $table = 'demandes_reabonnement';

    protected $fillable = [
        'etablissement_id',
        'auteur_id',
        'plan',
        'periode',
        'montant_fcfa',
        'mode_paiement',
        'reference_transfert',
        'note',
        'preuve_path',
        'statut',
        'traite_par',
        'traite_le',
        'motif_rejet',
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

    /** @return BelongsTo<User, $this> */
    public function traiteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par');
    }

    /** La capture du virement est-elle bien rangée sur le disque privé ? */
    public function preuveDeposee(): bool
    {
        return filled($this->preuve_path) && Storage::disk('local')->exists($this->preuve_path);
    }

    /** Note portée sur le reçu : référence du virement école, puis son message. */
    public function notePourLeRecu(): ?string
    {
        $blocs = array_filter([
            filled($this->reference_transfert) ? 'Réf. transfert '.$this->reference_transfert : null,
            $this->note,
        ], fn (?string $bloc): bool => filled($bloc));

        return $blocs === [] ? null : implode(' — ', $blocs);
    }

    protected function casts(): array
    {
        return [
            'plan' => PlanColLyc::class,
            'periode' => PeriodeFacturation::class,
            'montant_fcfa' => 'integer',
            'statut' => StatutDemandeReabonnement::class,
            'traite_le' => 'datetime',
        ];
    }
}
