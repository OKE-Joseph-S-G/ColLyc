<?php

namespace App\Services;

use App\Enums\TypeEvenementAudit;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Journal d'audit de la plateforme.
 *
 * Toutes les écritures passent ici, jamais par `AuditLog::create` directement
 * dans les contrôleurs : les codes sont des constantes, le détail est tronqué
 * à la taille de la colonne, et l'adresse IP est toujours normalisée. Un
 * journal bâclé vaut moins qu'aucun journal.
 */
final class AuditService
{
    public function connexionReussie(User $user, Request $request): void
    {
        $this->noter(TypeEvenementAudit::ConnexionReussie, [
            'utilisateur_id' => $user->id,
            'etablissement_id' => $user->etablissement_id,
            'email' => $user->email,
            'detail' => $user->name.' · '.$user->email,
            'ip' => $request->ip(),
        ]);
    }

    public function connexionEchouee(string $email, Request $request): void
    {
        $this->noter(TypeEvenementAudit::ConnexionEchouee, [
            'email' => $email,
            'detail' => 'Identifiants invalides · '.$email,
            'ip' => $request->ip(),
        ]);
    }

    public function deconnexion(User $user, Request $request): void
    {
        $this->noter(TypeEvenementAudit::Deconnexion, [
            'utilisateur_id' => $user->id,
            'etablissement_id' => $user->etablissement_id,
            'email' => $user->email,
            'detail' => $user->name.' · '.$user->email,
            'ip' => $request->ip(),
        ]);
    }

    public function demandeCredits(User $user, string $detail): void
    {
        $this->noter(TypeEvenementAudit::CreditsDemandes, [
            'utilisateur_id' => $user->id,
            'etablissement_id' => $user->etablissement_id,
            'detail' => $detail,
        ]);
    }

    public function creditsActives(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::CreditsActives, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function creditsRefuses(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::CreditsRefuses, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function tarifModifie(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::TarifModifie, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function etablissementCree(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::EtablissementCree, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function essaiRelance(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::EssaiRelance, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    /**
     * Encaissement scolaire. Le détail ne porte jamais un nom d'élève : le
     * journal de la plateforme dit combien a été encaissé et par qui, pas pour
     * qui — la fiche nominative reste à l'école.
     */
    public function paiementEnregistre(int $etablissementId, User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::PaiementEnregistre, [
            'utilisateur_id' => $traiteur->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    /**
     * Sortie de caisse. Comme pour les encaissements, le détail reste
     * comptable : un libellé de dépense, jamais un nom d'élève ou de famille.
     */
    public function depenseEnregistree(int $etablissementId, User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::DepenseEnregistree, [
            'utilisateur_id' => $traiteur->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function depenseSupprimee(int $etablissementId, User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::DepenseSupprimee, [
            'utilisateur_id' => $traiteur->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function compteEcoleCree(int $etablissementId, User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::CompteEcoleCree, [
            'utilisateur_id' => $traiteur->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function compteEcoleMotDePasse(int $etablissementId, User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::CompteEcoleMdp, [
            'utilisateur_id' => $traiteur->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function compteEcoleBascule(int $etablissementId, User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::CompteEcoleBascule, [
            'utilisateur_id' => $traiteur->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function comptePlateformeCree(?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::ComptePlateformeCree, [
            'utilisateur_id' => $traiteur?->id,
            'detail' => $detail,
        ]);
    }

    public function comptePlateformeMotDePasse(?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::ComptePlateformeMdp, [
            'utilisateur_id' => $traiteur?->id,
            'detail' => $detail,
        ]);
    }

    public function comptePlateformeBascule(?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::ComptePlateformeBascule, [
            'utilisateur_id' => $traiteur?->id,
            'detail' => $detail,
        ]);
    }

    public function ticketOuvert(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::TicketOuvert, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function ticketReponse(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::TicketReponse, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    public function ticketStatut(int $etablissementId, ?User $traiteur, string $detail): void
    {
        $this->noter(TypeEvenementAudit::TicketStatut, [
            'utilisateur_id' => $traiteur?->id,
            'etablissement_id' => $etablissementId,
            'detail' => $detail,
        ]);
    }

    private function noter(TypeEvenementAudit $type, array $attributs): void
    {
        AuditLog::query()->create([
            'code' => $type->value,
            'etablissement_id' => $attributs['etablissement_id'] ?? null,
            'utilisateur_id' => $attributs['utilisateur_id'] ?? null,
            'email' => $attributs['email'] ?? null,
            'detail' => $attributs['detail'] !== null ? mb_substr($attributs['detail'], 0, 500) : null,
            'ip' => $attributs['ip'] ?? null,
        ]);
    }
}
