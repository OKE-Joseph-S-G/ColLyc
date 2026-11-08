<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Evaluation;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Services\ContexteEtablissement;
use App\Services\NotificationService;
use App\Services\ProgrammeScolaireService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ConfigurationController extends Controller
{
    public function __construct(
        private readonly ProgrammeScolaireService $programme,
        private readonly NotificationService $notifications,
    ) {}

    // ------------------------------------------------------------------
    // Lecture : tout l'orchestrateur en un appel
    // ------------------------------------------------------------------

    public function orchestrateur(): JsonResponse
    {
        $promotions = AnneeScolaire::with('trimestres')->orderByDesc('date_debut')->get()->map(function (AnneeScolaire $annee) {
            $actif = $annee->active || $annee->trimestres->contains('actif', true);

            return [
                'id' => $annee->id,
                'annee' => $annee->libelle,
                'debut' => $annee->date_debut?->toDateString(),
                'fin' => $annee->date_fin?->toDateString(),
                'actif' => $actif,
                'statut' => $actif ? 'En cours' : 'Terminée',
                'delai_modification_notes_semaines' => (int) ($annee->delai_modification_notes_semaines ?? 2),
                'date_limite_modification_notes' => $annee->date_limite_modification_notes?->toDateString(),
                'blocage_notes' => $annee->blocage_notes?->value ?? 'tous',
            ];
        })->values();

        $classes = Classe::with(['niveau:id,code,nom'])
            ->withCount('inscriptions as effectif')
            ->orderBy('nom')
            ->get()
            ->map(function (Classe $c) {
                return [
                    'id' => $c->id,
                    'nom' => $c->nom,
                    'niveau' => $c->niveau?->nom,
                    'cycle' => $c->niveau?->cycle->value ?? 'Inconnu',
                    'effectif' => $c->effectif,
                    'effectif_max' => $c->effectif_max,
                ];
            });

        $matieres = Matiere::orderBy('nom')->get()->map(function (Matiere $m) {
            return [
                'id' => $m->id,
                'code' => $m->code,
                'nom' => $m->nom,
                'abreviation' => $m->abreviation,
                'type' => $m->abreviation ?? 'Général',
            ];
        });

        $niveaux = Niveau::with([
            'matieres' => fn ($q) => $q->withPivot(['coefficient', 'nb_interros_prevus', 'nb_devoirs_prevus'])->orderBy('nom'),
            'classes:id,nom,niveau_id',
        ])
            ->orderBy('ordre')
            ->get()
            ->map(function (Niveau $niveau) {
                return [
                    'id' => $niveau->id,
                    'code' => $niveau->code,
                    'nom' => $niveau->nom,
                    'cycle' => $niveau->cycle->value,
                    'classes' => $niveau->classes->pluck('nom'),
                    'matieres' => $niveau->matieres->map(function (Matiere $m) {
                        return [
                            'matiere_id' => $m->id,
                            'code' => $m->code,
                            'nom' => $m->nom,
                            'abreviation' => $m->abreviation,
                            'coefficient' => $m->pivot->coefficient,
                            'nb_interros_prevus' => $m->pivot->nb_interros_prevus,
                            'nb_devoirs_prevus' => $m->pivot->nb_devoirs_prevus,
                        ];
                    }),
                ];
            });

        return response()->json([
            'promotions' => $promotions,
            'classes' => $classes,
            'matieres' => $matieres,
            'niveaux' => $niveaux,
        ]);
    }

    // ------------------------------------------------------------------
    // Référentiel global des matières
    // ------------------------------------------------------------------

    public function creerMatiere(Request $request): JsonResponse
    {
        $valides = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:15'],
            'abreviation' => ['nullable', 'string', 'max:15'],
        ]);

        $code = strtoupper($valides['code'] ?? $valides['abreviation'] ?? Str::replaceMatches('/\s+/', '_', Str::ascii($valides['nom'])));

        $matiere = Matiere::query()->updateOrCreate(
            ['code' => $code],
            [
                'nom' => $valides['nom'],
                'abreviation' => $valides['abreviation'] ?? null,
            ],
        );

        $this->notifications->notifierDirectionDeLEtablissement(
            ContexteEtablissement::etablissementId(),
            'Matière créée',
            "La matière {$matiere->nom} a été ajoutée au référentiel.",
            'apprentissage',
            'info',
            ['Matière' => $matiere->nom],
        );

        return response()->json([
            'data' => [
                'id' => $matiere->id,
                'code' => $matiere->code,
                'nom' => $matiere->nom,
                'abreviation' => $matiere->abreviation,
            ],
        ]);
    }

    public function supprimerMatiere(Matiere $matiere): JsonResponse
    {
        if ($matiere->niveaux()->exists()) {
            return response()->json([
                'message' => "Impossible de supprimer « {$matiere->nom} » : elle est encore utilisée dans un ou plusieurs niveaux (6ème → Terminale). Retirez-la d'abord des niveaux concernés dans l'onglet Coefficients.",
            ], 422);
        }

        $matiere->delete();

        $this->notifications->notifierDirectionDeLEtablissement(
            ContexteEtablissement::etablissementId(),
            'Matière supprimée',
            "La matière {$matiere->nom} a été retirée du référentiel.",
            'apprentissage',
            'info',
            ['Matière' => $matiere->nom],
        );

        return response()->json([], 204);
    }

    // ------------------------------------------------------------------
    // Programme officiel par niveau (matiere_niveau)
    // ------------------------------------------------------------------

    public function ajouterMatiereNiveau(Request $request, Niveau $niveau): JsonResponse
    {
        $valides = $request->validate([
            'matiere_id' => ['nullable', 'exists:matieres,id'],
            'nom' => ['required_without:matiere_id', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:15'],
            'abreviation' => ['nullable', 'string', 'max:15'],
            'coefficient' => ['required', 'integer', 'min:1', 'max:20'],
            'nb_interros_prevus' => ['nullable', 'integer', 'min:0', 'max:10'],
            'nb_devoirs_prevus' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        if (! empty($valides['matiere_id'])) {
            $matiere = Matiere::query()->findOrFail($valides['matiere_id']);
        } else {
            $code = strtoupper($valides['code'] ?? $valides['abreviation'] ?? Str::replaceMatches('/\s+/', '_', Str::ascii($valides['nom'])));
            $matiere = Matiere::query()->updateOrCreate(
                ['code' => $code],
                [
                    'nom' => $valides['nom'],
                    'abreviation' => $valides['abreviation'] ?? null,
                ],
            );
        }

        $niveau->matieres()->syncWithoutDetaching([
            $matiere->id => [
                'coefficient' => $valides['coefficient'],
                'nb_interros_prevus' => $valides['nb_interros_prevus'] ?? 2,
                'nb_devoirs_prevus' => $valides['nb_devoirs_prevus'] ?? 2,
            ],
        ]);

        $this->programme->synchroniserNiveau($niveau);

        $this->notifications->notifierDirectionDeLEtablissement(
            ContexteEtablissement::etablissementId(),
            'Matière ajoutée au programme',
            "La matière {$matiere->nom} ({$niveau->nom}) a été ajoutée au programme officiel et appliquée aux classes du niveau.",
            'apprentissage',
            'info',
            ['Niveau' => $niveau->nom, 'Matière' => $matiere->nom, 'Coefficient' => $valides['coefficient']],
        );

        return response()->json([
            'data' => [
                'matiere_id' => $matiere->id,
                'code' => $matiere->code,
                'nom' => $matiere->nom,
                'abreviation' => $matiere->abreviation,
                'coefficient' => $valides['coefficient'],
                'nb_interros_prevus' => $valides['nb_interros_prevus'] ?? 2,
                'nb_devoirs_prevus' => $valides['nb_devoirs_prevus'] ?? 2,
            ],
            'message' => "Matière ajoutée au programme de {$niveau->nom} et appliquée à ".count($niveau->classes).' classe(s).',
        ], 201);
    }

    public function mettreAJourMatiereNiveau(Request $request, Niveau $niveau, Matiere $matiere): JsonResponse
    {
        $valides = $request->validate([
            'coefficient' => ['required', 'integer', 'min:1', 'max:20'],
            'nb_interros_prevus' => ['nullable', 'integer', 'min:0', 'max:10'],
            'nb_devoirs_prevus' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        $attributs = array_intersect_key($valides, array_flip(['coefficient', 'nb_interros_prevus', 'nb_devoirs_prevus']));
        $niveau->matieres()->updateExistingPivot($matiere->id, $attributs);

        $this->programme->synchroniserNiveau($niveau);

        $ligne = $niveau->matieres()->where('matieres.id', $matiere->id)->first()?->pivot;

        $this->notifications->notifierDirectionDeLEtablissement(
            ContexteEtablissement::etablissementId(),
            'Coefficient modifié',
            "Le coefficient de {$matiere->nom} passe à {$valides['coefficient']} en {$niveau->nom}.",
            'apprentissage',
            'info',
            ['Niveau' => $niveau->nom, 'Matière' => $matiere->nom, 'Coefficient' => $valides['coefficient']],
        );

        return response()->json([
            'data' => [
                'matiere_id' => $matiere->id,
                'nom' => $matiere->nom,
                'coefficient' => (int) $ligne?->coefficient,
                'nb_interros_prevus' => (int) ($ligne?->nb_interros_prevus ?? 0),
                'nb_devoirs_prevus' => (int) ($ligne?->nb_devoirs_prevus ?? 0),
            ],
            'message' => 'Coefficient mis à jour et appliqué à '.count($niveau->classes).' classe(s) du niveau.',
        ]);
    }

    public function retirerMatiereNiveau(Niveau $niveau, Matiere $matiere): JsonResponse
    {
        $classeIds = $niveau->classes()->pluck('id');
        $cm = ClasseMatiere::query()
            ->whereIn('classe_id', $classeIds)
            ->where('matiere_id', $matiere->id)
            ->get();

        if (Evaluation::query()->whereIn('classe_matiere_id', $cm->pluck('id'))->exists()) {
            return response()->json([
                'message' => "Impossible de retirer « {$matiere->nom} » de {$niveau->nom} : des notes et évaluations existent déjà pour cette matière dans ce niveau.",
            ], 422);
        }

        $this->programme->retirerMatiereDuNiveau($niveau, $matiere);

        $this->notifications->notifierDirectionDeLEtablissement(
            ContexteEtablissement::etablissementId(),
            'Matière retirée du programme',
            "La matière {$matiere->nom} a été retirée du programme de {$niveau->nom}.",
            'apprentissage',
            'info',
            ['Niveau' => $niveau->nom, 'Matière' => $matiere->nom],
        );

        return response()->json(['message' => "Matière retirée du programme de {$niveau->nom}."]);
    }
}
