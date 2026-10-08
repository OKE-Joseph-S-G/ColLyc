<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Crée l'unique compte d'administration du système.
 *
 * C'est le SEUL compte utilisateur semé automatiquement : les enseignants et les
 * parents sont produits par le seeder de population
 * (PopulationInitialeSeeder), et les élèves n'ont volontairement pas de compte
 * de connexion (téléphones interdits en établissement ; le parent est le
 * destinataire légal des résultats).
 *
 * Idempotent : updateOrCreate sur l'email.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@collyc.bj'],
            [
                'name' => 'Administrateur Système',
                'password' => 'password', // hashé par le cast du modèle
                'role' => Role::SuperAdmin,
                'telephone' => '+229 96 00 00 00',
                'doit_changer_mot_de_passe' => false,
            ],
        );
    }
}
