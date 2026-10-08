<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\TypeEvaluation;
use App\Http\Resources\EvaluationResource;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\Evaluation;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use App\Rules\JourDeCours;
use App\Services\AccesEnseignantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class EvaluationController extends Controller
{
    public function __construct(
        private readonly AccesEnseignantService $accesEnseignant,
    ) {}

    /** Évaluations + notes d'une classe_matiere pour un trimestre donné. */
    public function index(Request $request, ClasseMatiere $classeMatiere): JsonResponse
    {
        $this->autoriserClasseMatiere($request, $classeMatiere);

        $donnees = $request->validate([
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
        ]);

        $evaluations = Evaluation::query()
            ->where('classe_matiere_id', $classeMatiere->getKey())
            ->where('trimestre_id', $donnees['trimestre_id'])
            ->with(['notes' => fn ($q) => $q->whereNotNull('valeur')->select('evaluation_id', 'inscription_id', 'valeur', 'absent')])
            ->orderBy('type')
            ->orderBy('numero')
            ->get(['id', 'classe_matiere_id', 'trimestre_id', 'type', 'numero', 'date_evaluation', 'rattrapage', 'note_max', 'titre']);

        return response()->json([
            'data' => $evaluations->map(fn (Evaluation $evaluation): array => [
                'id' => $evaluation->id,
                'classe_matiere_id' => $evaluation->classe_matiere_id,
                'trimestre_id' => $evaluation->trimestre_id,
                'type' => $evaluation->type?->value,
                'numero' => $evaluation->numero,
                'date_evaluation' => $evaluation->date_evaluation?->toDateString(),
                // `rattrapage` est nullable en base (distinguer « non demandé ») mais
                // l'API expose un booléen franc, cohérent avec EvaluationResource.
                'rattrapage' => (bool) $evaluation->rattrapage,
                'note_max' => (float) $evaluation->note_max,
                'titre' => $evaluation->titre,
                'notes' => $evaluation->notes,
            ]),
        ]);
    }

    /**
     * Crée ou met à jour une évaluation.
     *
     * `date_evaluation` doit tomber un jour de cours officiel, SAUF si
     * `rattrapage` est vrai : c'est là que se déclare la séance de récupération
     * du samedi ou d'un jour de congé. Un jour férié chômé reste refusé dans
     * tous les cas.
     */
    public function store(Request $request): EvaluationResource
    {
        $donnees = $request->validate([
            'classe_matiere_id' => ['required', 'integer', 'exists:classe_matieres,id'],
            'trimestre_id' => ['required', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'type' => ['required', Rule::enum(TypeEvaluation::class)],
            'numero' => ['required', 'integer', 'min:1', 'max:10'],
            'rattrapage' => ['nullable', 'boolean'],
            'date_evaluation' => [
                'nullable',
                'date',
                new JourDeCours('d\'évaluation', autoriserRattrapage: (bool) $request->boolean('rattrapage')),
            ],
            'duree_minutes' => ['nullable', 'integer', 'min:5', 'max:240'],
            'titre' => ['nullable', 'string', 'max:255'],
        ]);

        $this->autoriserEvaluation($request, $donnees['classe_matiere_id']);

        $evaluation = Evaluation::query()->updateOrCreate(
            [
                'classe_matiere_id' => $donnees['classe_matiere_id'],
                'trimestre_id' => $donnees['trimestre_id'],
                'type' => $donnees['type'],
                'numero' => $donnees['numero'],
            ],
            collect($donnees)->except(['classe_matiere_id', 'trimestre_id', 'type', 'numero'])->all(),
        );

        return new EvaluationResource($evaluation);
    }

    /** La direction gère tout ; un enseignant uniquement les cours qui lui sont affectés. */
    private function autoriserEvaluation(Request $request, int $classeMatiereId): void
    {
        $user = $request->user();

        if ($user?->hasRole(Role::Enseignant)) {
            $enseignant = $this->accesEnseignant->enseignantDe($user);

            $appartientAuProf = $enseignant !== null && ClasseMatiere::query()
                ->where('id', $classeMatiereId)
                ->where('enseignant_id', $enseignant->getKey())
                ->exists();

            if (! $appartientAuProf) {
                abort(403, 'Vous ne pouvez saisir des notes que pour vos matières.');
            }
        }
    }

    private function autoriserClasseMatiere(Request $request, ClasseMatiere $classeMatiere): void
    {
        $user = $request->user();

        if ($user?->hasRole(Role::Enseignant)) {
            $enseignant = $this->accesEnseignant->enseignantDe($user);

            if ($enseignant === null || $classeMatiere->enseignant_id !== $enseignant->getKey()) {
                abort(403, 'Vous ne pouvez consulter que vos propres matières.');
            }
        }
    }
}
