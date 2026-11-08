<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * La vitrine présente la grille tarifaire avant toute authentification.
 *
 * Ces valeurs sont la promesse faite au visiteur : elles doivent rester celles
 * de `PlanColLyc`, sans qu'une copie figée dans le frontend puisse diverger.
 */
class OffresPubliquesTest extends TestCase
{
    public function test_la_grille_tarifaire_est_lisible_sans_compte(): void
    {
        $this->getJson('/api/v1/offres')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.value', 'decouverte')
            ->assertJsonPath('data.0.plafond_eleves', 60)
            ->assertJsonPath('data.0.prix_mensuel_fcfa', 0)
            ->assertJsonPath('data.1.value', 'standard')
            ->assertJsonPath('data.1.plafond_eleves', 150)
            ->assertJsonPath('data.1.prix_mensuel_fcfa', 15_000)
            ->assertJsonPath('data.1.prix_annuel_fcfa', 153_000)
            ->assertJsonPath('data.2.value', 'pro')
            ->assertJsonPath('data.3.value', 'premium')
            ->assertJsonPath('data.3.plafond_eleves', 1_000)
            ->assertJsonPath('data.4.value', 'sur_mesure')
            ->assertJsonPath('data.4.plafond_eleves', null)
            ->assertJsonPath('data.4.prix_mensuel_fcfa', null)
            ->assertJsonPath('essai.duree_jours', 30)
            ->assertJsonPath('essai.plafond_eleves', 200);
    }
}
