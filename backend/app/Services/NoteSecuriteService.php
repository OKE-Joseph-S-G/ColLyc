<?php

namespace App\Services;

use App\Enums\NoteStatut;
use App\Models\Note;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NoteSecuriteService
{
    /** Hausse maximale autorisée sans justificatif ni validation direction. */
    public const HAUSSE_MAX = 2.0;

    /**
     * Contrôle la hausse d'une note par rapport à la dernière note connue
     * du même élève sur la même matière et le même trimestre.
     *
     * Règles :
     * 1. Si la nouvelle note dépasse la précédente de plus de +2 points,
     *    un justificatif est obligatoire : sinon la saisie est refusée (422).
     * 2. Avec justificatif, la note passe en « en_attente » : seule la
     *    direction/censure peut la valider (sinon elle reste exclue des bulletins).
     *
     * @return array{statut: NoteStatut, note_precedente: ?float, justificatif: ?string}
     */
    public function controlesHausse(int $inscriptionId, int $classeMatiereId, int $trimestreId, float $nouvelleValeur, ?string $justificatif = null, ?int $evaluationIdExclue = null): array
    {
        $notePrecedente = $this->derniereNote($inscriptionId, $classeMatiereId, $trimestreId, $evaluationIdExclue);

        if ($notePrecedente === null || $nouvelleValeur - $notePrecedente <= self::HAUSSE_MAX) {
            return [
                'statut' => NoteStatut::Validee,
                'note_precedente' => $notePrecedente,
                'justificatif' => null,
            ];
        }

        if (! $justificatif) {
            throw ValidationException::withMessages([
                'justificatif' => sprintf(
                    'Hausse de %s sur sa dernière note (%s) : un justificatif est obligatoire (hausse max +%s).',
                    rtrim(rtrim(sprintf('%.2f', $nouvelleValeur - $notePrecedente), '0'), '.'),
                    rtrim(rtrim(sprintf('%.2f', $notePrecedente), '0'), '.'),
                    self::HAUSSE_MAX,
                ),
            ]);
        }

        return [
            'statut' => NoteStatut::EnAttente,
            'note_precedente' => $notePrecedente,
            'justificatif' => $justificatif,
        ];
    }

    /**
     * Dernière note (valeur non nulle) de l'élève sur la même matière et le
     * même trimestre, hors de l'évaluation en cours de saisie.
     *
     * La référence est la note la plus récemment SAISIE (timestamp de la
     * table `notes`), et non l'évaluation la plus récemment créée.
     */
    private function derniereNote(int $inscriptionId, int $classeMatiereId, int $trimestreId, ?int $evaluationIdExclue = null): ?float
    {
        $valeur = DB::table('notes')
            ->join('evaluations', 'evaluations.id', '=', 'notes.evaluation_id')
            ->where('notes.inscription_id', $inscriptionId)
            ->whereNotNull('notes.valeur')
            ->when($evaluationIdExclue !== null, fn ($q) => $q->where('notes.evaluation_id', '!=', $evaluationIdExclue))
            ->where('evaluations.classe_matiere_id', $classeMatiereId)
            ->where('evaluations.trimestre_id', $trimestreId)
            ->where('notes.statut', NoteStatut::Validee->value)
            ->orderByDesc('notes.created_at')
            ->orderByDesc('notes.id')
            ->value('notes.valeur');

        return $valeur === null ? null : (float) $valeur;
    }
}
