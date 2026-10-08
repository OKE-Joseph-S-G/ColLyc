<?php

namespace App\Services;

use App\Models\EmploiDuTemps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Détection des chevauchements d'emploi du temps.
 *
 * Trois impossibilités physiques sont refusées, conformément au cahier des
 * charges de la direction :
 *
 *  1. la CLASSE ne peut pas suivre deux cours en même temps ;
 *  2. l'ENSEIGNANT ne peut pas être dans deux classes en même temps ;
 *  3. la SALLE ne peut pas accueillir deux classes en même temps.
 *
 * Deux créneaux se chevauchent lorsqu'ils appartiennent au même planning
 * (grille hebdomadaire, ou séances datées d'une même date) et que leurs plages
 * horaires se croisent : 08:00-09:00 croise 08:30-09:30, mais est adjacent à
 * 09:00-10:00.
 *
 * Un créneau DATÉ (rattrapage) n'est jamais confronté à la grille
 * hebdomadaire : il s'y ajoute par définition.
 */
final class ConflitsEmploiDuTemps
{
    /**
     * @return array<int, string> Messages exploitables, prêts à être renvoyés en 422.
     */
    public function detecter(
        int $classeId,
        int $enseignantId,
        string $jour,
        ?string $date,
        string $heureDebut,
        string $heureFin,
        ?string $salle,
        ?int $ignorerId = null,
    ): array {
        $salle = $salle !== null ? trim($salle) : '';

        $creneaux = $this->creneauxChevauchants(
            $jour,
            $date,
            $heureDebut,
            $heureFin,
            $ignorerId,
        );

        if ($creneaux->isEmpty()) {
            return [];
        }

        $conflits = [];

        foreach ($creneaux->filter(fn (EmploiDuTemps $c): bool => (int) $c->classe_id === $classeId) as $creneau) {
            $conflits[] = sprintf(
                'La classe %s a déjà une séance de %s%s de %s à %s.',
                $creneau->classe?->nom ?? 'de cette classe',
                $creneau->matiere?->nom ?? 'une matière',
                $this->salleEnSuffixe($creneau->salle),
                $creneau->heure_debut->format('H:i'),
                $creneau->heure_fin->format('H:i'),
            );
        }

        foreach ($creneaux->filter(fn (EmploiDuTemps $c): bool => (int) $c->classe_id !== $classeId
            && (int) $c->enseignant_id === $enseignantId) as $creneau) {
            $conflits[] = sprintf(
                '%s a déjà une séance de %s en %s de %s à %s.',
                $this->nomEnseignant($creneau),
                $creneau->matiere?->nom ?? 'une matière',
                $creneau->classe?->nom ?? 'une autre classe',
                $creneau->heure_debut->format('H:i'),
                $creneau->heure_fin->format('H:i'),
            );
        }

        if ($salle !== '') {
            $salleComparee = mb_strtolower($salle);

            foreach ($creneaux->filter(fn (EmploiDuTemps $c): bool => (int) $c->classe_id !== $classeId
                && filled($c->salle)
                && mb_strtolower(trim((string) $c->salle)) === $salleComparee) as $creneau) {
                $conflits[] = sprintf(
                    'La salle %s est déjà occupée par %s (%s) de %s à %s.',
                    $salle,
                    $creneau->classe?->nom ?? 'une autre classe',
                    $creneau->matiere?->nom ?? 'une matière',
                    $creneau->heure_debut->format('H:i'),
                    $creneau->heure_fin->format('H:i'),
                );
            }
        }

        return array_values(array_unique($conflits));
    }

    /**
     * Créneaux du même planning dont la plage horaire croise celle à contrôler.
     *
     * Le croisement est fait en PHP et non en SQL : la colonne TIME est relue
     * telle qu'écrite (« 08:00 » ou « 08:00:00 » selon le pilote), ce qui rend
     * une comparaison SQL fragile pour les créneaux adjacents.
     *
     * @return Collection<int, EmploiDuTemps>
     */
    private function creneauxChevauchants(
        string $jour,
        ?string $date,
        string $heureDebut,
        string $heureFin,
        ?int $ignorerId,
    ): Collection {
        $debut = $heureDebut.':00';
        $fin = $heureFin.':00';

        return EmploiDuTemps::query()
            ->with(['classe:id,nom', 'matiere:id,code,nom', 'enseignant:id,nom,prenoms'])
            ->where('jour', $jour)
            ->when($ignorerId !== null, fn (Builder $q) => $q->whereKeyNot($ignorerId))
            ->where(fn (Builder $q) => $date === null
                ? $q->whereNull('date')
                : $q->whereDate('date', $date))
            ->get()
            ->filter(fn (EmploiDuTemps $c): bool => $c->heure_debut !== null
                && $c->heure_fin !== null
                && $c->heure_debut->format('H:i:s') < $fin
                && $c->heure_fin->format('H:i:s') > $debut);
    }

    private function nomEnseignant(EmploiDuTemps $creneau): string
    {
        $enseignant = $creneau->enseignant;

        if ($enseignant === null) {
            return 'Cet enseignant';
        }

        $nom = trim("{$enseignant->nom} {$enseignant->prenoms}");

        return $nom === '' ? 'Cet enseignant' : $nom;
    }

    private function salleEnSuffixe(?string $salle): string
    {
        return filled($salle) ? sprintf(' (salle %s)', trim((string) $salle)) : '';
    }
}
