<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Détermine les classes accessibles à un enseignant connecté :
 * celles où il enseigne au moins une matière (classe_matieres.enseignant_id)
 * ainsi que celles dont il est professeur principal.
 */
final class AccesEnseignantService
{
    /** @return Collection<int, int> */
    public function idsClasses(User $user): Collection
    {
        $enseignant = $this->enseignantDe($user);

        if ($enseignant === null) {
            return collect();
        }

        return ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->getKey())
            ->pluck('classe_id')
            ->merge(
                Classe::query()
                    ->where('professeur_principal_id', $enseignant->getKey())
                    ->pluck('id'),
            )
            ->unique()
            ->values()
            ->map(fn ($id): int => (int) $id);
    }

    /** L'enseignant a-t-il accès à cette classe ? */
    public function classeAccessible(User $user, Classe $classe): bool
    {
        if (! $user->hasRole(Role::Enseignant)) {
            return true;
        }

        return $this->idsClasses($user)->contains($classe->getKey());
    }

    /** Fiche enseignant liée au compte, ou null (compte sans fiche). */
    public function enseignantDe(User $user): ?Enseignant
    {
        return Enseignant::query()->where('user_id', $user->getKey())->first();
    }
}
