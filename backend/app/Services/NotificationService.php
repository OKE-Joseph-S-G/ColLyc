<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\User;
use App\Notifications\CollycNotification;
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

        $parents = User::query()
            ->where('role', Role::Parent->value)
            ->where(function ($q) use ($liaisonsManuelles, $emails): void {
                if ($liaisonsManuelles->isNotEmpty()) {
                    $q->whereIn('id', $liaisonsManuelles);
                }

                if ($emails->isNotEmpty()) {
                    if ($liaisonsManuelles->isEmpty()) {
                        $q->whereIn('email', $emails);
                    } else {
                        $q->orWhereIn('email', $emails);
                    }
                }
            })
            ->get();

        if ($telephones->isNotEmpty()) {
            $parents = $parents->merge(
                User::query()
                    ->where('role', Role::Parent->value)
                    ->whereIn('telephone', $telephones)
                    ->get(),
            )->unique('id');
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
