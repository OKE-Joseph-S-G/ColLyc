<?php

namespace App\Http\Controllers;

use App\Http\Resources\BulletinResource;
use App\Models\AlerteEnvoyee;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use App\Services\PdfService;
use App\Services\ScolariteService;
use App\Services\TuteurCompteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

final class EspaceParentController extends Controller
{
    public function __construct(
        private readonly TuteurCompteService $tuteur,
        private readonly PdfService $pdf,
        private readonly ScolariteService $scolarite,
    ) {}

    /**
     * Enfants du parent (dashboard) : inscription en cours + résumé du dernier bulletin.
     */
    public function enfants(Request $request): JsonResponse
    {
        $trimestre = $this->trimestreCourant();

        $data = $this->tuteur->enfantsDe($request->user())->map(function (Eleve $eleve): array {
            $inscription = $this->inscriptionActuelle($eleve);
            $bulletin = $inscription?->bulletins()->orderByDesc('trimestre_id')->first();

            return [
                'id' => $eleve->id,
                'nom' => $eleve->nom,
                'prenoms' => $eleve->prenoms,
                'matricule' => $eleve->matricule,
                'sexe' => $eleve->sexe?->value,
                'classe' => $inscription?->classe?->nom,
                'classe_id' => $inscription?->classe_id,
                'dernier_bulletin' => $bulletin ? [
                    'bulletin_id' => $bulletin->id,
                    'trimestre' => $bulletin->trimestre_id,
                    'moyenne_generale' => (float) $bulletin->moyenne_generale,
                    'rang' => $bulletin->rang,
                    'effectif_classe' => $bulletin->effectif_classe,
                    'mention' => $bulletin->mention?->label(),
                ] : null,
            ];
        });

        return response()->json(['data' => $data->values()]);
    }

    /** Bulletins complets d'un enfant du parent (tous trimestres). */
    public function bulletinsEnfant(Request $request, Eleve $eleve): AnonymousResourceCollection
    {
        if (! $this->tuteur->estEnfant($request->user(), $eleve)) {
            abort(404, 'Élève introuvable pour ce compte.');
        }

        $this->scolarite->bloquerSiFraisImpayes($eleve);

        $bulletins = Bulletin::query()
            ->whereIn('inscription_id', $eleve->inscriptions()->pluck('id'))
            ->with([
                'inscription.eleve',
                'inscription.classe:id,nom',
                'trimestre.anneeScolaire',
                'bulletinMatieres.matiere',
            ])
            ->orderBy('trimestre_id')
            ->get()
            ->sortByDesc(fn (Bulletin $b): int => $b->trimestre_id)
            ->values();

        return BulletinResource::collection($bulletins);
    }

    /**
     * Palmarès vu par un parent :
     * â€” rang de son/ses enfant(s) dans la classe ;
     * - Top 3 de la/les class(es) concernée(s) ;
     * â€” 1er de chaque promotion (classe) pour le trimestre ;
     * - 1er de l'établissement (meilleure MG parmi les premiers).
     */
    public function palmares(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'trimestre_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'eleve_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Eleve::class)],
        ]);

        $trimestreId = $donnees['trimestre_id'] ?? $this->trimestreCourant()?->id;

        if ($trimestreId === null) {
            return response()->json(['data' => null]);
        }

        $enfants = $this->tuteur->enfantsDe($request->user());

        if (isset($donnees['eleve_id'])) {
            $enfants = $enfants->filter(fn (Eleve $e): bool => $e->id === (int) $donnees['eleve_id'])->values();
        }

        $classesIds = $enfants
            ->map(fn (Eleve $e): ?int => $this->inscriptionActuelle($e)?->classe_id)
            ->filter()
            ->unique()
            ->values();

        $bulletinsEnfants = $enfants->map(fn (Eleve $e): ?Bulletin => $this->dernierBulletin($e, $trimestreId))
            ->filter()
            ->values();

        // Top 3 par classe des enfants du parent.
        $topClasses = $this->topParClasse($trimestreId, $classesIds);

        $premiersClasses = Bulletin::query()
            ->where('trimestre_id', $trimestreId)
            ->where('rang', 1)
            ->with(['inscription.eleve', 'inscription.classe:id,nom', 'trimestre.anneeScolaire'])
            ->orderByDesc('moyenne_generale')
            ->get();

        $premierEtablissement = $premiersClasses->first();

        return response()->json([
            'data' => [
                'trimestre_id' => $trimestreId,
                'enfants' => $bulletinsEnfants->map(fn (Bulletin $b): array => [
                    'bulletin_id' => $b->id,
                    'eleve' => [
                        'nom' => $b->inscription?->eleve?->nom,
                        'prenoms' => $b->inscription?->eleve?->prenoms,
                        'matricule' => $b->inscription?->eleve?->matricule,
                        'classe' => $b->inscription?->classe?->nom,
                    ],
                    'rang' => $b->rang,
                    'effectif_classe' => $b->effectif_classe,
                    'moyenne_generale' => (float) $b->moyenne_generale,
                    'mention' => $b->mention?->label(),
                ])->values(),
                'top_classes' => BulletinResource::collection($topClasses),
                'premiers_classes' => BulletinResource::collection($premiersClasses),
                'premier_etablissement' => $premierEtablissement
                    ? new BulletinResource($premierEtablissement->loadMissing(['inscription.eleve', 'inscription.classe:id,nom', 'trimestre.anneeScolaire']))
                    : null,
            ],
        ]);
    }

    /** Le bulletin d'un enfant (rang et moyenne) pour un trimestre donné. */
    private function dernierBulletin(Eleve $eleve, int $trimestreId): ?Bulletin
    {
        return Bulletin::query()
            ->where('trimestre_id', $trimestreId)
            ->whereIn('inscription_id', $eleve->inscriptions()->pluck('id'))
            ->with(['inscription.eleve', 'inscription.classe:id,nom'])
            ->orderByDesc('trimestre_id')
            ->first();
    }

    /** Top 3 par classe concernée (les enfants du parent). */
    private function topParClasse(int $trimestreId, Collection $classesIds): Collection
    {
        $top = new Collection;

        foreach ($classesIds as $classeId) {
            $top = $top->concat(
                Bulletin::query()
                    ->where('trimestre_id', $trimestreId)
                    ->whereIn('inscription_id', function ($q) use ($classeId): void {
                        $q->select('id')->from('inscriptions')->where('classe_id', $classeId);
                    })
                    ->with(['inscription.eleve', 'inscription.classe:id,nom', 'trimestre.anneeScolaire'])
                    ->orderBy('rang')
                    ->limit(3)
                    ->get(),
            );
        }

        return $top;
    }

    private function inscriptionActuelle(Eleve $eleve): ?Inscription
    {
        return $eleve->inscriptions->first();
    }

    private function trimestreCourant(): ?Trimestre
    {
        return Trimestre::query()->where('actif', true)->first() ?? Trimestre::query()->latest('id')->first();
    }

    /** Un parent n'accède qu'aux élèves qui lui sont rattachés. */
    private function verifierEnfant(Request $request, Eleve $eleve): void
    {
        if (! $this->tuteur->estEnfant($request->user(), $eleve)) {
            abort(404, 'Élève introuvable pour ce compte.');
        }
    }

    /** Situation financière d'un enfant : frais de l'année + paiements du parent. */
    public function situationFinanciere(Request $request, Eleve $eleve): JsonResponse
    {
        $this->verifierEnfant($request, $eleve);

        $annee = AnneeScolaire::query()->where('active', true)->first()
            ?? AnneeScolaire::query()->latest('id')->first();

        $frais = Frais::query()
            ->when($annee !== null, fn ($q) => $q->where('annee_scolaire_id', $annee->id))
            ->get()
            ->map(function (Frais $frais) use ($eleve): array {
                $paye = (int) $eleve->paiements()
                    ->where('frais_id', $frais->id)
                    ->where('statut', 'paye')
                    ->sum('montant');
                $enAttente = (int) $eleve->paiements()
                    ->where('frais_id', $frais->id)
                    ->where('statut', 'en_attente')
                    ->sum('montant');

                return [
                    'frais_id' => $frais->id,
                    'libelle' => $frais->libelle,
                    'montant' => $frais->montant,
                    'obligatoire' => (bool) $frais->obligatoire,
                    'echeance' => $frais->echeance?->toDateString(),
                    'paye' => $paye,
                    'en_attente' => $enAttente,
                    'restant' => max(0, $frais->montant - ($paye + $enAttente)),
                ];
            });

        $paiements = $eleve->paiements()
            ->with('frais:id,libelle')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (Paiement $paiement): array => [
                'id' => $paiement->id,
                'frais_libelle' => $paiement->frais?->libelle,
                'montant' => $paiement->montant,
                'date_paiement' => $paiement->date_paiement?->toDateString(),
                'mode_paiement' => $paiement->mode_paiement,
                'reference' => $paiement->reference,
                'recu_numero' => $paiement->recu_numero,
                'statut' => $paiement->statut,
            ])->values();

        return response()->json([
            'data' => [
                'annee_scolaire' => $annee?->libelle,
                'frais' => $frais->values(),
                'paiements' => $paiements,
            ],
        ]);
    }

    /** Récapitulatif annuel d'un enfant (tous trimestres). */
    public function recapEnfant(Request $request, Eleve $eleve): JsonResponse
    {
        $this->verifierEnfant($request, $eleve);
        $this->scolarite->bloquerSiFraisImpayes($eleve);

        $bulletins = Bulletin::query()
            ->whereIn('inscription_id', $eleve->inscriptions()->pluck('id'))
            ->with(['trimestre.anneeScolaire', 'inscription.classe:id,nom'])
            ->orderBy('trimestre_id')
            ->get();

        $annee = $bulletins->first()?->trimestre?->anneeScolaire;

        $trimestres = $bulletins->map(fn (Bulletin $b): array => [
            'trimestre' => $b->trimestre?->numero,
            'annee_scolaire' => $b->trimestre?->anneeScolaire?->libelle,
            'moyenne_generale' => (float) $b->moyenne_generale,
            'rang' => $b->rang,
            'effectif_classe' => $b->effectif_classe,
            'mention' => $b->mention?->label(),
            'decision' => $b->decision?->label(),
        ])->values();

        $moyennes = $bulletins->pluck('moyenne_generale')->filter();

        return response()->json([
            'data' => [
                'eleve' => [
                    'matricule' => $eleve->matricule,
                    'nom' => $eleve->nom,
                    'prenoms' => $eleve->prenoms,
                    'classe' => $bulletins->first()?->inscription?->classe?->nom,
                ],
                'annee_scolaire' => $annee?->libelle,
                'moyenne_annuelle' => $moyennes->isEmpty() ? null : round((float) $moyennes->avg(), 2),
                'trimestres' => $trimestres,
            ],
        ]);
    }

    /** Relevé annuel imprimable (PDF) d'un enfant. */
    public function recapEnfantPdf(Request $request, Eleve $eleve): Response
    {
        $this->verifierEnfant($request, $eleve);
        $this->scolarite->bloquerSiFraisImpayes($eleve);

        $bulletins = Bulletin::query()
            ->whereIn('inscription_id', $eleve->inscriptions()->pluck('id'))
            ->with(['trimestre.anneeScolaire', 'inscription.classe.etablissement'])
            ->orderBy('trimestre_id')
            ->get();

        $vue = view('bulletins.releve-annuel', [
            'eleve' => $eleve,
            'bulletins' => $bulletins,
            'anneeLibelle' => $bulletins->first()?->trimestre?->anneeScolaire?->libelle ?? '',
            'etablissement' => $bulletins->first()?->inscription?->classe?->etablissement,
        ]);

        return $this->pdf->depuisVue($vue, 'releve-'.$eleve->matricule.'.pdf');
    }

    /** Alertes IA émises pour un enfant (absences, notes, conduite...). */
    public function alertesEnfant(Request $request, Eleve $eleve): JsonResponse
    {
        $this->verifierEnfant($request, $eleve);

        $alertes = AlerteEnvoyee::query()
            ->where('eleve_id', $eleve->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (AlerteEnvoyee $alerte): array => [
                'id' => $alerte->id,
                'type' => $alerte->type,
                'canal' => $alerte->canal,
                'detail' => $alerte->detail,
                'periode' => $alerte->periode,
                'cree_le' => $alerte->created_at?->diffForHumans(),
            ])->values();

        return response()->json(['data' => $alertes]);
    }
}
