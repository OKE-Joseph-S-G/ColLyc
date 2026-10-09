<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Resources\BulletinResource;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Inscription;
use App\Models\Trimestre;
use App\Models\User;
use App\Rules\ExisteDansLePerimetre;
use App\Services\AccesEnseignantService;
use App\Services\AttestationService;
use App\Services\PdfService;
use App\Services\TuteurCompteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class ClassementController extends Controller
{
    private const SEUIL_HONNEUR_DEFAUT = 14.0;

    public function __construct(
        private readonly AccesEnseignantService $accesEnseignant,
        private readonly TuteurCompteService $tuteurs,
        private readonly PdfService $pdf,
        private readonly AttestationService $attestations,
    ) {}

    /**
     * Classement complet d'une classe pour un trimestre (bulletins déjà générés).
     *
     * @return AnonymousResourceCollection<BulletinResource>
     */
    public function classement(Request $request, Classe $classe): AnonymousResourceCollection
    {
        $this->autoriserClasse($request, $classe);

        return BulletinResource::collection(
            $this->bulletinsDeClasse($request, $classe)->orderBy('rang')->get(),
        );
    }

    /** Palmarès : top N (3 par défaut) d'une classe. */
    public function palmares(Request $request, Classe $classe): AnonymousResourceCollection
    {
        $this->autoriserClasse($request, $classe);

        $taille = max(1, min(10, (int) $request->query('taille', '3')));

        return BulletinResource::collection(
            $this->bulletinsDeClasse($request, $classe)
                ->orderBy('rang')
                ->limit($taille)
                ->get(),
        );
    }

    /**
     * Tableau d'honneur : tous les bulletins du trimestre dont la MG >= seuil.
     *
     * @return AnonymousResourceCollection<BulletinResource>
     */
    public function tableauHonneur(Request $request): AnonymousResourceCollection
    {
        $donnees = $request->validate([
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'seuil' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'classe_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Classe::class, 'classe')],
        ]);

        $seuil = $donnees['seuil'] ?? self::SEUIL_HONNEUR_DEFAUT;

        $query = Bulletin::query()
            ->where('moyenne_generale', '>=', $seuil)
            ->where('trimestre_id', $donnees['trimestre_id']);

        if ($request->user()?->hasRole(Role::Enseignant)) {
            $classes = $this->accesEnseignant->idsClasses($request->user());
            $query->whereIn('inscription_id', function ($sq) use ($classes): void {
                $sq->select('id')->from('inscriptions')->whereIn('classe_id', $classes);
            });
        } elseif ($request->user()?->hasRole(Role::Parent)) {
            $query->whereIn('inscription_id', $this->idsInscriptionsEnfants($request->user()));
        } elseif (isset($donnees['classe_id'])) {
            $query->whereIn('inscription_id', function ($sq) use ($donnees): void {
                $sq->select('id')->from('inscriptions')->where('classe_id', $donnees['classe_id']);
            });
        }

        return BulletinResource::collection(
            $query
                ->with(['inscription.eleve', 'inscription.classe:id,nom', 'trimestre.anneeScolaire'])
                ->orderByDesc('moyenne_generale')
                ->get(),
        );
    }

    /**
     * Attestation d'honneur : 1er de la classe.
     */
    public function attestationPremierDeClasse(Request $request, Classe $classe)
    {
        $this->autoriserClasse($request, $classe);
        $trimestre = $this->trimestreValide($request);

        $bulletin = $this->attestations->premierDeClasse($classe, $trimestre);
        $this->exigerBulletin($bulletin);

        $titre = "Attestation — 1er de la classe {$classe->nom}";

        return $this->pdf->depuisVue(view('pdf.attestation', [
            'titre' => $titre,
            'portee' => "la classe de {$bulletin->inscription->classe->nom}",
            'classe' => $classe,
            'trimestre' => $trimestre,
            'bulletin' => $bulletin,
        ]), Str::slug($titre).'.pdf');
    }

    /**
     * Attestation d'honneur : 1er du cycle (meilleure moyenne générale parmi
     * toutes les classes du même cycle, toutes classes confondues).
     */
    public function attestationPremierDeCycle(Request $request, Classe $classe)
    {
        $this->autoriserClasse($request, $classe);
        $trimestre = $this->trimestreValide($request);

        $bulletin = $this->attestations->premierDuCycle($classe, $trimestre);
        $this->exigerBulletin($bulletin);

        $libelleCycle = ($classe->niveau?->cycle?->value === 'premier') ? 'premier' : 'second';

        return $this->pdf->depuisVue(view('pdf.attestation', [
            'titre' => 'Attestation — 1er du '.$libelleCycle.' cycle',
            'portee' => 'du '.$libelleCycle.' cycle',
            'classe' => $bulletin->inscription->classe,
            'trimestre' => $trimestre,
            'bulletin' => $bulletin,
        ]), 'attestation-1er-'.$libelleCycle.'-cycle.pdf');
    }

    private function trimestreValide(Request $request): Trimestre
    {
        $donnees = $request->validate([
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
        ]);

        return Trimestre::query()->findOrFail($donnees['trimestre_id']);
    }

    private function exigerBulletin(?Bulletin $bulletin): void
    {
        if ($bulletin === null) {
            abort(422, 'Aucun bulletin disponible pour cette période : générez d\'abord les bulletins du trimestre.');
        }
    }

    private function bulletinsDeClasse(Request $request, Classe $classe): Builder
    {
        $trimestreId = null;

        if ($request->filled('trimestre_id')) {
            $valide = $request->validate(['trimestre_id' => ['integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')]]);
            $trimestreId = $valide['trimestre_id'] ?? null;
        }

        return Bulletin::query()
            ->whereIn('inscription_id', function ($sq) use ($classe): void {
                $sq->select('id')->from('inscriptions')->where('classe_id', $classe->id);
            })
            ->when(
                $request->user()?->hasRole(Role::Parent),
                fn ($q) => $q->whereIn('inscription_id', $this->idsInscriptionsEnfants($request->user())),
            )
            ->when($trimestreId !== null, fn ($q) => $q->where('trimestre_id', $trimestreId))
            ->with(['inscription.eleve', 'inscription.classe:id,nom', 'trimestre.anneeScolaire']);
    }

    /**
     * Un enseignant n'accède qu'à ses classes, un parent qu'aux classes
     * où il a un enfant.
     */
    private function autoriserClasse(Request $request, Classe $classe): void
    {
        if (! $this->accesEnseignant->classeAccessible($request->user(), $classe)) {
            abort(403, 'Accès refusé à cette classe.');
        }
    }

    /**
     * Un parent ne voit que les bulletins de ses propres enfants.
     *
     * @return Collection<int, int>
     */
    private function idsInscriptionsEnfants(User $user): Collection
    {
        $idsEnfants = $this->tuteurs->idsEnfants($user);

        if ($idsEnfants->isEmpty()) {
            return collect();
        }

        return Inscription::query()
            ->whereIn('eleve_id', $idsEnfants)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);
    }
}
