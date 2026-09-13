<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Evaluation;
use App\Models\Matiere;
use App\Models\Niveau;

final class ProgrammeScolaireService
{
    /**
     * Initialise le programme d'une classe en copiant les matières et
     * coefficients officiels du niveau (matiere_niveau → classe_matieres).
     * Les matières LV2 alternatives sont toutes copiées ; l'établissement
     * retirera celle qu'il n'enseigne pas.
     */
    public function initialiserPourClasse(Classe $classe): void
    {
        $niveau = Niveau::query()
            ->with('matieres')
            ->findOrFail($classe->niveau_id);

        foreach ($niveau->matieres as $matiere) {
            ClasseMatiere::query()->updateOrCreate(
                [
                    'classe_id' => $classe->getKey(),
                    'matiere_id' => $matiere->getKey(),
                ],
                [
                    'coefficient' => $matiere->pivot->coefficient,
                    'nb_interros_prevus' => $matiere->pivot->nb_interros_prevus,
                    'nb_devoirs_prevus' => $matiere->pivot->nb_devoirs_prevus,
                ],
            );
        }
    }

    /**
     * Rejoue le programme officiel du niveau sur toutes ses classes :
     * met à jour les coefficients et ajoute les nouvelles matières,
     * retire les matières orphelines (sans notes saisies).
     */
    public function synchroniserNiveau(Niveau $niveau): void
    {
        $matieres = $niveau->matieres()
            ->withPivot(['coefficient', 'nb_interros_prevus', 'nb_devoirs_prevus'])
            ->get();

        $idsProgramme = $matieres->pluck('id');

        foreach ($niveau->classes()->with('classeMatieres')->get() as $classe) {
            foreach ($matieres as $matiere) {
                ClasseMatiere::query()->updateOrCreate(
                    [
                        'classe_id' => $classe->getKey(),
                        'matiere_id' => $matiere->getKey(),
                    ],
                    [
                        'coefficient' => $matiere->pivot->coefficient,
                        'nb_interros_prevus' => $matiere->pivot->nb_interros_prevus,
                        'nb_devoirs_prevus' => $matiere->pivot->nb_devoirs_prevus,
                    ],
                );
            }

            $orphelines = $classe->classeMatieres()
                ->whereNotIn('matiere_id', $idsProgramme)
                ->pluck('id');

            if ($orphelines->isNotEmpty() && Evaluation::query()->whereIn('classe_matiere_id', $orphelines)->doesntExist()) {
                ClasseMatiere::query()->whereIn('id', $orphelines)->delete();
            }
        }
    }

    /**
     * Retire une matière d'un niveau : supprime le lien officiel et les
     * classes-matieres de toutes les classes du niveau.
     *
     * @return array{clsIds: list<int>} identifiants des classe_matieres supprimées
     */
    public function retirerMatiereDuNiveau(Niveau $niveau, Matiere $matiere): array
    {
        $classeIds = $niveau->classes()->pluck('id');
        $cm = ClasseMatiere::query()
            ->whereIn('classe_id', $classeIds)
            ->where('matiere_id', $matiere->getKey())
            ->get();

        $niveau->matieres()->detach($matiere->getKey());

        $ids = $cm->pluck('id');
        if ($ids->isNotEmpty()) {
            ClasseMatiere::query()->whereIn('id', $ids)->delete();
        }

        return ['clsIds' => $ids->all()];
    }
}
