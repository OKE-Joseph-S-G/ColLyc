<?php

namespace Database\Factories;

use App\Enums\TypeEtablissement;
use App\Models\Etablissement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Etablissement>
 */
class EtablissementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nom' => 'CEG '.$this->faker->city(),
            'code' => strtoupper($this->faker->unique()->lexify('CEG-????')),
            'type' => TypeEtablissement::Public,
            'ville' => $this->faker->city(),
        ];
    }

    /**
     * Établissement commun à tous les enregistrements d'un même scénario.
     *
     * Les autres factories l'utilisent par défaut. Sans cela, chaque
     * `Classe::factory()` ou `Enseignant::factory()` créerait son propre
     * collège, et un professeur ne verrait plus « sa » classe : le périmètre
     * d'établissement les séparerait. Un scénario qui manipule plusieurs
     * collèges passe alors `etablissement_id` explicitement.
     *
     * La résolution n'est pas mémorisée en statique : `RefreshDatabase` annule
     * le scénario en fin de test, un identifiant mémorisé pointerait alors vers
     * une ligne disparue. On relit donc la base, qui est vide après annulation.
     */
    public static function etablissementDuScenario(): Etablissement
    {
        return Etablissement::query()->first() ?? static::new()->create();
    }
}
