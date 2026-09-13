<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BulletinMatiereResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'matiere' => [
                'id' => $this->matiere_id,
                'nom' => $this->whenLoaded('matiere', fn () => $this->matiere?->nom),
                'code' => $this->whenLoaded('matiere', fn () => $this->matiere?->code),
            ],
            'est_conduite' => $this->est_conduite,
            'interrogations' => [
                'total' => (float) $this->total_interros,
                'nombre' => $this->nb_interros,
                'moyenne' => (float) $this->moyenne_interros,
            ],
            'devoirs' => [
                'total' => (float) $this->total_devoirs,
                'nombre' => $this->nb_devoirs,
                'moyenne' => (float) $this->moyenne_devoirs,
            ],
            'moyenne_matiere' => (float) $this->moyenne_matiere,
            'coefficient' => $this->coefficient,
            'moyenne_ponderee' => (float) $this->moyenne_ponderee,
            'rang_matiere' => $this->rang_matiere,
            'appreciation' => $this->appreciation,
        ];
    }
}
