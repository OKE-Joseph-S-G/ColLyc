<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnneeScolaire>
 */
class AnneeScolaireFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        self::$sequence++;

        // Le compteur est statique : plusieurs classes / inscriptions / frais
        // d'un même test consomment chacun une année. On avance jusqu'à un
        // libellé réellement libre, sinon la 6e année du process retomberait
        // sur « 2025-2026 » et entrerait en collision avec l'année officielle
        // seedée (contrainte d'unicité).
        do {
            $debut = 2020 + self::$sequence;
            self::$sequence++;
        } while (AnneeScolaire::query()->where('libelle', sprintf('%d-%d', $debut, $debut + 1))->exists());

        return [
            'libelle' => sprintf('%d-%d', $debut, $debut + 1),
            'date_debut' => sprintf('%d-09-15', $debut),
            'date_fin' => sprintf('%d-07-10', $debut + 1),
            'active' => false,
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
        ];
    }
}
