<?php

namespace App\Models\Scopes;

use App\Models\User;
use App\Services\ContexteEtablissement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restreint automatiquement une requête à l'établissement du compte connecté.
 *
 * Trois cas, volontairement distincts :
 *
 * - aucun compte connecté (connexion en cours, artisan, seed) : aucune
 *   contrainte, sinon personne ne pourrait jamais se connecter ni créer le
 *   premier collège ;
 * - admin plateforme : aucune contrainte, il supervise tous les collèges ;
 * - compte d'école : uniquement son établissement.
 *
 * Le refus est fermé : un compte authentifié mais sans établissement ne voit
 * rien du tout. Une donnée sans établissement n'appartient à personne et
 * n'apparaît donc dans aucune école.
 */
final class PerimetreEtablissement implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $utilisateur = ContexteEtablissement::utilisateur();

        if ($utilisateur === null || $utilisateur->estAdminPlateforme()) {
            return;
        }

        if ($utilisateur->etablissement_id === null) {
            // Cas particulier du compte sans école (parent inscrit seul, élève sans
            // rattachement) : il ne voit que lui-même, au lieu de ne rien voir.
            //
            // Sans cette exception, un parent inscrit seul ne peut pas se
            // connecter : Sanctum résout le porteur du jeton en chargeant le
            // modèle User, cette requête passe par le scope, qui conclut « rien
            // n'est visible » et renvoie null — d'où un 401 sur un jeton
            // parfaitement valide. Les parents s'inscrivant seuls avant que
            // l'école ne saisisse l'enfant sont précisément la cible de
            // l'inscription publique.
            //
            // La fuite reste nulle : `users.id` est connu de l'appelant, aucune
            // autre ligne n'est atteinte, et les listes de comptes d'une école
            // passent par la relation `Etablissement::users()`, jamais par ce scope.
            if ($model instanceof User) {
                $builder->whereKey($utilisateur->getKey());

                return;
            }

            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('etablissement_id'), $utilisateur->etablissement_id);
    }
}
