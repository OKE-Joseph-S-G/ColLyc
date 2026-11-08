<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\Absence;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Rules\DateDansAnneeScolaireActive;
use App\Rules\ExisteDansLePerimetre;
use App\Rules\JourDeCours;
use App\Services\AccesEnseignantService;
use App\Services\CalendrierScolaireService;
use App\Services\ConflitsEmploiDuTemps;
use App\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Emploi du temps personnel + suivi des absences/présences de l'enseignant.
 *
 * Répartition des rôles (décision direction) :
 *  - le PROGRAMME ANNUEL (grille hebdomadaire) est écrit par la direction ;
 *  - les RATTRAPAGES (séances datées) sont créés par l'enseignant depuis son
 *    espace, et la direction est notifiée immédiatement (cloche + email).
 * L'enseignant ne peut donc créer, modifier ou supprimer QUE des séances datées,
 * et uniquement sur des cours qui lui sont affectés.
 */
final class EspaceProfEdtController extends Controller
{
    /** Jours de la grille officielle, index 0 = lundi (ISO-8601). */
    private const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly CalendrierScolaireService $calendrier,
        private readonly AccesEnseignantService $acces,
        private readonly ConflitsEmploiDuTemps $conflits,
    ) {}

    /**
     * Emploi du temps personnel de l'enseignant connecté : la grille
     * hebdomadaire écrite par la direction et ses séances de rattrapage.
     */
    public function emploiDuTemps(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['data' => ['cours' => [], 'seances' => [], 'message' => null]]);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['data' => ['cours' => [], 'seances' => [], 'message' => 'Aucun profil enseignant lié.']]);
        }

        $cours = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->with(['classe:id,nom', 'matiere:id,code,nom'])
            ->get()
            ->map(fn ($cm): array => [
                'classe_matiere_id' => $cm->id,
                'classe_id' => $cm->classe_id,
                'classe' => $cm->classe?->nom,
                'matiere_id' => $cm->matiere_id,
                'matiere' => $cm->matiere?->nom,
                'code' => $cm->matiere?->code,
                'coefficient' => $cm->coefficient,
            ])
            ->values();

        $seances = EmploiDuTemps::query()
            ->where('enseignant_id', $enseignant->id)
            ->with(['classe:id,nom', 'matiere:id,code,nom'])
            ->orderBy('jour')
            ->orderBy('heure_debut')
            ->get()
            ->map(fn (EmploiDuTemps $edt): array => [
                'id' => $edt->id,
                'enseignant_id' => $edt->enseignant_id,
                'classe_id' => $edt->classe_id,
                'matiere_id' => $edt->matiere_id,
                'jour' => $edt->jour,
                'date' => $edt->date?->toDateString(),
                'heure_debut' => $edt->heure_debut?->format('H:i'),
                'heure_fin' => $edt->heure_fin?->format('H:i'),
                'salle' => $edt->salle,
                'classe' => $edt->classe?->nom,
                'matiere' => $edt->matiere?->nom,
            ])
            ->values();

        return response()->json([
            'data' => [
                'cours' => $cours,
                'seances' => $seances,
                'message' => $seances->isEmpty() ? 'Aucune séance planifiée pour le moment.' : null,
            ],
        ]);
    }

    /**
     * Planifie une séance de RATTRAPAGE sur l'un des cours de l'enseignant.
     * POST /espace-prof/emploi-du-temps/creneaux
     *
     * Le créneau est toujours daté (`date` obligatoire) : la grille hebdomadaire
     * reste l'apanage de la direction. Le jour de la semaine est déduit de la
     * date, jamais transmis par le client. La date est vérifiée par la règle
     * calendaire avec dérogation rattrapage (samedi et congés acceptés, jamais
     * un jour férié chômé).
     *
     * Trois conflits physiques sont refusés en 422 (classe, enseignant, salle)
     * via `ConflitsEmploiDuTemps`, puis la direction est notifiée (cloche +
     * email) de la planification.
     */
    public function ajouterCreneau(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['erreur' => 'Aucun profil enseignant lié.'], 422);
        }

        $valides = $request->validate($this->reglesRattrapage());

        $classeMatiere = ClasseMatiere::query()->findOrFail((int) $valides['classe_matiere_id']);

        if ((int) $classeMatiere->enseignant_id !== (int) $enseignant->id) {
            return response()->json(['erreur' => 'Ce cours ne vous est pas affecté.'], 403);
        }

        $jour = $this->jourDepuisDate($valides['date']);

        $conflits = $this->conflits->detecter(
            classeId: (int) $classeMatiere->classe_id,
            enseignantId: (int) $enseignant->getKey(),
            jour: $jour,
            date: $valides['date'],
            heureDebut: $valides['heure_debut'],
            heureFin: $valides['heure_fin'],
            salle: $valides['salle'] ?? null,
        );

        if ($conflits !== []) {
            return $this->refuserConflits($conflits);
        }

        $edt = EmploiDuTemps::query()->create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => $classeMatiere->classe_id,
            'matiere_id' => $classeMatiere->matiere_id,
            'jour' => $jour,
            'date' => $valides['date'],
            'heure_debut' => $valides['heure_debut'],
            'heure_fin' => $valides['heure_fin'],
            'salle' => $valides['salle'] ?? null,
        ]);

        $edt->load(['classe:id,nom', 'matiere:id,code,nom']);

        $this->notifierRattrapage($enseignant, $edt, $valides);

        return response()->json(['data' => ['creneau' => $edt]], 201);
    }

    /**
     * Modifie un rattrapage déjà planifié par l'enseignant (date, horaires, salle).
     * PUT /espace-prof/emploi-du-temps/creneaux/{emploiDuTemps}
     */
    public function modifierCreneau(Request $request, EmploiDuTemps $emploiDuTemps): JsonResponse
    {
        $refus = $this->refusSiPasUnRattrapageDeLEnseignant($request, $emploiDuTemps);

        if ($refus !== null) {
            return $refus;
        }

        $valides = $request->validate($this->reglesRattrapage(sansCours: true));

        $jour = $this->jourDepuisDate($valides['date']);

        $conflits = $this->conflits->detecter(
            classeId: (int) $emploiDuTemps->classe_id,
            enseignantId: (int) $emploiDuTemps->enseignant_id,
            jour: $jour,
            date: $valides['date'],
            heureDebut: $valides['heure_debut'],
            heureFin: $valides['heure_fin'],
            salle: $valides['salle'] ?? null,
            ignorerId: (int) $emploiDuTemps->getKey(),
        );

        if ($conflits !== []) {
            return $this->refuserConflits($conflits);
        }

        $emploiDuTemps->update([
            'jour' => $jour,
            'date' => $valides['date'],
            'heure_debut' => $valides['heure_debut'],
            'heure_fin' => $valides['heure_fin'],
            'salle' => $valides['salle'] ?? null,
        ]);

        return response()->json([
            'data' => ['creneau' => $emploiDuTemps->fresh(['classe:id,nom', 'matiere:id,code,nom'])],
        ]);
    }

    /**
     * Supprime un rattrapage de l'enseignant.
     * DELETE /espace-prof/emploi-du-temps/creneaux/{emploiDuTemps}
     */
    public function supprimerCreneau(Request $request, EmploiDuTemps $emploiDuTemps): JsonResponse
    {
        $refus = $this->refusSiPasUnRattrapageDeLEnseignant($request, $emploiDuTemps);

        if ($refus !== null) {
            return $refus;
        }

        $emploiDuTemps->delete();

        return response()->json([], 204);
    }

    /**
     * Enregistre une absence d'eleve dans une des classes de l'enseignant.
     * POST /espace-prof/absences
     *
     * Garde-fous du calendrier officiel, appliqués À CHAQUE JOUR DÉCLARÉ (donc sur
     * la `date_absence` transmise, jamais sur la date du jour) :
     *  - la date doit être un jour de cours, sinon 422 avec le motif officiel ;
     *  - elle doit rester dans les bornes de l'année scolaire active.
     *
     * La JUSTIFICATION d'une absence déjà enregistrée reste possible même ce
     * jour-là : on rattrape un jour non ouvert, la règle ne porte que sur la
     * création.
     */
    public function enregistrerAbsence(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['erreur' => 'Aucun profil enseignant lié.'], 422);
        }

        $valides = $request->validate([
            'eleve_id' => ['required', 'integer', new ExisteDansLePerimetre(Eleve::class)],
            'classe_id' => ['required', 'integer', new ExisteDansLePerimetre(Classe::class, 'classe')],
            'matiere_id' => ['nullable', 'integer', 'exists:matieres,id'],
            'date_absence' => [
                'required',
                'date_format:Y-m-d',
                new JourDeCours('d\'absence'),
                new DateDansAnneeScolaireActive('d\'absence'),
            ],
            'observations' => ['nullable', 'string', 'max:2000'],
        ]);

        $classeMatiere = $valides['matiere_id'] === null
            ? null
            : ClasseMatiere::query()
                ->where('classe_id', $valides['classe_id'])
                ->where('matiere_id', $valides['matiere_id'])
                ->where('enseignant_id', $enseignant->id)
                ->first();

        if ($valides['matiere_id'] !== null && $classeMatiere === null) {
            return response()->json(['erreur' => 'Ce cours ne vous est pas affecté.'], 403);
        }

        if ($classeMatiere === null) {
            $classe = Classe::query()->find((int) $valides['classe_id']);

            if ($classe === null || ! $this->acces->classeAccessible($request->user(), $classe)) {
                return response()->json(['erreur' => 'Cette classe ne vous est pas affectée.'], 403);
            }
        }

        $inscrit = Inscription::query()
            ->where('eleve_id', $valides['eleve_id'])
            ->where('classe_id', $valides['classe_id'])
            ->where('statut', StatutInscription::Actif)
            ->exists();

        if (! $inscrit) {
            return response()->json([
                'erreur' => 'Cet élève n’est pas inscrit et actif dans la classe choisie.',
            ], 422);
        }

        $absence = Absence::query()->create([
            'eleve_id' => $valides['eleve_id'],
            'classe_id' => $valides['classe_id'],
            'matiere_id' => $valides['matiere_id'],
            'date_absence' => $valides['date_absence'],
            'justifiee' => false,
            'observations' => $valides['observations'] ?? null,
        ]);

        return response()->json([
            'data' => ['absence' => $absence->fresh(['eleve:id,matricule,nom,prenoms', 'classe:id,nom', 'matiere:id,code,nom'])],
        ], 201);
    }

    /**
     * Absences des eleves dans les classes/matieres de l'enseignant,
     * avec possibilité de justifier.
     */
    public function absences(Request $request): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['data' => ['absences' => []]]);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['data' => ['absences' => []]]);
        }

        $classeMatieres = ClasseMatiere::query()
            ->where('enseignant_id', $enseignant->id)
            ->get(['id', 'classe_id', 'matiere_id']);

        $absences = Absence::query()
            ->whereIn('classe_id', $classeMatieres->pluck('classe_id')->unique())
            ->when($classeMatieres->isNotEmpty(), fn ($q) => $q->where(function ($q) use ($classeMatieres): void {
                $q->whereNull('matiere_id')->orWhereIn('matiere_id', $classeMatieres->pluck('matiere_id')->filter());
            }))
            ->with(['eleve:id,matricule,nom,prenoms,sexe', 'classe:id,nom', 'matiere:id,code,nom'])
            ->orderByDesc('date_absence')
            ->limit(300)
            ->get()
            ->map(fn (Absence $a): array => [
                'id' => $a->id,
                'eleve_id' => $a->eleve_id,
                'matricule' => $a->eleve?->matricule,
                'nom' => $a->eleve?->nom,
                'prenoms' => $a->eleve?->prenoms,
                'classe_id' => $a->classe_id,
                'classe' => $a->classe?->nom,
                'matiere_id' => $a->matiere_id,
                'matiere' => $a->matiere?->nom,
                'code' => $a->matiere?->code,
                'date_absence' => $a->date_absence?->format('Y-m-d'),
                'justifiee' => (bool) $a->justifiee,
                'observations' => $a->observations,
            ])
            ->values();

        return response()->json([
            'data' => [
                'absences' => $absences,
                'non_justifiees' => $absences->where('justifiee', false)->count(),
            ],
        ]);
    }

    /**
     * POST /espace-prof/absences/{absence}/justifier
     *
     * L'absence doit porter sur une classe de l'enseignant : on ne justifie
     * jamais une absence d'un cours qu'il ne dispense pas.
     */
    public function justifierAbsence(Request $request, Absence $absence): JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $classes = $this->acces->idsClasses($request->user());

        if (! $classes->contains((int) $absence->classe_id)) {
            return response()->json(['erreur' => 'Cette absence ne vous est pas accessible.'], 403);
        }

        $absence->update(['justifiee' => true]);

        $absence->load('eleve');
        $eleve = $absence->eleve;

        $this->notifications->notifierParents(
            collect([$eleve]),
            'Absence justifiée',
            "L'absence de votre enfant {$eleve->prenoms} {$eleve->nom} du {$absence->date_absence->format('d/m/Y')}"
                ." en {$absence->matiere?->nom} a été justifiée par l'enseignant.",
            'user-check',
            'succes',
            [
                'Élève' => "{$eleve->prenoms} {$eleve->nom}",
                'Date' => $absence->date_absence?->format('d/m/Y'),
                'Matière' => $absence->matiere?->nom,
                'Statut' => 'Absence justifiée',
            ],
        );

        return response()->json(['data' => ['absence' => $absence->fresh()]]);
    }

    /**
     * Règles de validation d'un rattrapage. La date est obligatoire : un
     * enseignant ne crée jamais de créneau hebdomadaire (réservé à la direction).
     *
     * @return array<string, mixed>
     */
    private function reglesRattrapage(bool $sansCours = false): array
    {
        $regles = [
            'date' => [
                'required',
                'date_format:Y-m-d',
                new JourDeCours('de séance de rattrapage', autoriserRattrapage: true),
            ],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'salle' => ['nullable', 'string', 'max:60'],
        ];

        if (! $sansCours) {
            $regles['classe_matiere_id'] = ['required', 'integer', 'exists:classe_matieres,id'];
        }

        return $regles;
    }

    /**
     * Refuse tout accès à un créneau qui n'est pas un rattrapage de l'enseignant
     * connecté (ni la grille hebdomadaire, ni le cours d'un collègue).
     */
    private function refusSiPasUnRattrapageDeLEnseignant(Request $request, EmploiDuTemps $emploiDuTemps): ?JsonResponse
    {
        if (($request->user()?->role ?? null) !== Role::Enseignant) {
            return response()->json(['erreur' => 'Accès non autorisé.'], 403);
        }

        $enseignant = Enseignant::query()->where('user_id', $request->user()->id)->first();

        if ($enseignant === null) {
            return response()->json(['erreur' => 'Aucun profil enseignant lié.'], 422);
        }

        if ((int) $emploiDuTemps->enseignant_id !== (int) $enseignant->id) {
            return response()->json(['erreur' => 'Ce créneau ne vous appartient pas.'], 403);
        }

        if ($emploiDuTemps->estHebdomadaire()) {
            return response()->json([
                'erreur' => 'Seuls les rattrapages peuvent être modifiés depuis l\'espace professeur.',
            ], 403);
        }

        return null;
    }

    /**
     * Notifie la direction (cloche + email) qu'un rattrapage vient d'être créé.
     *
     * @param  array<string, mixed>  $valides
     */
    private function notifierRattrapage(Enseignant $enseignant, EmploiDuTemps $edt, array $valides): void
    {
        $nomEnseignant = trim("{$enseignant->nom} {$enseignant->prenoms}");
        $date = $this->dateLisibleFr($valides['date']);
        $horaire = "{$valides['heure_debut']} - {$valides['heure_fin']}";

        $this->notifications->notifierDirectionDeLEtablissement(
            $edt->classe?->etablissement_id ?? $enseignant->etablissement_id,
            'Nouveau rattrapage planifié',
            sprintf(
                '%s a planifié un rattrapage : %s en %s le %s, de %s à %s.',
                $nomEnseignant,
                $edt->matiere?->nom ?? 'une matière',
                $edt->classe?->nom ?? 'une classe',
                $date,
                $valides['heure_debut'],
                $valides['heure_fin'],
            ),
            'calendar-days',
            'info',
            [
                'Enseignant' => $nomEnseignant,
                'Classe' => $edt->classe?->nom,
                'Matière' => $edt->matiere?->nom,
                'Date' => $date,
                'Horaire' => $horaire,
                'Salle' => $valides['salle'] ?? 'Non précisée',
            ],
        );
    }

    /** @param array<int, string> $conflits */
    private function refuserConflits(array $conflits): JsonResponse
    {
        return response()->json([
            'erreur' => implode(' ', $conflits),
            'conflits' => $conflits,
        ], 422);
    }

    /** Jour de semaine (lundi…) déduit d'une date `Y-m-d`, jamais transmis par le client. */
    private function jourDepuisDate(string $date): string
    {
        $index = CarbonImmutable::parse($date)->dayOfWeekIso - 1;

        return self::JOURS[$index];
    }

    /** Date lisible en français, ex. « mardi 07 octobre 2025 ». */
    private function dateLisibleFr(string $date): string
    {
        return CarbonImmutable::parse($date)->locale('fr')->translatedFormat('l d F Y');
    }
}
