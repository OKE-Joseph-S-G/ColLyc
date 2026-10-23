<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DemandeReabonnementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plan' => $this->plan?->value,
            'plan_libelle' => $this->plan?->label(),
            'periode' => $this->periode?->value,
            'periode_libelle' => $this->periode?->label(),
            'montant_fcfa' => $this->montant_fcfa,
            'mode_paiement' => $this->mode_paiement,
            'reference_transfert' => $this->reference_transfert,
            'note' => $this->note,
            'statut' => $this->statut?->value,
            'statut_libelle' => $this->statut?->label(),
            'motif_rejet' => $this->motif_rejet,
            'traite_le' => $this->traite_le?->toDateTimeString(),
            'cree_le' => $this->created_at?->toDateTimeString(),
            'auteur' => $this->auteur?->name,
            'traiteur' => $this->traiteur?->name,

            // La capture est servie par une route protégée : le chemin dépend
            // de qui regarde, une école n'ayant pas accès au point d'entrée
            // réservé à la plateforme (et inversement).
            'preuve_chemin' => $request->user()?->estAdminPlateforme()
                ? "/plateforme/reabonnements/{$this->id}/preuve"
                : "/support/reabonnement/{$this->id}/preuve",

            'etablissement' => $this->whenLoaded('etablissement', fn (): array => [
                'id' => $this->etablissement?->id,
                'nom' => $this->etablissement?->nom,
                'code' => $this->etablissement?->code,
                // L'effectif actif est la donnée qui décide de la suite : c'est
                // lui qui dit si la demande relève de la grille ou du sur mesure.
                'eleves_actifs' => $this->etablissement?->elevesActifs(),
            ]),
        ];
    }
}
