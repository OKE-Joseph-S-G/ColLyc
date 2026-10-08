<?php

namespace App\Console\Commands;

use App\Services\RappelsEcheanceService;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('frais:rappels-echeances {--date= : Date de référence (AAAA-MM-JJ), aujourd\'hui par défaut}')]
#[Description('Envoie les rappels J-7, J-1 et jour J des échéances de frais aux tuteurs des élèves concernés.')]
class RappelsEcheancesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RappelsEcheanceService $service): int
    {
        try {
            $date = filled($this->option('date'))
                ? Carbon::parse((string) $this->option('date'))
                : today();
        } catch (\Throwable) {
            $this->error('Date invalide : attendu AAAA-MM-JJ.');

            return self::FAILURE;
        }

        $resultat = $service->rappeler($date);

        $this->info(sprintf(
            'Rappels d\'échéances du %s : %d dû(s), %d envoyé(s), %d déjà partis.',
            $date->format('d/m/Y'),
            $resultat['dues'],
            $resultat['traitees'],
            $resultat['deja_faites'],
        ));

        return self::SUCCESS;
    }
}
