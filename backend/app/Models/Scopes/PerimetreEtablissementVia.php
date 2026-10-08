<?php

namespace App\Models\Scopes;

use App\Services\ContexteEtablissement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Cloisonnement d'un modèle qui ne porte pas lui-même `etablissement_id`.
 *
 * La plupart des tables ne sont pas des ancres : une note, un paiement ou un
 * bulletin appartiennent à une école par le chemin qui les y rattache. Ce scope
 * traduit ce chemin en une contrainte : `notes.inscription_id IN (SELECT
 * inscriptions.id ... WHERE eleve_id IN (SELECT id FROM eleves))`, la dernière
 * sous-requête étant elle-même restreinte par le scope d'ancre.
 *
 * Les étapes s'enchaînent d'elles-mêmes : passer par `Inscription` réapplique le
 * scope d'`Inscription`, qui repasse par `Eleve`. Les chemins sont donc courts et
 * la profondeur d'imbrication est bornée par le schéma.
 */
class PerimetreEtablissementVia implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $utilisateur = ContexteEtablissement::utilisateur();

        if ($utilisateur === null || $utilisateur->estAdminPlateforme()) {
            return;
        }

        if ($utilisateur->etablissement_id === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $chemin = $model::cheminVersEtablissement();

        if ($chemin === []) {
            return;
        }

        // Le chemin se construit de l'ancre vers le modèle : chaque étape
        // imbrrique la précédente dans la précédente. `notes.inscription_id`
        // pointe vers des inscriptions, elles-mêmes restreintes aux élèves de
        // l'école, eux-mêmes filtrés par le scope d'ancre.
        $sousRequete = null;

        for ($etape = count($chemin) - 1; $etape >= 0; $etape--) {
            [$colonne, $ancetre] = $chemin[$etape];

            $requete = $ancetre::query()->select($ancetre::query()->qualifyColumn('id'));

            if ($sousRequete !== null) {
                $requete->whereIn($chemin[$etape + 1][0], $sousRequete);
            }

            $sousRequete = $requete;
        }

        $builder->whereIn($model->qualifyColumn($chemin[0][0]), $sousRequete);
    }
}
