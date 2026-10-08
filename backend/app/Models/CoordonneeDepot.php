<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Compte sur lequel une école verse son abonnement (Orange Money, Moov, banque).
 *
 * Réglage global éditable par la plateforme : c'est ColLyc qui décide où il
 * encaisse, et l'école doit lire des numéros à jour sans écrire au support.
 * L'ordre de la console devient l'ordre d'affichage, sans autre configuration.
 */
class CoordonneeDepot extends Model
{
    protected $table = 'coordonnees_depots';

    protected $fillable = [
        'label',
        'valeur',
        'ordre',
    ];

    /** Liste ordonnée telle que les écoles la reçoivent. */
    public function scopeOrdonnees(Builder $query): Builder
    {
        return $query->orderBy('ordre')->orderBy('id');
    }
}
