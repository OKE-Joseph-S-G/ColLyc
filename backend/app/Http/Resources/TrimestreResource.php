<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TrimestreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'libelle' => "T{$this->numero}",
            'actif' => (bool) $this->actif,
            'debut' => $this->date_debut?->toDateString(),
            'fin' => $this->date_fin?->toDateString(),
            'annee_scolaire_id' => $this->annee_scolaire_id,
            'annee_scolaire' => $this->whenLoaded('anneeScolaire', fn (): ?string => $this->anneeScolaire?->libelle),
        ];
    }
}
