<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EtablissementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'sigle' => $this->sigle,
            'code' => $this->code,
            'type' => $this->type?->value,
            'adresse' => $this->adresse,
            'ville' => $this->ville,
            'telephone' => $this->telephone,
            'email' => $this->email,
            'devise' => $this->devise,
            'rccm' => $this->rccm,
            'ineps' => $this->ineps,
            'entete' => $this->entete,
            'logo_url' => $this->logoUrl(),
            'cachet_url' => $this->cachetUrl(),
            'signature_url' => $this->signatureUrl(),
        ];
    }
}
