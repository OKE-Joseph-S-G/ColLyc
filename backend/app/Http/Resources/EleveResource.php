<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EleveResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matricule' => $this->matricule,
            'nom' => $this->nom,
            'prenoms' => $this->prenoms,
            'sexe' => $this->sexe?->value,
            'date_naissance' => $this->date_naissance?->toDateString(),
            'lieu_naissance' => $this->lieu_naissance,
            'tuteur_nom' => $this->tuteur_nom,
            'tuteur_email' => $this->tuteur_email,
            'tuteur_telephone' => $this->tuteur_telephone,
            'tuteur_email_modifie_le' => $this->whenLoaded('tuteurs', fn (): ?string => $this->tuteurs
                ->max(fn (User $tuteur) => $tuteur->email_modifie_le)
                ?->toDateString()),
            'classe_nom' => $this->inscriptions->sortByDesc('date_inscription')->first()?->classe?->nom,
            'classe_id' => $this->inscriptions->sortByDesc('date_inscription')->first()?->classe_id,
            'inscriptions' => InscriptionResource::collection($this->whenLoaded('inscriptions')),
        ];
    }
}
