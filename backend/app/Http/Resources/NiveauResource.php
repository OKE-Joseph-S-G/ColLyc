<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class NiveauResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'nom' => $this->nom,
            'cycle' => $this->cycle?->value,
            'cycle_libelle' => $this->cycle?->label(),
            'ordre' => $this->ordre,
        ];
    }
}
