<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Vérifie qu'un identifiant appartient bien au périmètre de l'appelant.
 *
 * `exists:eleves,id` interroge la base par SQL brut : le scope
 * d'établissement ne s'y applique pas. Pour une école, la règle revient donc à
 * demander « cette ligne existe-t-elle quelque part », et elle répond sur des
 * données qui ne la concernent pas.
 *
 * Deux conséquences, et la première suffit à rompre le cloisonnement :
 *
 *  - elle sert d'oracle d'existence. Un élève d'une autre école renvoie «
 *    existant » là où le sien renvoie « inconnu » : la seule différence entre
 *    deux réponses suffit à recenser les élèves des collèges concurrents, sans
 *    jamais avoir eu accès à leurs noms. C'est exactement ce que l'usage du 404
 *    plutôt que du 403 cherche à empêcher ;
 *  - elle laisse passer l'écriture. Un `trimestre_id` étranger est accepté puis
 *    enregistré, et la ligne devient une orpheline que son auteur ne peut même
 *    plus relire.
 *
 * En passant par le modèle, la règle hérite du comportement des scopes déjà en
 * place : périmètre de l'école pour un compte d'école, toutes les écoles pour
 * l'administration plateforme, aucun filtre en console. Elle n'introduit donc
 * aucune politique de sécurité parallèle à celle des lectures.
 *
 * Réservée aux tables qui appartiennent à un établissement. Le référentiel
 * partagé (matières, niveaux, séries) reste en `exists:` : ces lignes sont
 * volontairement communes à tous les collèges.
 */
final class ExisteDansLePerimetre implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     * @param  string|null  $libelle  Nom de la ressource, pour un message nommé
     *                                (« Le trimestre sélectionné est introuvable. »).
     * @param  string  $article  Article du message, à adapter au genre du libellé.
     */
    public function __construct(
        private readonly string $model,
        private readonly ?string $libelle = null,
        private readonly string $article = 'Le',
    ) {}

    /**
     * @param  Closure(string): void  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($this->model::query()->whereKey($value)->exists()) {
            return;
        }

        if ($this->libelle === null) {
            $fail('Le champ '.$attribute.' est introuvable.');

            return;
        }

        // « L'enseignant… » : l'article élidé ne prend pas d'espace.
        $article = str_ends_with($this->article, "'")
            ? $this->article
            : $this->article.' ';

        $fail($article.$this->libelle.' sélectionné est introuvable.');
    }
}
