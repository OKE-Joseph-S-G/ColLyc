<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\TypeEvaluation;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\Trimestre;
use App\Services\CalculMoyenneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Espace enseignant : aperçu des classes où il est professeur principal
 * et des cours (classe × matière) qui lui sont attribués.
 */
final class EspaceProfController extends Controller
{
    public function __construct(
        private readonly CalculMoyenneService $calculMoyenne,
    ) {}

    public function apercu(Request $request): JsonResponse
    {
        if ($request->user()?->role !== Role::Enseignant) {
            return response()->json([
                'data' => ['enseignant' => null, 'classes_principales' => [], 'cours' => []],
            ]);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json([
                'data' => [
                    'enseignant' => null,
                    'classes_principales' => [],
                    'cours' => [],
                    'message' => 'Aucune fiche enseignant n\'est liée à ce compte.',
                ],
            ]);
        }

        $trimestre = Trimestre::query()
            ->where('actif', true)
            ->with('anneeScolaire:id,libelle')
            ->first() ?? Trimestre::query()->latest('id')->with('anneeScolaire:id,libelle')->first();

        $classesPrincipales = Classe::query()
            ->where('professeur_principal_id', $enseignant->id)
            ->with('anneeScolaire')
            ->get()
            ->map(function (Classe $classe) use ($trimestre): array {
                $effectif = Inscription::query()
                    ->where('classe_id', $classe->id)
                    ->where('statut', 'actif')
                    ->count();

                $bulletins = $trimestre === null
                    ? collect()
                    : Bulletin::query()
                        ->where('trimestre_id', $trimestre->id)
                        ->whereIn('inscription_id', function ($q) use ($classe): void {
                            $q->select('id')->from('inscriptions')->where('classe_id', $classe->id);
                        })
                        ->get();

                $moyennes = $bulletins->pluck('moyenne_generale')->filter();
                $admis = $bulletins->filter(fn (Bulletin $b): bool => (float) $b->moyenne_generale >= 10)->count();

                return [
                    'classe_id' => $classe->id,
                    'classe' => $classe->nom,
                    'annee_scolaire' => $classe->anneeScolaire?->libelle,
                    'effectif' => $effectif,
                    'nb_bulletins' => $bulletins->count(),
                    'moyenne_generale' => $moyennes->isEmpty() ? null : round((float) $moyennes->avg(), 2),
                    'taux_reussite' => $bulletins->isEmpty() ? null : round(($admis / $bulletins->count()) * 100, 1),
                ];
            });

        $cours = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->with(['classe:id,nom', 'matiere:id,code,nom'])
            ->get()
            ->map(function (ClasseMatiere $cm) use ($trimestre): array {
                $eleves = Inscription::query()
                    ->where('classe_id', $cm->classe_id)
                    ->where('statut', 'actif')
                    ->count();

                $evaluations = $trimestre === null
                    ? collect()
                    : $cm->evaluations()->where('trimestre_id', $trimestre->id)->get();

                $notesSaisies = Note::query()
                    ->whereIn('evaluation_id', $evaluations->pluck('id'))
                    ->count();

                return [
                    'classe_matiere_id' => $cm->id,
                    'classe_id' => $cm->classe_id,
                    'classe' => $cm->classe?->nom,
                    'matiere_id' => $cm->matiere_id,
                    'matiere' => $cm->matiere?->nom,
                    'code' => $cm->matiere?->code,
                    'coefficient' => $cm->coefficient,
                    'nb_evaluations' => $evaluations->count(),
                    'notes_saisies' => $notesSaisies,
                    'eleves' => $eleves,
                ];
            });

        return response()->json([
            'data' => [
                'annee_scolaire' => $trimestre?->anneeScolaire?->libelle,
                'enseignant' => [
                    'matricule' => $enseignant->matricule,
                    'nom' => trim(($enseignant->prenoms ?? '').' '.($enseignant->nom ?? '')),
                    'diplome' => $enseignant->diplome,
                ],
                'classes_principales' => $classesPrincipales->values(),
                'cours' => $cours->values(),
            ],
        ]);
    }

    /**
     * Fiche de notes de l'enseignant : pour chaque cours (classe × matière)
     * qui lui est affecté, les élèves de la classe avec, par trimestre,
     * moyenne des interrogations, moyenne des devoirs et moyenne de la matière.
     */
    public function ficheDeNotes(Request $request): JsonResponse
    {
        if ($request->user()?->role !== Role::Enseignant) {
            return response()->json(['data' => []]);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['data' => []]);
        }

        $trimestres = Trimestre::query()->orderBy('numero')->get(['id', 'numero', 'actif']);

        $cours = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->with(['classe:id,nom', 'matiere:id,code,nom'])
            ->get();

        $data = $cours->map(function (ClasseMatiere $cm) use ($trimestres): array {
            $inscriptions = Inscription::query()
                ->where('classe_id', $cm->classe_id)
                ->where('statut', 'actif')
                ->with('eleve:id,matricule,nom,prenoms,sexe')
                ->get();

            return [
                'classe_matiere_id' => $cm->id,
                'classe_id' => $cm->classe_id,
                'classe' => $cm->classe?->nom,
                'matiere_id' => $cm->matiere_id,
                'matiere' => $cm->matiere?->nom,
                'code' => $cm->matiere?->code,
                'coefficient' => $cm->coefficient,
                'nb_eleves' => $inscriptions->count(),
                'trimestres' => $trimestres->map(fn (Trimestre $t): array => $t->only(['id', 'numero', 'actif']))->values(),
                'eleves' => $inscriptions->map(fn (Inscription $inscription): array => [
                    'inscription_id' => $inscription->id,
                    'eleve_id' => $inscription->eleve_id,
                    'matricule' => $inscription->eleve?->matricule,
                    'nom' => $inscription->eleve?->nom,
                    'prenoms' => $inscription->eleve?->prenoms,
                    'par_trimestre' => $trimestres->mapWithKeys(
                        fn (Trimestre $trimestre): array => [
                            $trimestre->id => $this->syntheseTrimestre($cm, $inscription, $trimestre),
                        ],
                    )->all(),
                ])->values(),
            ];
        });

        return response()->json(['data' => $data->values()]);
    }

    /** @return array{numero: int, nb_interros: int, nb_devoirs: int, moy_interro: float|null, moy_devoir: float|null, moyenne: float|null} */
    private function syntheseTrimestre(ClasseMatiere $cm, Inscription $inscription, Trimestre $trimestre): array
    {
        $evaluations = $cm->evaluations()->where('trimestre_id', $trimestre->id)->get(['id', 'type']);

        $interros = $this->notesDe($evaluations, $inscription, TypeEvaluation::Interrogation);
        $devoirs = $this->notesDe($evaluations, $inscription, TypeEvaluation::Devoir);

        $moyInterro = $interros->isEmpty() ? null : round((float) $interros->avg(), 2);
        $moyDevoir = $devoirs->isEmpty() ? null : round((float) $devoirs->avg(), 2);

        return [
            'numero' => $trimestre->numero,
            'nb_interros' => $interros->count(),
            'nb_devoirs' => $devoirs->count(),
            'moy_interro' => $moyInterro,
            'moy_devoir' => $moyDevoir,
            'moyenne' => $this->calculMoyenne->moyenneMatiere($moyInterro, $moyDevoir),
        ];
    }

    /** @param  Collection<int, Evaluation>  $evaluations */
    private function notesDe(Collection $evaluations, Inscription $inscription, TypeEvaluation $type): Collection
    {
        $ids = $evaluations
            ->where('type', $type)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return collect();
        }

        return Note::query()
            ->whereIn('evaluation_id', $ids)
            ->where('inscription_id', $inscription->id)
            ->whereNotNull('valeur')
            ->orderBy('valeur')
            ->pluck('valeur');
    }
}
