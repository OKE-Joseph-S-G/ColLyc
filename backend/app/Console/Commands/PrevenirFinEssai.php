<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Models\Etablissement;
use App\Notifications\CollycNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Prévient les écoles dont l'essai approche de la fin.
 *
 * L'essai est une promesse commerciale : « 30 jours ». Une promesse non
 * rappelée devient, pour l'école, une coupure de service brutale la première
 * semaine de cours — et pour ColLyc, un appel client et un remboursement.
 *
 * Le rappel part une seule fois par essai, marqué dans la base : sans cette
 * trace, une commande quotidienne enverrait le même message sept fois, et une
 * école qui reçoit sept rappels pour un essai de trente jours cesse de lire les
 * suivants.
 */
final class PrevenirFinEssai extends Command
{
    /**
     * Comptes avertis de l'échéance : ceux qui décident de l'abonnement.
     *
     * L'enseignant n'en fait pas partie — il n'a rien à décider, et sept rappels
     * par semaine pendant toute la durée d'un essai le rendraient sourd à ceux
     * qui comptent. Le comptable, lui, perd l'encaissement à l'échéance : il
     * doit l'apprendre avant de se heurter au refus, pas après.
     *
     * @var list<string>
     */
    private const ROLES_PREVENUS = [Role::Directeur->value, Role::Censeur->value, Role::Comptable->value];

    protected $signature = 'abonnements:prevenir-fin-essai {--jours=7 : Nombre de jours avant l\'échéance pour prévenir}';

    protected $description = 'Prévient la direction des écoles dont l\'essai approche de son échéance';

    public function handle(): int
    {
        $jours = (int) $this->option('jours');
        $prevenus = 0;

        // `etablissements` n'est pas une donnée d'école : la commande doit voir
        // toutes les écoles en essai, pas seulement celle de la session courante.
        Etablissement::query()
            ->where('statut', StatutEtablissement::EnAttente->value)
            ->whereNotNull('essai_jusqua')
            ->whereNull('essai_rapele_le')
            ->whereDate('essai_jusqua', '>', now()->toDateString())
            ->whereDate('essai_jusqua', '<=', now()->addDays($jours)->toDateString())
            ->with('users')
            ->chunkById(100, function ($ecoles) use (&$prevenus): void {
                foreach ($ecoles as $ecole) {
                    $restant = $ecole->joursEssaiRestants();

                    // Seuls les comptes qui portent la décision de l'école sont
                    // prévenus. Un parent ou un élève n'a pas souscrit d'abonnement :
                    // lui annoncer que « votre espace passe en lecture seule » serait
                    // à la fois faux et alarmant, puisque son accès ne change pas.
                    $destinataires = $ecole->users()
                        ->whereIn('role', self::ROLES_PREVENUS)
                        ->whereNotNull('email')
                        ->get();

                    if ($destinataires->isEmpty()) {
                        continue;
                    }

                    Notification::send($destinataires, new CollycNotification(
                        titre: "Votre essai ColLyc se termine dans {$restant} jours",
                        message: $restant === 1
                            ? 'Demain, votre espace passe en lecture seule : vos données restent consultables, mais plus aucune saisie n\'est enregistrée. Choisissez un abonnement pour continuer.'
                            : sprintf(
                                'Dans %d jours, votre espace passera en lecture seule : vos données resteront consultables, mais aucune nouvelle saisie ne sera enregistrée. Un abonnement vous rend la main immédiatement.',
                                $restant,
                            ),
                        icone: 'clock',
                        type: 'alerte',
                        details: [
                            'Échéance' => (string) $ecole->essai_jusqua?->toDateString(),
                            'Élèves inscrits' => (string) $ecole->elevesActifs(),
                        ],
                    ));

                    // Marqué même si l'envoi a échoué : mieux vaut un rappel
                    // raté qu'un rappel répété sept fois dans la même journée. Le
                    // passage en lecture seule, lui, ne dépend pas de ce message
                    // mais du middleware.
                    $ecole->essai_rapele_le = now()->toDateString();
                    $ecole->saveQuietly();

                    $prevenus++;
                }
            });

        $this->info("{$prevenus} école(s) prévenue(s).");

        return self::SUCCESS;
    }
}
