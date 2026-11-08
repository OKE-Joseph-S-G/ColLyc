<?php

namespace App\Http\Controllers;

use App\Enums\NoteStatut;
use App\Enums\Role;
use App\Enums\Sexe;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\TuteurCompteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function __construct(
        private readonly TuteurCompteService $tuteurs,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user?->hasRole(Role::Parent)) {
            return $this->tableauDeBordParent($user);
        }

        // Le tableau de bord est pédagogique (moyennes, taux de réussite,
        // bulletins) : le comptable n'y a pas sa place. Son écran est la caisse,
        // et l'API le lui dit explicitement plutôt que de lui servir des
        // chiffres qu'il ne doit pas lire.
        if ($user?->hasRole(Role::Comptable)) {
            abort(403, 'Le tableau de bord pédagogique est réservé à la direction et aux enseignants. Votre espace est la comptabilité.');
        }

        $classesCount = Classe::count();
        $elevesCount = Eleve::count();

        $trimestreActif = $this->trimestreActif();
        $anneeId = $this->anneeActiveId();
        $annee = ($trimestreActif && $trimestreActif->anneeScolaire) ? $trimestreActif->anneeScolaire->libelle : '—';
        $trimNumero = $trimestreActif ? "T{$trimestreActif->numero}" : '—';

        // Notes retenues : validées, de l'année scolaire en cours uniquement.
        $notesAnnee = Note::query()
            ->where('statut', NoteStatut::Validee->value)
            ->when($anneeId !== null, fn (Builder $q) => $q->whereHas(
                'inscription',
                fn (Builder $sq) => $sq->where('annee_scolaire_id', $anneeId),
            ));
        $notesCount = (clone $notesAnnee)->count();

        // =====================================================
        // Moyennes par classe (données RÉELLES uniquement)
        // =====================================================
        $moyParClasse = $this->moyennesParClasse(null, $anneeId);

        $labelsNiveau = $moyParClasse->pluck('classe_nom')->toArray();
        $moyParNiveauData = $moyParClasse->pluck('moyenne')->map(fn ($v) => round((float) $v, 1))->toArray();

        // Moyenne générale réelle de tout l'établissement
        $moyGeneraleRaw = (clone $notesAnnee)->avg('valeur');
        $moyGenerale = $moyGeneraleRaw !== null ? round((float) $moyGeneraleRaw, 2) : null;

        // =====================================================
        // Taux de réussite RÉEL
        // =====================================================
        $bulletinsAnnee = Bulletin::query()
            ->when($anneeId !== null, fn (Builder $q) => $q->whereHas(
                'trimestre',
                fn (Builder $sq) => $sq->where('annee_scolaire_id', $anneeId),
            ));
        $totalBulletins = (clone $bulletinsAnnee)->count();
        $bulletinsAdmis = (clone $bulletinsAnnee)->where('moyenne_generale', '>=', 10)->count();
        $tauxReussite = $totalBulletins > 0 ? round(($bulletinsAdmis / $totalBulletins) * 100) : null;

        // =====================================================
        // Distribution des mentions (données RÉELLES)
        // =====================================================
        $graphMentionsSeries = $this->repartitionMentions($bulletinsAnnee);

        // =====================================================
        // Répartition par sexe et effectifs par classe (RÉEL)
        // =====================================================
        $repartitionGenre = Eleve::query()
            ->selectRaw('sexe, COUNT(*) as total')
            ->groupBy('sexe')
            ->pluck('total', 'sexe');

        $graphGenreSeries = [
            (int) ($repartitionGenre[Sexe::Masculin->value] ?? 0),
            (int) ($repartitionGenre[Sexe::Feminin->value] ?? 0),
        ];

        $effectifsParClasse = $this->effectifsParClasse($anneeId);
        $labelsEffectifs = $effectifsParClasse->pluck('classe_nom')->toArray();
        $effectifsData = $effectifsParClasse->pluck('effectif')->map(fn ($v) => (int) $v)->toArray();

        // =====================================================
        // Alertes IA — élèves avec moyenne < 10 (données RÉELLES)
        // =====================================================
        $alertesIA = $this->alertesEnDifficulte(Inscription::query()->when(
            $anneeId !== null,
            fn (Builder $q) => $q->where('annee_scolaire_id', $anneeId),
        ));

        // =====================================================
        // Recouvrement de la scolarité (impayés de l'année en cours)
        // =====================================================
        $scolarite = $this->situationScolarite($anneeId);

        // =====================================================
        // Graphique tendance (données RÉELLES)
        // =====================================================
        $tendance = $moyGenerale !== null ? array_fill(0, 10, $moyGenerale) : [];
        $objectif = $moyGenerale !== null ? array_fill(0, 10, 12) : [];

        return response()->json([
            'stats' => [
                'classes' => $classesCount,
                'eleves' => $elevesCount,
                'notes' => $notesCount,
                'annee' => $annee,
                'trimestreActif' => $trimNumero,
                'taux_reussite' => $tauxReussite,
                'moy_generale' => $moyGenerale,
            ],
            'graphMoyennesSeries' => count($tendance) > 0 ? [
                ['name' => 'Moyenne Générale', 'data' => $tendance],
                ['name' => 'Objectif Établissement', 'data' => $objectif],
            ] : [],
            'graphMentionsSeries' => $graphMentionsSeries,
            'graphGenreSeries' => $graphGenreSeries,
            'graphEffectifsSeries' => count($effectifsData) > 0 ? [
                ['name' => 'Effectif', 'data' => $effectifsData],
            ] : [],
            'labelsEffectifs' => $labelsEffectifs,
            'graphSeriesSeries' => count($moyParNiveauData) > 0 ? [
                ['name' => 'Moy. par classe', 'data' => $moyParNiveauData],
            ] : [],
            'labelsNiveau' => $labelsNiveau,
            'alertesIA' => $alertesIA,
            'scolarite' => $scolarite,
            'predictionsBEPC' => [],
        ]);
    }

    /**
     * Tableau de bord d'un parent : strictement les données de SES enfants
     * (aucune statistique d'établissement, aucun nom d'élève tiers).
     */
    private function tableauDeBordParent(User $user): JsonResponse
    {
        $idsEnfants = $this->tuteurs->idsEnfants($user);

        $inscriptionsEnfants = Inscription::query()->whereIn('eleve_id', $idsEnfants);
        $idsInscriptions = (clone $inscriptionsEnfants)->pluck('id');

        $trimestreActif = $this->trimestreActif();
        $anneeId = $this->anneeActiveId();
        $annee = ($trimestreActif && $trimestreActif->anneeScolaire) ? $trimestreActif->anneeScolaire->libelle : '—';
        $trimNumero = $trimestreActif ? "T{$trimestreActif->numero}" : '—';

        $moyParClasse = $this->moyennesParClasse($idsInscriptions, $anneeId);

        $labelsNiveau = $moyParClasse->pluck('classe_nom')->toArray();
        $moyParNiveauData = $moyParClasse->pluck('moyenne')->map(fn ($v) => round((float) $v, 1))->toArray();

        $notesEnfants = Note::query()
            ->whereIn('inscription_id', $idsInscriptions)
            ->where('statut', NoteStatut::Validee->value);
        $moyGeneraleRaw = (clone $notesEnfants)->avg('valeur');
        $moyGenerale = $moyGeneraleRaw !== null ? round((float) $moyGeneraleRaw, 2) : null;

        $bulletinsEnfants = Bulletin::query()
            ->whereIn('inscription_id', $idsInscriptions)
            ->when($anneeId !== null, fn (Builder $q) => $q->whereHas(
                'trimestre',
                fn (Builder $sq) => $sq->where('annee_scolaire_id', $anneeId),
            ));
        $totalBulletins = (clone $bulletinsEnfants)->count();
        $bulletinsAdmis = (clone $bulletinsEnfants)->where('moyenne_generale', '>=', 10)->count();
        $tauxReussite = $totalBulletins > 0 ? round(($bulletinsAdmis / $totalBulletins) * 100) : null;

        $graphMentionsSeries = $this->repartitionMentions($bulletinsEnfants);

        $alertesIA = $this->alertesEnDifficulte(Inscription::query()
            ->whereIn('eleve_id', $idsEnfants)
            ->when($anneeId !== null, fn (Builder $q) => $q->where('annee_scolaire_id', $anneeId)));

        $tendance = $moyGenerale !== null ? array_fill(0, 10, $moyGenerale) : [];
        $objectif = $moyGenerale !== null ? array_fill(0, 10, 12) : [];

        return response()->json([
            'stats' => [
                'classes' => $idsInscriptions->isEmpty() ? 0 : (clone $inscriptionsEnfants)->distinct()->count('classe_id'),
                'eleves' => $idsEnfants->count(),
                'notes' => (clone $notesEnfants)->count(),
                'annee' => $annee,
                'trimestreActif' => $trimNumero,
                'taux_reussite' => $tauxReussite,
                'moy_generale' => $moyGenerale,
            ],
            'graphMoyennesSeries' => count($tendance) > 0 ? [
                ['name' => 'Moyenne Générale', 'data' => $tendance],
                ['name' => 'Objectif Établissement', 'data' => $objectif],
            ] : [],
            'graphMentionsSeries' => $graphMentionsSeries,
            'graphSeriesSeries' => count($moyParNiveauData) > 0 ? [
                ['name' => 'Moy. par classe', 'data' => $moyParNiveauData],
            ] : [],
            'labelsNiveau' => $labelsNiveau,
            'alertesIA' => $alertesIA,
            'predictionsBEPC' => [],
        ]);
    }

    private function trimestreActif(): ?Trimestre
    {
        return Trimestre::where('actif', true)->first()
            ?? Trimestre::orderBy('id', 'desc')->first();
    }

    /** Identifiant de l'année scolaire en cours (trimestre actif, sinon drapeau actif). */
    private function anneeActiveId(): ?int
    {
        $id = $this->trimestreActif()?->annee_scolaire_id
            ?? AnneeScolaire::query()->where('active', true)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Situation du recouvrement de la scolarité pour l'année demandée.
     *
     * Même agrégation que l'écran de recouvrement : chaque élève doit
     * l'ensemble des frais de l'année, et seuls les paiements « payés », tous
     * frais de l'année confondus, viennent l'en alléger. Pas de liste
     * nominative ici — uniquement les totaux qui disent à la direction si le
     * recouvrement est sain.
     *
     * @return array{total_attendu: int, total_paye: int, total_restant: int, eleves: int, eleves_impayes: int, taux_recouvrement: ?int}
     */
    private function situationScolarite(?int $anneeId): array
    {
        if ($anneeId === null) {
            return [
                'total_attendu' => 0,
                'total_paye' => 0,
                'total_restant' => 0,
                'eleves' => 0,
                'eleves_impayes' => 0,
                'taux_recouvrement' => null,
            ];
        }

        $fraisIds = Frais::query()->where('annee_scolaire_id', $anneeId)->pluck('id');
        $totalFraisAnnee = (int) Frais::query()->where('annee_scolaire_id', $anneeId)->sum('montant');
        $restant = fn (Eleve $eleve): int => max(0, $totalFraisAnnee - (int) ($eleve->montant_paye ?? 0));

        $eleves = Eleve::query()
            ->withSum(
                ['paiements as montant_paye' => fn ($q) => $q->whereIn('frais_id', $fraisIds)->where('statut', 'paye')],
                'montant',
            )
            ->get();

        $totalPaye = $eleves->sum(fn (Eleve $eleve): int => (int) ($eleve->montant_paye ?? 0));
        $totalRestant = $eleves->sum(fn (Eleve $eleve): int => $restant($eleve));
        $totalAttendu = $totalPaye + $totalRestant;

        return [
            'total_attendu' => $totalAttendu,
            'total_paye' => $totalPaye,
            'total_restant' => $totalRestant,
            'eleves' => $eleves->count(),
            'eleves_impayes' => $eleves->filter(fn (Eleve $eleve): bool => $restant($eleve) > 0)->count(),
            'taux_recouvrement' => $totalAttendu > 0 ? (int) round(($totalPaye / $totalAttendu) * 100) : null,
        ];
    }

    /**
     * Moyennes par classe. Sans $idsInscriptions : tout l'établissement ;
     * avec la liste : uniquement les classes couvertes par ces inscriptions.
     *
     * Seules les notes validées de l'année scolaire demandée sont retenues.
     *
     * @param  Collection<int, mixed>|null  $idsInscriptions
     * @return Collection<int, object>
     */
    private function moyennesParClasse(?Collection $idsInscriptions = null, ?int $anneeId = null): Collection
    {
        return Note::join('evaluations', 'notes.evaluation_id', '=', 'evaluations.id')
            ->join('inscriptions', 'notes.inscription_id', '=', 'inscriptions.id')
            ->join('classes', 'inscriptions.classe_id', '=', 'classes.id')
            ->where('notes.statut', NoteStatut::Validee->value)
            ->when(
                $anneeId !== null,
                fn ($q) => $q->where('inscriptions.annee_scolaire_id', $anneeId),
            )
            ->when(
                $idsInscriptions !== null,
                fn ($q) => $q->whereIn('inscriptions.id', $idsInscriptions),
            )
            ->selectRaw('classes.nom as classe_nom, ROUND(AVG(notes.valeur), 2) as moyenne')
            ->groupBy('classes.id', 'classes.nom')
            ->orderBy('classes.id')
            ->get();
    }

    /**
     * Effectif d'élèves réellement inscrits (statut actif) par classe.
     *
     * On compte des inscriptions, pas des lignes d'élèves : un élève redoublant
     * inscrit dans deux classes sur la même année ne doit pas être compté deux
     * fois pour gonfler l'effectif.
     *
     * @return Collection<int, object>
     */
    private function effectifsParClasse(?int $anneeId): Collection
    {
        return Inscription::join('classes', 'inscriptions.classe_id', '=', 'classes.id')
            ->where('inscriptions.statut', 'actif')
            ->when(
                $anneeId !== null,
                fn ($q) => $q->where('inscriptions.annee_scolaire_id', $anneeId),
            )
            ->selectRaw('classes.nom as classe_nom, COUNT(DISTINCT inscriptions.eleve_id) as effectif')
            ->groupBy('classes.id', 'classes.nom')
            ->orderBy('classes.id')
            ->get();
    }

    /**
     * Répartition des mentions d'un jeu de bulletins déjà restreint.
     *
     * @return array<int, int>
     */
    private function repartitionMentions(Builder $bulletins): array
    {
        $total = (clone $bulletins)->count();

        if ($total === 0) {
            return [0, 0, 0, 0, 0];
        }

        return [
            (clone $bulletins)->where('moyenne_generale', '>=', 16)->count(),
            (clone $bulletins)->whereBetween('moyenne_generale', [14, 15.99])->count(),
            (clone $bulletins)->whereBetween('moyenne_generale', [12, 13.99])->count(),
            (clone $bulletins)->whereBetween('moyenne_generale', [10, 11.99])->count(),
            (clone $bulletins)->where('moyenne_generale', '<', 10)->count(),
        ];
    }

    /**
     * Alertes « élèves en difficulté » (moyenne < 10) pour les inscriptions fournies.
     *
     * @return array<int, array<string, string|float>>
     */
    private function alertesEnDifficulte(Builder $inscriptions): array
    {
        return Inscription::join('notes', 'notes.inscription_id', '=', 'inscriptions.id')
            ->join('eleves', 'inscriptions.eleve_id', '=', 'eleves.id')
            ->join('classes', 'inscriptions.classe_id', '=', 'classes.id')
            ->whereIn('inscriptions.id', $inscriptions->select('inscriptions.id'))
            ->selectRaw('CONCAT(eleves.nom, " ", eleves.prenoms) as nom, classes.nom as classe, AVG(notes.valeur) as moy')
            ->where('inscriptions.statut', 'actif')
            ->where('notes.statut', NoteStatut::Validee->value)
            ->groupBy('inscriptions.id', 'eleves.nom', 'eleves.prenoms', 'classes.nom')
            ->having('moy', '<', 10)
            ->orderBy('moy')
            ->limit(5)
            ->get()
            ->map(fn ($e) => [
                'nom' => $e->nom,
                'classe' => $e->classe,
                'chute' => round(10 - $e->moy, 1),
                'type' => $e->moy < 8 ? 'critique' : 'risque',
                'raison' => $e->moy < 8 ? 'Moyenne critique — intervention urgente' : 'Baisse de performance détectée',
            ])->toArray();
    }
}
