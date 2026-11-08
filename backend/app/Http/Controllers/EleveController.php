<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\Sexe;
use App\Enums\StatutInscription;
use App\Http\Resources\EleveResource;
use App\Models\Classe;
use App\Models\Eleve;
use App\Rules\ExisteDansLePerimetre;
use App\Services\AccesEnseignantService;
use App\Services\ExcelService;
use App\Services\NotificationService;
use App\Services\PdfService;
use App\Services\TuteurCompteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class EleveController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AccesEnseignantService $accesEnseignant,
        private readonly TuteurCompteService $tuteurs,
        private readonly ExcelService $excel,
        private readonly PdfService $pdf,
    ) {}

    /** @return AnonymousResourceCollection<EleveResource> */
    public function index(Request $request): AnonymousResourceCollection
    {
        return EleveResource::collection(
            $this->queryEleves($request)
                ->with(['inscriptions' => fn ($q) => $q->latest('date_inscription'), 'inscriptions.classe', 'tuteurs:id,email_modifie_le'])
                ->paginate((int) $request->query('par_page', '50')),
        );
    }

    /** Export Excel (.xlsx) de la liste des élèves (filtres de l'index appliqués). */
    public function exporterExcel(Request $request): Response
    {
        $eleves = $this->queryEleves($request)
            ->with(['inscriptions' => fn ($q) => $q->latest('date_inscription'), 'inscriptions.classe'])
            ->get();

        $lignes = $eleves->map(fn (Eleve $eleve): array => [
            $eleve->matricule,
            $eleve->nom,
            $eleve->prenoms,
            $eleve->sexe?->value,
            $eleve->date_naissance?->toDateString(),
            $eleve->tuteur_telephone ?? '',
            $eleve->tuteur_email ?? '',
            $eleve->inscriptions->sortByDesc('date_inscription')->first()?->classe?->nom ?? '',
        ]);

        return $this->excel->depuisDonnees(
            'eleves.xlsx',
            'Élèves',
            ['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Né(e) le', 'Téléphone tuteur', 'Email tuteur', 'Classe actuelle'],
            $lignes,
        );
    }

    /** Export PDF (tableau imprimable) de la liste des élèves. */
    public function exporterPdf(Request $request): Response
    {
        $eleves = $this->queryEleves($request)
            ->with(['inscriptions' => fn ($q) => $q->latest('date_inscription'), 'inscriptions.classe'])
            ->get();

        $vue = view('eleves.liste', ['eleves' => $eleves]);

        return $this->pdf->depuisVue($vue, 'eleves.pdf', 'landscape');
    }

    /** Base de requête commune (index + exports) avec les mêmes filtres. */
    private function queryEleves(Request $request): Builder
    {
        return Eleve::query()
            ->when(
                $this->estEnseignant($request),
                fn ($q) => $this->limiterAuxClassesEnseignant($q, $request),
            )
            ->when(
                $this->estParent($request),
                fn ($q) => $q->whereIn('id', $this->tuteurs->idsEnfants($request->user())),
            )
            ->when(
                $request->filled('recherche'),
                fn ($q) => $q->where(fn ($qq) => $qq
                    ->where('nom', 'like', '%'.$request->string('recherche').'%')
                    ->orWhere('prenoms', 'like', '%'.$request->string('recherche').'%')
                    ->orWhere('matricule', 'like', '%'.$request->string('recherche').'%')),
            )
            ->when(
                in_array($request->query('sexe'), ['M', 'F'], true),
                fn ($q) => $q->where('sexe', $request->query('sexe')),
            )
            ->when(
                $request->filled('classe_id'),
                fn ($q) => $q->whereHas('inscriptions', fn ($qq) => $qq
                    ->where('classe_id', (int) $request->query('classe_id'))
                    ->where('statut', StatutInscription::Actif)),
            )
            ->orderBy('nom')
            ->orderBy('prenoms');
    }

    /**
     * Crée un élève et, si une classe est fournie, l'inscrit immédiatement
     * (l'élève apparaît alors dans la liste des élèves de cette classe).
     */
    public function store(Request $request): EleveResource
    {
        $donnees = $request->validate([
            'matricule' => ['required', 'string', 'max:30', 'unique:eleves,matricule'],
            'nom' => ['required', 'string', 'max:255'],
            'prenoms' => ['required', 'string', 'max:255'],
            'sexe' => ['required', Rule::enum(Sexe::class)],
            'date_naissance' => ['required', 'date', 'before:today'],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string'],
            'tuteur_nom' => ['nullable', 'string', 'max:255'],
            'tuteur_telephone' => ['nullable', 'string', 'max:30'],
            'tuteur_email' => ['nullable', 'email'],
            'classe_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Classe::class, 'classe')],
        ]);

        $eleve = DB::transaction(function () use ($donnees): Eleve {
            $eleve = Eleve::query()->create(Arr::except($donnees, ['classe_id']));

            if (filled($donnees['classe_id'] ?? null)) {
                $classe = Classe::query()->findOrFail($donnees['classe_id']);

                $eleve->inscriptions()->create([
                    'classe_id' => $classe->id,
                    'annee_scolaire_id' => $classe->annee_scolaire_id,
                    'date_inscription' => now()->toDateString(),
                ]);
            }

            return $eleve;
        });

        $eleve->load('inscriptions.classe');

        $this->tuteurs->assurerCompteTuteur($eleve);

        $this->notifierInscription($eleve);

        return new EleveResource($eleve->load('tuteurs:id,email_modifie_le'));
    }

    public function show(Request $request, Eleve $eleve): EleveResource
    {
        if ($this->estEnseignant($request)) {
            $classesEleve = $eleve->inscriptions()->where('statut', StatutInscription::Actif)->pluck('classe_id');

            if ($this->accesEnseignant->idsClasses($request->user())->intersect($classesEleve)->isEmpty()) {
                abort(403, 'Accès refusé à cet élève.');
            }
        }

        if ($this->estParent($request) && ! $this->tuteurs->estEnfant($request->user(), $eleve)) {
            abort(403, 'Accès refusé à cet élève.');
        }

        return new EleveResource($eleve->load('inscriptions.classe.niveau', 'tuteurs:id,email_modifie_le'));
    }

    public function update(Request $request, Eleve $eleve): EleveResource
    {
        $donnees = $request->validate([
            'matricule' => ['sometimes', 'string', 'max:30', Rule::unique('eleves', 'matricule')->ignoreModel($eleve)],
            'nom' => ['sometimes', 'string', 'max:255'],
            'prenoms' => ['sometimes', 'string', 'max:255'],
            'sexe' => ['sometimes', Rule::enum(Sexe::class)],
            'date_naissance' => ['sometimes', 'date', 'before:today'],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string'],
            'tuteur_nom' => ['nullable', 'string', 'max:255'],
            'tuteur_telephone' => ['nullable', 'string', 'max:30'],
            'tuteur_email' => ['nullable', 'email'],
        ]);

        $eleve->update($donnees);

        $this->tuteurs->assurerCompteTuteur($eleve);

        return new EleveResource($eleve);
    }

    public function destroy(Eleve $eleve): Response
    {
        $eleve->delete();

        return response()->noContent();
    }

    public function supprimerDefinitivement(int $eleve): Response
    {
        Eleve::withTrashed()->findOrFail($eleve)->forceDelete();

        return response()->noContent();
    }

    /** Corbeille : élèves archivés (suppression douce). */
    public function archives(Request $request): AnonymousResourceCollection
    {
        $eleves = Eleve::query()
            ->onlyTrashed()
            ->when(
                $request->filled('recherche'),
                fn ($q) => $q->where(fn ($qq) => $qq
                    ->where('nom', 'like', '%'.$request->string('recherche').'%')
                    ->orWhere('prenoms', 'like', '%'.$request->string('recherche').'%')
                    ->orWhere('matricule', 'like', '%'.$request->string('recherche').'%')),
            )
            ->with(['inscriptions' => fn ($q) => $q->latest('date_inscription'), 'inscriptions.classe', 'tuteurs:id,email_modifie_le'])
            ->orderByDesc('deleted_at')
            ->paginate((int) $request->query('par_page', '50'));

        return EleveResource::collection($eleves);
    }

    public function restaurer(int $eleve): Response
    {
        Eleve::withTrashed()->findOrFail($eleve)->restore();

        return response()->noContent();
    }

    /**
     * Changement de classe en cours d'année : l'inscription de l'année est
     * réaffectée (statut actif + nouvelle classe), les notes restent en historique.
     */
    public function changerClasse(Request $request, Eleve $eleve): EleveResource
    {
        $donnees = $request->validate([
            'classe_id' => ['required', 'integer', new ExisteDansLePerimetre(Classe::class, 'classe')],
        ]);

        $nouvelleClasse = Classe::query()->findOrFail($donnees['classe_id']);

        if ($nouvelleClasse->annee_scolaire_id === null) {
            return response()->json([
                'message' => 'Cette classe ne référence aucune année scolaire.',
            ], 422);
        }

        DB::transaction(function () use ($eleve, $nouvelleClasse): void {
            $inscription = $eleve->inscriptions()
                ->where('annee_scolaire_id', $nouvelleClasse->annee_scolaire_id)
                ->first();

            if ($inscription !== null) {
                if ($inscription->classe_id === $nouvelleClasse->id) {
                    abort(422, "L'élève est déjà inscrit en {$nouvelleClasse->nom}.");
                }

                $inscription->update([
                    'classe_id' => $nouvelleClasse->id,
                    'statut' => StatutInscription::Actif,
                    'date_inscription' => now()->toDateString(),
                ]);

                return;
            }

            $eleve->inscriptions()->create([
                'classe_id' => $nouvelleClasse->id,
                'annee_scolaire_id' => $nouvelleClasse->annee_scolaire_id,
                'date_inscription' => now()->toDateString(),
            ]);
        });

        $eleve->load('inscriptions.classe');

        $this->notifications->notifierDirectionDeLEtablissement(
            $nouvelleClasse->etablissement_id,
            'Changement de classe',
            "{$eleve->prenoms} {$eleve->nom} rejoint désormais la classe {$nouvelleClasse->nom}.",
            'repeat',
            'info',
            [
                'Élève' => trim("{$eleve->prenoms} {$eleve->nom}"),
                'Nouvelle classe' => $nouvelleClasse->nom,
            ],
        );

        return new EleveResource($eleve);
    }

    private function notifierInscription(Eleve $eleve): void
    {
        $derniereInscription = $eleve->inscriptions->sortByDesc('date_inscription')->first();
        $nomEleve = trim("{$eleve->prenoms} {$eleve->nom}");
        $details = [
            'Nom complet' => $nomEleve,
            'Matricule' => $eleve->matricule,
            'Sexe' => $eleve->sexe === Sexe::Masculin ? 'Garçon' : 'Fille',
        ];

        if ($derniereInscription?->classe !== null) {
            $titre = 'Nouvel élève inscrit';
            $message = "{$nomEleve} vient d'être inscrit(e) en {$derniereInscription->classe->nom}.";
            $details['Classe'] = $derniereInscription->classe->nom;

            $this->notifications->notifierDirectionDeLEtablissement(
                $eleve->etablissement_id,
                $titre,
                $message,
                'user-plus',
                'succes',
                $details,
            );

            return;
        }

        $this->notifications->notifierDirectionDeLEtablissement(
            $eleve->etablissement_id,
            'Nouvel élève ajouté',
            "{$nomEleve} a été ajouté au registre des élèves.",
            'user-plus',
            'succes',
            $details,
        );
    }

    private function estEnseignant(Request $request): bool
    {
        return $request->user()?->hasRole(Role::Enseignant) ?? false;
    }

    private function estParent(Request $request): bool
    {
        return $request->user()?->hasRole(Role::Parent) ?? false;
    }

    /** Seuls les élèves inscrits (statut actif) dans les classes du prof sont visibles. */
    private function limiterAuxClassesEnseignant($query, Request $request): void
    {
        $query->whereIn('id', function ($sq) use ($request): void {
            $sq->select('eleve_id')
                ->from('inscriptions')
                ->where('statut', StatutInscription::Actif->value)
                ->whereIn('classe_id', $this->accesEnseignant->idsClasses($request->user()));
        });
    }
}
