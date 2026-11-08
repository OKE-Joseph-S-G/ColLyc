<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class NotificationService
{
    /**
     * Notifie les comptes parents/tuteurs rattachés aux élèves fournis
     * (liaison manuelle, email de tuteur ou téléphone de tuteur).
     * Si aucune cible ne peut être résolue, aucun parent n'est notifié.
     *
     * @param  Collection<int, Eleve>  $eleves
     * @param  array<string, string|int>  $details
     */
    public function notifierParents(
        Collection $eleves,
        string $titre,
        string $message,
        string $icone = 'bell',
        string $type = 'info',
        array $details = [],
    ): void {
        if ($eleves->isEmpty()) {
            return;
        }

        $ids = $eleves->pluck('id');

        $emails = $eleves
            ->pluck('tuteur_email')
            ->filter(fn ($email): bool => filled($email))
            ->map(fn ($email): string => mb_strtolower((string) $email))
            ->unique()
            ->values();

        $telephones = $eleves
            ->pluck('tuteur_telephone')
            ->filter(fn ($telephone): bool => filled($telephone))
            ->map(fn ($telephone): ?string => SmsService::normaliserTelephone((string) $telephone))
            ->filter()
            ->unique()
            ->values();

        $liaisonsManuelles = DB::table('tuteur_eleves')
            ->whereIn('eleve_id', $ids)
            ->pluck('user_id')
            ->unique()
            ->values();

        // Aucune cible résolue (aucune liaison, aucun email, aucun téléphone) :
        // notifier personne. Sans ce early return, le where imbriqué vide serait
        // ignoré par Eloquent et la requête toucherait TOUS les comptes parents.
        if ($liaisonsManuelles->isEmpty() && $emails->isEmpty() && $telephones->isEmpty()) {
            return;
        }

        $parents = User::query()
            ->where('role', Role::Parent->value)
            ->where(function (Builder $q) use ($liaisonsManuelles, $emails, $telephones): void {
                $premiereCondition = true;

                if ($liaisonsManuelles->isNotEmpty()) {
                    $q->whereIn('id', $liaisonsManuelles);
                    $premiereCondition = false;
                }

                if ($emails->isNotEmpty()) {
                    $premiereCondition
                        ? $q->whereIn('email', $emails)
                        : $q->orWhereIn('email', $emails);
                    $premiereCondition = false;
                }

                if ($telephones->isNotEmpty()) {
                    $premiereCondition
                        ? $q->whereIn('telephone', $telephones)
                        : $q->orWhereIn('telephone', $telephones);
                }
            })
            ->get();

        if ($parents->isEmpty()) {
            return;
        }

        foreach ($parents as $parent) {
            try {
                $parent->notify(new CollycNotification($titre, $message, $icone, $type, $details));
            } catch (\Throwable $e) {
                Log::warning("Notification non livrée à {$parent->email} : {$e->getMessage()}");
            }
        }
    }

    /**
     * Notifie l'administration ColLyc (comptes SuperAdmin) : cloche et e-mail.
     *
     * Séparé de `notifierDirectionDeLEtablissement()`, qui ne prévient que la
     * direction de l'école concernée. Un dossier proprement commercial — une
     * demande de réabonnement à contrôler — ne concerne que la plateforme ;
     * l'annoncer à chaque directeur du pays exposerait une information qui
     * n'est pas à lui.
     *
     * @param  array<string, string|int>  $details
     */
    public function notifierPlateforme(
        string $titre,
        string $message,
        string $icone = 'bell',
        string $type = 'info',
        array $details = [],
    ): void {
        $utilisateurs = User::query()
            ->sansPerimetreEtablissement()
            ->where('role', Role::SuperAdmin->value)
            ->get();

        foreach ($utilisateurs as $utilisateur) {
            try {
                $utilisateur->notify(new CollycNotification($titre, $message, $icone, $type, $details));
            } catch (\Throwable $e) {
                Log::warning("Notification non livrée à {$utilisateur->email} : {$e->getMessage()}");
            }
        }
    }

    /**
     * Notifie l'administration d'une école précise (directeur, censeur,
     * comptable), cloche et e-mail. Un dossier qui ne concerne qu'un client — abonnement refusé,
     * paiement validé — ne doit pas atteindre les autres écoles. Le périmètre
     * est levé pour la requête : cette méthode part d'une école précise, et le
     * compte qui déclenche l'envoi (souvent une direction) ne doit pas décider
     * qui, dans une autre école, a le droit d'être prévenu.
     *
     * @param  array<string, string|int>  $details
     */
    public function notifierDirectionDeLEtablissement(
        ?int $etablissementId,
        string $titre,
        string $message,
        string $icone = 'bell',
        string $type = 'info',
        array $details = [],
    ): void {
        // Aucun établissement à cibler (console, seed, compte plateforme) :
        // il n'y a pas de direction d'école à prévenir.
        if ($etablissementId === null) {
            return;
        }

        $utilisateurs = User::query()
            ->sansPerimetreEtablissement()
            ->where('etablissement_id', $etablissementId)
            ->whereIn('role', [Role::Directeur->value, Role::Censeur->value, Role::Comptable->value])
            ->get();

        foreach ($utilisateurs as $utilisateur) {
            try {
                $utilisateur->notify(new CollycNotification($titre, $message, $icone, $type, $details));
            } catch (\Throwable $e) {
                Log::warning("Notification non livrée à {$utilisateur->email} : {$e->getMessage()}");
            }
        }
    }

    /**
     * Notifie un enseignant (cloche + email) si son compte existe.
     *
     * @param  array<string, string|int>  $details
     */
    public function notifierEnseignant(
        Enseignant $enseignant,
        string $titre,
        string $message,
        string $icone = 'bell',
        string $type = 'info',
        array $details = [],
    ): void {
        $compte = $enseignant->user;

        if ($compte === null) {
            return;
        }

        try {
            $compte->notify(new CollycNotification($titre, $message, $icone, $type, $details));
        } catch (\Throwable $e) {
            Log::warning("Notification non livrée à {$compte->email} : {$e->getMessage()}");
        }
    }
}
