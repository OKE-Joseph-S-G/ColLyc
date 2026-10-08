<?php

namespace App\Jobs;

use App\Mail\CollycNotificationMail;
use App\Models\Classe;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Services\NotificationService;
use App\Services\SmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifie les enseignants de la publication de la grille d'une classe.
 *
 * Un seul message par enseignant, même s'il intervient plusieurs séances dans
 * la classe : c'est la publication d'une grille, pas un envoi par créneau.
 *
 * Les envois sont en file d'attente car chaque message est un appel réseau
 * (SMTP, fournisseur SMS) : la direction reçoit sa réponse immédiatement.
 *
 * Prérequis de déploiement : un superviseur `queue:work` doit tourner, sinon
 * les notifications restent en file d'attente.
 */
final class PublierEdtJob implements ShouldQueue
{
    use Queueable;

    /** Un enseignant reçoit UN SEUL message par classe publiée. */
    public int $tries = 3;

    /**
     * @param  int  $classeId  Classe dont la grille hebdomadaire vient d'être publiée.
     * @param  bool  $avecSms  false pour se limiter à l'application et à l'email.
     */
    public function __construct(
        public readonly int $classeId,
        public readonly bool $avecSms = true,
    ) {}

    public function handle(NotificationService $notifications, SmsService $sms): void
    {
        $classe = Classe::query()->find($this->classeId);

        if ($classe === null) {
            Log::warning('[EDT] Publication annulée : la classe '.($this->classeId).' n’existe plus.');

            return;
        }

        $creneaux = $classe->emploiDuTemps()
            ->whereNull('date')
            ->with(['matiere:id,code,nom', 'classe:id,nom'])
            ->get()
            ->sortBy(fn (EmploiDuTemps $c): string => $c->heure_debut?->format('H:i') ?? '99:99')
            ->values();

        if ($creneaux->isEmpty()) {
            return;
        }

        $parEnseignant = $creneaux->groupBy('enseignant_id');

        foreach ($parEnseignant as $creneauxEnseignant) {
            $enseignant = $creneauxEnseignant->first()->enseignant;

            if ($enseignant === null) {
                Log::warning('[EDT] Séances sans enseignant affecté en classe '.$classe->nom.' : notification impossible.');

                continue;
            }

            $this->notifierEnseignant($notifications, $sms, $classe, $enseignant, $creneauxEnseignant);
        }
    }

    /** Notifie un enseignant de toutes les séances qu'il tient dans la classe. */
    private function notifierEnseignant(
        NotificationService $notifications,
        SmsService $sms,
        Classe $classe,
        Enseignant $enseignant,
        Collection $creneaux,
    ): void {
        $titre = 'Emploi du temps publié';
        $lignes = $creneaux
            ->map(fn (EmploiDuTemps $c): string => sprintf(
                '%s %s-%s · %s%s',
                ucfirst((string) $c->jour),
                (string) $c->heure_debut?->format('H:i'),
                (string) $c->heure_fin?->format('H:i'),
                (string) ($c->matiere?->code ?? $c->matiere?->nom ?? 'matière'),
                filled($c->salle) ? ' (salle '.$c->salle.')' : '',
            ))
            ->all();

        $nombre = $creneaux->count();
        $pluriel = $nombre > 1 ? 's' : '';

        $details = [
            'classe' => $classe->nom,
            'creneaux' => $nombre,
            'edt_publie_le' => $classe->edt_publie_le?->format('d/m/Y H:i'),
        ];

        $message = sprintf(
            'La direction a publié votre emploi du temps pour la classe %s : %d séance%s hebdomadaire%s (%s).',
            $classe->nom,
            $nombre,
            $pluriel,
            $pluriel,
            implode(' | ', $lignes),
        );

        // Application + email via le compte de l'enseignant ; à défaut, email
        // direct sur l'adresse de la fiche enseignant.
        $compte = $enseignant->user;

        if ($compte !== null) {
            $notifications->notifierEnseignant($enseignant, $titre, $message, 'calendar', 'success', $details);
        } elseif (filled($enseignant->email)) {
            try {
                Mail::to($enseignant->email)->send(new CollycNotificationMail($titre, $message, $details));
            } catch (Throwable $e) {
                Log::warning("[EDT] Email non livré à l'enseignant {$enseignant->email} : {$e->getMessage()}");
            }
        } else {
            Log::warning("[EDT] Aucun compte ni email pour l'enseignant {$enseignant->id} : seule la notification en base est possible.");
        }

        if (! $this->avecSms) {
            return;
        }

        $telephone = $enseignant->telephone ?: $compte?->telephone;

        if (blank($telephone)) {
            return;
        }

        // SMS : 160 caractères max (SmsService tronque) — on annonce le nombre de
        // séances et on renvoie vers l'application pour le détail.
        $texte = sprintf(
            'ColLyc : EDT %s publie. %d seance(s) : %s',
            $classe->nom,
            $nombre,
            mb_substr(implode(', ', $lignes), 0, 80),
        );

        try {
            $sms->envoyer((string) $telephone, $texte, $classe->etablissement_id);
        } catch (Throwable $e) {
            Log::warning("[EDT] SMS non envoyé à l'enseignant {$enseignant->id} : {$e->getMessage()}");
        }
    }
}
