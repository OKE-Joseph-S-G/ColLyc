<?php

namespace App\Models\Concerns;

use App\Models\AnneeScolaire;

/**
 * Le calendrier d'une école est celui de son année scolaire.
 *
 * Trimestres, jours fériés et périodes sans cours appartiennent tous à une année,
 * et l'année porte déjà l'établissement. Recopier l'école dans ces tables
 * créait une seconde source de vérité : il suffisait d'une écriture qui oublie
 * la colonne pour que la ligne devienne invisible de toute requête d'école, et
 * que ses garde-fous de calendrier cessent de s'appliquer.
 *
 * La colonne reste renseignée — elle sert aux requêtes d'agrégation de la
 * plateforme — mais elle est déduite, jamais demandée à l'appelant.
 */
trait HeriteDeLAnneeScolaire
{
    public static function bootHeriteDeLAnneeScolaire(): void
    {
        static::creating(function ($model): void {
            if ($model->etablissement_id !== null || $model->annee_scolaire_id === null) {
                return;
            }

            // Lecture hors périmètre volontaire : il s'agit d'identifier
            // l'école d'une année, pas d'en lire le contenu pédagogique.
            $model->etablissement_id = AnneeScolaire::query()
                ->sansPerimetreEtablissement()
                ->whereKey($model->annee_scolaire_id)
                ->value('etablissement_id');
        });
    }
}
