<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Resources\ClasseResource;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Rules\ExisteDansLePerimetre;
use App\Services\AccesEnseignantService;
use App\Services\NotificationService;
use App\Services\ProgrammeScolaireService;
use App\Services\TuteurCompteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ClasseController extends Controller
{
    public function __construct(
        private readonly ProgrammeScolaireService $programme,
        private readonly NotificationService $notifications,
        private readonly AccesEnseignantService $accesEnseignant,
        private readonly TuteurCompteService $tuteurs,
    ) {}

    /** @return AnonymousResourceCollection<ClasseResource> */
    public function index(Request $request): AnonymousResourceCollection
    {
        $classes = Classe::query()
            ->when(
                $request->user()?->hasRole(Role::Enseignant),
                fn ($q) => $q->whereIn('id', $this->accesEnseignant->idsClasses($request->user())),
            )
            ->when(
                $request->user()?->hasRole(Role::Parent),
                fn ($q) => $q->whereIn('id', $this->tuteurs->idsClasses($request->user())),
            )
            ->with(['niveau:id,code,nom,cycle', 'serie:id,code,nom', 'professeurPrincipal:id,nom,prenoms'])
            ->withCount('inscriptions as effectif')
            ->orderBy('nom')
            ->get();

        return ClasseResource::collection($classes);
    }

    public function show(Request $request, Classe $classe): ClasseResource
    {
        $this->autoriserClasse($request, $classe);

        return new ClasseResource(
            $classe->load(['niveau', 'serie', 'professeurPrincipal:id,nom,prenoms'])
                ->loadCount('inscriptions as effectif'),
        );
    }

    /**
     * Établissement dans lequel la classe doit être écrite.
     *
     * Un SuperAdmin pilote la plateforme : il peut viser n'importe quel
     * établissement. Un Directeur ou un Censeur est, lui, borné au sien : la
     * valeur envoyée par le client est ignorée, ce qui empêche d'écrire dans
     * une autre école. Un compte sans établissement ne peut rien écrire, faute
     * de référence contre quoi vérifier la demande.
     *
     * @return array{0: int, 1: bool} l'identifiant et s'il provient du client
     */
    private function etablissementCible(Request $request, array $donnees, ?Classe $classe = null): int
    {
        $user = $request->user();
        $sien = $user?->etablissement_id;
        $demande = $donnees['etablissement_id'] ?? $classe?->etablissement_id ?? $sien;

        if ($user?->hasRole(Role::SuperAdmin)) {
            abort_if($demande === null, 422, 'Établissement cible manquant.');

            return (int) $demande;
        }

        abort_if($sien === null, 403, 'Votre compte n\'est rattaché à aucun établissement.');

        // Une direction ne peut ni sortir de son établissement ni y entrer.
        if ($classe !== null && (int) $classe->etablissement_id !== (int) $sien) {
            abort(403, 'Cette classe appartient à un autre établissement.');
        }

        return (int) $sien;
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:50'],
            'niveau_id' => ['required', 'integer', 'exists:niveaux,id'],
            'serie_id' => ['nullable', 'integer', 'exists:series,id'],
            'etablissement_id' => ['nullable', 'integer', 'exists:etablissements,id'],
            'annee_scolaire_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'effectif_max' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $etablissementId = $this->etablissementCible($request, $donnees);

        $classe = Classe::query()->create([
            ...$donnees,
            'etablissement_id' => $etablissementId,
        ]);

        // Copie automatique des matières + coefficients officiels du niveau
        $this->programme->initialiserPourClasse($classe);

        $this->notifications->notifierDirectionDeLEtablissement(
            $etablissementId,
            'Nouvelle classe créée',
            "La classe {$classe->nom} a été créée et son programme officiel initialisé.",
            'school',
            'succes',
            [
                'Classe' => $classe->nom,
                'Effectif maximum' => $classe->effectif_max ?? 'Non défini',
                'Programme' => 'Matières officielles initialisées',
            ],
        );

        return (new ClasseResource($classe->fresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Classe $classe): ClasseResource
    {
        $donnees = $request->validate([
            'nom' => ['sometimes', 'string', 'max:50'],
            'niveau_id' => ['sometimes', 'integer', 'exists:niveaux,id'],
            'serie_id' => ['nullable', 'integer', 'exists:series,id'],
            'etablissement_id' => ['sometimes', 'integer', 'exists:etablissements,id'],
            'annee_scolaire_id' => ['sometimes', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'effectif_max' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $etablissementId = $this->etablissementCible($request, $donnees, $classe);

        $classe->update([
            ...$donnees,
            'etablissement_id' => $etablissementId,
        ]);

        $this->notifications->notifierDirectionDeLEtablissement(
            $etablissementId,
            'Classe modifiée',
            "Les informations de la classe {$classe->nom} ont été mises à jour.",
            'school',
            'info',
            [
                'Classe' => $classe->nom,
                'Effectif maximum' => $classe->effectif_max ?? 'Non défini',
            ],
        );

        return new ClasseResource(
            $classe->fresh()->load(['niveau:id,code,nom,cycle', 'serie:id,code,nom'])
                ->loadCount('inscriptions as effectif'),
        );
    }

    public function destroy(Classe $classe): JsonResponse
    {
        $inscrits = $classe->inscriptions()->count();

        if ($inscrits > 0) {
            return response()->json([
                'message' => "Impossible de supprimer cette classe : {$inscrits} élève(s) y sont inscrit(s). Utilisez « Changer de classe » pour les réaffecter, puis réessayez.",
            ], 422);
        }

        $classe->delete();

        $this->notifications->notifierDirectionDeLEtablissement(
            $classe->etablissement_id,
            'Classe supprimée',
            "La classe {$classe->nom} a été supprimée de l'établissement.",
            'school',
            'info',
            ['Classe' => $classe->nom],
        );

        return response()->json([], 204);
    }

    /** Programme de la classe : matières, coefficients, enseignants. */
    public function programme(Request $request, Classe $classe): JsonResponse
    {
        $this->autoriserClasse($request, $classe);

        $programme = $classe->classeMatieres()
            ->with('matiere:id,code,nom,abreviation,est_conduite')
            ->with('enseignant:id,nom,prenoms')
            ->get()
            ->map(fn ($cm): array => [
                'id' => $cm->id,
                'matiere_id' => $cm->matiere_id,
                'code' => $cm->matiere?->code,
                'abreviation' => $cm->matiere?->abreviation,
                'nom' => $cm->matiere?->nom,
                'est_conduite' => (bool) $cm->matiere?->est_conduite,
                'coefficient' => $cm->coefficient,
                'nb_interros_prevus' => $cm->nb_interros_prevus,
                'nb_devoirs_prevus' => $cm->nb_devoirs_prevus,
                'enseignant_id' => $cm->enseignant_id,
                'enseignant_nom' => $cm->enseignant === null ? null : trim("{$cm->enseignant->nom} {$cm->enseignant->prenoms}"),
            ])
            ->sortByDesc('coefficient')
            ->values();

        return response()->json(['data' => $programme]);
    }

    /** Élèves inscrits dans la classe (pour un parent : uniquement ses enfants). */
    public function inscriptions(Request $request, Classe $classe): JsonResponse
    {
        $this->autoriserClasse($request, $classe);

        $query = $classe->inscriptions()->with('eleve:id,matricule,nom,prenoms,sexe');

        if ($request->user()?->hasRole(Role::Parent)) {
            $query->whereIn('eleve_id', $this->tuteurs->idsEnfants($request->user()));
        }

        $inscriptions = $query->get()
            ->map(fn ($inscription): array => [
                'id' => $inscription->id,
                'statut' => $inscription->statut?->value,
                'eleve_id' => $inscription->eleve_id,
                'matricule' => $inscription->eleve?->matricule,
                'nom' => $inscription->eleve?->nom,
                'prenoms' => $inscription->eleve?->prenoms,
                'sexe' => $inscription->eleve?->sexe?->value,
            ]);

        return response()->json(['data' => $inscriptions]);
    }

    /**
     * Un enseignant n'accède qu'à ses classes, un parent qu'aux classes où il a un enfant.
     */
    private function autoriserClasse(Request $request, Classe $classe): void
    {
        if (! $this->accesEnseignant->classeAccessible($request->user(), $classe)) {
            abort(403, 'Accès refusé à cette classe.');
        }
    }
}
