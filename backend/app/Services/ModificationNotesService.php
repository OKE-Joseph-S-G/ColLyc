<?php

namespace App\Services;

use App\Enums\BlocageNotes;
use App\Enums\Role;
use App\Models\AnneeScolaire;
use App\Models\Evaluation;
use App\Models\Note;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fenêtre de modification des notes.
 *
 * Deux verrous complémentaires, réglés par la direction sur l'année scolaire :
 *
 *  1. Délai relatif — une note reste modifiable pendant N semaines après sa
 *     saisie (le temps des réclamations), puis se verrouille. C'est le verrou
 *     principal : chaque note a la même fenêtre, quelle que soit sa date.
 *  2. Date limite absolue (optionnelle) — garde-fou de fin d'année : au-delà de
 *     cette date, plus aucune modification, même dans le délai relatif.
 *
 * Le mode `BlocageNotes` décide en outre qui est concerné (tout le monde, les
 * enseignants seulement, ou personne). Tous ces réglages vivent en base pour
 * être ajustables depuis l'espace admin sans redéployer le code.
 */
final class ModificationNotesService
{
    /**
     * Refuse la modification si la fenêtre est fermée pour cet utilisateur.
     * Ne s'applique qu'à la modification d'une note déjà saisie : la création
     * initiale (aucune note existante) n'est jamais verrouillée.
     *
     * @param  ?int  $inscriptionId  L'élève visé ; permet de retrouver la date
     *                               de saisie initiale, point de départ du délai.
     *
     * @throws ValidationException
     */
    public function assurerModificationAutorisee(Evaluation $evaluation, ?User $utilisateur, ?int $inscriptionId = null): void
    {
        $annee = $this->anneeDe($evaluation);

        if ($annee === null) {
            return;
        }

        $blocage = $annee->blocage_notes ?? BlocageNotes::Tous;

        // Mode « aucun » : la direction a choisi de ne jamais verrouiller.
        if ($blocage === BlocageNotes::Aucun) {
            return;
        }

        // Mode « enseignants » : la direction garde la main hors fenêtre.
        if ($blocage === BlocageNotes::Enseignants && $utilisateur?->hasRole(Role::Enseignant) === false) {
            return;
        }

        $saisieInitiale = $this->dateSaisieDeReference($evaluation, $inscriptionId);

        // Création initiale : aucune note n'existe encore, rien à verrouiller.
        if ($saisieInitiale === null) {
            return;
        }

        $this->refuserSiDateAbsolueDepassee($annee, $evaluation);
        $this->refuserSiDelaiRelatifDepasse($annee, $saisieInitiale);
    }

    /** Garde-fou absolu : au-delà de la date limite annuelle, tout est figé. */
    private function refuserSiDateAbsolueDepassee(AnneeScolaire $annee, Evaluation $evaluation): void
    {
        $limite = $annee->date_limite_modification_notes;

        if ($limite === null) {
            return;
        }

        // La limite couvre toute la journée : on la compare à la fin de journée.
        if (CarbonImmutable::now()->startOfDay()->lessThanOrEqualTo($limite->startOfDay())) {
            return;
        }

        throw ValidationException::withMessages([
            'date_limite' => sprintf(
                'La modification des notes est close depuis le %s. Contactez la direction.',
                $limite->format('d/m/Y'),
            ),
        ]);
    }

    /**
     * Délai relatif : une note ne se modifie que dans les N semaines suivant sa
     * saisie initiale (mesurée par `$saisieInitiale`), puis se verrouille.
     */
    private function refuserSiDelaiRelatifDepasse(AnneeScolaire $annee, CarbonImmutable $saisieInitiale): void
    {
        $semaines = (int) ($annee->delai_modification_notes_semaines ?? 0);

        if ($semaines <= 0) {
            return;
        }

        if (CarbonImmutable::now()->lessThanOrEqualTo($saisieInitiale->addWeeks($semaines))) {
            return;
        }

        throw ValidationException::withMessages([
            'date_limite' => sprintf(
                'Le délai de modification est dépassé : cette note a été saisie il y a plus de %d semaine(s). Contactez la direction.',
                $semaines,
            ),
        ]);
    }

    /**
     * Date de saisie de la note initiale visée : la note existante de cette
     * évaluation pour l'élève. C'est elle qui date l'entrée d'origine, et donc
     * le début de la fenêtre de modification.
     */
    private function dateSaisieDeReference(Evaluation $evaluation, ?int $inscriptionId): ?CarbonImmutable
    {
        if ($inscriptionId === null) {
            return null;
        }

        $date = DB::table('notes')
            ->where('evaluation_id', $evaluation->getKey())
            ->where('inscription_id', $inscriptionId)
            ->value('created_at');

        return $date === null ? null : CarbonImmutable::parse($date);
    }

    private function anneeDe(Evaluation $evaluation): ?AnneeScolaire
    {
        $evaluation->loadMissing('trimestre.anneeScolaire');

        return $evaluation->trimestre?->anneeScolaire;
    }
}
