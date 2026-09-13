<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class InscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'classe' => $this->whenLoaded('classe', fn (): ?array => $this->classe === null ? null : [
                'id' => $this->classe->id,
                'nom' => $this->classe->nom,
            ]),
            'annee_scolaire' => $this->whenLoaded('anneeScolaire', fn (): ?array => $this->anneeScolaire === null ? null : [
                'id' => $this->anneeScolaire->id,
                'libelle' => $this->anneeScolaire->libelle,
            ]),
            'statut' => $this->statut?->value,
            'date_inscription' => $this->date_inscription?->toDateString(),
        ];
    }
}
