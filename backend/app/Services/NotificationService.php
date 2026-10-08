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
     * Notifie l'équipe de direction (super admin, directeur, censeur) via les
     * canaux configurés (base de données + email). Les échecs de livraison
     * (ex. SMTP indisponible) sont journalisés sans faire échouer la requête.
     *
     * @param  array<string, string|int>  $details
     */
    public function notifierDirection(
        string $titre,
        string $message,
        string $icone = 'bell',
        string $type = 'info',
        array $details = [],
    ): void {
        $roles = [Role::SuperAdmin, Role::Directeur, Role::Censeur];

        $utilisateurs = User::query()
            ->whereIn('role', array_column($roles, 'value'))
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
     * Séparé de `notifierDirection()`, qui prévient aussi les directions de
     * toutes les écoles. Un dossier proprement commercial — une demande de
     * réabonnement à contrôler — ne concerne que la plateforme ; l'annoncer à
     * chaque directeur du pays exposerait une information qui n'est pas à lui.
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
     * Notifie la direction d'une école précise (directeur, censeur), cloche et
     * e-mail. `notifierDirection()` prévient toutes les écoles : pour un
     * dossier qui ne concerne qu'un client — abonnement refusé, paiement
     * validé — il faut cibler, sinon chaque école reçoit les nouvelles des
     * autres. Le périmètre est levé pour la requête : cette méthode part d'une
     * école précise, et le compte qui déclenche l'envoi (souvent une direction)
     * ne doit pas décider qui, dans une autre école, a le droit d'être prévenu.
     *
     * @param  array<string, string|int>  $details
     */
    public function notifierDirectionDeLEtablissement(
        int $etablissementId,
        string $titre,
        string $message,
        string $icone = 'bell',
        string $type = 'info',
        array $details = [],
    ): void {
        $utilisateurs = User::query()
            ->sansPerimetreEtablissement()
            ->where('etablissement_id', $etablissementId)
            ->whereIn('role', [Role::Directeur->value, Role::Censeur->value])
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
