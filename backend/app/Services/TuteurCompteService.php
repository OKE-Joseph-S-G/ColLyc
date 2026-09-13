<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Eleve;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Comptes parents / tuteurs :
 * — mot de passe provisoire = matricule de l'enfant, changement obligatoire à la 1re connexion ;
 * — lien avec les enfants par correspondance tuteur (email/téléphone) ET par liaison manuelle (pivot).
 */
final class TuteurCompteService
{
    /**
     * Enfants visibles par un parent : liaison manuelle (pivot) ∪ correspondance auto
     * tuteur_email / tuteur_telephone.
     *
     * @return Collection<int, Eleve>
     */
    public function enfantsDe(User $user): Collection
    {
        $ids = $user->eleves()->pluck('eleves.id');

        if (filled($user->email)) {
            $ids = $ids->merge(
                Eleve::query()->whereNotNull('tuteur_email')->where('tuteur_email', $user->email)->pluck('id'),
            );
        }

        $telephone = $user->telephone !== null ? SmsService::normaliserTelephone($user->telephone) : '';
        if (filled($telephone)) {
            $ids = $ids->merge(
                Eleve::query()->whereNotNull('tuteur_telephone')->get()
                    ->filter(fn (Eleve $eleve): bool => SmsService::normaliserTelephone((string) $eleve->tuteur_telephone) === $telephone)
                    ->pluck('id'),
            );
        }

        $ids = $ids->unique()->values();

        if ($ids->isEmpty()) {
            return new Collection;
        }

        return Eleve::query()
            ->whereKey($ids)
            ->with(['inscriptions' => fn ($q) => $q->with('classe:id,nom')->orderByDesc('annee_scolaire_id')])
            ->get();
    }

    public function estEnfant(User $user, Eleve $eleve): bool
    {
        return $this->enfantsDe($user)->contains('id', $eleve->id);
    }

    /**
     * Crée (ou retrouve) le compte parent/tuteur d'un élève à partir de ses coordonnées
     * de tuteur, puis l'attache à l'élève.
     * À la création, le mot de passe provisoire est le matricule et le changement est imposé.
     */
    public function assurerCompteTuteur(Eleve $eleve): ?User
    {
        $email = filled($eleve->tuteur_email) ? mb_strtolower($eleve->tuteur_email) : null;
        $telephone = filled($eleve->tuteur_telephone) ? SmsService::normaliserTelephone($eleve->tuteur_telephone) : null;

        if ($email === null && $telephone === null) {
            return null;
        }

        // Sans email renseigné, on en génère un déterministe à partir du téléphone
        // (users.email étant NOT NULL) ; la résolution du compte reste possible par téléphone.
        $email ??= 'tuteur.'.ltrim($telephone, '+').'@gmail.com';

        $compte = $this->trouverParCoordonnees($email, $telephone);

        if ($compte === null) {
            $compte = User::query()->create([
                'name' => filled($eleve->tuteur_nom)
                    ? $eleve->tuteur_nom
                    : 'Tuteur de '.trim($eleve->prenoms.' '.$eleve->nom),
                'email' => $email,
                'telephone' => $telephone,
                'role' => Role::Parent,
                'password' => $eleve->matricule,
                'doit_changer_mot_de_passe' => true,
            ]);
        } else {
            $this->synchroniserCoordonnees($compte, $eleve);
        }

        $compte->eleves()->syncWithoutDetaching([$eleve->id]);

        return $compte;
    }

    /**
     * Repropage au compte parent les coordonnées de tuteur modifiées sur la fiche élève,
     * pour que la connexion par email/téléphone suive toujours les dernières coordonnées.
     */
    private function synchroniserCoordonnees(User $compte, Eleve $eleve): void
    {
        $modifie = false;

        if (filled($eleve->tuteur_email) && $compte->email !== mb_strtolower($eleve->tuteur_email)) {
            $compte->email = mb_strtolower($eleve->tuteur_email);
            $modifie = true;
        }

        if (filled($eleve->tuteur_telephone)) {
            $normalise = SmsService::normaliserTelephone($eleve->tuteur_telephone);
            if ($normalise !== null && SmsService::normaliserTelephone((string) $compte->telephone) !== $normalise) {
                $compte->telephone = $normalise;
                $modifie = true;
            }
        }

        if ($modifie) {
            $compte->save();
        }
    }

    private function trouverParCoordonnees(?string $email, ?string $telephone): ?User
    {
        return User::query()
            ->where('role', Role::Parent)
            ->where(function ($q) use ($email): void {
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }

                if ($email === null) {
                    $q->whereNotNull('telephone');
                }
            })
            ->get()
            ->first(function (User $user) use ($email, $telephone): bool {
                if ($email !== null && $user->email === $email) {
                    return true;
                }

                return $telephone !== null
                    && $user->telephone !== null
                    && SmsService::normaliserTelephone($user->telephone) === $telephone;
            });
    }
}
