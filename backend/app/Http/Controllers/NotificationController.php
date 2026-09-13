<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

final class NotificationController extends Controller
{
    /** Liste des dernières notifications de l'utilisateur connecté. */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->limit(30)
            ->get();

        $donnees = $notifications->map(function (DatabaseNotification $notification): array {
            $data = $notification->data;

            return [
                'id' => $notification->id,
                'titre' => $data['titre'] ?? 'Notification',
                'message' => $data['message'] ?? '',
                'icone' => $data['icone'] ?? 'bell',
                'type' => $data['type'] ?? 'info',
                'lue' => $notification->read_at !== null,
                'cree_le' => $notification->created_at?->diffForHumans(),
            ];
        });

        return response()->json(['data' => $donnees]);
    }

    /** Nombre de notifications non lues de l'utilisateur connecté. */
    public function nonLues(Request $request): JsonResponse
    {
        $nombre = $request->user()->unreadNotifications()->count();

        return response()->json(['nombre' => $nombre]);
    }

    public function marquerLue(Request $request, DatabaseNotification $notification): JsonResponse
    {
        if ((string) $notification->notifiable_id !== (string) $request->user()->getKey()) {
            abort(404);
        }

        $notification->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function marquerToutesLues(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
