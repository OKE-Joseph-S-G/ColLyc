<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EmploiDuTempsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'classe_id' => $this->classe_id,
            'classe' => $this->whenLoaded('classe', fn (): ?string => $this->classe?->nom),
            'matiere_id' => $this->matiere_id,
            'matiere' => $this->whenLoaded('matiere', fn (): ?string => $this->matiere?->nom),
            'matiere_code' => $this->whenLoaded('matiere', fn (): ?string => $this->matiere?->code),
            'enseignant_id' => $this->enseignant_id,
            'enseignant' => $this->whenLoaded(
                'enseignant',
                fn (): ?string => $this->enseignant === null
                    ? null
                    : trim("{$this->enseignant->nom} {$this->enseignant->prenoms}"),
            ),
            'jour' => $this->jour,
            'date' => $this->date?->toDateString(),
            'heure_debut' => $this->heure_debut?->format('H:i'),
            'heure_fin' => $this->heure_fin?->format('H:i'),
            'salle' => $this->salle,
            'hebdomadaire' => $this->estHebdomadaire(),
        ];
    }
}
