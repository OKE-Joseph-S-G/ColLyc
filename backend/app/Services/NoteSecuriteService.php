<?php

namespace App\Services;

use App\Enums\NoteStatut;
use App\Models\Note;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NoteSecuriteService
{
    /** Écart (hausse ou baisse) autorisé sans justificatif ni validation direction. */
    public const HAUSSE_MAX = 2.0;

    /**
     * Contrôle l'écart d'une note par rapport à la dernière note connue du même
     * élève sur la même matière et le même trimestre.
     *
     * Règles :
     * 1. Si la nouvelle note dépasse la précédente de plus de +2 points (hausse)
     *    ou lui est inférieure de plus de -2 points (baisse), un justificatif
     *    écrit ET une pièce visuelle (capture de la feuille d'interro/devoir)
     *    sont obligatoires : sinon la saisie est refusée (422).
     * 2. Avec justificatif et pièce, la note passe en « en_attente » : seule la
     *    direction/censure peut la valider (sinon elle reste exclue des bulletins).
     * 3. La direction (directeur, censeur) est exemptée du seuil : sa saisie
     *    vaut validation et la note est directement « validee », même sans
     *    justificatif (`$exempteDeSeuil = true`).
     *
     * @return array{statut: NoteStatut, note_precedente: ?float, justificatif: ?string, necessite_piece: bool}
     */
    public function controlesHausse(int $inscriptionId, int $classeMatiereId, int $trimestreId, float $nouvelleValeur, ?string $justificatif = null, ?int $evaluationIdExclue = null, bool $exempteDeSeuil = false): array
    {
        $notePrecedente = $this->derniereNote($inscriptionId, $classeMatiereId, $trimestreId, $evaluationIdExclue);

        if ($exempteDeSeuil) {
            return [
                'statut' => NoteStatut::Validee,
                'note_precedente' => $notePrecedente,
                'justificatif' => $justificatif,
                'necessite_piece' => false,
            ];
        }

        $ecart = $notePrecedente === null ? 0.0 : $nouvelleValeur - $notePrecedente;

        if ($notePrecedente === null || abs($ecart) <= self::HAUSSE_MAX) {
            return [
                'statut' => NoteStatut::Validee,
                'note_precedente' => $notePrecedente,
                'justificatif' => null,
                'necessite_piece' => false,
            ];
        }

        if (! $justificatif) {
            throw ValidationException::withMessages([
                'justificatif' => $this->messageEcart($ecart, $notePrecedente),
            ]);
        }

        return [
            'statut' => NoteStatut::EnAttente,
            'note_precedente' => $notePrecedente,
            'justificatif' => $justificatif,
            'necessite_piece' => true,
        ];
    }

    /** Message de refus lisible, adapté au sens de l'écart (hausse ou baisse). */
    private function messageEcart(float $ecart, float $notePrecedente): string
    {
        $format = fn (float $v): string => rtrim(rtrim(sprintf('%.2f', $v), '0'), '.');
        $sens = $ecart > 0 ? 'Hausse' : 'Baisse';
        $signe = $ecart > 0 ? '+' : '';

        return sprintf(
            '%s de %s%s sur sa dernière note (%s) : un justificatif et une capture de la feuille sont obligatoires (écart max ±%s).',
            $sens,
            $signe,
            $format($ecart),
            $format($notePrecedente),
            self::HAUSSE_MAX,
        );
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
