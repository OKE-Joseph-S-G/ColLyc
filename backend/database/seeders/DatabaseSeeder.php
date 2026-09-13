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
            NiveauSerieSeeder::class,
            MatiereSeeder::class,
            AnneeScolaireSeeder::class,
        ]);
    }
}
