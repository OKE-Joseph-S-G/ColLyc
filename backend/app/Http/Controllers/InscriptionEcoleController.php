<?php

namespace App\Http\Controllers;

use App\Enums\TypeEtablissement;
use App\Http\Resources\UserResource;
use App\Services\OnboardingEcole;
use App\Services\SessionNavigateur;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inscription d'une nouvelle école.
 *
 * Route publique : c'est la vitrine commerciale, elle est donc limitée à cinq
 * tentatives par minute et ne crée qu'un compte vide. Tout ce qui suit
 * l'inscription — élèves, enseignants, notes — demande une session d'école.
 *
 * Le compte du directeur est livré connecté : une école qui vient de signer ne
 * doit pas devoir créer un second compte, se reconnecter, puis découvrir une
 * année scolaire vide pour comprendre que l'inscription a fonctionné.
 */
final class InscriptionEcoleController extends Controller
{
    public function __construct(
        private readonly OnboardingEcole $onboarding,
        private readonly SessionNavigateur $session,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeEtablissement::class)],
            'ville' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],

            // Le rôle du directeur est imposé par le serveur et jamais choisi
            // par le client : une inscription ne peut pas se créer un compte
            // d'administrateur plateforme.
            'directeur_nom' => ['required', 'string', 'max:255'],
            'directeur_email' => ['required', 'email', 'string', 'max:255', Rule::unique('users', 'email')],
            'directeur_telephone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $resultat = $this->onboarding->demarrer($donnees);
        } catch (\Throwable $erreur) {
            // Un échec ici est soit une donnée invalide, soit un conflit de
            // code d'établissement. Dans les deux cas, on ne renvoie pas la
            // technique au client : on dit ce qui bloque et on laisse logger.
            report($erreur);

            throw ValidationException::withMessages([
                'email' => $erreur instanceof UniqueConstraintViolationException
                    ? 'Un compte utilise déjà cette adresse.'
                    : 'Inscription impossible pour le moment. Réessayez dans quelques instants.',
            ]);
        }

        $etablissement = $resultat['etablissement'];
        $utilisateur = $resultat['utilisateur'];

        $charge = [
            'message' => sprintf(
                'Bienvenue. Votre code établissement est %s. Vérifiez les dates de votre année scolaire : elles suivent l\'arrêté national et se corrigent depuis votre espace.',
                $etablissement->code,
            ),
            'user' => new UserResource($utilisateur),
            'etablissement' => [
                'id' => $etablissement->id,
                'code' => $etablissement->code,
                'nom' => $etablissement->nom,
                'annee_scolaire' => $resultat['annee']->libelle,
            ],
            'abonnement' => $etablissement->resumeAbonnement(),
        ];

        // Inscription depuis le navigateur : le cookie de session vaut
        // connexion. Le mobile, qui n'envoie pas d'en-tête Origin, reçoit un
        // jeton à conserver dans son coffre sécurisé.
        if (! $this->session->ouvrir($request, $utilisateur)) {
            $charge['token'] = $utilisateur->createToken('collyc-inscription-ecole')->plainTextToken;
        }

        return response()->json($charge, 201);
    }
}
