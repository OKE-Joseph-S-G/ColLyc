<?php

namespace Database\Factories;

use App\Enums\CategorieDepense;
use App\Models\Depense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Depense>
 */
class DepenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'etablissement_id' => EtablissementFactory::etablissementDuScenario()->id,
            'user_id' => null,
            'categorie' => CategorieDepense::Fournitures,
            'libelle' => 'Achat de fournitures',
            'montant' => 5000,
            'date_depense' => now()->toDateString(),
            'mode_paiement' => 'especes',
            'reference' => null,
        ];
    }
}
