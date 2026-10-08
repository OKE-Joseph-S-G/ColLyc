<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Compte de direction de l'école de démonstration.
 *
 * La population initiale (PopulationInitialeSeeder) ne sème que des enseignants
 * et des parents : sans ce compte, personne ne peut se connecter « côté école »
 * pour montrer la gestion (élèves, notes, bulletins, scolarité). C'est un compte
 * de démonstration, sur l'établissement COL-DJAS26, pas l'administration ColLyc.
 *
 * Idempotent : updateOrCreate sur l'email.
 */
class DirecteurDemoSeeder extends Seeder
{
    public const EMAIL = 'directeur@cegdjassin.bj';

    public const MOT_DE_PASSE = 'password';

    public function run(): void
    {
        $etablissement = Etablissement::query()->where('code', 'COL-DJAS26')->first()
            ?? Etablissement::query()->first();

        if ($etablissement === null) {
            $this->command?->error("Aucun établissement trouvé. Lancez d'abord EtablissementSeeder.");

            return;
        }

        User::query()->updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'Direction CEG Djassin',
                'password' => self::MOT_DE_PASSE,
                'role' => Role::Directeur,
                'telephone' => '+229 97 00 00 00',
                'etablissement_id' => $etablissement->getKey(),
                'doit_changer_mot_de_passe' => false,
            ],
        );

        $this->command?->info(sprintf(
            'Directeur %s : %s / %s',
            $etablissement->nom,
            self::EMAIL,
            self::MOT_DE_PASSE,
        ));
    }
}
