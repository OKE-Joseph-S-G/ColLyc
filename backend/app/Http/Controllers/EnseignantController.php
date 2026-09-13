<?php

namespace App\Http\Controllers;

use App\Enums\Diplome;
use App\Enums\Role;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Matiere;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EnseignantController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** Liste des enseignants avec leur charge de cours (pour l'affectation en classe). */
    public function index(): JsonResponse
    {
        $enseignants = Enseignant::query()
            ->with('user:id,email')
            ->with(['classeMatieres' => fn ($q) => $q->with('classe:id,nom')])
            ->with('matiere:id,code,nom,abreviation')
            ->with('classesPrincipales:id,nom')
            ->withCount('classeMatieres as nb_matieres')
            ->orderBy('nom')
            ->orderBy('prenoms')
            ->get();

        return response()->json(['data' => $enseignants->map(fn (Enseignant $enseignant): array => $this->formater($enseignant))]);
    }

    /** Référentiel des diplômes proposés pour la fiche enseignant. */
    public function diplomes(): JsonResponse
    {
        return response()->json(['data' => Diplome::valeursPossibles()]);
    }

    /** Crée un enseignant et, par défaut, son compte de connexion (prenom.nom@gmail.com). */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'prenoms' => ['required', 'string', 'max:255'],
            'sexe' => ['required', Rule::in(['M', 'F'])],
            'date_naissance' => ['nullable', 'date'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'string', 'max:255'],
            'diplome' => ['nullable', 'string', Rule::in(Diplome::valeursPossibles())],
            'matiere_id' => ['required', 'integer', 'exists:matieres,id'],
            'creer_compte' => ['nullable', 'boolean'],
        ]);

        $etablissementId = $request->user()->etablissement_id ?? Etablissement::query()->first()?->id;

        if ($etablissementId === null) {
            return response()->json(['message' => 'Aucun établissement configuré.'], 422);
        }

        $telephone = trim((string) ($donnees['telephone'] ?? ''));

        $email = filled($donnees['email'] ?? null)
            ? mb_strtolower(trim($donnees['email']))
            : $this->emailLibre(Enseignant::proposerEmail($donnees['nom'], $donnees['prenoms']));

        $compte = null;

        if ($donnees['creer_compte'] ?? true) {
            $compte = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => 'Professeur '.trim("{$donnees['nom']} {$donnees['prenoms']}"),
                    'password' => 'password',
                    'role' => Role::Enseignant,
                    'telephone' => filled($telephone) ? $telephone : null,
                    'etablissement_id' => $etablissementId,
                    'doit_changer_mot_de_passe' => true,
                ],
            );
        }

        $enseignant = Enseignant::create([
            'matricule' => $this->prochainMatricule(),
            'nom' => $donnees['nom'],
            'prenoms' => $donnees['prenoms'],
            'sexe' => $donnees['sexe'],
            'date_naissance' => $donnees['date_naissance'] ?? null,
            'telephone' => filled($telephone) ? $telephone : null,
            'email' => $email,
            'diplome' => $donnees['diplome'] ?? null,
            'matiere_id' => $donnees['matiere_id'],
            'etablissement_id' => $etablissementId,
            'user_id' => $compte?->id,
        ]);

        return response()->json(['data' => $this->formater($enseignant)], 201);
    }

    /** Met à jour la fiche enseignant et synchronise son compte de connexion. */
    public function update(Request $request, Enseignant $enseignant): JsonResponse
    {
        $donnees = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'prenoms' => ['sometimes', 'required', 'string', 'max:255'],
            'sexe' => ['sometimes', 'required', Rule::in(['M', 'F'])],
            'date_naissance' => ['nullable', 'date'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'string', 'max:255', Rule::unique('users', 'email')->ignore($enseignant->user_id)],
            'diplome' => ['nullable', 'string', Rule::in(Diplome::valeursPossibles())],
            'matiere_id' => ['sometimes', 'required', 'integer', 'exists:matieres,id'],
        ]);

        $telephone = trim((string) ($donnees['telephone'] ?? $enseignant->telephone ?? ''));
        $email = array_key_exists('email', $donnees) && filled($donnees['email'] ?? null)
            ? mb_strtolower(trim($donnees['email']))
            : $enseignant->email;

        // Sans compte existant, la fiche crée le compte de connexion à la demande.
        if ($enseignant->user_id === null && filled($email)) {
            $nomProfil = $donnees['nom'] ?? $enseignant->nom;
            $prenomsProfil = $donnees['prenoms'] ?? $enseignant->prenoms;
            $nomComplet = trim("{$nomProfil} {$prenomsProfil}");

            $compte = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => 'Professeur '.$nomComplet,
                    'password' => 'password',
                    'role' => Role::Enseignant,
                    'telephone' => filled($telephone) ? $telephone : null,
                    'etablissement_id' => $enseignant->etablissement_id,
                    'doit_changer_mot_de_passe' => true,
                ],
            );
            $enseignant->user_id = $compte->id;
        }

        $enseignant->fill(Arr::only($donnees, ['nom', 'prenoms', 'sexe', 'date_naissance', 'diplome', 'matiere_id']));
        $enseignant->telephone = filled($telephone) ? $telephone : null;
        $enseignant->email = $email;
        $enseignant->save();

        if ($enseignant->user !== null) {
            $enseignant->user->update([
                'name' => 'Professeur '.trim("{$enseignant->nom} {$enseignant->prenoms}"),
                'email' => $email,
                'telephone' => $enseignant->telephone,
            ]);
        }

        return response()->json(['data' => $this->formater($enseignant->fresh()->load('user:id,email'))]);
    }

    /**
     * Affecte (ou détache) un enseignant à une matière d'une classe.
     * Un enseignant n'enseigne qu'une seule matière par classe.
     */
    public function affecterMatiere(Request $request, Classe $classe): JsonResponse
    {
        $donnees = $request->validate([
            'matiere_id' => ['required', 'integer', 'exists:matieres,id'],
            'enseignant_id' => ['nullable', 'integer', 'exists:enseignants,id'],
        ]);

        $classeMatiere = ClasseMatiere::query()
            ->with('matiere:id,nom')
            ->where('classe_id', $classe->id)
            ->where('matiere_id', $donnees['matiere_id'])
            ->first();

        if ($classeMatiere === null) {
            return response()->json([
                'message' => 'Cette matière ne figure pas dans le programme de la classe.',
            ], 422);
        }

        $enseignantId = $donnees['enseignant_id'] ?? null;
        $enseignant = $enseignantId === null ? null : Enseignant::find($enseignantId);
        $nomEnseignant = $enseignant === null ? null : trim("{$enseignant->nom} {$enseignant->prenoms}");

        if ($enseignantId !== null) {
            if ($enseignant === null || $enseignant->etablissement_id !== $classe->etablissement_id) {
                return response()->json([
                    'message' => 'Cet enseignant appartient à un autre établissement.',
                ], 422);
            }

            $this->verifierMatiereStandard($enseignant, $classeMatiere);

            $autreAffectation = ClasseMatiere::query()
                ->with('matiere:id,nom')
                ->where('classe_id', $classe->id)
                ->where('enseignant_id', $enseignantId)
                ->where('id', '!=', $classeMatiere->id)
                ->first();

            if ($autreAffectation !== null) {
                return response()->json([
                    'message' => 'L\'enseignant '
                        .$nomEnseignant
                        .' est déjà affecté à '
                        .($autreAffectation->matiere?->nom ?? 'une autre matière')
                        .' en '
                        .$classe->nom
                        .'. Un enseignant ne peut enseigner qu\'une seule matière par classe.',
                    'errors' => ['enseignant_id' => ['Cet enseignant enseigne déjà une autre matière dans cette classe.']],
                ], 422);
            }
        }

        $classeMatiere->update(['enseignant_id' => $enseignantId]);

        $matiereNom = $classeMatiere->matiere?->nom ?? 'la matière';

        $this->notifications->notifierDirection(
            $enseignantId === null ? 'Enseignant détaché' : 'Enseignant affecté',
            $enseignantId === null
                ? "{$matiereNom} de la classe {$classe->nom} n'a plus d'enseignant."
                : "{$nomEnseignant} enseigne désormais {$matiereNom} en {$classe->nom}.",
            'school',
            'info',
            [
                'Classe' => $classe->nom,
                'Matière' => $matiereNom,
                'Enseignant' => $nomEnseignant ?? 'Aucun',
            ],
        );

        if ($enseignant !== null) {
            $this->notifications->notifierEnseignant(
                $enseignant,
                'Nouvelle affectation',
                "Vous êtes affecté(e) à {$matiereNom} en classe {$classe->nom}.",
                'school',
                'info',
                ['Classe' => $classe->nom, 'Matière' => $matiereNom],
            );
        }

        return response()->json([
            'data' => [
                'id' => $classeMatiere->id,
                'classe_id' => $classe->id,
                'matiere_id' => $classeMatiere->matiere_id,
                'enseignant_id' => $classeMatiere->enseignant_id,
                'enseignant_nom' => $classeMatiere->enseignant === null
                    ? null
                    : trim("{$classeMatiere->enseignant->nom} {$classeMatiere->enseignant->prenoms}"),
            ],
        ]);
    }

    /**
     * Affecte (ou retire) le professeur principal d'une classe.
     * Le professeur principal doit déjà enseigner au moins une matière dans la classe.
     */
    public function affecterProfesseurPrincipal(Request $request, Classe $classe): JsonResponse
    {
        $donnees = $request->validate([
            'enseignant_id' => ['nullable', 'integer', 'exists:enseignants,id'],
        ]);

        $enseignantId = $donnees['enseignant_id'] ?? null;
        $enseignant = $enseignantId === null ? null : Enseignant::find($enseignantId);
        $nomEnseignant = $enseignant === null ? null : trim("{$enseignant->nom} {$enseignant->prenoms}");

        if ($enseignantId !== null) {
            if ($enseignant === null || $enseignant->etablissement_id !== $classe->etablissement_id) {
                return response()->json([
                    'message' => 'Cet enseignant appartient à un autre établissement.',
                ], 422);
            }

            $enseigneDansLaClasse = ClasseMatiere::query()
                ->where('classe_id', $classe->id)
                ->where('enseignant_id', $enseignantId)
                ->exists();

            if (! $enseigneDansLaClasse) {
                $matiereLibre = ClasseMatiere::query()
                    ->where('classe_id', $classe->id)
                    ->whereNull('enseignant_id')
                    ->when(
                        $enseignant?->matiere_id !== null,
                        fn ($q) => $q->where('matiere_id', $enseignant->matiere_id),
                    )
                    ->first();

                if ($matiereLibre === null) {
                    $message = $enseignant?->matiere_id !== null
                        ? 'Aucune matière de '
                            .($enseignant->matiere?->nom ?? 'sa matière principale')
                            .' n\'est libre dans la classe '
                            .$classe->nom
                            .' pour y affecter automatiquement le professeur principal '
                            .$nomEnseignant.'.'
                        : 'Aucune matière libre dans la classe '
                            .$classe->nom
                            .' pour y affecter automatiquement le professeur principal '
                            .$nomEnseignant.'.';

                    return response()->json([
                        'message' => $message,
                        'errors' => ['enseignant_id' => ['Cet enseignant n\'enseigne pas dans cette classe et aucune matière libre ne correspond.']],
                    ], 422);
                }

                $matiereLibre->update(['enseignant_id' => $enseignantId]);

                $this->notifications->notifierEnseignant(
                    $enseignant,
                    'Nouvelle affectation',
                    'Vous êtes affecté(e) à '
                        .($matiereLibre->matiere?->nom ?? 'une nouvelle matière')
                        .' en classe '
                        .$classe->nom
                        .'.',
                    'school',
                    'info',
                    ['Classe' => $classe->nom],
                );
            }
        }

        $classe->update(['professeur_principal_id' => $enseignantId]);

        $this->notifications->notifierDirection(
            $enseignantId === null ? 'Professeur principal retiré' : 'Professeur principal désigné',
            $enseignantId === null
                ? "La classe {$classe->nom} n'a plus de professeur principal."
                : "{$nomEnseignant} est professeur principal de la classe {$classe->nom}.",
            'graduation',
            'succes',
            [
                'Classe' => $classe->nom,
                'Professeur principal' => $nomEnseignant ?? 'Aucun',
            ],
        );

        if ($enseignant !== null) {
            $this->notifications->notifierEnseignant(
                $enseignant,
                'Professeur principal',
                "Vous êtes désigné(e) professeur principal de la classe {$classe->nom}.",
                'graduation',
                'succes',
                ['Classe' => $classe->nom],
            );
        }

        return response()->json([
            'data' => [
                'classe_id' => $classe->id,
                'professeur_principal_id' => $classe->professeur_principal_id,
                'professeur_principal_nom' => $classe->professeurPrincipal === null
                    ? null
                    : trim("{$classe->professeurPrincipal->nom} {$classe->professeurPrincipal->prenoms}"),
            ],
        ]);
    }

    /**
     * Enregistre en une seule requête le professeur principal et toutes
     * les affectations par matière de la classe (remplacement du sauvegarde
     * ligne par ligne). Les enseignants concernés sont notifiés.
     */
    public function affecterEnseignants(Request $request, Classe $classe): JsonResponse
    {
        $donnees = $request->validate([
            'professeur_principal_id' => ['nullable', 'integer', 'exists:enseignants,id'],
            'affectations' => ['sometimes', 'array'],
            'affectations.*.matiere_id' => ['required_with:affectations', 'integer', 'exists:matieres,id'],
            'affectations.*.enseignant_id' => ['nullable', 'integer', 'exists:enseignants,id'],
        ]);

        $affectations = $donnees['affectations'] ?? [];

        // Cohérence du lot : un même enseignant ne peut pas recevoir deux matières de la classe.
        $profsDuLot = collect($affectations)
            ->map(fn (array $affectation): ?int => $affectation['enseignant_id'] ?? null)
            ->filter()
            ->values();

        if ($profsDuLot->count() !== $profsDuLot->unique()->count()) {
            return response()->json([
                'message' => 'Un enseignant ne peut être affecté qu\'à une seule matière de cette classe (lot invalide).',
                'errors' => ['affectations' => ['Un enseignant ne peut enseigner qu\'une seule matière par classe.']],
            ], 422);
        }

        $ppId = null;
        $pp = null;
        $nomPp = null;

        if (array_key_exists('professeur_principal_id', $donnees)) {
            $ppId = $donnees['professeur_principal_id'] ?? null;
            $pp = $ppId === null ? null : Enseignant::find($ppId);
            $nomPp = $pp === null ? null : trim("{$pp->nom} {$pp->prenoms}");

            if ($ppId !== null) {
                if ($pp === null || $pp->etablissement_id !== $classe->etablissement_id) {
                    return response()->json([
                        'message' => 'Cet enseignant appartient à un autre établissement.',
                    ], 422);
                }

                $enseigneDeja = ClasseMatiere::query()
                    ->where('classe_id', $classe->id)
                    ->where('enseignant_id', $ppId)
                    ->exists();

                if (! $enseigneDeja && ! $profsDuLot->contains($ppId)) {
                    $matiereLibre = ClasseMatiere::query()
                        ->where('classe_id', $classe->id)
                        ->whereNull('enseignant_id')
                        ->whereNotIn('matiere_id', collect($affectations)->pluck('matiere_id'))
                        ->when(
                            $pp?->matiere_id !== null,
                            fn ($q) => $q->where('matiere_id', $pp->matiere_id),
                        )
                        ->first();

                    if ($matiereLibre === null) {
                        return response()->json([
                            'message' => 'Aucune matière libre dans la classe '
                                .$classe->nom
                                .' pour y affecter automatiquement le professeur principal '
                                .$nomPp.'.',
                            'errors' => ['professeur_principal_id' => ['Cet enseignant n\'enseigne pas dans cette classe et aucune matière n\'est libre.']],
                        ], 422);
                    }

                    $affectations[] = [
                        'matiere_id' => $matiereLibre->matiere_id,
                        'enseignant_id' => $ppId,
                    ];
                }
            }
        }

        // Validation du lot avant toute écriture (aucun enregistrement partiel).
        foreach ($affectations as $affectation) {
            $classeMatiere = ClasseMatiere::query()
                ->with('matiere:id,nom')
                ->where('classe_id', $classe->id)
                ->where('matiere_id', $affectation['matiere_id'])
                ->first();

            if ($classeMatiere === null) {
                return response()->json([
                    'message' => 'Cette matière ne figure pas dans le programme de la classe.',
                ], 422);
            }

            $enseignantId = $affectation['enseignant_id'] ?? null;
            $enseignant = $enseignantId === null ? null : Enseignant::find($enseignantId);

            if ($enseignantId !== null) {
                if ($enseignant === null || $enseignant->etablissement_id !== $classe->etablissement_id) {
                    return response()->json([
                        'message' => 'Cet enseignant appartient à un autre établissement.',
                    ], 422);
                }

                $this->verifierMatiereStandard($enseignant, $classeMatiere);

                $autreAffectation = ClasseMatiere::query()
                    ->with('matiere:id,nom')
                    ->where('classe_id', $classe->id)
                    ->where('enseignant_id', $enseignantId)
                    ->where('id', '!=', $classeMatiere->id)
                    ->first();

                if ($autreAffectation !== null) {
                    return response()->json([
                        'message' => 'L\'enseignant '
                            .trim("{$enseignant->nom} {$enseignant->prenoms}")
                            .' est déjà affecté à '
                            .($autreAffectation->matiere?->nom ?? 'une autre matière')
                            .' en '
                            .$classe->nom
                            .'. Un enseignant ne peut enseigner qu\'une seule matière par classe.',
                        'errors' => ['enseignant_id' => ['Cet enseignant enseigne déjà une autre matière dans cette classe.']],
                    ], 422);
                }
            }
        }

        $modifs = [];

        if (array_key_exists('professeur_principal_id', $donnees) && $classe->professeur_principal_id !== $ppId) {
            $classe->update(['professeur_principal_id' => $ppId]);
            $modifs[] = 'professeur principal : '.($nomPp ?? 'aucun');

            if ($pp !== null) {
                $this->notifications->notifierEnseignant(
                    $pp,
                    'Professeur principal',
                    "Vous êtes désigné(e) professeur principal de la classe {$classe->nom}.",
                    'graduation',
                    'succes',
                    ['Classe' => $classe->nom],
                );
            }
        }

        $concernes = collect();

        foreach ($affectations as $affectation) {
            $classeMatiere = ClasseMatiere::query()
                ->where('classe_id', $classe->id)
                ->where('matiere_id', $affectation['matiere_id'])
                ->first();

            $enseignantId = $affectation['enseignant_id'] ?? null;
            $enseignant = $enseignantId === null ? null : Enseignant::find($enseignantId);

            if ($classeMatiere->enseignant_id !== $enseignantId) {
                $classeMatiere->update(['enseignant_id' => $enseignantId]);

                if ($enseignant !== null) {
                    $concernes->push($enseignant);
                }

                $modifs[] = $classeMatiere->matiere?->nom ?? 'une matière';
            }
        }

        if (count($modifs) > 0) {
            $this->notifications->notifierDirection(
                'Affectations mises à jour',
                "Les affectations de la classe {$classe->nom} ont été enregistrées (".count($modifs).' changement(s)).',
                'school',
                'info',
                ['Classe' => $classe->nom],
            );
        }

        foreach ($concernes->unique('id') as $enseignant) {
            $this->notifications->notifierEnseignant(
                $enseignant,
                'Nouvelle affectation',
                "Vous avez une nouvelle matière à enseigner en classe {$classe->nom}.",
                'school',
                'info',
                ['Classe' => $classe->nom],
            );
        }

        $programme = $classe->classeMatieres()
            ->with('matiere:id,nom')
            ->with('enseignant:id,nom,prenoms')
            ->get()
            ->map(fn ($cm): array => [
                'id' => $cm->id,
                'matiere_id' => $cm->matiere_id,
                'enseignant_id' => $cm->enseignant_id,
                'enseignant_nom' => $cm->enseignant === null
                    ? null
                    : trim("{$cm->enseignant->nom} {$cm->enseignant->prenoms}"),
            ]);

        return response()->json([
            'data' => [
                'professeur_principal_id' => $classe->professeur_principal_id,
                'professeur_principal_nom' => $classe->professeurPrincipal === null
                    ? null
                    : trim("{$classe->professeurPrincipal->nom} {$classe->professeurPrincipal->prenoms}"),
                'affectations' => $programme->values(),
            ],
        ]);
    }

    /**
     * @return array<string, int|string|null|bool>
     */
    private function formater(Enseignant $enseignant): array
    {
        $parClasse = collect();

        foreach ($enseignant->classeMatieres as $cm) {
            $parClasse->put($cm->classe_id, [
                'id' => $cm->classe_id,
                'nom' => $cm->classe?->nom ?? "Classe #{$cm->classe_id}",
                'principale' => false,
            ]);
        }

        foreach ($enseignant->classesPrincipales as $classe) {
            $existant = $parClasse->get($classe->id, [
                'id' => $classe->id,
                'nom' => $classe->nom,
                'principale' => false,
            ]);
            $existant['principale'] = true;
            $parClasse->put($classe->id, $existant);
        }

        $classes = $parClasse->values()->sortBy('nom')->values();

        return [
            'id' => $enseignant->id,
            'matricule' => $enseignant->matricule,
            'nom' => $enseignant->nom,
            'prenoms' => $enseignant->prenoms,
            'nom_complet' => trim("{$enseignant->nom} {$enseignant->prenoms}"),
            'sexe' => $enseignant->sexe?->value,
            'telephone' => $enseignant->telephone,
            'email' => $enseignant->email ?? $enseignant->user?->email,
            'diplome' => $enseignant->diplome,
            'matiere_id' => $enseignant->matiere_id,
            'matiere_nom' => $enseignant->matiere?->nom,
            'matiere_abreviation' => $enseignant->matiere?->abreviation,
            'nb_matieres' => $enseignant->classe_matieres_count ?? 0,
            'nb_classes' => $classes->count(),
            'classes_enseignees' => $classes->all(),
            'a_compte' => $enseignant->user_id !== null,
            'compte_email' => $enseignant->user?->email,
            'etablissement_id' => $enseignant->etablissement_id,
        ];
    }

    /**
     * N'applique l'affectation que si la matière de la classe correspond
     * à la matière standard de l'enseignant (et que celle-ci est définie).
     */
    private function verifierMatiereStandard(Enseignant $enseignant, ClasseMatiere $classeMatiere): void
    {
        if ($enseignant->matiere_id === null) {
            throw ValidationException::withMessages([
                'enseignant_id' => "La matière principale de {$enseignant->nom} {$enseignant->prenoms} n'est pas définie.",
            ]);
        }

        if ((int) $enseignant->matiere_id !== (int) $classeMatiere->matiere_id) {
            $matiereStandard = $enseignant->matiere?->nom ?? 'la matière définie';
            $matiereClasse = $classeMatiere->matiere?->nom ?? 'une autre matière';

            throw ValidationException::withMessages([
                'enseignant_id' => "{$enseignant->nom} {$enseignant->prenoms} ne peut enseigner que {$matiereStandard}, pas {$matiereClasse}.",
            ]);
        }
    }

    private function prochainMatricule(): string
    {
        $dernier = Enseignant::withTrashed()
            ->pluck('matricule')
            ->map(fn (?string $matricule): int => (int) str_replace('ENS-', '', (string) $matricule))
            ->max() ?? 0;

        return 'ENS-'.str_pad((string) ($dernier + 1), 5, '0', STR_PAD_LEFT);
    }

    private function emailLibre(string $email): string
    {
        if (! User::query()->where('email', $email)->exists()) {
            return $email;
        }

        for ($suffixe = 2; $suffixe < 100; $suffixe++) {
            $candidat = str_replace('@', "{$suffixe}@", $email);

            if (! User::query()->where('email', $candidat)->exists()) {
                return $candidat;
            }
        }

        return $email;
    }
}
