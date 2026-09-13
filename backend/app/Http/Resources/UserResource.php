<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom_complet' => $this->name,
            'email' => $this->email,
            'role' => $this->role?->value,
            'role_libelle' => $this->role?->label(),
            'telephone' => $this->telephone,
            'etablissement_id' => $this->etablissement_id,
            'doit_changer_mot_de_passe' => (bool) $this->doit_changer_mot_de_passe,
        ];
    }
}
