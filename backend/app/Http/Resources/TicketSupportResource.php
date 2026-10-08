<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TicketSupportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sujet' => $this->sujet,
            'message' => $this->message,
            'priorite' => $this->priorite?->value,
            'priorite_libelle' => $this->priorite?->label(),
            'statut' => $this->statut?->value,
            'statut_libelle' => $this->statut?->label(),
            'reponse' => $this->reponse,
            'repondu_le' => $this->repondu_le?->toDateTimeString(),
            'auteur' => $this->auteur?->name,
            'repondeur' => $this->repondeur?->name,
            'cree_le' => $this->created_at?->toDateTimeString(),

            // Le fil de discussion, dans l'ordre chronologique.
            'messages' => $this->whenLoaded('messages', fn () => $this->messages->map(
                fn ($message): array => [
                    'id' => $message->id,
                    'role' => $message->role_auteur,
                    'auteur' => $message->auteur?->name,
                    'contenu' => $message->contenu,
                    'cree_le' => $message->created_at?->toDateTimeString(),
                ],
            )),

            // L'école n'a pas besoin de savoir pour quelle école elle a
            // écrit — c'est la sienne. La plateforme, si : l'identité de
            // l'école n'apparaît que quand la relation est chargée exprès.
            'etablissement' => $this->whenLoaded('etablissement', fn (): array => [
                'id' => $this->etablissement?->id,
                'nom' => $this->etablissement?->nom,
                'code' => $this->etablissement?->code,
            ]),
        ];
    }
}
