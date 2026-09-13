<?php

namespace App\Console\Commands;

use App\Services\AlertesIaService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('alertes:ia')]
#[Description('Détecte les élèves à risque et envoie automatiquement les alertes IA aux tuteurs.')]
class AlertesIaCommand extends Command
{
    public function handle(AlertesIaService $service): int
    {
        $resultat = $service->analyser();

        $this->info(sprintf(
            'Alertes IA : %d détectée(s), %d envoyée(s), %d ignorée(s).',
            $resultat['detectees'],
            $resultat['envoyees'],
            $resultat['ignorees'],
        ));

        return self::SUCCESS;
    }
}
