<?php

namespace App\Enums;

/**
 * Événements Pulse envoyés par Chariow.
 *
 * On ne modélise que ce que ColLyc sait interpréter. Un Pulse dont l'événement
 * n'est pas listé ici est journalisé tel quel, mais ne change aucun abonnement :
 * deviner l'effet d'un événement inconnu reviendrait à laisser Chariow décider
 * du droit d'écriture d'une école.
 */
enum ChariowEvenement: string
{
    case VenteReussie = 'successful.sale';
    case LicenceEmise = 'license.issued';
    case LicenceActivee = 'license.activated';
    case LicenceExpiree = 'license.expired';
    case LicenceProcheEcheance = 'license.nearing_expiry';
    case LicenceRevoquee = 'license.revoked';

    public function label(): string
    {
        return match ($this) {
            self::VenteReussie => 'Vente réussie',
            self::LicenceEmise => 'Licence émise',
            self::LicenceActivee => 'Licence activée',
            self::LicenceExpiree => 'Licence expirée',
            self::LicenceProcheEcheance => 'Licence proche de l\'échéance',
            self::LicenceRevoquee => 'Licence révoquée',
        };
    }

    /**
     * Cet événement déclenche-t-il un encaissement et une activation ?
     *
     * Seule une vente réussie active un abonnement. Les événements de licence
     * arrivent après coup (émission, expiration…) et servent au rapprochement,
     * pas à facturer : les compter comme un paiement facturerait deux fois.
     */
    public function activeAbonnement(): bool
    {
        return $this === self::VenteReussie;
    }

    /**
     * Cet événement porte-t-il une licence ?
     *
     * Les événements de licence sont le seul endroit où figure la clé de
     * licence : le Pulse de vente, lui, n'en porte pas.
     */
    public function estEvenementLicence(): bool
    {
        return match ($this) {
            self::LicenceEmise,
            self::LicenceActivee,
            self::LicenceExpiree,
            self::LicenceProcheEcheance,
            self::LicenceRevoquee => true,
            self::VenteReussie => false,
        };
    }
}
