<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('alertes:ia')->dailyAt('07:00');

// J-7, J-1 puis le jour même de l'échéance : un seul passage quotidien,
// le décalage est porté par la date du frais, pas par une fréquence d'exécution.
Schedule::command('frais:rappels-echeances')->dailyAt('07:15');

// Rappel de fin d'essai avant 8h : une direction qui lit ses messages le matin
// a toute la journée pour commander un abonnement.
Schedule::command('abonnements:prevenir-fin-essai')->dailyAt('08:00');
