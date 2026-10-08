<?php

namespace App\Console\Commands;

use App\Services\GenerateurEmploiDuTemps;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('edt:generer {--purge : Vide la grille existante avant de regénérer.}')]
#[Description('Prépare la grille hebdomadaire de toutes les classes (1 coef = 1 h, lundi à vendredi). Les classes restent non publiées.')]
class GenererEmploiDuTempsCommand extends Command
{
    public function handle(GenerateurEmploiDuTemps $generateur): int
    {
        $resultat = $generateur->generer(purge: (bool) $this->option('purge'));

        foreach ($resultat['conduites_affectees'] as $message) {
            $this->line('  • '.$message);
        }

        $this->table(
            ['Classe', 'Heures/sem.', 'Créneaux placés'],
            array_map(
                fn (array $ligne): array => [$ligne['nom'], $ligne['heures'], $ligne['creneaux']],
                $resultat['par_classe'],
            ),
        );

        $this->info(sprintf(
            'Grille générée : %d créneau(x) pour %d classe(s), %d h/%d h placées.',
            $resultat['creneaux_crees'],
            $resultat['classes'],
            $resultat['heures_placees'],
            $resultat['heures_demandees'],
        ));

        if ($resultat['non_places'] !== []) {
            $this->warn(sprintf('%d séance(s) non placée(s) :', count($resultat['non_places'])));

            foreach ($resultat['non_places'] as $message) {
                $this->warn('  - '.$message);
            }

            return self::FAILURE;
        }

        $this->line('Les classes restent NON PUBLIÉES : relisez la grille dans l\'interface, puis utilisez « Publier ».');

        return self::SUCCESS;
    }
}
