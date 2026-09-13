<?php

namespace Database\Seeders;

use App\Enums\StatutInscription;
use App\Enums\TypeEvaluation;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Etablissement;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Serie;
use App\Models\Trimestre;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoScolariteSeeder extends Seeder
{
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        DB::table('notes')->truncate();
        DB::table('evaluations')->truncate();
        DB::table('inscriptions')->truncate();
        DB::table('eleves')->truncate();
        DB::table('classe_matieres')->truncate();
        DB::table('matieres')->truncate();
        DB::table('classes')->truncate();
        DB::table('series')->truncate();
        DB::table('niveaux')->truncate();
        DB::table('trimestres')->truncate();
        DB::table('annee_scolaires')->truncate();
        DB::table('etablissements')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        $etab = Etablissement::firstOrCreate([
            'code' => 'LEB01',
        ], [
            'nom' => 'Lycée d\'Excellence du Bénin',
            'ville' => 'Cotonou',
            'email' => 'contact@leb.bj',
        ]);

        $annee = AnneeScolaire::create([
            'libelle' => '2026-2027',
            'date_debut' => '2026-09-15',
            'date_fin' => '2027-06-30',
        ]);

        $trimestre = Trimestre::create([
            'annee_scolaire_id' => $annee->id,
            'numero' => 1,
            'date_debut' => '2026-09-15',
            'date_fin' => '2026-12-20',
            'actif' => true,
        ]);

        Trimestre::create([
            'annee_scolaire_id' => $annee->id,
            'numero' => 2,
            'date_debut' => '2027-01-05',
            'date_fin' => '2027-03-30',
            'actif' => false,
        ]);

        Trimestre::create([
            'annee_scolaire_id' => $annee->id,
            'numero' => 3,
            'date_debut' => '2027-04-10',
            'date_fin' => '2027-06-30',
            'actif' => false,
        ]);

        $niveauxData = ['6ème' => '6E', '5ème' => '5E', '4ème' => '4E', '3ème' => '3E', '2nde' => '2ND', '1ère' => '1ERE', 'Tle' => 'TLE'];
        $niveaux = [];
        $cycle = 'premier';
        $ordre = 1;
        foreach ($niveauxData as $niv => $code) {
            if ($code === '2ND') {
                $cycle = 'second';
            }
            $niveaux[$niv] = Niveau::create(['code' => $code, 'nom' => $niv, 'cycle' => $cycle, 'ordre' => $ordre++]);
        }

        $seriesData = ['A', 'B', 'C', 'D', 'G1', 'G2'];
        $series = [];
        foreach ($seriesData as $ser) {
            $series[$ser] = Serie::create(['code' => $ser, 'nom' => $ser]);
        }

        $matieresData = [
            'Mathématiques' => 'MATH',
            'Physique-Chimie' => 'PCT',
            'SVT' => 'SVT',
            'Français' => 'FRA',
            'Anglais' => 'ANG',
            'Histoire-Géo' => 'HG',
            'Philosophie' => 'PHILO',
            'EPS' => 'EPS',
        ];
        $matieres = [];
        foreach ($matieresData as $mat => $code) {
            $matieres[$mat] = Matiere::create(['code' => $code, 'nom' => $mat, 'abreviation' => substr($mat, 0, 3)]);
        }

        $classesConfig = [
            ['nom' => '6ème A', 'niveau' => '6ème', 'serie' => null, 'eleves' => 25],
            ['nom' => '5ème B', 'niveau' => '5ème', 'serie' => null, 'eleves' => 28],
            ['nom' => '4ème A', 'niveau' => '4ème', 'serie' => null, 'eleves' => 30],
            ['nom' => '3ème A', 'niveau' => '3ème', 'serie' => null, 'eleves' => 22],
            ['nom' => '2nde C', 'niveau' => '2nde', 'serie' => 'C', 'eleves' => 20],
            ['nom' => '1ère D', 'niveau' => '1ère', 'serie' => 'D', 'eleves' => 25],
            ['nom' => 'Tle D', 'niveau' => 'Tle', 'serie' => 'D', 'eleves' => 24],
        ];

        $faker = Factory::create('fr_FR');

        foreach ($classesConfig as $conf) {
            $classe = Classe::create([
                'nom' => $conf['nom'],
                'niveau_id' => $niveaux[$conf['niveau']]->id,
                'serie_id' => $conf['serie'] ? $series[$conf['serie']]->id : null,
                'etablissement_id' => $etab->id,
                'annee_scolaire_id' => $annee->id,
                'effectif_max' => 40,
            ]);

            // Add Matieres with Coeffs
            $classeMatieres = [];
            foreach ($matieres as $nomMat => $matObj) {
                // Skip Philo for College
                if ($nomMat === 'Philosophie' && in_array($conf['niveau'], ['6ème', '5ème', '4ème', '3ème'])) {
                    continue;
                }

                $coef = 2;
                if ($conf['serie'] === 'C' && in_array($nomMat, ['Mathématiques', 'Physique-Chimie'])) {
                    $coef = 5;
                }
                if ($conf['serie'] === 'D' && in_array($nomMat, ['Mathématiques', 'SVT', 'Physique-Chimie'])) {
                    $coef = 4;
                }
                if (in_array($conf['niveau'], ['6ème', '5ème', '4ème', '3ème']) && in_array($nomMat, ['Mathématiques', 'Français'])) {
                    $coef = 3;
                }

                $classeMatieres[] = ClasseMatiere::create([
                    'classe_id' => $classe->id,
                    'matiere_id' => $matObj->id,
                    'coefficient' => $coef,
                    'nb_interros_prevus' => 2,
                    'nb_devoirs_prevus' => 1,
                ]);
            }

            // Create Eleves and Inscriptions
            for ($i = 0; $i < $conf['eleves']; $i++) {
                $eleve = Eleve::create([
                    'matricule' => $annee->id.str_pad($classe->id, 2, '0', STR_PAD_LEFT).str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'nom' => $faker->lastName(),
                    'prenoms' => $faker->firstName(),
                    'sexe' => $faker->randomElement(['M', 'F']),
                    'date_naissance' => clone $faker->dateTimeBetween('-18 years', '-10 years'),
                    'lieu_naissance' => 'Cotonou',
                ]);

                $inscription = Inscription::create([
                    'eleve_id' => $eleve->id,
                    'classe_id' => $classe->id,
                    'annee_scolaire_id' => $annee->id,
                    'date_inscription' => '2026-09-01',
                    'statut' => StatutInscription::Actif,
                ]);

                // Create Notes for this Eleve
                foreach ($classeMatieres as $cm) {
                    // Eval Interro
                    $evalInterro = Evaluation::firstOrCreate([
                        'classe_matiere_id' => $cm->id,
                        'trimestre_id' => $trimestre->id,
                        'type' => TypeEvaluation::Interrogation,
                        'numero' => 1,
                    ], [
                        'date_evaluation' => '2026-10-15',
                        'note_max' => 20,
                    ]);

                    // Eval Devoir
                    $evalDevoir = Evaluation::firstOrCreate([
                        'classe_matiere_id' => $cm->id,
                        'trimestre_id' => $trimestre->id,
                        'type' => TypeEvaluation::Devoir,
                        'numero' => 1,
                    ], [
                        'date_evaluation' => '2026-11-20',
                        'note_max' => 20,
                    ]);

                    // Random notes with some logic
                    $baseLevel = $faker->randomFloat(1, 7, 16);

                    Note::create([
                        'evaluation_id' => $evalInterro->id,
                        'inscription_id' => $inscription->id,
                        'valeur' => min(20, max(0, $baseLevel + $faker->randomFloat(1, -2, 2))),
                        'absent' => false,
                    ]);

                    Note::create([
                        'evaluation_id' => $evalDevoir->id,
                        'inscription_id' => $inscription->id,
                        'valeur' => min(20, max(0, $baseLevel + $faker->randomFloat(1, -3, 3))),
                        'absent' => false,
                    ]);
                }
            }
        }
    }
}
