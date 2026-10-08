<?php

namespace App\Http\Controllers;

use App\Http\Resources\EmploiDuTempsResource;
use App\Jobs\PublierEdtJob;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\EmploiDuTemps;
use App\Rules\JourDeCours;
use App\Services\CalendrierScolaireService;
use App\Services\ConflitsEmploiDuTemps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Emploi du temps d'une classe — réservé à la direction.
 *
 * La direction est l'unique source de la grille : les enseignants la consultent
 * (GET /espace-prof/emploi-du-temps) mais ne la modifient plus. Cette décision
 * évite deuxurrencies concurrentes sur les mêmes créneaux.
 *
 * Trois impossibilités physiques sont refusées en 422 (classe, enseignant,
 * salle) : voir `ConflitsEmploiDuTemps`.
 *
 * La grille n'est opposable aux enseignants qu'après PUBLICATION
 * (POST /classes/{classe}/emploi-du-temps/publier), qui les notifie.
 */
final class EmploiDuTempsController extends Controller
{
    public function __construct(
        private readonly CalendrierScolaireService $calendrier,
        private readonly ConflitsEmploiDuTemps $conflits,
    ) {}

    /** Jours de la grille officielle, dans l'ordre de la semaine. */
    private const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

    /**
     * Grille de la classe : grille hebdomadaire d'abord, puis séances datées
     * (rattrapages et cours exceptionnels).
     */
    public function index(Classe $classe): AnonymousResourceCollection
    {
        $creneaux = $classe->emploiDuTemps()
            ->with(['classe:id,nom', 'matiere:id,code,nom', 'enseignant:id,nom,prenoms'])
            ->get()
            ->sortBy([
                fn (EmploiDuTemps $c): int => $c->estHebdomadaire() ? 0 : 1,
                fn (EmploiDuTemps $c): int => self::rangDuJour($c->jour),
                fn (EmploiDuTemps $c): string => $c->heure_debut?->format('H:i') ?? '99:99',
                fn (EmploiDuTemps $c): string => $c->date?->toDateString() ?? '',
            ])
            ->values();

        return EmploiDuTempsResource::collection($creneaux);
    }

    /** Ajoute un créneau à la grille de la classe. */
    public function store(Request $request, Classe $classe): JsonResponse
    {
        $valides = $request->validate($this->regles());
        $cours = $this->resoudreCours($classe, (int) $valides['matiere_id']);

        $refus = $this->refuserJourSansCours($valides['jour'], $valides['date'] ?? null);
        if ($refus !== null) {
            return $refus;
        }

        // Contrôle AVANT écriture : un refus ne doit pas laisser de trace.
        $conflits = $this->conflits->detecter(
            classeId: (int) $classe->getKey(),
            enseignantId: (int) $cours->enseignant_id,
            jour: $valides['jour'],
            date: $valides['date'] ?? null,
            heureDebut: $valides['heure_debut'],
            heureFin: $valides['heure_fin'],
            salle: $valides['salle'] ?? null,
        );

        if ($conflits !== []) {
            return $this->refuserConflits($conflits);
        }

        $creneau = EmploiDuTemps::query()->create([
            'classe_id' => $classe->getKey(),
            'matiere_id' => $cours->matiere_id,
            'enseignant_id' => $cours->enseignant_id,
            'jour' => $valides['jour'],
            'date' => $valides['date'] ?? null,
            'heure_debut' => $valides['heure_debut'],
            'heure_fin' => $valides['heure_fin'],
            'salle' => $valides['salle'] ?? null,
        ]);

        return $this->reponseCreneau($creneau, 201);
    }

    /** Déplace ou corrige un créneau ; la classe reste inchangée. */
    public function update(Request $request, EmploiDuTemps $emploiDuTemps): JsonResponse
    {
        $classe = $emploiDuTemps->classe;
        $valides = $request->validate($this->regles());
        $cours = $this->resoudreCours($classe, (int) $valides['matiere_id']);

        $refus = $this->refuserJourSansCours($valides['jour'], $valides['date'] ?? null);
        if ($refus !== null) {
            return $refus;
        }

        // Contrôle AVANT écriture, en s'excluant soi-même : corriger la salle
        // d'un créneau ne doit pas le voir entrer en conflit avec lui-même.
        $conflits = $this->conflits->detecter(
            classeId: (int) $classe->getKey(),
            enseignantId: (int) $cours->enseignant_id,
            jour: $valides['jour'],
            date: $valides['date'] ?? null,
            heureDebut: $valides['heure_debut'],
            heureFin: $valides['heure_fin'],
            salle: $valides['salle'] ?? null,
            ignorerId: (int) $emploiDuTemps->getKey(),
        );

        if ($conflits !== []) {
            return $this->refuserConflits($conflits);
        }

        $emploiDuTemps->update([
            'matiere_id' => $cours->matiere_id,
            'enseignant_id' => $cours->enseignant_id,
            'jour' => $valides['jour'],
            'date' => $valides['date'] ?? null,
            'heure_debut' => $valides['heure_debut'],
            'heure_fin' => $valides['heure_fin'],
            'salle' => $valides['salle'] ?? null,
        ]);

        return $this->reponseCreneau($emploiDuTemps->fresh(), 200);
    }

    public function destroy(EmploiDuTemps $emploiDuTemps): JsonResponse
    {
        $emploiDuTemps->delete();

        return response()->json([], 204);
    }

    /**
     * Publie la grille hebdomadaire : les enseignants concernés (une seule
     * notification chacun) sont prévenus dans l'application, par email ET par
     * SMS — les trois canaux demandés par la direction. `sms: false` permet de
     * s'en passer ponctuellement (crédit épuisé), sans renoncer à la publication.
     *
     * L'envoi part en file d'attente : une classe compte une dizaine
     * d'enseignants, et un envoi d'email ou de SMS est un appel réseau.
     */
    public function publier(Request $request, Classe $classe): JsonResponse
    {
        $valides = $request->validate([
            'sms' => ['sometimes', 'boolean'],
        ]);

        $creneaux = $classe->emploiDuTemps()->whereNull('date')->get(['enseignant_id']);
        $enseignants = $creneaux->pluck('enseignant_id')->unique();

        if ($creneaux->isEmpty() || $enseignants->isEmpty()) {
            return response()->json([
                'erreur' => 'Aucun créneau hebdomadaire dans cette classe : rien à publier.',
            ], 422);
        }

        $classe->forceFill(['edt_publie_le' => now()])->save();

        PublierEdtJob::dispatch($classe->getKey(), (bool) ($valides['sms'] ?? true));

        return response()->json([
            'data' => [
                'creneaux' => $creneaux->count(),
                'enseignants' => $enseignants->count(),
                'edt_publie_le' => $classe->edt_publie_le?->toIso8601String(),
                'message' => sprintf(
                    'Publication envoyée : %d enseignant(s) sont notifiés pour %d séance(s) hebdomadaire(s).',
                    $enseignants->count(),
                    $creneaux->count(),
                ),
            ],
        ], 202);
    }

    /**
     * Résout le cours (matière + enseignant affecté) dans le programme de la classe.
     */
    private function resoudreCours(Classe $classe, int $matiereId): ClasseMatiere
    {
        $cours = ClasseMatiere::query()
            ->where('classe_id', $classe->getKey())
            ->where('matiere_id', $matiereId)
            ->first();

        if ($cours === null) {
            throw ValidationException::withMessages([
                'matiere_id' => "Cette matière n'est pas au programme de la classe {$classe->nom}.",
            ]);
        }

        if ($cours->enseignant_id === null) {
            throw ValidationException::withMessages([
                'matiere_id' => "Aucun enseignant n'est affecté à cette matière dans la classe {$classe->nom} : affectez-en un d'abord.",
            ]);
        }

        return $cours;
    }

    /**
     * Garde-fou calendrier (arrêté n°010) : la grille hebdomadaire ne porte pas
     * de date, on n'y refuse donc qu'un jour de semaine entièrement privé de
     * cours sur l'année active. Les séances datées sont, elles, vérifiées jour
     * par jour par la règle `JourDeCours`.
     */
    private function refuserJourSansCours(string $jour, ?string $date): ?JsonResponse
    {
        if ($date !== null) {
            return null;
        }

        $motif = $this->calendrier->motifRefusHebdomadaire($jour);

        if ($motif === null) {
            return null;
        }

        return response()->json([
            'erreur' => sprintf(
                "Aucun cours n'est dispensé le %s sur l'année scolaire active (%s) : ce créneau ne peut pas être planifié.",
                $jour,
                $motif,
            ),
        ], 422);
    }

    /** @param array<int, string> $conflits */
    private function refuserConflits(array $conflits): JsonResponse
    {
        return response()->json([
            'erreur' => implode(' ', $conflits),
            'conflits' => $conflits,
        ], 422);
    }

    private function reponseCreneau(EmploiDuTemps $creneau, int $statut): JsonResponse
    {
        return (new EmploiDuTempsResource(
            $creneau->load(['classe:id,nom', 'matiere:id,code,nom', 'enseignant:id,nom,prenoms']),
        ))->response()->setStatusCode($statut);
    }

    private static function rangDuJour(?string $jour): int
    {
        $rang = array_search((string) $jour, self::JOURS, true);

        return $rang === false ? count(self::JOURS) : $rang;
    }

    /** @return array<string, mixed> */
    private function regles(): array
    {
        return [
            'matiere_id' => ['required', 'integer', 'exists:matieres,id'],
            'jour' => ['required', 'in:'.implode(',', self::JOURS)],
            'date' => [
                'nullable',
                'date_format:Y-m-d',
                new JourDeCours('de créneau d\'emploi du temps', autoriserRattrapage: true),
            ],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'salle' => ['nullable', 'string', 'max:60'],
        ];
    }
}
