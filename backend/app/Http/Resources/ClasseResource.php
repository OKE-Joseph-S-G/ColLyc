<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClasseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'niveau' => $this->whenLoaded('niveau', fn (): ?array => $this->niveau === null ? null : [
                'id' => $this->niveau->id,
                'code' => $this->niveau->code,
                'nom' => $this->niveau->nom,
                'cycle' => $this->niveau->cycle?->value,
            ]),
            'serie' => $this->whenLoaded('serie', fn (): ?array => $this->serie === null ? null : [
                'id' => $this->serie->id,
                'code' => $this->serie->code,
                'nom' => $this->serie->nom,
            ]),
            'effectif' => $this->effectif ?? 0,
            'effectif_max' => $this->effectif_max,
            'annee_scolaire_id' => $this->annee_scolaire_id,
            'edt_publie_le' => $this->edt_publie_le?->toIso8601String(),
            'professeur_principal' => $this->whenLoaded('professeurPrincipal', fn (): ?array => $this->professeurPrincipal === null ? null : [
                'id' => $this->professeurPrincipal->id,
                'nom_complet' => trim("{$this->professeurPrincipal->nom} {$this->professeurPrincipal->prenoms}"),
            ]),
        ];
    }
}
