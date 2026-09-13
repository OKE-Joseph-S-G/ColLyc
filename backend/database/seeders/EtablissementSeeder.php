<?php

namespace Database\Seeders;

use App\Enums\TypeEtablissement;
use App\Models\Etablissement;
use Illuminate\Database\Seeder;

class EtablissementSeeder extends Seeder
{
    public function run(): void
    {
        Etablissement::updateOrCreate(
            ['code' => 'CEG-DEMO'],
            [
                'nom' => 'CEG École Démonstration',
                'type' => TypeEtablissement::Public,
                'ville' => 'Cotonou',
                'adresse' => 'Avenue Steinmetz, Cotonou',
                'telephone' => '+229 21 30 00 00',
                'email' => 'contact@cegdemo.bj',
                'devise' => 'Science — Travail — Discipline',
            ],
        );
    }
}
