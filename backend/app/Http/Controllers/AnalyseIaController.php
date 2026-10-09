<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Trimestre;
use App\Services\AccesEnseignantService;
use App\Services\AnalyseIaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Analyse des performances et estimation du risque, pour la direction et les
 * enseignants (limités à leurs classes).
 */
final class AnalyseIaController extends Controller
{
    public function __construct(
        private readonly AnalyseIaService $analyse,
        private readonly AccesEnseignantService $accesEnseignant,
    ) {}

    public function analyser(Request $request, Eleve $eleve): JsonResponse
    {
        if ($this->estEnseignant($request) && ! $this->classeAccessible($request, $eleve)) {
            abort(403, 'Accès refusé à cet élève.');
        }

        $resultat = $this->analyse->analyser($eleve, $request->integer('trimestre_id') ?: null);

        if ($resultat === null) {
            return response()->json([
                'message' => "Aucun bulletin disponible pour analyser le parcours de {$eleve->prenoms} {$eleve->nom}. Générer les bulletins du trimestre en cours d'abord.",
            ], 422);
        }

        return response()->json(['data' => $resultat]);
    }

    /**
     * Vue de pilotage : répartition des élèves actifs par niveau de risque et
     * les élèves les plus à risque, pour le trimestre courant.
     */
    public function risques(Request $request): JsonResponse
    {
        $annee = AnneeScolaire::query()->where('active', true)->first()
            ?? AnneeScolaire::query()->orderByDesc('id')->first();
        if ($annee === null) {
            return response()->json(['data' => ['repartition' => [], 'par_classe' => [], 'plus_a_risque' => []]]);
        }

        $trimestre = Trimestre::query()
            ->where('annee_scolaire_id', $annee->id)
            ->orderByDesc('actif')
            ->orderByDesc('numero')
            ->first();
        if ($trimestre === null) {
            return response()->json(['data' => ['repartition' => [], 'par_classe' => [], 'plus_a_risque' => []]]);
        }

        $eleves = $this->elevesDuPerimetre($request, $trimestre);

        $bulletins = Bulletin::query()
            ->where('trimestre_id', $trimestre->id)
            ->whereIn('inscription_id', $eleves->keys())
            ->with(['inscription' => ['eleve', 'classe']])
            ->get()
            ->keyBy('inscription_id');

        $repartition = ['eleve' => 0, 'moyen' => 0, 'faible' => 0, 'aucun' => 0];
        $parClasse = [];
        $aRisque = [];

        foreach ($eleves as $inscriptionId => $inscription) {
            $bulletin = $bulletins->get($inscriptionId);
            if ($bulletin === null || $bulletin->moyenne_generale === null) {
                continue;
            }

            $moyenne = (float) $bulletin->moyenne_generale;
            $risque = $this->analyse->profilRisque($moyenne);
            $repartition[$risque]++;

            $classeNom = $inscription->classe->nom;
            $parClasse[$classeNom]['total'] = ($parClasse[$classeNom]['total'] ?? 0) + 1;
            if ($risque === 'eleve' || $risque === 'moyen') {
                $parClasse[$classeNom]['a_risque'] = ($parClasse[$classeNom]['a_risque'] ?? 0) + 1;
            }

            if ($risque !== 'aucun' && $risque !== 'faible') {
                $aRisque[] = [
                    'id' => $inscription->eleve_id,
                    'matricule' => $inscription->eleve->matricule,
                    'nom_complet' => trim(($inscription->eleve->prenoms ?? '').' '.($inscription->eleve->nom ?? '')),
                    'classe_nom' => $classeNom,
                    'moyenne' => round($moyenne, 2),
                    'rang' => $bulletin->rang,
                    'effectif' => (int) ($bulletin->effectif_classe ?? 1),
                    'risque' => $risque,
                ];
            }
        }

        usort($aRisque, fn (array $a, array $b): int => ($a['moyenne'] <=> $b['moyenne']) ?: ($a['id'] <=> $b['id']));

        return response()->json([
            'data' => [
                'repartition' => $repartition,
                'par_classe' => array_map(fn (array $c): array => $c, $parClasse),
                'plus_a_risque' => array_slice($aRisque, 0, 5),
                'periode' => [
                    'annee' => $annee->libelle,
                    'trimestre' => $trimestre->numero,
                ],
            ],
        ]);
    }

    /** @return Collection<int, mixed> */
    private function elevesDuPerimetre(Request $request, Trimestre $trimestre): Collection
    {
        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $trimestre->annee_scolaire_id)
            ->where('statut', StatutInscription::Actif->value)
            ->with(['eleve', 'classe']);

        if ($this->estEnseignant($request)) {
            $classes = $this->accesEnseignant->idsClasses($request->user());
            $inscriptions->whereIn('classe_id', $classes);
        }

        return $inscriptions->get()->keyBy('id');
    }

    private function estEnseignant(Request $request): bool
    {
        return $request->user()?->hasRole(Role::Enseignant) ?? false;
    }

    private function classeAccessible(Request $request, Eleve $eleve): bool
    {
        $classesEleve = $eleve->inscriptions()
            ->where('statut', StatutInscription::Actif->value)
            ->pluck('classe_id');

        return $this->accesEnseignant->idsClasses($request->user())
            ->intersect($classesEleve)
            ->isNotEmpty();
    }
}
