<?php

namespace Database\Seeders;

use App\Enums\Cycle;
use App\Models\Niveau;
use App\Models\Serie;
use Illuminate\Database\Seeder;

class NiveauSerieSeeder extends Seeder
{
    public function run(): void
    {
        $niveaux = [
            ['code' => '6eme', 'nom' => '6ème', 'cycle' => Cycle::Premier, 'ordre' => 1],
            ['code' => '5eme', 'nom' => '5ème', 'cycle' => Cycle::Premier, 'ordre' => 2],
            ['code' => '4eme', 'nom' => '4ème', 'cycle' => Cycle::Premier, 'ordre' => 3],
            ['code' => '3eme', 'nom' => '3ème', 'cycle' => Cycle::Premier, 'ordre' => 4],
            ['code' => '2nde', 'nom' => '2nde', 'cycle' => Cycle::Second, 'ordre' => 5],
            ['code' => '1ere', 'nom' => '1ère', 'cycle' => Cycle::Second, 'ordre' => 6],
            ['code' => 'term', 'nom' => 'Terminale', 'cycle' => Cycle::Second, 'ordre' => 7],
        ];

        foreach ($niveaux as $niveau) {
            Niveau::updateOrCreate(
                ['code' => $niveau['code']],
                ['nom' => $niveau['nom'], 'cycle' => $niveau['cycle'], 'ordre' => $niveau['ordre']],
            );
        }

        $series = [
            ['code' => 'A1', 'nom' => 'Lettres — Langues', 'general' => true, 'dominante' => 'Lettres et Langues'],
            ['code' => 'A2', 'nom' => 'Lettres — Sciences Humaines', 'general' => true, 'dominante' => 'Lettres et Sciences Humaines'],
            ['code' => 'B', 'nom' => 'Sciences Sociales', 'general' => true, 'dominante' => 'Lettres + Économie'],
            ['code' => 'C', 'nom' => 'Sciences et Techniques', 'general' => true, 'dominante' => 'Maths-Physique'],
            ['code' => 'D', 'nom' => 'Biologie — Géologie', 'general' => true, 'dominante' => 'Biologie-Géologie'],
            ['code' => 'E', 'nom' => 'Mathématiques et Techniques', 'general' => false, 'dominante' => 'Mathématiques et Techniques'],
            ['code' => 'F1', 'nom' => 'Construction Mécanique', 'general' => false, 'dominante' => 'Construction Mécanique'],
            ['code' => 'F2', 'nom' => 'Électronique', 'general' => false, 'dominante' => 'Électronique'],
            ['code' => 'F3', 'nom' => 'Électrotechnique', 'general' => false, 'dominante' => 'Électrotechnique'],
            ['code' => 'F4', 'nom' => 'Génie Civil', 'general' => false, 'dominante' => 'Génie Civil'],
            ['code' => 'G1', 'nom' => 'Techniques Administratives', 'general' => false, 'dominante' => 'Techniques Administratives'],
            ['code' => 'G2', 'nom' => 'Techniques Quantitatives de Gestion', 'general' => false, 'dominante' => 'Gestion'],
            ['code' => 'G3', 'nom' => 'Techniques Commerciales', 'general' => false, 'dominante' => 'Commerce'],
        ];

        foreach ($series as $serie) {
            Serie::updateOrCreate(
                ['code' => $serie['code']],
                [
                    'nom' => $serie['nom'],
                    'enseignement_general' => $serie['general'],
                    'dominante' => $serie['dominante'],
                ],
            );
        }
    }
}
