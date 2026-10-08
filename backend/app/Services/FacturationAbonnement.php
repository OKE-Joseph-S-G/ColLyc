<?php

namespace App\Services;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\StatutEtablissement;
use App\Models\ChangementAbonnement;
use App\Models\Etablissement;
use App\Models\PaiementAbonnement;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Activation d'un abonnement ColLyc par encaissement.
 *
 * Payer, c'est activer : laisser un établissement « en attente » après un
 * encaissement obligerait l'administrateur à une seconde action, et c'est le
 * genre d'étape qu'on oublie. Le plan payé devient le plan de l'école, et la
 * couverture est repoussée d'autant.
 *
 * Une école déjà couverte est facturée par prolongation : la période suivante
 * démarre au lendemain de la couverture en cours. Deux encaissements ne peuvent
 * donc jamais couvrir les mêmes jours, quel que soit l'endroit d'où vient
 * l'encaissement — console de pilotage ou validation d'une demande de
 * réabonnement. C'est ce qui rend la double facturation impossible.
 *
 * Le numéro de reçu et la référence sont produits ici, jamais saisis : le
 * premier dérive d'une séquence que la base garantit, la seconde est tirée au
 * sort, une référence fournie par l'appelant restant prioritaire.
 */
final class FacturationAbonnement
{
    /**
     * Crée l'encaissement, active l'établissement et journalise le changement.
     *
     * @param  int  $montant  Montant effectivement encaissé, déjà arrêté par
     *                        l'appelant (catalogue ou tarif négocié).
     * @param  int|null  $auteurId  Compte ColLyc qui encaisse, pour que le
     *                              reçu renvoie à quelqu'un en cas de contestation.
     */
    public function enregistrer(
        Etablissement $etablissement,
        PlanColLyc $plan,
        PeriodeFacturation $periode,
        CarbonInterface $datePaiement,
        int $montant,
        string $modePaiement = 'especes',
        ?string $reference = null,
        ?string $note = null,
        ?int $auteurId = null,
    ): PaiementAbonnement {
        $debut = $etablissement->abonnementEnCours()
            ? $etablissement->abonnement_jusqua->copy()->addDay()
            : $datePaiement->copy();
        $fin = $periode->fin($debut);

        $statutAvant = $etablissement->statut;
        $planAvant = $etablissement->plan;
        $essaiAvant = $etablissement->essai_jusqua;

        return DB::transaction(function () use (
            $etablissement, $plan, $periode, $datePaiement, $debut, $fin,
            $montant, $modePaiement, $reference, $note, $auteurId,
            $statutAvant, $planAvant, $essaiAvant,
        ): PaiementAbonnement {
            $paiement = PaiementAbonnement::query()->create([
                'etablissement_id' => $etablissement->id,
                'plan' => $plan,
                'periode' => $periode,
                'montant_fcfa' => $montant,
                'date_paiement' => $datePaiement,
                'periode_debut' => $debut,
                'periode_fin' => $fin,
                'mode_paiement' => $modePaiement,
                'reference' => $reference,
                'note' => $note,
                'enregistre_par' => $auteurId,
            ]);

            $paiement->recu_numero = sprintf('AB-%s-%04d', $datePaiement->year, $paiement->id);
            $paiement->reference = filled($paiement->reference)
                ? $paiement->reference
                : 'REF-'.strtoupper(Str::random(10));
            $paiement->save();

            $etablissement->fill([
                'plan' => $plan,
                'statut' => StatutEtablissement::Actif,
                'abonnement_jusqua' => $fin,
            ]);
            $etablissement->save();

            $changement = new ChangementAbonnement([
                'statut_avant' => $statutAvant->value,
                'statut_apres' => $etablissement->statut->value,
                'plan_avant' => $planAvant->value,
                'plan_apres' => $etablissement->plan->value,
                'essai_jusqua_avant' => $essaiAvant,
                'essai_jusqua_apres' => $etablissement->essai_jusqua,
                'motif' => $note ?? 'Encaissement abonnement '.$periode->label(),
            ]);
            $changement->etablissement_id = $etablissement->id;
            $changement->auteur_id = $auteurId;

            if ($changement->aChangeQuelqueChose()) {
                $changement->save();
            }

            return $paiement;
        });
    }
}
