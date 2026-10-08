<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            EtablissementSeeder::class,
            AdminUserSeeder::class,
            DirecteurDemoSeeder::class,
            NiveauSerieSeeder::class,
            MatiereSeeder::class,
            AnneeScolaireSeeder::class,
            JourFerieSeeder::class,
            PeriodeNonCoursSeeder::class,
            PopulationInitialeSeeder::class,
        ]);
    }
}
