<?php

namespace Database\Seeders;

use App\Enums\PlanColLyc;
use App\Enums\StatutEtablissement;
use App\Enums\TypeEtablissement;
use App\Models\Etablissement;
use Illuminate\Database\Seeder;

class EtablissementSeeder extends Seeder
{
    public function run(): void
    {
        Etablissement::updateOrCreate(
            ['code' => 'COL-DJAS26'],
            [
                'nom' => 'CEG DJASSIN',
                'type' => TypeEtablissement::Public,
                'ville' => 'Porto-Novo',
                'adresse' => 'Quartier Djassin, Porto-Novo',
                'telephone' => '+229 21 30 00 00',
                'email' => 'contact@cegdjassin.bj',
                'devise' => 'Science — Travail — Discipline',

                // L'école de démonstration doit pouvoir faire tourner une année
                // entière sans buter sur son propre plafond : elle est Pro, et
                // active, pour que les boutons d'essai et de blocage ne
                // masquent pas le reste de la démonstration.
                'statut' => StatutEtablissement::Actif,
                'plan' => PlanColLyc::Pro,
            ],
        );
    }
}
