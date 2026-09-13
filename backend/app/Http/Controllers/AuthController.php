<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    /**
     * Connexion par « identifiant » : email OU téléphone du compte, avec le mot de passe.
     * Pour un parent, la 1re connexion utilise le matricule de l'enfant comme mot de passe.
     */
    public function login(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'identifiant' => ['nullable', 'string'],
            'email' => ['nullable', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $identifiant = trim((string) ($donnees['identifiant'] ?? $donnees['email'] ?? ''));

        // Clé d'erreur rétrocompatible : l'ancien client envoyait un champ « email ».
        $cleErreur = ($donnees['email'] ?? null) !== null ? 'email' : 'identifiant';

        if ($identifiant === '') {
            throw ValidationException::withMessages([
                $cleErreur => 'Entrez votre email ou votre numéro de téléphone.',
            ]);
        }

        $candidats = $this->resoudreCandidats($identifiant);
        $user = $candidats->first(fn (User $candidat): bool => Hash::check($donnees['password'], $candidat->password));

        if ($user === null) {
            throw ValidationException::withMessages([
                $cleErreur => 'Identifiants incorrects.',
            ]);
        }

        $token = $user->createToken($donnees['device_name'] ?? 'collyc-api');

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token->plainTextToken,
        ]);
    }

    /**
     * Changement de mot de passe imposé après une première connexion avec le matricule.
     */
    public function premiereConnexion(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['required', 'same:password'],
        ]);

        $user = $request->user();
        $user->password = $donnees['password'];
        $user->doit_changer_mot_de_passe = false;
        $user->save();

        return response()->json(['message' => 'Mot de passe mis à jour.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    /** Met à jour le profil (nom, email, téléphone) de l'utilisateur connecté. */
    public function updateProfile(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'string', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->id)],
            'telephone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = $request->user();
        $user->name = $donnees['name'];
        $user->email = mb_strtolower($donnees['email']);
        $telephone = trim((string) ($donnees['telephone'] ?? ''));
        $user->telephone = filled($telephone) ? (SmsService::normaliserTelephone($telephone) ?? $telephone) : null;
        $user->save();

        return response()->json(['user' => new UserResource($user->refresh())]);
    }

    /** Change le mot de passe de l'utilisateur connecté (ancien mot de passe requis). */
    public function changerMotDePasse(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'actuel' => ['required', 'string'],
            'nouveau' => ['required', 'string', 'min:8', 'different:actuel', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($donnees['actuel'], $user->password)) {
            throw ValidationException::withMessages([
                'actuel' => 'Le mot de passe actuel est incorrect.',
            ]);
        }

        $user->password = $donnees['nouveau'];
        $user->doit_changer_mot_de_passe = false;
        $user->save();

        return response()->json(['message' => 'Mot de passe modifié avec succès.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Candidats possibles pour un identifiant. Par téléphone, plusieurs comptes peuvent
     * partager le même numéro : on les renvoie tous, le mot de passe départage ensuite.
     *
     * @return Collection<int, User>
     */
    private function resoudreCandidats(string $identifiant): Collection
    {
        if (str_contains($identifiant, '@')) {
            $normalise = mb_strtolower($identifiant);
            $user = User::query()->whereRaw('LOWER(email) = ?', [$normalise])->first();

            return $user === null ? Collection::make() : Collection::make([$user]);
        }

        $cible = SmsService::normaliserTelephone($identifiant);

        return User::query()
            ->whereNotNull('telephone')
            ->get()
            ->filter(fn (User $user): bool => SmsService::normaliserTelephone((string) $user->telephone) === $cible)
            ->values();
    }
}
