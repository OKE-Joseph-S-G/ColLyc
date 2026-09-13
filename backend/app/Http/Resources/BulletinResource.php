<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BulletinResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'eleve' => $this->whenLoaded('inscription', fn (): array => [
                'nom' => $this->inscription?->eleve?->nom,
                'prenoms' => $this->inscription?->eleve?->prenoms,
                'matricule' => $this->inscription?->eleve?->matricule,
                'classe' => $this->inscription?->classe?->nom,
            ]),
            'trimestre' => $this->trimestre?->numero,
            'annee_scolaire' => $this->whenLoaded('trimestre', fn (): ?string => $this->trimestre?->anneeScolaire?->libelle),
            'total_coefficients' => (float) $this->total_coefficients,
            'total_pondere' => (float) $this->total_pondere,
            'moyenne_generale' => (float) $this->moyenne_generale,
            'rang' => $this->rang !== null ? "{$this->rang}{$this->suffixeRang()} / {$this->effectif_classe}" : null,
            'mention' => $this->mention?->label(),
            'decision' => $this->decision?->label(),
            // Champs Annuels (renseignés uniquement sur le Semestre 2)
            'est_semestre2' => $this->trimestre?->numero === 2,
            'moyenne_semestre_precedent' => $this->moyenne_semestre_precedent !== null ? (float) $this->moyenne_semestre_precedent : null,
            'moyenne_annuelle' => $this->moyenne_annuelle !== null ? (float) $this->moyenne_annuelle : null,
            'rang_annuel' => $this->rang_annuel !== null ? "{$this->rang_annuel}{$this->suffixeRangAnnuel()} / {$this->effectif_classe}" : null,
            'decision_annuelle' => $this->decision_annuelle,
            'genere_le' => $this->genere_le?->toISOString(),
            'lignes_matieres' => BulletinMatiereResource::collection($this->whenLoaded('bulletinMatieres')),
        ];
    }

    private function suffixeRang(): string
    {
        return match ($this->rang) {
            1 => 'er',
            default => 'e',
        };
    }

    private function suffixeRangAnnuel(): string
    {
        return match ($this->rang_annuel) {
            1 => 'er',
            default => 'e',
        };
    }
}
