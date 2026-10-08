<?php

namespace App\Http\Controllers;

use App\Mail\MessageMail;
use App\Models\Eleve;
use App\Models\Message;
use App\Rules\ExisteDansLePerimetre;
use App\Services\NotificationService;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

final class MessageController extends Controller
{
    public function __construct(
        private readonly SmsService $sms,
        private readonly NotificationService $notifications,
    ) {}

    public function index(): JsonResponse
    {
        $messages = Message::query()
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (Message $message): array => [
                'id' => $message->id,
                'canal' => $message->canal,
                'sujet' => $message->sujet,
                'contenu' => $message->contenu,
                'statut' => $message->statut,
                'destinataires_count' => $message->destinataires_count,
                'destinataires' => $message->destinataires,
                'cree_le' => $message->created_at?->diffForHumans(),
            ]);

        return response()->json(['data' => $messages]);
    }

    /** Envoie une communication aux tuteurs sélectionnés (email réel, SMS enregistré). */
    public function envoyer(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'canal' => ['required', Rule::in(['email', 'sms'])],
            'sujet' => ['required_if:canal,email', 'nullable', 'string', 'max:255'],
            'contenu' => ['required', 'string', 'max:5000'],
            'eleve_ids' => ['required', 'array', 'min:1', 'max:200'],
            'eleve_ids.*' => ['required', 'integer', new ExisteDansLePerimetre(Eleve::class)],
        ]);

        $eleves = Eleve::query()->whereIn('id', $donnees['eleve_ids'])->get();

        $destinataires = $eleves->map(fn (Eleve $eleve): array => [
            'nom' => trim(($eleve->prenoms ?? '').' '.($eleve->nom ?? '')),
            'tuteur' => $eleve->tuteur_nom ?? 'Tuteur',
            'email' => $eleve->tuteur_email,
            'telephone' => $eleve->tuteur_telephone,
        ])->values();

        $statut = 'attente_fournisseur';

        if ($donnees['canal'] === 'email') {
            $envoyes = 0;
            $avecEmail = 0;
            foreach ($eleves as $eleve) {
                if (blank($eleve->tuteur_email)) {
                    continue;
                }
                $avecEmail++;
                Mail::to($eleve->tuteur_email, $eleve->tuteur_nom)
                    ->send(new MessageMail($donnees['sujet'], $donnees['contenu'], $eleve));
                $envoyes++;
            }
            $statut = match (true) {
                $envoyes === 0 => 'aucun_destinataire_email',
                $envoyes < $avecEmail => 'partiel',
                default => 'envoye',
            };
        }

        if ($donnees['canal'] === 'sms') {
            $envoyes = 0;
            $avecTelephone = 0;
            foreach ($eleves as $eleve) {
                if (blank($eleve->tuteur_telephone)) {
                    continue;
                }
                $avecTelephone++;
                if ($this->sms->envoyer($eleve->tuteur_telephone, $donnees['contenu'], $eleve->etablissement_id)) {
                    $envoyes++;
                }
            }
            $statut = match (true) {
                $avecTelephone === 0 => 'aucun_destinataire_sms',
                $envoyes === 0 => 'erreur',
                $envoyes < $avecTelephone => 'partiel',
                default => 'envoye',
            };
        }

        $message = Message::query()->create([
            'canal' => $donnees['canal'],
            'sujet' => $donnees['sujet'] ?? '',
            'contenu' => $donnees['contenu'],
            'statut' => $statut,
            'destinataires_count' => $destinataires->count(),
            'destinataires' => $destinataires,
            'emetteur_id' => $request->user()?->id,
        ]);

        // À l'envoi d'une communication vers les tuteurs, les comptes parents
        // rattachés sont notifiés dans leur espace (cloche de notification).
        $this->notifications->notifierParents(
            $eleves,
            filled($donnees['sujet']) ? $donnees['sujet'] : 'Message de l\'établissement',
            $donnees['contenu'],
            'send',
            'info',
        );

        return response()->json([
            'data' => $message->only(['id', 'canal', 'sujet', 'statut', 'destinataires_count']),
            'message' => $donnees['canal'] === 'sms'
                ? 'SMS transmis à la passerelle ('.config('services.sms.driver').').'
                : 'Communication envoyée par email aux tuteurs.',
        ], 201);
    }
}
