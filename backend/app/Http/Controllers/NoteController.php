<?php

namespace App\Http\Controllers;

use App\Enums\NoteStatut;
use App\Enums\Role;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Note;
use App\Rules\JourDeCours;
use App\Services\AccesEnseignantService;
use App\Services\NoteSecuriteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class NoteController extends Controller
{
    public function __construct(
        private readonly AccesEnseignantService $accesEnseignant,
        private readonly NoteSecuriteService $securite,
    ) {}

    /**
     * Saisie groupée des notes d'une évaluation.
     * Chaque note : inscription_id + (valeur OU absent=true), justificatif optionnel.
     *
     * Sécurité : une hausse de plus de +2 points sur la dernière note de la même
     * matière/trimestre exige un justificatif ; avec justificatif la note reste
     * « en_attente » de validation direction (elle n'entre pas dans les bulletins).
     *
     * Calandrier : aucune note ne peut être valorisée sur un jour qui n'est pas
     * un jour de cours, sauf si l'évaluation est explicitement une séance de
     * rattrapage (le samedi reste alors refusé : on y rattrape le cours officiel).
     */
    public function enregistrer(Request $request, Evaluation $evaluation): JsonResponse
    {
        $this->autoriserEvaluation($request, $evaluation);
        $this->refuserJourNonCours($evaluation);

        $donnees = $request->validate([
            'notes' => ['required', 'array', 'min:1'],
            'notes.*.inscription_id' => [
                'required',
                'integer',
                Rule::exists('inscriptions', 'id')->where('classe_id', $evaluation->classeMatiere->classe_id),
            ],
            'notes.*.valeur' => ['nullable', 'numeric', 'min:0', 'max:'.$evaluation->note_max],
            'notes.*.absent' => ['nullable', 'boolean'],
            'notes.*.justificatif' => ['nullable', 'string', 'max:2000'],
        ]);

        $noteMax = (float) $evaluation->note_max;
        $classeMatiereId = $evaluation->classeMatiere->getKey();
        $trimestreId = $evaluation->trimestre_id;

        foreach ($donnees['notes'] as $index => $note) {
            $estAbsent = (bool) ($note['absent'] ?? false);
            $valeur = isset($note['valeur']) && $note['valeur'] !== null ? (float) $note['valeur'] : null;

            if (! $estAbsent && $valeur === null) {
                throw ValidationException::withMessages([
                    "notes.{$index}.valeur" => 'Une valeur est requise, sauf si l\'élève est déclaré absent.',
                ]);
            }

            $controle = $estAbsent
                ? ['statut' => NoteStatut::Validee, 'note_precedente' => null, 'justificatif' => null]
                : $this->securite->controlesHausse(
                    (int) $note['inscription_id'],
                    $classeMatiereId,
                    $trimestreId,
                    $valeur,
                    $note['justificatif'] ?? null,
                    $evaluation->getKey(),
                );

            Note::query()->updateOrCreate(
                [
                    'evaluation_id' => $evaluation->getKey(),
                    'inscription_id' => $note['inscription_id'],
                ],
                [
                    'valeur' => $valeur,
                    'absent' => $estAbsent,
                    'note_precedente' => $controle['note_precedente'],
                    'justificatif' => $controle['justificatif'],
                    'statut' => $controle['statut']->value,
                ],
            );
        }

        return response()->json([
            'message' => 'Notes enregistrées.',
            'total_notes' => count($donnees['notes']),
        ]);
    }

    /**
     * Import en lot des notes d'une évaluation depuis un fichier CSV.
     * Format attendu (une ligne par élève) : matricule;valeur[;justificatif]
     * (valeur = note sur note_max, ou « A » pour absent ; virgule décimale acceptée).
     * Toute hausse > +2 points doit fournir un justificatif, sinon la ligne est ignorée.
     */
    public function importer(Request $request, Evaluation $evaluation): JsonResponse
    {
        $this->autoriserEvaluation($request, $evaluation);
        $this->refuserJourNonCours($evaluation);

        $request->validate([
            'fichier' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ]);

        $contenu = file_get_contents($request->file('fichier')->getRealPath());

        if ($contenu === false || trim($contenu) === '') {
            return response()->json(['message' => 'Le fichier est vide.'], 422);
        }

        $fichier = tmpfile();
        fwrite($fichier, $contenu);
        rewind($fichier);

        $separateur = str_contains($contenu, ';') ? ';' : (str_contains($contenu, "\t") ? "\t" : ',');

        // Matricules des inscrits actifs de la classe de l'évaluation.
        $inscriptions = Inscription::query()
            ->where('classe_id', $evaluation->classeMatiere->classe_id)
            ->where('statut', 'actif')
            ->with('eleve:id,matricule')
            ->get(['id', 'eleve_id']);

        $matriculeParInscription = $inscriptions->mapWithKeys(
            fn (Inscription $inscription): array => [$inscription->eleve?->matricule => $inscription->id],
        );

        $noteMax = (float) $evaluation->note_max;
        $classeMatiereId = $evaluation->classeMatiere->getKey();
        $trimestreId = $evaluation->trimestre_id;
        $importees = [];
        $absents = [];
        $ignores = [];

        $ligne = 1;
        while (($donnees = fgetcsv($fichier, 1000, $separateur)) !== false) {
            $ligne++;

            if (count($donnees) < 2 || trim((string) ($donnees[0] ?? '')) === '' || mb_strtolower((string) $donnees[0]) === 'matricule') {
                continue;
            }

            $matricule = trim((string) $donnees[0]);
            $valeur = trim((string) $donnees[1]);
            $justificatif = isset($donnees[2]) ? trim((string) $donnees[2]) : '';

            if (! isset($matriculeParInscription[$matricule])) {
                $ignores[] = "Ligne {$ligne} : matricule « {$matricule} » inconnu dans cette classe.";

                continue;
            }

            $inscriptionId = $matriculeParInscription[$matricule];

            if (mb_strtoupper($valeur) === 'A' || mb_strtoupper($valeur) === 'ABS') {
                Note::query()->updateOrCreate(
                    ['evaluation_id' => $evaluation->getKey(), 'inscription_id' => $inscriptionId],
                    ['valeur' => null, 'absent' => true, 'note_precedente' => null, 'justificatif' => null, 'statut' => NoteStatut::Validee->value],
                );
                $absents[] = $matricule;

                continue;
            }

            $valeurNumerique = str_replace(',', '.', $valeur);

            if (! is_numeric($valeurNumerique) || (float) $valeurNumerique < 0 || (float) $valeurNumerique > $noteMax) {
                $ignores[] = "Ligne {$ligne} : valeur « {$valeur} » invalide (0 à {$noteMax}).";

                continue;
            }

            $valeurFloat = (float) $valeurNumerique;

            try {
                $controle = $this->securite->controlesHausse($inscriptionId, $classeMatiereId, $trimestreId, $valeurFloat, $justificatif, $evaluation->getKey());
            } catch (ValidationException) {
                $ignores[] = "Ligne {$ligne} : matricule « {$matricule} » — hausse > +2 sans justificatif.";

                continue;
            }

            Note::query()->updateOrCreate(
                ['evaluation_id' => $evaluation->getKey(), 'inscription_id' => $inscriptionId],
                [
                    'valeur' => $valeurFloat,
                    'absent' => false,
                    'note_precedente' => $controle['note_precedente'],
                    'justificatif' => $controle['justificatif'],
                    'statut' => $controle['statut']->value,
                ],
            );
            $importees[] = $matricule;
        }

        fclose($fichier);

        if ($importees === [] && $absents === [] && $ignores !== []) {
            return response()->json([
                'message' => 'Aucune note n\'a pu être importée. '.implode(' ', array_slice($ignores, 0, 3)),
            ], 422);
        }

        return response()->json([
            'message' => count($importees) > 0
                ? count($importees).' note(s) importée(s), '.count($absents).' absence(s).'
                : count($absents).' absence(s) enregistrée(s).',
            'importees' => count($importees),
            'absents' => count($absents),
            'ignores' => $ignores,
        ]);
    }

    /** Notes en attente de validation (hausse > +2 justifiée) — réservé à la direction. */
    public function enAttente(): JsonResponse
    {
        $notes = Note::query()
            ->where('statut', NoteStatut::EnAttente->value)
            ->with([
                'inscription.eleve:id,matricule,nom,prenoms',
                'inscription.classe:id,nom',
                'evaluation:id,classe_matiere_id,type,titre,note_max,date_evaluation',
                'evaluation.classeMatiere.matiere:id,code,nom',
            ])
            ->orderBy('updated_at')
            ->get()
            ->map(fn (Note $note): array => [
                'id' => $note->getKey(),
                'eleve_id' => $note->inscription?->eleve_id,
                'matricule' => $note->inscription?->eleve?->matricule,
                'eleve' => trim(($note->inscription?->eleve?->prenoms ?? '').' '.($note->inscription?->eleve?->nom ?? '')),
                'classe' => $note->inscription?->classe?->nom,
                'matiere' => $note->evaluation?->classeMatiere?->matiere?->nom,
                'type' => $note->evaluation?->type?->value,
                'evaluation' => $note->evaluation?->titre ?? 'Évaluation #'.$note->evaluation_id,
                'note_max' => $note->evaluation?->note_max !== null ? (float) $note->evaluation->note_max : null,
                'note' => (float) $note->valeur,
                'note_precedente' => $note->note_precedente !== null ? (float) $note->note_precedente : null,
                'hausse' => $note->note_precedente !== null ? round((float) $note->valeur - (float) $note->note_precedente, 2) : null,
                'justificatif' => $note->justificatif,
                'date_evaluation' => $note->evaluation?->date_evaluation?->toDateString(),
            ])
            ->values();

        return response()->json(['data' => $notes]);
    }

    /** Validation direction : la note en attente entre enfin dans les bulletins. */
    public function valider(Note $note): JsonResponse
    {
        if ($note->statut !== NoteStatut::EnAttente) {
            abort(422, 'Cette note n\'est pas en attente de validation.');
        }

        $note->update(['statut' => NoteStatut::Validee->value]);

        return response()->json(['message' => 'Note validée.']);
    }

    /** Rejet direction : la note reste enregistrée mais n'entre pas dans les bulletins. */
    public function rejeter(Note $note): JsonResponse
    {
        if ($note->statut !== NoteStatut::EnAttente) {
            abort(422, 'Cette note n\'est pas en attente de validation.');
        }

        $note->update(['statut' => NoteStatut::Rejetee->value]);

        return response()->json(['message' => 'Note rejetée.']);
    }

    /** La direction gère tout ; un enseignant uniquement pour ses propres évaluations. */
    private function autoriserEvaluation(Request $request, Evaluation $evaluation): void
    {
        $user = $request->user();

        if ($user?->hasRole(Role::Enseignant)) {
            $enseignant = $this->accesEnseignant->enseignantDe($user);

            $appartientAuProf = $enseignant !== null && $evaluation->classeMatiere?->enseignant_id === $enseignant->getKey();

            if ($appartientAuProf === false) {
                abort(403, 'Vous ne pouvez saisir des notes que pour vos matières.');
            }
        }
    }

    /**
     * Refus 422 de toute valorisation de note hors jour de cours.
     *
     * La seule dérogation est l'évaluation explicitement marquée `rattrapage` :
     * une séance de récupération (samedi, congé, vacances) est alors saisissable.
     * Un jour férié chômé n'est jamais rattrapable et reste donc refusé.
     * Une évaluation sans date n'est pas datée : rien à opposer à la saisie.
     */
    private function refuserJourNonCours(Evaluation $evaluation): void
    {
        $date = $evaluation->date_evaluation;

        if ($date === null) {
            return;
        }

        (new JourDeCours('de note', autoriserRattrapage: $evaluation->autoriseRattrapage()))
            ->validate('date_evaluation', $date->toDateString(), function (string $message): never {
                throw ValidationException::withMessages(['date_evaluation' => $message]);
            });
    }
}
