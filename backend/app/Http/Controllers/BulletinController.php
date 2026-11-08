<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Resources\BulletinResource;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use App\Services\AccesEnseignantService;
use App\Services\BulletinService;
use App\Services\NotificationService;
use App\Services\PdfService;
use App\Services\ScolariteService;
use App\Services\TuteurCompteService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class BulletinController extends Controller
{
    public function __construct(
        private readonly BulletinService $bulletinService,
        private readonly PdfService $pdf,
        private readonly NotificationService $notifications,
        private readonly TuteurCompteService $tuteur,
        private readonly ScolariteService $scolarite,
    ) {}

    /** Génère (ou régénère) les bulletins d'une classe pour un trimestre. */
    public function generer(Request $request): AnonymousResourceCollection
    {
        $donnees = $request->validate([
            'classe_id' => ['required', 'integer', new ExisteDansLePerimetre(Classe::class, 'classe')],
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
        ]);

        $classe = Classe::query()->findOrFail($donnees['classe_id']);
        $trimestre = Trimestre::query()->findOrFail($donnees['trimestre_id']);

        $bulletins = $this->bulletinService->genererPourClasse($classe, $trimestre);

        if ($bulletins->isNotEmpty()) {
            $bulletins->load('inscription.eleve');

            $this->notifications->notifierDirectionDeLEtablissement(
                $classe->etablissement_id,
                'Bulletins générés',
                "{$bulletins->count()} bulletins ont été générés pour la classe {$classe->nom} (T{$trimestre->numero}).",
                'file-text',
                'succes',
                [
                    'Classe' => $classe->nom,
                    'Trimestre' => 'T'.$trimestre->numero,
                    'Bulletins générés' => $bulletins->count(),
                    'État' => 'Prêts à être imprimés (PDF)',
                ],
            );

            $this->notifications->notifierParents(
                $bulletins->map(fn (Bulletin $b): ?Eleve => $b->inscription?->eleve)->filter()->values(),
                'Bulletin disponible',
                "Le bulletin de votre enfant pour le trimestre T{$trimestre->numero} ({$classe->nom}) est disponible dans votre espace.",
                'file-text',
                'succes',
                ['Classe' => $classe->nom],
            );
        }

        return BulletinResource::collection($bulletins->load(['inscription.eleve', 'inscription.classe:id,nom', 'trimestre.anneeScolaire', 'bulletinMatieres.matiere']));
    }

    public function show(Request $request, Bulletin $bulletin): BulletinResource
    {
        $this->authoriserParent($request, $bulletin);

        if ($request->user()?->hasRole(Role::Parent) && $bulletin->inscription?->eleve !== null) {
            $this->scolarite->bloquerSiFraisImpayes($bulletin->inscription->eleve);
        }

        return new BulletinResource(
            $bulletin->load([
                'inscription.eleve',
                'inscription.classe.niveau',
                'trimestre.anneeScolaire',
                'bulletinMatieres.matiere',
            ]),
        );
    }

    /** Téléchargement du bulletin au format PDF (modèle officiel béninois). */
    public function pdf(Request $request, Bulletin $bulletin): Response
    {
        $this->authoriserParent($request, $bulletin);

        if ($request->user()?->hasRole(Role::Parent) && $bulletin->inscription?->eleve !== null) {
            $this->scolarite->bloquerSiFraisImpayes($bulletin->inscription->eleve);
        }

        $bulletin->load([
            'inscription.eleve',
            'inscription.classe.etablissement',
            'trimestre.anneeScolaire',
            'bulletinMatieres' => fn ($q) => $q->orderByDesc('est_conduite')->orderBy('matiere_id'),
            'bulletinMatieres.matiere:id,code,nom,est_conduite',
        ]);

        $lignes = $bulletin->bulletinMatieres
            ->map(fn ($ligne): array => [
                'nom' => $ligne->matiere?->nom ?? '?',
                'est_conduite' => (bool) $ligne->est_conduite,
                'nb_interros' => $ligne->nb_interros,
                'moyenne_interros' => (float) $ligne->moyenne_interros,
                'nb_devoirs' => $ligne->nb_devoirs,
                'moyenne_devoirs' => (float) $ligne->moyenne_devoirs,
                'moyenne_matiere' => (float) $ligne->moyenne_matiere,
                'coefficient' => $ligne->coefficient,
                'moyenne_ponderee' => (float) $ligne->moyenne_ponderee,
                'rang_matiere' => $ligne->rang_matiere,
                'appreciation' => $ligne->appreciation,
            ])
            ->values();

        $eleve = [
            'matricule' => $bulletin->inscription?->eleve?->matricule ?? '—',
            'nom' => $bulletin->inscription?->eleve?->nom ?? '',
            'prenoms' => $bulletin->inscription?->eleve?->prenoms ?? '',
            'sexe' => $bulletin->inscription?->eleve?->sexe?->value ?? '',
        ];

        $vue = view('bulletins.pdf', [
            'bulletin' => $bulletin,
            'lignes' => $lignes,
            'eleve' => $eleve,
            'anneeLibelle' => $bulletin->trimestre?->anneeScolaire?->libelle ?? '',
            'mention' => $bulletin->mention?->label() ?? 'Insuffisant',
            'decision' => $bulletin->decision?->label() ?? '—',
        ]);

        return $this->pdf->depuisVue(
            $vue,
            sprintf('bulletin-%s-T%d.pdf', $eleve['matricule'], $bulletin->trimestre?->numero),
        );
    }

    /**
     * Un parent n'accède qu'aux bulletins de ses enfants ; un enseignant
     * uniquement aux bulletins de ses classes ; la direction à tout.
     */
    private function authoriserParent(Request $request, Bulletin $bulletin): void
    {
        $user = $request->user();

        if ($user?->hasRole(Role::Parent)) {
            $eleve = $bulletin->inscription?->eleve;

            if ($eleve === null || ! $this->tuteur->estEnfant($user, $eleve)) {
                abort(404, 'Bulletin introuvable.');
            }

            return;
        }

        if ($user?->hasRole(Role::Enseignant)) {
            $classe = $bulletin->inscription?->classe;

            if ($classe !== null && app(AccesEnseignantService::class)->classeAccessible($user, $classe)) {
                return;
            }

            abort(404, 'Bulletin introuvable.');
        }
    }
}
