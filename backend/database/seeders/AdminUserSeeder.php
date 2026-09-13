<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\TuteurCompteService;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'gbesekjosoke2006@gmail.com'],
            [
                'name' => 'Directeur ColLyc',
                'password' => 'password', // Le mot de passe sera hashé par le modèle (Cast)
                'role' => Role::Directeur,
                'telephone' => '+229 90 00 00 00',
            ],
        );

        User::updateOrCreate(
            ['email' => Enseignant::proposerEmail('TCHABI', 'Emile')],
            [
                'name' => 'Professeur TCHABI',
                'password' => 'password',
                'role' => Role::Enseignant,
                'telephone' => '+229 91 11 11 11',
            ],
        );

        $parent = User::updateOrCreate(
            ['email' => 'parent@gmail.com'],
            [
                'name' => 'Parent DOSSOU',
                'password' => 'password',
                'role' => Role::Parent,
                'telephone' => '+229 97 00 00 00',
            ],
        );

        // Démo : on lie deux élèves au compte parent pour tester l'espace parents multi-enfants.
        $eleves = Eleve::query()->orderByDesc('id')->take(2)->get();

        foreach ($eleves as $eleve) {
            $eleve->update([
                'tuteur_email' => 'parent@gmail.com',
                'tuteur_telephone' => '+229 92 22 22 22',
            ]);

            app(TuteurCompteService::class)->assurerCompteTuteur($eleve->refresh());
        }
    }
}
