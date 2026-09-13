<?php

namespace Database\Seeders;

use App\Models\Matiere;
use App\Models\Niveau;
use Illuminate\Database\Seeder;

class MatiereSeeder extends Seeder
{
    /**
     * Matières officielles + coefficients par niveau (système béninois).
     * Format: [code_matiere => [coefficient, nb_interros, nb_devoirs]]
     */
    public function run(): void
    {
        $matieres = [
            ['code' => 'FRANCAIS', 'nom' => 'Français', 'abreviation' => 'Fr.'],
            ['code' => 'ANGLAIS', 'nom' => 'Anglais (LV1)', 'abreviation' => 'Ang.'],
            ['code' => 'ESPAGNOL', 'nom' => 'Espagnol (LV2)', 'abreviation' => 'Esp.'],
            ['code' => 'ALLEMAND', 'nom' => 'Allemand (LV2)', 'abreviation' => 'All.'],
            ['code' => 'MATHS', 'nom' => 'Mathématiques', 'abreviation' => 'Maths'],
            ['code' => 'PCT', 'nom' => 'Physique-Chimie-Technologie', 'abreviation' => 'PCT'],
            ['code' => 'SVT', 'nom' => 'Sciences de la Vie et de la Terre', 'abreviation' => 'SVT'],
            ['code' => 'HG', 'nom' => 'Histoire-Géographie', 'abreviation' => 'HG'],
            ['code' => 'ECM', 'nom' => 'Éducation Civique et Morale', 'abreviation' => 'ECM'],
            ['code' => 'EPS', 'nom' => 'Éducation Physique et Sportive', 'abreviation' => 'EPS'],
            ['code' => 'CONDUITE', 'nom' => 'Conduite', 'abreviation' => 'Cond.', 'conduite' => true],
        ];

        foreach ($matieres as $matiere) {
            Matiere::updateOrCreate(
                ['code' => $matiere['code']],
                [
                    'nom' => $matiere['nom'],
                    'abreviation' => $matiere['abreviation'],
                    'est_conduite' => $matiere['conduite'] ?? false,
                ],
            );
        }

        $programme = [

            // Cycle d'observation : total = 11 avec la Conduite
            '6eme' => [
                'FRANCAIS' => [2, 2, 2],
                'ANGLAIS' => [1, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [1, 2, 2],
                'PCT' => [1, 2, 1],
                'SVT' => [1, 2, 1],
                'HG' => [1, 2, 1],
                'ECM' => [1, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],
            '5eme' => [
                'FRANCAIS' => [2, 2, 2],
                'ANGLAIS' => [1, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [1, 2, 2],
                'PCT' => [1, 2, 1],
                'SVT' => [1, 2, 1],
                'HG' => [1, 2, 1],
                'ECM' => [1, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],

            // Cycle d'orientation : total = 20 avec la Conduite
            '4eme' => [
                'FRANCAIS' => [3, 2, 2],
                'ANGLAIS' => [2, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [3, 2, 2],
                'PCT' => [3, 2, 2],
                'SVT' => [2, 2, 1],
                'HG' => [2, 2, 1],
                'ECM' => [2, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],
            '3eme' => [
                'FRANCAIS' => [3, 2, 2],
                'ANGLAIS' => [2, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [3, 2, 2],
                'PCT' => [3, 2, 2],
                'SVT' => [2, 2, 1],
                'HG' => [2, 2, 1],
                'ECM' => [2, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],

            // Second cycle — programme de base commun (coefficients affinés selon la série à la création des classes)
            '2nde' => [
                'FRANCAIS' => [3, 2, 2],
                'ANGLAIS' => [2, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [4, 2, 2],
                'PCT' => [4, 2, 2],
                'SVT' => [3, 2, 1],
                'HG' => [2, 2, 1],
                'ECM' => [1, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],
            '1ere' => [
                'FRANCAIS' => [3, 2, 2],
                'ANGLAIS' => [2, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [4, 2, 2],
                'PCT' => [4, 2, 2],
                'SVT' => [3, 2, 1],
                'HG' => [2, 2, 1],
                'ECM' => [1, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],
            'term' => [
                'FRANCAIS' => [3, 2, 2],
                'ANGLAIS' => [2, 2, 2],
                'ESPAGNOL' => [1, 2, 1],
                'ALLEMAND' => [1, 2, 1],
                'MATHS' => [4, 2, 2],
                'PCT' => [4, 2, 2],
                'SVT' => [3, 2, 1],
                'HG' => [2, 2, 1],
                'ECM' => [1, 2, 1],
                'EPS' => [1, 1, 1],
                'CONDUITE' => [1, 0, 0],
            ],
        ];

        foreach ($programme as $niveauCode => $lignes) {
            $niveau = Niveau::where('code', $niveauCode)->firstOrFail();

            foreach ($lignes as $codeMatiere => [$coefficient, $nbInterros, $nbDevoirs]) {
                $matiereId = Matiere::where('code', $codeMatiere)->value('id');

                $niveau->matieres()->syncWithoutDetaching([
                    $matiereId => [
                        'coefficient' => $coefficient,
                        'nb_interros_prevus' => $nbInterros,
                        'nb_devoirs_prevus' => $nbDevoirs,
                    ],
                ]);
            }
        }
    }
}
