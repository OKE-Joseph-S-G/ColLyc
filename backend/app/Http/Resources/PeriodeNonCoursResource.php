<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PeriodeNonCoursResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'libelle' => $this->libelle,
            'type' => $this->type?->value,
            'type_libelle' => $this->type?->label(),
            'debut' => $this->date_debut?->toDateString(),
            'fin' => $this->date_fin?->toDateString(),
            'jours_ouvres_inclus' => (bool) $this->jours_ouvres_inclus,
            'annee_scolaire_id' => $this->annee_scolaire_id,
            'trimestre_id' => $this->trimestre_id,
        ];
    }
}
