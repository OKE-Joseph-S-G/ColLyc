<?php

namespace App\Enums;

/**
 * Événements tracés par la plateforme dans son journal d'audit.
 *
 * Des familles volontairement limitées : les connexions aux comptes, les
 * mouvements de crédits SMS, les décisions autour de l'essai/abonnement, les
 * encaissements scolaires, la vie des comptes (école et plateforme) et la file
 * de support. Aucune donnée scolaire nominative (nom d'élève, note, relevé) ne
 * transite par ce journal : il n'existe que pour répondre « qui a fait quoi ».
 */
enum TypeEvenementAudit: string
{
    case ConnexionReussie = 'connexion_reussie';
    case ConnexionEchouee = 'connexion_echouee';
    case Deconnexion = 'deconnexion';

    case CreditsDemandes = 'sms_credits_demandes';
    case CreditsActives = 'sms_credits_actives';
    case CreditsRefuses = 'sms_credits_refuses';
    case TarifModifie = 'sms_tarif_modifie';

    case EtablissementCree = 'etablissement_cree';
    case EssaiRelance = 'essai_relance';

    case PaiementEnregistre = 'paiement_enregistre';
    case DepenseEnregistree = 'depense_enregistree';
    case DepenseSupprimee = 'depense_supprimee';

    case CompteEcoleCree = 'compte_ecole_cree';
    case CompteEcoleMdp = 'compte_ecole_mdp';
    case CompteEcoleBascule = 'compte_ecole_bascule';
    case ComptePlateformeCree = 'compte_plateforme_cree';
    case ComptePlateformeMdp = 'compte_plateforme_mdp';
    case ComptePlateformeBascule = 'compte_plateforme_bascule';

    case TicketOuvert = 'ticket_ouvert';
    case TicketReponse = 'ticket_reponse';
    case TicketStatut = 'ticket_statut';

    public function label(): string
    {
        return match ($this) {
            self::ConnexionReussie => 'Connexion réussie',
            self::ConnexionEchouee => 'Connexion refusée',
            self::Deconnexion => 'Déconnexion',
            self::CreditsDemandes => 'Demande de crédits SMS',
            self::CreditsActives => 'Crédits SMS attribués',
            self::CreditsRefuses => 'Crédits SMS refusés',
            self::TarifModifie => 'Tarif SMS modifié',
            self::EtablissementCree => 'Établissement créé',
            self::EssaiRelance => 'Relance d\'essai',
            self::PaiementEnregistre => 'Paiement scolaire enregistré',
            self::DepenseEnregistree => 'Dépense enregistrée',
            self::DepenseSupprimee => 'Dépense supprimée',
            self::CompteEcoleCree => 'Compte d\'école créé',
            self::CompteEcoleMdp => 'Mot de passe réinitialisé',
            self::CompteEcoleBascule => 'Compte d\'école activé/désactivé',
            self::ComptePlateformeCree => 'Compte plateforme créé',
            self::ComptePlateformeMdp => 'Mot de passe réinitialisé',
            self::ComptePlateformeBascule => 'Compte plateforme activé/désactivé',
            self::TicketOuvert => 'Demande support ouverte',
            self::TicketReponse => 'Réponse au ticket',
            self::TicketStatut => 'Statut de ticket modifié',
        };
    }

    /** Famille d'événements, pour l'écran de journal. */
    public function categorie(): string
    {
        return match ($this) {
            self::ConnexionReussie, self::ConnexionEchouee, self::Deconnexion => 'connexions',
            self::CreditsDemandes, self::CreditsActives, self::CreditsRefuses, self::TarifModifie => 'sms',
            self::EtablissementCree, self::EssaiRelance => 'abonnement',
            self::PaiementEnregistre, self::DepenseEnregistree, self::DepenseSupprimee => 'paiements',
            self::CompteEcoleCree, self::CompteEcoleMdp, self::CompteEcoleBascule, self::ComptePlateformeCree, self::ComptePlateformeMdp, self::ComptePlateformeBascule => 'comptes',
            self::TicketOuvert, self::TicketReponse, self::TicketStatut => 'tickets',
        };
    }
}
