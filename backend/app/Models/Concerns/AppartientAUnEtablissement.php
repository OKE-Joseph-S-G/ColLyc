<?php

namespace App\Models\Concerns;

use App\Models\Scopes\PerimetreEtablissement;
use App\Services\ContexteEtablissement;
use Illuminate\Database\Eloquent\Builder;

/**
 * Appartenance à un établissement (tenant).
 *
 * Deux garanties :
 *
 * 1. à la lecture, toute requête est restreinte à l'établissement du compte
 *    connecté, sauf pour l'admin plateforme qui pilote toutes les écoles ;
 * 2. à l'écriture, l'établissement est déduit du compte connecté s'il n'est
 *    pas fourni, et un compte d'école ne peut jamais en choisir un autre.
 *
 * Le point 2 compte autant que le premier : sans lui, un élève créé par une
 * direction serait rattaché à l'école que le client a envoyée.
 */
trait AppartientAUnEtablissement
{
    public static function bootAppartientAUnEtablissement(): void
    {
        static::addGlobalScope(new PerimetreEtablissement);

        static::creating(function ($model): void {
            $utilisateur = ContexteEtablissement::utilisateur();

            if ($model->etablissement_id === null) {
                $model->etablissement_id = $utilisateur?->etablissement_id;
            }

            // Un compte d'école ne choisit pas son établissement : il ne fait
            // que confirmer le sien. L'admin plateforme, lui, rattache
            // librement une donnée à l'école qu'il choisit.
            if ($utilisateur !== null
                && ! $utilisateur->estAdminPlateforme()
                && $utilisateur->etablissement_id !== null
                && (int) $model->etablissement_id !== (int) $utilisateur->etablissement_id) {
                abort(403, 'Impossible de rattacher cette donnée à un autre établissement.');
            }
        });
    }

    /** Échappe au périmètre de l'établissement courant (admin plateforme, traitements globaux). */
    public static function scopeSansPerimetreEtablissement(Builder $query): Builder
    {
        return $query->withoutGlobalScope(PerimetreEtablissement::class);
    }

    /** Restreint explicitement la requête à un établissement, quel que soit le compte connecté. */
    public function scopeDeLEtablissement(Builder $query, int $etablissementId): Builder
    {
        return $query
            ->withoutGlobalScope(PerimetreEtablissement::class)
            ->where($this->qualifyColumn('etablissement_id'), $etablissementId);
    }
}
