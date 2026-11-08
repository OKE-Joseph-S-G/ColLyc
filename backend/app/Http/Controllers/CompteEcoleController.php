<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Comptes d'administration d'une école.
 *
 * Sans cet écran, aucun compte censeur ne peut exister : les enseignants se
 * créent depuis « Enseignants », les parents naissent avec l'élève, et la
 * plateforme ne gère que ses propres comptes. Le censeur serait donc réduit à
 * emprunter l'identifiant du directeur, ce qui rend chaque validation
 * impossible à attribuer.
 *
 * Les enseignants restent hors de périmètre : ils ont déjà leur écran.
 */
final class CompteEcoleController extends Controller
{
    /** Rôles visibles ici. */
    private const RolesGeres = [Role::Directeur, Role::Censeur, Role::Comptable];

    /** Rôles que le directeur peut attribuer depuis cet écran. */
    private const RolesAttribuables = [Role::Censeur, Role::Comptable];

    public function __construct(
        private readonly AuditService $audit,
    ) {}

    /** Comptes de l'école connectée, dans le périmètre du compte appelant. */
    public function index(): JsonResponse
    {
        $comptes = User::query()
            ->whereIn('role', self::RolesGeres)
            ->orderBy('role')
            ->orderBy('name')
            ->get()
            ->map(fn (User $utilisateur): array => $this->compteRessource($utilisateur))
            ->values();

        return response()->json([
            'data' => $comptes,
            'meta' => ['total' => $comptes->count()],
        ]);
    }

    /**
     * Crée un compte censeur ou comptable, avec mot de passe provisoire imposé.
     *
     * Créer un directeur depuis cet écran reviendrait à fabriquer un second
     * titulaire du poste : le rôle est donc limité aux deux postes que la
     * direction délègue sans partager sa propre autorité. Le défaut reste
     * censeur pour ne pas changer le geste historique.
     */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['nullable', Rule::in(array_map(static fn (Role $role): string => $role->value, self::RolesAttribuables))],
        ]);

        $role = Role::from($donnees['role'] ?? Role::Censeur->value);

        $compte = User::query()->create([
            'name' => $donnees['name'],
            'email' => mb_strtolower($donnees['email']),
            'password' => $donnees['password'],
            'role' => $role,
            'etablissement_id' => $request->user()->etablissement_id,
            'doit_changer_mot_de_passe' => true,
        ]);

        $this->audit->compteEcoleCree(
            (int) $request->user()->etablissement_id,
            $request->user(),
            'Compte '.$role->label().' créé pour '.$compte->name.' ('.$compte->email.').',
        );

        return response()->json([
            'data' => $this->compteRessource($compte),
            'message' => 'Compte '.$role->label().' créé. Le mot de passe devra être changé à la première connexion.',
        ], 201);
    }

    /**
     * Émet un nouveau mot de passe provisoire : un censeur qui a perdu son
     * accès doit être remis en piste par la direction sans passer par le
     * support ni par la base de données.
     */
    public function reinitialiserMotDePasse(Request $request, User $user): JsonResponse
    {
        $this->verifierCompteGere($request, $user);

        $donnees = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user->password = $donnees['password'];
        $user->doit_changer_mot_de_passe = true;
        $user->save();

        $this->audit->compteEcoleMotDePasse(
            (int) $request->user()->etablissement_id,
            $request->user(),
            'Mot de passe provisoire émis pour '.$user->name.' ('.$user->email.').',
        );

        return response()->json([
            'data' => $this->compteRessource($user),
            'message' => 'Mot de passe provisoire émis. Il devra être changé à la première connexion.',
        ]);
    }

    /**
     * Désactive ou réactive un compte de l'école.
     *
     * Jamais de suppression : un censeur a validé des notes dont
     * l'attribution doit survivre à son départ. On interdit aussi la
     * désactivation de son propre compte, faute de quoi le dernier
     * directeur pourrait se fermer la porte.
     */
    public function basculer(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()?->id === (int) $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas désactiver votre propre compte.',
                'code' => 'auto_desactivation_interdite',
            ], 422);
        }

        $this->verifierCompteGere($request, $user);

        $user->desactive_le = $user->desactive_le === null ? now() : null;
        $user->save();

        $this->audit->compteEcoleBascule(
            (int) $request->user()->etablissement_id,
            $request->user(),
            ($user->desactive_le === null ? 'Compte réactivé' : 'Compte désactivé').' : '.$user->name.' ('.$user->email.').',
        );

        return response()->json([
            'data' => $this->compteRessource($user),
            'message' => $user->desactive_le === null ? 'Compte réactivé.' : 'Compte désactivé.',
        ]);
    }

    /**
     * Le compte doit appartenir à l'école et à un rôle géré ici.
     *
     * La portée `etablissement_id` est déjà posée par le périmètre global :
     * sans elle, une direction pourrait désactiver le directeur d'un autre
     * collège en connaissant son identifiant.
     */
    private function verifierCompteGere(Request $request, User $user): void
    {
        if (! in_array($user->role, self::RolesGeres, true)) {
            abort(404, 'Compte introuvable.');
        }

        if ((int) $user->etablissement_id !== (int) $request->user()->etablissement_id) {
            abort(404, 'Compte introuvable.');
        }
    }

    /**
     * Fiche d'un compte, jamais son empreinte de mot de passe.
     *
     * @return array{id: int, nom: string, email: string, role: string, role_libelle: string, desactive_le: ?string, doit_changer_mot_de_passe: bool, cree_le: ?string, email_modifie_le: ?string}
     */
    private function compteRessource(User $utilisateur): array
    {
        return [
            'id' => $utilisateur->id,
            'nom' => $utilisateur->name,
            'email' => $utilisateur->email,
            'role' => $utilisateur->role->value,
            'role_libelle' => $utilisateur->role->label(),
            'desactive_le' => $utilisateur->desactive_le?->toDateTimeString(),
            'doit_changer_mot_de_passe' => (bool) $utilisateur->doit_changer_mot_de_passe,
            'cree_le' => $utilisateur->created_at?->toDateString(),
            'email_modifie_le' => $utilisateur->email_modifie_le?->toDateString(),
        ];
    }
}
