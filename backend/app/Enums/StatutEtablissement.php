<?php

namespace App\Enums;

/**
 * Cycle de vie d'un établissement client chez ColLyc.
 *
 * Un statut n'est pas une étiquette : c'est une décision sur ce que l'école peut
 * faire de ses données. Bloque et Suspendu signifient la même chose pour
 * l'API (plus aucune écriture), mais pas la même chose pour le client : le
 * blocage faute de paiement se régularise en quelques jours, une suspension
 * relève d'un dossier à instruire. Les garder distincts évite d'annoncer un
 * retard de paiement à une école dont le service a été suspendu pour un
 * autre motif.
 *
 * EnAttente est le statut d'entrée : un collège tout juste créé existe et
 * fonctionne, ColLyc n'a pas encore vérifié son existence légale. Lui retirer
 * l'écriture serait punir l'école avant même de l'avoir rencontrée.
 */
enum StatutEtablissement: string
{
    case EnAttente = 'en_attente';
    case Actif = 'actif';
    case Bloque = 'bloque';
    case Suspendu = 'suspendu';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente de validation',
            self::Actif => 'Actif',
            self::Bloque => 'Bloqué (paiement)',
            self::Suspendu => 'Suspendu',
        };
    }

    /**
     * L'établissement peut-il modifier ses données ?
     *
     * Bloque et Suspendu gardent la lecture : une école coupée de son logiciel
     * de gestion n'a rien à y faire, mais elle doit pouvoir exporter ses
     * archives et chercher qui la reprend.
     */
    public function autoriseEcriture(): bool
    {
        return match ($this) {
            self::EnAttente, self::Actif => true,
            self::Bloque, self::Suspendu => false,
        };
    }

    /**
     * Raison expliquée au client quand l'écriture est refusée.
     *
     * @return array{code?: string, message?: string}
     */
    public function refusEcriture(): array
    {
        return match ($this) {
            self::Bloque => [
                'code' => 'abonnement_bloque',
                'message' => 'Votre abonnement est bloqué pour paiement en attente. '
                    .'Vos données restent consultables et exportables, et la reprise des saisies '
                    .'est immédiate dès régularisation.',
            ],
            self::Suspendu => [
                'code' => 'abonnement_suspendu',
                'message' => 'Votre établissement est suspendu. Consultation et export de vos '
                    .'archives restent possibles ; contactez ColLyc pour régulariser votre situation.',
            ],
            self::EnAttente, self::Actif => [],
        };
    }

    /**
     * Passages d'état autorisés depuis celui-ci.
     *
     * Le cycle suit la facturation : on entre en attente, on devient actif quand
     * l'essai est validé, on se bloque faute de paiement, et toute suspension
     * se lève par une activation explicite. Aucune transition n'est déduite du
     * seul nouveau statut : elle est vérifiée à chaque changement, sinon un
     * établissement bloqué pourrait revenir en attente et recommencer un
     * essai gratuit.
     *
     * @return list<self>
     */
    public function transitionsPossibles(): array
    {
        return match ($this) {
            self::EnAttente => [self::Actif, self::Bloque, self::Suspendu],
            self::Actif => [self::Bloque, self::Suspendu],
            self::Bloque => [self::Actif, self::Suspendu],
            self::Suspendu => [self::Actif, self::Bloque],
        };
    }

    public function transitionAutorisee(self $vers): bool
    {
        return in_array($vers, $this->transitionsPossibles(), true);
    }
}
