<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Comptes parents / tuteurs :
 * — mot de passe provisoire = matricule de l'enfant, changement obligatoire à la 1re connexion ;
 * — périmètre d'un parent = enfants liés EXPLICITEMENT via le pivot tuteur_eleves.
 *
 * La correspondance par email / téléphone partagé n'est PAS retenue comme source de
 * périmètre : deux comptes distincts peuvent partager un numéro, ce qui donnerait à
 * chaque parent accès aux enfants de l'autre. Les coordonnées servent uniquement à
 * retrouver le compte existant lors du provisionnement.
 */
final class TuteurCompteService
{
    /**
     * Enfants visibles par un parent : liaison manuelle (pivot tuteur_eleves) uniquement.
     *
     * @return EloquentCollection<int, Eleve>
     */
    public function enfantsDe(User $user): EloquentCollection
    {
        $ids = $this->idsEnfants($user);

        if ($ids->isEmpty()) {
            return new EloquentCollection;
        }

        return Eleve::query()
            ->whereKey($ids)
            ->with(['inscriptions' => fn ($q) => $q->with('classe:id,nom')->orderByDesc('annee_scolaire_id')])
            ->get();
    }

    /** L'élève est-il rattaché à ce compte par le pivot tuteur_eleves ? */
    public function estEnfant(User $user, Eleve $eleve): bool
    {
        return $user->eleves()->whereKey($eleve->getKey())->exists();
    }

    /**
     * Identifiants des enfants rattachés au compte par la liaison explicite (pivot
     * tuteur_eleves). Source de vérité unique du périmètre d'un parent.
     *
     * @return Collection<int, int>
     */
    public function idsEnfants(User $user): Collection
    {
        return $user->eleves()
            ->pluck('eleves.id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * Classes accessibles à un parent : uniquement celles où il a au moins un enfant.
     *
     * @return Collection<int, int>
     */
    public function idsClasses(User $user): Collection
    {
        $idsEnfants = $this->idsEnfants($user);

        if ($idsEnfants->isEmpty()) {
            return new Collection;
        }

        return Inscription::query()
            ->whereIn('eleve_id', $idsEnfants)
            ->pluck('classe_id')
            ->filter()
            ->unique()
            ->values()
            ->map(fn ($id): int => (int) $id);
    }

    /** Le parent a-t-il accès à cette classe (un de ses enfants y est inscrit) ? */
    public function classeAccessible(User $user, Classe $classe): bool
    {
        return $this->idsClasses($user)->contains($classe->getKey());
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

        // Le compte est créé sans établissement (l'inscription publique n'a
        // aucune école à proposer), et le rattachement à l'école ne peut venir
        // que d'ici : c'est l'école qui décide que ce parent suit cet enfant.
        // Sans ce rattachement, le parent se connecterait et la page « mes
        // enfants » resterait vide — le périmètre d'un parent étant aussi
        // filtré par son école, un compte sans école ne voit rien du tout.
        $this->rattacherAEcole($compte, $eleve);

        return $compte;
    }

    /**
     * Rattache le compte parent à l'établissement de l'enfant.
     *
     * Un compte déjà rattaché à une autre école n'est pas déplacé : une famille
     * peut avoir un enfant dans deux écoles, mais `users.etablissement_id` ne
     * peut en porter qu'une. Ce cas reste donc cantonné à l'école d'origine, et
     * tant que la liaison n'est pas portée par le pivot `tuteur_eleves` dans les
     * deux sens, mieux vaut une partie visible que deux comptes incohérents.
     */
    private function rattacherAEcole(User $compte, Eleve $eleve): void
    {
        if ($compte->etablissement_id !== null || $eleve->etablissement_id === null) {
            return;
        }

        $compte->etablissement_id = $eleve->etablissement_id;
        $compte->save();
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

    /**
     * Retrouve un compte parent par ses coordonnées, tous établissements confondus.
     *
     * La recherche sort délibérément du périmètre de l'école courante. Un parent
     * qui s'inscrit seul n'appartient à aucune école : filtré par le tenant en
     * cours, il devient invisible, l'école tente alors de le recréer, et la
     * création de l'élève échoue sur l'unicité de l'email — c'est-à-dire que la
     * direction ne peut plus inscrire personne.
     *
     * Ce n'est pas une fuite : l'email est unique dans toute la base, et le compte
     * trouvé ne sert qu'à le rattacher à l'enfant que l'école vient de saisir.
     */
    private function trouverParCoordonnees(?string $email, ?string $telephone): ?User
    {
        return User::query()
            ->sansPerimetreEtablissement()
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
