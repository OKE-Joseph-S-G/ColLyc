<?php

namespace App\Services;

use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Models\AnneeScolaire;
use App\Models\Etablissement;
use App\Models\User;
use App\Notifications\CollycNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Démarrage d'une école : c'est la seule porte d'entrée d'un nouveau client.
 *
 * Ce qui est fait ici, dans une seule transaction, parce qu'une école à moitié
 * créée est pire qu'une inscription refusée : un compte sans école n'accède à
 * rien, une année scolaire sans trimestre actif casse tous les bulletins, et un
 * director sans essai se fait bloquer le lendemain de sa signature.
 *
 * Ce qui n'est PAS fait ici, et pour cause : aucune donnée d'élève. Le client
 * d'une école ne commence pas par un fichier d'élèves, il commence par son
 * établissement et son directeur.
 */
final class OnboardingEcole
{
    /** Nombre d'essais de génération de code avant d'abandonner. */
    private const TENTATIVES_CODE = 5;

    /**
     * @param  array{nom: string, type: string, ville?: ?string, adresse?: ?string, telephone?: ?string, directeur_nom: string, directeur_email: string, directeur_telephone?: ?string, password: string}  $donnees
     * @return array{etablissement: Etablissement, utilisateur: User, annee: AnneeScolaire}
     */
    public function demarrer(array $donnees): array
    {
        $etablissement = DB::transaction(function () use ($donnees): array {
            $etablissement = Etablissement::query()->create([
                'code' => $this->genererCode(),
                'nom' => $donnees['nom'],
                'type' => $donnees['type'],
                'ville' => $donnees['ville'] ?? null,
                'adresse' => $donnees['adresse'] ?? null,
                'telephone' => $donnees['telephone'] ?? null,

                // Une école qui s'inscrit n'a pas encore payé : elle est « en
                // attente » et elle essaie. C'est le seul moment où le compte
                // est utilisable sans facturation, il est donc court (30 jours)
                // et il est rappelé avant de finir.
                'statut' => StatutEtablissement::EnAttente,
                'plan' => PlanColLyc::Decouverte,
                'essai_jusqua' => now()->addDays(Etablissement::DureeEssaiJours)->toDateString(),
            ]);

            $annee = $this->creerAnneeScolaire($etablissement);

            $utilisateur = User::query()->create([
                'name' => $donnees['directeur_nom'],
                'email' => mb_strtolower($donnees['directeur_email']),
                'password' => $donnees['password'],
                'telephone' => filled($donnees['directeur_telephone'] ?? null)
                    ? (SmsService::normaliserTelephone($donnees['directeur_telephone']) ?? $donnees['directeur_telephone'])
                    : null,
                'role' => Role::Directeur,
                'doit_changer_mot_de_passe' => false,
            ]);

            // Rattachement explicite : l'inscription se fait sans session, donc
            // aucun tenant implicite ne peut être déduit. Sans ce rattachement,
            // le directeur se connecterait et ne verrait aucune donnée.
            $utilisateur->etablissement_id = $etablissement->id;
            $utilisateur->save();

            return ['etablissement' => $etablissement, 'utilisateur' => $utilisateur, 'annee' => $annee];
        });

        // La bienvenue part après la validation : une école reçoit un message
        // d'échec parce que sa boîte mail est pleine alors que son compte est
        // bon serait un motif de_support inutile.
        $this->souhaiterLaBienvenue($etablissement['utilisateur'], $etablissement['etablissement']);

        return $etablissement;
    }

    /**
     * Code d'établissement court et lisible au téléphone.
     *
     * Le code sert d'identifiant public de l'école (factures, supports,
     *rievenements). Un code séquentiel leakingait le nombre d'abonnés : la
     * collision est donc évitée par un suffixe aléatoire, pas par un compteur.
     */
    private function genererCode(): string
    {
        for ($essai = 0; $essai < self::TENTATIVES_CODE; $essai++) {
            $code = 'COL-'.Str::upper(Str::random(6));

            if (! Etablissement::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        // Cinq collisions sur un espace de plus de 300 millions de combinaisons
        // ne peuvent pas être un hasard : mieux vaut échouer bruyamment que
        // créer deux écoles au même code.
        throw new \RuntimeException("Impossible de générer un code d'établissement unique après ".self::TENTATIVES_CODE.' tentatives.');
    }

    /**
     * Année scolaire et trimestres de la nouvelle école.
     *
     * Les dates viennent de la configuration, qui suit l'arrêté officiel ; le
     * directeur reste libre de les corriger ensuite. Créer l'année sans ses
     * trimestres donnerait une école immédiatement inutilisable, et une année
     * sans date nous ferait inventer un calendrier scolaire.
     */
    private function creerAnneeScolaire(Etablissement $etablissement): AnneeScolaire
    {
        $modele = config('calendrier.annee_scolaire');

        $annee = AnneeScolaire::query()->create([
            'etablissement_id' => $etablissement->id,
            'libelle' => $modele['libelle'],
            'date_debut' => $modele['date_debut'],
            'date_fin' => $modele['date_fin'],
            'active' => true,
        ]);

        foreach ($modele['trimestres'] as $trimestre) {
            $annee->trimestres()->create([
                'etablissement_id' => $etablissement->id,
                'numero' => $trimestre['numero'],
                'date_debut' => $trimestre['date_debut'],
                'date_fin' => $trimestre['date_fin'],
                'actif' => $trimestre['numero'] === 1,
            ]);
        }

        return $annee;
    }

    /** Message d'accueil : ce que l'école vient d'obtenir, et pour combien de temps. */
    private function souhaiterLaBienvenue(User $utilisateur, Etablissement $etablissement): void
    {
        $restant = $etablissement->joursEssaiRestants();

        Notification::send($utilisateur, new CollycNotification(
            titre: "Bienvenue sur ColLyc, {$etablissement->nom}",
            message: sprintf(
                'Votre espace est prêt. Vous disposez de %d jours pour constituer votre année et inscrire vos élèves ; passé ce délai, l\'espace passe en lecture seule et vos données restent consultables.',
                $restant,
            ),
            icone: 'sparkles',
            type: 'succes',
            details: [
                'Code établissement' => $etablissement->code,
                'Jours d\'essai restants' => (string) ($restant),
                'Échéance' => (string) $etablissement->essai_jusqua?->toDateString(),
            ],
        ));
    }
}
