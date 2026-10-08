<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EvaluationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'classe_matiere_id' => $this->classe_matiere_id,
            'trimestre_id' => $this->trimestre_id,
            'type' => $this->type?->value,
            'numero' => $this->numero,
            'date_evaluation' => $this->date_evaluation?->toDateString(),
            'rattrapage' => (bool) $this->rattrapage,
            'duree_minutes' => $this->duree_minutes,
            'note_max' => (float) $this->note_max,
            'titre' => $this->titre,
        ];
    }
}
