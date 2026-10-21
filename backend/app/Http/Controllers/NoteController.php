<?php

namespace App\Http\Controllers;

use App\Enums\NoteStatut;
use App\Enums\Role;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\NoteJustificatif;
use App\Rules\JourDeCours;
use App\Services\AccesEnseignantService;
use App\Services\ModificationNotesService;
use App\Services\NoteSecuriteService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class NoteController extends Controller
{
    public function __construct(
        private readonly AccesEnseignantService $accesEnseignant,
        private readonly NoteSecuriteService $securite,
        private readonly ModificationNotesService $fenetre,
        private readonly NotificationService $notifications,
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
            // Pièce visuelle (photo de la feuille d'interro/devoir, scan, PDF) :
            // exigée dès qu'une hausse ou une baisse dépasse ±2 points.
            'captures' => ['nullable', 'array'],
            'captures.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $noteMax = (float) $evaluation->note_max;
        $classeMatiereId = $evaluation->classeMatiere->getKey();
        $trimestreId = $evaluation->trimestre_id;
        $exempteDeSeuil = $this->directionExemptee($request);
        $enAttente = 0;
        $pieceRequise = false;

        foreach ($donnees['notes'] as $index => $note) {
            $estAbsent = (bool) ($note['absent'] ?? false);
            $valeur = isset($note['valeur']) && $note['valeur'] !== null ? (float) $note['valeur'] : null;

            if (! $estAbsent && $valeur === null) {
                throw ValidationException::withMessages([
                    "notes.{$index}.valeur" => 'Une valeur est requise, sauf si l\'élève est déclaré absent.',
                ]);
            }

            $this->fenetre->assurerModificationAutorisee($evaluation, $request->user(), (int) $note['inscription_id']);

            $controle = $estAbsent
                ? ['statut' => NoteStatut::Validee, 'note_precedente' => null, 'justificatif' => null, 'necessite_piece' => false]
                : $this->securite->controlesHausse(
                    (int) $note['inscription_id'],
                    $classeMatiereId,
                    $trimestreId,
                    $valeur,
                    $note['justificatif'] ?? null,
                    $evaluation->getKey(),
                    $exempteDeSeuil,
                );

            $noteEnregistree = Note::query()->updateOrCreate(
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

            if ($controle['necessite_piece']) {
                $pieceRequise = true;
            }

            if (! $estAbsent && $controle['statut'] === NoteStatut::EnAttente) {
                $enAttente++;
            }
        }

        // La pièce est enregistrée une fois pour toute l'évaluation : une feuille
        // d'interro scannée couvre tous les élèves dont la note a été corrigée.
        if ($pieceRequise && empty($request->file('captures'))) {
            throw ValidationException::withMessages([
                'captures' => 'Une capture de la feuille d\'interro ou du devoir est obligatoire (hausse ou baisse de plus de ±2 points).',
            ]);
        }

        if (! empty($request->file('captures'))) {
            $this->enregistrerCaptures($request, $evaluation);
        }

        if ($enAttente > 0) {
            $this->notifierNoteEnAttente($evaluation, $enAttente);
        }

        return response()->json([
            'message' => $enAttente > 0
                ? 'Notes enregistrées. '.$enAttente.' note(s) en attente de validation direction.'
                : 'Notes enregistrées.',
            'total_notes' => count($donnees['notes']),
            'en_attente' => $enAttente,
            'pieces_requises' => $pieceRequise,
            'captures' => $this->capturesDe($evaluation)->count(),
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
            'captures' => ['nullable', 'array'],
            'captures.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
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
        $exempteDeSeuil = $this->directionExemptee($request);
        $importees = [];
        $absents = [];
        $ignores = [];
        $enAttente = 0;
        $pieceRequise = false;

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
                $this->fenetre->assurerModificationAutorisee($evaluation, $request->user(), $inscriptionId);
                $controle = $this->securite->controlesHausse($inscriptionId, $classeMatiereId, $trimestreId, $valeurFloat, $justificatif, $evaluation->getKey(), $exempteDeSeuil);
            } catch (ValidationException $e) {
                $raison = $e->validator->errors()->first('date_limite');
                $ignores[] = $raison !== ''
                    ? "Ligne {$ligne} : matricule « {$matricule} » — {$raison}"
                    : "Ligne {$ligne} : matricule « {$matricule} » — hausse/baisse > ±2 sans justificatif.";

                continue;
            }

            $noteEnregistree = Note::query()->updateOrCreate(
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

            if ($controle['statut'] === NoteStatut::EnAttente) {
                $enAttente++;
            }

            if ($controle['necessite_piece']) {
                $pieceRequise = true;
            }
        }

        fclose($fichier);

        if ($pieceRequise && empty($request->file('captures'))) {
            throw ValidationException::withMessages([
                'captures' => 'Une capture de la feuille d\'interro ou du devoir est obligatoire (hausse ou baisse de plus de ±2 points).',
            ]);
        }

        if (! empty($request->file('captures'))) {
            $this->enregistrerCaptures($request, $evaluation);
        }

        if ($importees === [] && $absents === [] && $ignores !== []) {
            return response()->json([
                'message' => 'Aucune note n\'a pu être importée. '.implode(' ', array_slice($ignores, 0, 3)),
            ], 422);
        }

        if ($enAttente > 0) {
            $this->notifierNoteEnAttente($evaluation, $enAttente);
        }

        return response()->json([
            'message' => count($importees) > 0
                ? count($importees).' note(s) importée(s), '.count($absents).' absence(s).'
                : count($absents).' absence(s) enregistrée(s).',
            'importees' => count($importees),
            'absents' => count($absents),
            'en_attente' => $enAttente,
            'pieces_requises' => $pieceRequise,
            'captures' => $this->capturesDe($evaluation)->count(),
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
                'captures' => $this->capturesDe($note->evaluation)->map(fn (NoteJustificatif $piece): array => [
                    'id' => $piece->getKey(),
                    'nom' => $piece->nom_original,
                    'mime' => $piece->mime,
                    'url' => '/notes/justificatifs/'.$piece->getKey(),
                ])->values(),
                'date_evaluation' => $note->evaluation?->date_evaluation?->toDateString(),
            ])
            ->values();

        return response()->json(['data' => $notes]);
    }

    /** Sert une pièce justificative de note (disque privé) à la direction autorisée. */
    public function justificatif(NoteJustificatif $justificatif)
    {
        abort_unless($justificatif->estPresent(), 404, 'Pièce justificative introuvable.');

        return Storage::disk('local')->response(
            $justificatif->chemin,
            $justificatif->nom_original ?? ('justificatif-'.$justificatif->getKey()),
            [],
            'inline',
        );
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

            $appartientAuProf = $enseignant !== null && (int) $evaluation->classeMatiere?->enseignant_id === (int) $enseignant->getKey();

            if ($appartientAuProf === false) {
                abort(403, 'Vous ne pouvez saisir des notes que pour vos matières.');
            }
        }
    }

    /**
     * Directeur, censeur et super admin ne sont pas soumis au seuil du +2 : leur
     * saisie vaut validation (la note est directement « validee »).
     */
    private function directionExemptee(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && (
            $user->hasRole(Role::Directeur)
            || $user->hasRole(Role::Censeur)
            || $user->hasRole(Role::SuperAdmin)
        );
    }

    /**
     * Prévient la direction de l'école concernée qu'une ou plusieurs notes d'une
     * évaluation attendent sa validation (hausse/baisse de plus de ±2 points).
     *
     * La cible est l'école de la classe, pas toutes les directions : une note
     * qui attend sa validation est une affaire interne à l'établissement, et la
     * plateforme n'a rien à y faire.
     */
    private function notifierNoteEnAttente(Evaluation $evaluation, int $nombre): void
    {
        $evaluation->loadMissing([
            'classeMatiere.matiere:id,code,nom',
            'classeMatiere.classe:id,nom,etablissement_id',
        ]);

        $matiere = $evaluation->classeMatiere?->matiere?->nom ?? 'matière inconnue';
        $classe = $evaluation->classeMatiere?->classe?->nom ?? 'classe inconnue';
        $titre = $evaluation->titre ?? 'Évaluation #'.$evaluation->getKey();
        $etablissementId = $evaluation->classeMatiere?->classe?->etablissement_id;

        if ($etablissementId === null) {
            return;
        }

        $this->notifications->notifierDirectionDeLEtablissement(
            $etablissementId,
            'Notes en attente de validation',
            sprintf(
                '%d note(s) de %s en %s (%s) attendent validation : écart supérieur à ±2 points.',
                $nombre,
                $classe,
                $matiere,
                $titre,
            ),
            'clipboard-check',
            'alerte',
            [
                'Classe' => $classe,
                'Matière' => $matiere,
                'Évaluation' => $titre,
                'Notes concernées' => $nombre,
            ],
        );
    }

    /**
     * Enregistre les pièces visuelles déposées pour une évaluation (photos de la
     * feuille d'interro/devoir, scans, PDF) sur le disque privé.
     */
    private function enregistrerCaptures(Request $request, Evaluation $evaluation): void
    {
        foreach ($request->file('captures') ?? [] as $fichier) {
            $chemin = $fichier->store('note-justificatifs', 'local');

            if (! $chemin) {
                throw ValidationException::withMessages([
                    'captures' => 'Impossible d\'enregistrer la capture. Réessayez.',
                ]);
            }

            NoteJustificatif::query()->create([
                'evaluation_id' => $evaluation->getKey(),
                'depose_par' => $request->user()?->getKey(),
                'chemin' => $chemin,
                'nom_original' => $fichier->getClientOriginalName(),
                'mime' => $fichier->getClientMimeType(),
                'taille' => $fichier->getSize(),
            ]);
        }
    }

    /** @return Collection<int, NoteJustificatif> */
    private function capturesDe(?Evaluation $evaluation)
    {
        if ($evaluation === null) {
            return collect();
        }

        return NoteJustificatif::query()
            ->where('evaluation_id', $evaluation->getKey())
            ->orderBy('id')
            ->get();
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
