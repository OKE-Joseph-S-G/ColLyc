<?php

namespace Tests;

use App\Services\ContexteEtablissement;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Une requête portant un jeton repart sans identité mémorisée.
     *
     * Illuminate\Auth\RequestGuard::user() conserve l'utilisateur qu'il a résolu
     * la première fois. Sur un vrai serveur, une requête vit le temps d'une
     * instance de garde ; dans un test, la même instance sert à toutes les
     * requêtes de la méthode. La première identité rencontrée reste donc collée
     * aux requêtes suivantes : un test qui inscrit un élève en tant que directeur
     * puis interroge l'espace parent avec le jeton du parent se voit répondre
     * comme si ce jeton appartenait toujours au directeur, et échoue sur une
     * confusion d'identité qui n'existe pas en production.
     *
     * Seules les requêtes porteuses d'un jeton sont concernées : les tests qui
     * s'appuient sur actingAs() installent leur utilisateur dans la garde de
     * session, dont la durée de vie dans le test est justement ce qu'ils présument.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $reponse = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

        if (isset($this->defaultHeaders['Authorization'])) {
            $this->app->make('auth')->forgetGuards();
            ContexteEtablissement::oublierResolution();
        }

        return $reponse;
    }
}
