<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\Absence;
use App\Models\CahierTexte;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Rules\DateDansAnneeScolaireActive;
use App\Rules\ExisteDansLePerimetre;
use App\Rules\JourDeCours;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Appel et cahier de textes d'une seance de cours (classe + matiere + date).
 *
 * Le cours est designe par son `classe_matiere_id` : c'est lui qui porte la
 * classe, la matiere et l'affectation de l'enseignant, donc la seule porte
 * d'entree acceptee ici.
 */
final class CahierTexteController extends Controller
{
    /**
     * Etat complet d'une seance : eleves inscrits avec leur presence, absences
     * deja enregistrees et contenu du cahier de textes.
     * GET /espace-prof/cahier?classe_matiere_id=..&date=YYYY-MM-DD
     */
    public function seance(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['erreur' => 'Aucun profil enseignant lié.'], 422);
        }

        $valides = $request->validate([
            'classe_matiere_id' => ['required', 'integer', 'exists:classe_matieres,id'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $classeMatiere = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->with(['classe:id,nom', 'matiere:id,code,nom'])
            ->find((int) $valides['classe_matiere_id']);

        if ($classeMatiere === null) {
            return response()->json(['erreur' => 'Ce cours ne vous est pas affecté.'], 403);
        }

        $absences = Absence::query()
            ->where('classe_id', $classeMatiere->classe_id)
            ->where('matiere_id', $classeMatiere->matiere_id)
            ->whereDate('date_absence', $valides['date'])
            ->get()
            ->keyBy('eleve_id');

        $eleves = Inscription::query()
            ->where('classe_id', $classeMatiere->classe_id)
            ->where('statut', StatutInscription::Actif)
            ->with('eleve:id,matricule,nom,prenoms')
            ->orderBy('id')
            ->get()
            ->map(function (Inscription $inscription) use ($absences): array {
                $absence = $absences->get($inscription->eleve_id);

                return [
                    'eleve_id' => $inscription->eleve_id,
                    'matricule' => $inscription->eleve?->matricule,
                    'nom' => $inscription->eleve?->nom,
                    'prenoms' => $inscription->eleve?->prenoms,
                    'present' => $absence === null,
                    'justifiee' => (bool) $absence?->justifiee,
                    'observations' => $absence?->observations,
                ];
            })
            ->values();

        $cahier = CahierTexte::query()
            ->where('classe_id', $classeMatiere->classe_id)
            ->where('matiere_id', $classeMatiere->matiere_id)
            ->where('user_id', $request->user()->id)
            ->whereDate('date_cours', $valides['date'])
            ->first();

        return response()->json([
            'data' => [
                'date' => $valides['date'],
                'cours' => [
                    'classe_matiere_id' => $classeMatiere->id,
                    'classe_id' => $classeMatiere->classe_id,
                    'classe' => $classeMatiere->classe?->nom,
                    'matiere_id' => $classeMatiere->matiere_id,
                    'matiere' => $classeMatiere->matiere?->nom,
                    'code' => $classeMatiere->matiere?->code,
                ],
                'eleves' => $eleves,
                'absents' => $eleves->where('present', false)->count(),
                'cahier' => $cahier === null ? null : [
                    'id' => $cahier->id,
                    'date_cours' => $cahier->date_cours?->toDateString(),
                    'titre_chapitre' => $cahier->titre_chapitre,
                    'contenu' => $cahier->contenu,
                    'travail_a_faire' => $cahier->travail_a_faire,
                ],
            ],
        ]);
    }

    /**
     * Enregistre l'appel d'une seance : un appel par eleve present ou absent.
     * POST /espace-prof/appels
     *
     * L'appel fait foi pour la seance : un eleve marque absent cree (ou met a jour)
     * son absence, un eleve marque present retire l'absence non justifiee portant
     * sur le meme eleve, la meme matiere et la meme date. Rejouer l'appel est donc
     * idempotent, et une correction faite apres coup reste possible.
     *
     * Garde-fou calendrier, applique sur la `date` transmise et jamais sur la date
     * du jour : la seance doit tomber un jour de cours, sinon 422 avec le motif
     * officiel ; `rattrapage: true` ouvre la derogation samedi / conge / vacances,
     * jamais un jour ferie chome.
     */
    public function enregistrerAppel(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['erreur' => 'Aucun profil enseignant lié.'], 422);
        }

        $rattrapage = $request->boolean('rattrapage');

        $valides = $request->validate([
            'classe_matiere_id' => ['required', 'integer', 'exists:classe_matieres,id'],
            'date' => [
                'required',
                'date_format:Y-m-d',
                new JourDeCours('d\'appel', autoriserRattrapage: $rattrapage),
                new DateDansAnneeScolaireActive('d\'appel'),
            ],
            'rattrapage' => ['nullable', 'boolean'],
            'eleves' => ['required', 'array', 'min:1'],
            'eleves.*.eleve_id' => ['required', 'integer', new ExisteDansLePerimetre(Eleve::class)],
            'eleves.*.present' => ['required', 'boolean'],
            'eleves.*.observations' => ['nullable', 'string', 'max:2000'],
        ]);

        $classeMatiere = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->find((int) $valides['classe_matiere_id']);

        if ($classeMatiere === null) {
            return response()->json(['erreur' => 'Ce cours ne vous est pas affecté.'], 403);
        }

        $inscrits = Inscription::query()
            ->where('classe_id', $classeMatiere->classe_id)
            ->where('statut', StatutInscription::Actif)
            ->pluck('eleve_id')
            ->map(fn ($id): int => (int) $id);

        $saisies = collect($valides['eleves']);

        if ($saisies->pluck('eleve_id')->diff($inscrits)->isNotEmpty()) {
            return response()->json([
                'erreur' => 'Un élève ne fait pas partie de cette classe : seuls les élèves inscrits peuvent être appelés.',
            ], 422);
        }

        $absences = DB::transaction(function () use ($valides, $classeMatiere, $saisies) {
            $conservees = collect();

            foreach ($saisies as $saisie) {
                $eleveId = (int) $saisie['eleve_id'];

                $absence = Absence::query()
                    ->where('eleve_id', $eleveId)
                    ->where('classe_id', $classeMatiere->classe_id)
                    ->where('matiere_id', $classeMatiere->matiere_id)
                    ->whereDate('date_absence', $valides['date'])
                    ->first();

                if ($saisie['present']) {
                    $absence?->delete();

                    continue;
                }

                $absence ??= Absence::query()->create([
                    'eleve_id' => $eleveId,
                    'classe_id' => $classeMatiere->classe_id,
                    'matiere_id' => $classeMatiere->matiere_id,
                    'date_absence' => $valides['date'],
                    'justifiee' => false,
                ]);

                $absence->update(['observations' => $saisie['observations'] ?? null]);

                $conservees->push($absence);
            }

            return $conservees;
        });

        return response()->json([
            'data' => [
                'date' => $valides['date'],
                'presentes' => $saisies->where('present', true)->count(),
                'absents' => $saisies->where('present', false)->count(),
                'absences' => $absences->map(fn (Absence $absence): array => [
                    'id' => $absence->id,
                    'eleve_id' => $absence->eleve_id,
                    'justifiee' => (bool) $absence->justifiee,
                    'observations' => $absence->observations,
                ])->values(),
            ],
        ]);
    }

    /**
     * Enregistre (ou met a jour) le contenu du cahier de textes d'une seance.
     * POST /espace-prof/cahier
     *
     * Une seance = un triplet classe / matiere / date : l'enregistrement ecrase le
     * contenu precedent plutot que d'empiler des doublons.
     */
    public function enregistrerCahier(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['erreur' => 'Aucun profil enseignant lié.'], 422);
        }

        $rattrapage = $request->boolean('rattrapage');

        $valides = $request->validate([
            'classe_matiere_id' => ['required', 'integer', 'exists:classe_matieres,id'],
            'date' => [
                'required',
                'date_format:Y-m-d',
                new JourDeCours('de séance', autoriserRattrapage: $rattrapage),
                new DateDansAnneeScolaireActive('de séance'),
            ],
            'rattrapage' => ['nullable', 'boolean'],
            'titre_chapitre' => ['required', 'string', 'max:255'],
            'contenu' => ['required', 'string', 'max:20000'],
            'travail_a_faire' => ['nullable', 'string', 'max:20000'],
        ]);

        $classeMatiere = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->find((int) $valides['classe_matiere_id']);

        if ($classeMatiere === null) {
            return response()->json(['erreur' => 'Ce cours ne vous est pas affecté.'], 403);
        }

        $cahier = CahierTexte::query()->updateOrCreate(
            [
                'classe_id' => $classeMatiere->classe_id,
                'matiere_id' => $classeMatiere->matiere_id,
                'user_id' => $request->user()->id,
                'date_cours' => $valides['date'],
            ],
            [
                'titre_chapitre' => $valides['titre_chapitre'],
                'contenu' => $valides['contenu'],
                'travail_a_faire' => $valides['travail_a_faire'] ?? null,
            ],
        );

        return response()->json([
            'data' => [
                'cahier' => [
                    'id' => $cahier->id,
                    'date_cours' => $cahier->date_cours?->toDateString(),
                    'titre_chapitre' => $cahier->titre_chapitre,
                    'contenu' => $cahier->contenu,
                    'travail_a_faire' => $cahier->travail_a_faire,
                ],
            ],
        ]);
    }
}
