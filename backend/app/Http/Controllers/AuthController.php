<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Resources\UserResource;
use App\Mail\CollycNotificationMail;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SessionNavigateur;
use App\Services\SmsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

final class AuthController extends Controller
{
    /** Capacités du jeton limité émis à la connexion quand le mot de passe doit être changé. */
    private const CAPACITES_CHANGEMENT_MDP = ['auth.premiere-connexion', 'auth.mot-de-passe'];

    /** Durée de validité d'un code de réinitialisation, en minutes. */
    private const DUREE_CODE_MINUTES = 15;

    /** Nombre maximal de saisies d'un code avant révocation. */
    private const TENTATIVES_MAX = 5;

    public function __construct(
        private readonly AuditService $audit,
        private readonly SmsService $sms,
        private readonly SessionNavigateur $session,
    ) {}

    /**
     * Connexion par « identifiant » : email OU téléphone du compte, avec le mot de passe.
     * Pour un parent, la 1re connexion utilise le matricule de l'enfant comme mot de passe
     * et ne délivre qu'un jeton restreint tant que le changement n'est pas fait.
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
            // Toute tentative infructueuse est consignée : c'est le premier
            // signal d'un compte attaqué ou d'un utilisateur qui se trompe.
            $this->audit->connexionEchouee($identifiant, $request);

            throw ValidationException::withMessages([
                $cleErreur => 'Identifiants incorrects.',
            ]);
        }

        // Un compte désactivé de la plateforme ne se connecte plus. Le message
        // ne dit pas « identifiants incorrects » : l'intéressé doit comprendre
        // qu'il n'a pas fait de faute de frappe, mais que l'accès a été fermé.
        if ($user->desactive_le !== null) {
            $this->audit->connexionEchouee($user->email ?? $identifiant, $request);

            return response()->json([
                'erreur' => 'Ce compte a été désactivé. Contactez l’administrateur de la plateforme.',
                'code' => 'compte_desactive',
            ], 403);
        }

        // Mot de passe provisoire (matricule de l'enfant) : aucun accès complet
        // n'est accordé tant que le changement n'a pas été fait. La session est
        // ouverte malgré tout ; le middleware « mot-de-passe-change » ferme
        // toutes les routes sauf le changement lui-même. Un jeton restreint est
        // émis uniquement pour les clients hors navigateur (mobile).
        if ($user->doit_changer_mot_de_passe) {
            $this->audit->connexionReussie($user, $request);

            $charge = [
                'erreur' => 'Changement de mot de passe requis.',
                'doit_changer_mot_de_passe' => true,
                'user' => new UserResource($user),
            ];

            if (! $this->session->ouvrir($request, $user)) {
                $charge['token'] = $user->createToken(
                    $donnees['device_name'] ?? 'collyc-api',
                    self::CAPACITES_CHANGEMENT_MDP,
                )->plainTextToken;
            }

            return response()->json($charge, 403);
        }

        $this->audit->connexionReussie($user, $request);

        $charge = ['user' => new UserResource($user)];

        if (! $this->session->ouvrir($request, $user)) {
            $charge['token'] = $user->createToken($donnees['device_name'] ?? 'collyc-api')->plainTextToken;
        }

        return response()->json($charge);
    }

    /**
     * Auto-inscription d'un compte parent / tuteur.
     *
     * Le rôle est IMPOSÉ par le serveur (jamais choisi par le client) et le mot de passe
     * est saisi par l'utilisateur : aucun changement n'est donc imposé à la 1re connexion.
     * Un jeton est délivré dans la réponse pour enchaîner directement sur la session.
     */
    public function register(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'string', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'telephone' => ['nullable', 'string', 'max:30'],
        ]);

        $telephone = trim((string) ($donnees['telephone'] ?? ''));

        $user = User::query()->create([
            'name' => $donnees['nom'],
            'email' => mb_strtolower($donnees['email']),
            'password' => $donnees['password'],
            'role' => Role::Parent,
            'telephone' => filled($telephone) ? (SmsService::normaliserTelephone($telephone) ?? $telephone) : null,
            'doit_changer_mot_de_passe' => false,
        ]);

        $charge = ['user' => new UserResource($user)];

        // Inscription depuis le navigateur : la session vaut connexion. Le
        // mobile, lui, repart avec un jeton stocké dans son coffre sécurisé.
        if (! $this->session->ouvrir($request, $user)) {
            $charge['token'] = $user->createToken('collyc-inscription')->plainTextToken;
        }

        return response()->json($charge, 201);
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
        $user = $request->user();

        if ($user !== null) {
            $this->audit->deconnexion($user, $request);

            // Session navigateur et jeton mobile ont des sorties différentes.
            $jeton = $user->currentAccessToken();

            if ($jeton instanceof PersonalAccessToken) {
                $jeton->delete();
            }
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Déconnecté.']);
    }

    /**
     * Demande d'un code de réinitialisation du mot de passe, hors authentification.
     *
     * Le code est transmis par e-mail (toujours) et par SMS (quand l'école du
     * compte est connue, pour débiter le bon solde). La réponse est volontairement
     * identique qu'il y ait eu un compte ou non : on ne révèle pas l'existence
     * d'un email ou d'un numéro déjà enregistré.
     */
    public function oubliMotDePasse(Request $request): JsonResponse
    {
        $request->validate([
            'identifiant' => ['required', 'string'],
        ]);

        $identifiant = trim((string) $request->input('identifiant'));
        $candidats = $this->resoudreCandidats($identifiant);

        if ($candidats->isNotEmpty()) {
            $code = (string) random_int(100000, 999999);
            $expireLe = now()->addMinutes(self::DUREE_CODE_MINUTES);
            $message = 'ColLyc : votre code de réinitialisation est '.$code
                .'. Il expire dans '.self::DUREE_CODE_MINUTES.' minutes.';

            // Plusieurs comptes peuvent partager un même numéro : le code est
            // le même pour tous, et le mot de passe départage ensuite.
            foreach ($candidats as $candidat) {
                $candidat->code_reinitialisation = $code;
                $candidat->code_reinitialisation_expire_le = $expireLe;
                $candidat->code_reinitialisation_tentatives = 0;
                $candidat->save();

                if (filled($candidat->email)) {
                    Mail::to($candidat->email, $candidat->name)->send(new CollycNotificationMail(
                        'Code de réinitialisation',
                        $message,
                        ['Compte' => $candidat->email, 'Code' => $code],
                    ));
                }

                // Le SMS n'est privilégié que si l'école est connue : hors de ce
                // contexte, SmsService débiterait le solde d'une autre école.
                if (filled($candidat->telephone) && $candidat->etablissement_id !== null) {
                    $this->sms->envoyer($candidat->telephone, $message, $candidat->etablissement_id);
                }
            }
        }

        return response()->json([
            'message' => 'Si un compte correspond à cet identifiant, un code vient d\'être envoyé. Consultez votre messagerie et vos SMS, puis saisissez-le.',
        ]);
    }

    /**
     * Applique le nouveau mot de passe après vérification du code reçu.
     *
     * Un code ne se réessaie pas indéfiniment : après le seuil de tentatives
     * il est révoqué et un nouveau code doit être demandé. La réussite révoque
     * aussi toutes les sessions actives, au cas où le compte était compromis.
     */
    public function reinitialiserMotDePasse(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'identifiant' => ['required', 'string'],
            'code' => ['required', 'string', 'size:6'],
            'nouveau_mot_de_passe' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $candidats = $this->resoudreCandidats(trim($donnees['identifiant']))
            ->filter(fn (User $c): bool => filled($c->code_reinitialisation) && $c->code_reinitialisation_expire_le !== null);

        $trouve = $candidats->first(
            fn (User $c): bool => hash_equals((string) $c->code_reinitialisation, $donnees['code'])
                && $c->code_reinitialisation_tentatives < self::TENTATIVES_MAX
                && $c->code_reinitialisation_expire_le->isFuture()
        );

        if ($trouve === null) {
            foreach ($candidats as $candidat) {
                $tentatives = $candidat->code_reinitialisation_tentatives + 1;
                if ($tentatives >= self::TENTATIVES_MAX) {
                    $candidat->code_reinitialisation = null;
                    $candidat->code_reinitialisation_expire_le = null;
                    $candidat->code_reinitialisation_tentatives = 0;
                } else {
                    $candidat->code_reinitialisation_tentatives = $tentatives;
                }
                $candidat->save();
            }

            throw ValidationException::withMessages([
                'code' => 'Code invalide ou expiré. Vérifiez le code reçu ou demandez-en un nouveau.',
            ]);
        }

        $trouve->password = $donnees['nouveau_mot_de_passe'];
        $trouve->doit_changer_mot_de_passe = false;
        $trouve->code_reinitialisation = null;
        $trouve->code_reinitialisation_expire_le = null;
        $trouve->code_reinitialisation_tentatives = 0;
        $trouve->save();

        $trouve->tokens()->delete();

        return response()->json([
            'message' => 'Mot de passe réinitialisé. Connectez-vous avec votre nouveau mot de passe.',
        ]);
    }

    /** Met à jour le profil (nom, email, téléphone) de l'utilisateur connecté. */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $donnees = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'string', 'max:255', Rule::unique('users', 'email')->ignore(auth()->id())],
            'telephone' => ['nullable', 'string', 'max:30'],
        ]);

        $ancienEmail = mb_strtolower((string) $user->email);
        $nouvelEmail = mb_strtolower($donnees['email']);
        $user->name = $donnees['name'];
        $user->email = $nouvelEmail;
        $telephone = trim((string) ($donnees['telephone'] ?? ''));
        $user->telephone = filled($telephone) ? (SmsService::normaliserTelephone($telephone) ?? $telephone) : null;

        if ($nouvelEmail !== $ancienEmail) {
            $user->email_modifie_le = now();
            $this->propagerEmail($user, $ancienEmail, $nouvelEmail);
        }

        $user->save();

        return response()->json(['user' => new UserResource($user->refresh())]);
    }

    /**
     * Tient à jour les fiches qui référencent le compte après un changement
     * d'email depuis le profil :
     *
     * - enseignant : la fiche suit le compte, sinon elle conserverait un email
     *   périmé qui écraserait le compte à la prochaine édition par l'école ;
     * - parent : le tuteur_email d'une fiche élève n'est mis à jour que si la
     *   fiche contient encore l'ancien email du compte. Une fiche est la
     *   propriété de l'école et peut citer un autre tuteur (ex. le père alors
     *   que la mère a un compte lié) : on ne doit jamais l'écraser.
     */
    private function propagerEmail(User $user, string $ancienEmail, string $nouvelEmail): void
    {
        if ($user->role === Role::Enseignant) {
            Enseignant::query()
                ->where('user_id', $user->id)
                ->update(['email' => $nouvelEmail]);

            return;
        }

        if ($user->role === Role::Parent) {
            $idsEleves = $user->eleves()->pluck('tuteur_eleves.eleve_id');

            if ($idsEleves->isNotEmpty()) {
                Eleve::query()
                    ->whereIn('id', $idsEleves)
                    ->whereRaw('LOWER(tuteur_email) = ?', [$ancienEmail])
                    ->update(['tuteur_email' => $nouvelEmail]);
            }
        }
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

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => (new UserResource($user))->resolve($request) + [
                'rattachement' => $this->etatRattachement($user),
            ],
        ]);
    }

    /**
     * État du rattachement d'un compte parent.
     *
     * Un parent qui s'inscrit seul n'a aucune école : l'écran « mes enfants »
     * est alors vide, sans explication, et l'appel au support est la seule
     * issue que la famille trouve. Cette information dit la marche à suivre :
     * c'est l'école, et elle seule, qui rattache un parent à un enfant.
     *
     * @return array{enfants_lies: int, complete: bool, message: ?string}|null
     */
    private function etatRattachement(User $user): ?array
    {
        if ($user->role !== Role::Parent) {
            return null;
        }

        $enfants = $user->eleves()->count();

        return [
            'enfants_lies' => $enfants,
            'complete' => $enfants > 0,
            'message' => $enfants > 0
                ? null
                : "Aucun enfant n'est encore rattaché à ce compte. Demandez à l'école de saisir votre email sur la fiche de votre enfant : le rattachement se fait depuis l'école, jamais depuis votre compte.",
        ];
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
