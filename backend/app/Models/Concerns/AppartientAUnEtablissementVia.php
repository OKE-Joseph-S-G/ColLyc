<?php

namespace App\Models\Concerns;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Scopes\PerimetreEtablissementVia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Appartenance à un établissement pour une table qui ne le porte pas.
 *
 * Une note n'a pas de colonne `etablissement_id` : elle appartient à l'école de
 * son élève, reached par son inscription. Le modèle déclare ce chemin une fois,
 * et le cloisonnement s'applique automatiquement à toutes ses lectures.
 *
 * Chaque étape s'écrit du modèle vers son ancre :
 *
 *     Notes::via(Eleve::class, 'eleve_id')                        // notes.eleve_id
 *     Bulletin::viaInscription(Eleve::class)                      // bulletins.inscription_id → inscriptions.eleve_id
 *
 * Les chemins se composent : déclarer `Bulletin` via `Eleve` restreint
 * automatiquement `Inscription`, puis `Eleve`.
 */
trait AppartientAUnEtablissementVia
{
    public static function bootAppartientAUnEtablissementVia(): void
    {
        static::addGlobalScope(new PerimetreEtablissementVia);
    }

    /**
     * Chemin du modèle vers son ancre, de la table la plus proche à la plus
     * lointaine. Chaque étape est le couple [colonne locale, modèle ancêtre].
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return [];
    }

    /** Le modèle appartient à l'école de ses enregistrements `colonne`. */
    protected static function via(string $colonne, string $ancetre): array
    {
        return [[$colonne, $ancetre]];
    }

    /** Le modèle appartient à l'école de l'inscription `colonne`, puis de l'élève. */
    protected static function viaInscription(string $colonne): array
    {
        return [[$colonne, Inscription::class], ['eleve_id', Eleve::class]];
    }

    /** Le modèle appartient à l'école de la classe `colonne`. */
    protected static function viaClasse(string $colonne): array
    {
        return [[$colonne, Classe::class]];
    }

    /** Le modèle appartient à l'école de l'année `colonne`. */
    protected static function viaAnnee(string $colonne): array
    {
        return [[$colonne, AnneeScolaire::class]];
    }

    /** Échappe au chemin d'établissement (traitements globaux, admin plateforme). */
    public static function scopeSansPerimetreVia(Builder $query): Builder
    {
        return $query->withoutGlobalScope(PerimetreEtablissementVia::class);
    }
}
