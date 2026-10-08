<?php

namespace App\Http\Controllers;

use App\Enums\PrioriteTicket;
use App\Enums\StatutTicket;
use App\Http\Resources\TicketSupportResource;
use App\Models\TicketSupport;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Support côté école : ouvrir une demande et suivre ses réponses.
 *
 * Le périmètre d'établissement fait tout le travail : la direction ne voit que
 * les tickets de son école, parce que le modèle porte un `etablissement_id` et
 * que le scope global restreint chaque requête. Aucune vérification manuelle
 * n'est nécessaire, et il ne faut pas en ajouter une qui ferait douter de ce
 * filtre.
 */
final class SupportController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $tickets = TicketSupport::query()
            ->with(['auteur:id,name', 'repondeur:id,name'])
            ->latest('id')
            ->get();

        return response()->json([
            'data' => TicketSupportResource::collection($tickets),
            'meta' => ['total' => $tickets->count()],
        ]);
    }

    /**
     * Détail d'un ticket et son fil de discussion.
     *
     * La résolution de route vers le modèle fait tout : le scope
     * d'établissement renvoie 404 si le ticket appartient à une autre école.
     */
    public function show(TicketSupport $ticket): JsonResponse
    {
        return response()->json([
            'data' => new TicketSupportResource($ticket->load([
                'auteur:id,name',
                'repondeur:id,name',
                'messages.auteur:id,name',
            ])),
        ]);
    }

    /**
     * Répondre depuis l'école : le message s'ajoute au fil et le ticket se
     * rouvre s'il était considéré réglé, car la demande refait surface.
     */
    public function repondre(Request $request, TicketSupport $ticket): JsonResponse
    {
        $donnees = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $ticket->messages()->create([
            'auteur_id' => $request->user()?->id,
            'role_auteur' => 'ecole',
            'contenu' => $donnees['message'],
        ]);

        if (! $ticket->statut?->estActif()) {
            $ticket->statut = StatutTicket::Ouvert;
            $ticket->save();
        }

        $this->audit->ticketReponse(
            (int) $ticket->etablissement_id,
            $request->user(),
            'Réponse école au ticket « '.mb_substr($ticket->sujet, 0, 80).' ».',
        );

        return response()->json([
            'data' => new TicketSupportResource($ticket->fresh([
                'auteur:id,name',
                'repondeur:id,name',
                'messages.auteur:id,name',
            ])),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'sujet' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'priorite' => ['sometimes', 'required', Rule::enum(PrioriteTicket::class)],
        ]);

        $ticket = new TicketSupport([
            'sujet' => $donnees['sujet'],
            'message' => $donnees['message'],
            'priorite' => $donnees['priorite'] ?? PrioriteTicket::Normale->value,
            'statut' => StatutTicket::Ouvert->value,
        ]);
        $ticket->auteur_id = $request->user()?->id;
        $ticket->etablissement_id = $request->user()?->etablissement_id;
        $ticket->save();

        if ($ticket->etablissement_id !== null) {
            $this->audit->ticketOuvert(
                (int) $ticket->etablissement_id,
                $request->user(),
                'Demande ouverte : « '.mb_substr($ticket->sujet, 0, 80).' ».',
            );
        }

        return response()->json([
            'data' => new TicketSupportResource($ticket->fresh(['auteur', 'repondeur'])),
        ], 201);
    }
}
