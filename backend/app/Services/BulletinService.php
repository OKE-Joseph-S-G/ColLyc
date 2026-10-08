<?php

namespace App\Services;

use App\Enums\Cycle;
use App\Enums\Decision;
use App\Enums\Mention;
use App\Enums\NoteStatut;
use App\Enums\StatutInscription;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Conduite;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Trimestre;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BulletinService
{
    public function __construct(
        private readonly CalculMoyenneService $calcul,
        private readonly ClassementService $classement,
    ) {}

    /**
     * Génère (ou régénère) les bulletins de tous les élèves actifs d'une classe
     * pour un trimestre donné. L'opération est idempotente : les bulletins
     * existants sont mis à jour sans doublons.
     *
     * @return Collection<int, Bulletin> Bulletins générés, triés par rang
     */
    public function genererPourClasse(Classe $classe, Trimestre $trimestre): Collection
    {
        $inscriptions = $classe->inscriptions()
            ->where('statut', StatutInscription::Actif->value)
            ->orderBy('id')
            ->get();

        if ($inscriptions->isEmpty()) {
            return collect();
        }

        // Cycle de la classe : il fixe le plancher de redoublement (arrêté n°012).
        $cycle = $classe->niveau?->cycle ?? Cycle::Premier;

        $programme = $this->chargerProgramme($classe);
        $notesParInscription = $this->chargerNotes($inscriptions, $trimestre);
        $conduites = Conduite::query()
            ->where('trimestre_id', $trimestre->getKey())
            ->whereIn('inscription_id', $inscriptions->modelKeys())
            ->pluck('note', 'inscription_id');

        // 1. Construction des lignes matière par élève
        $lignesParInscription = [];
        foreach ($inscriptions as $inscription) {
            $lignesParInscription[$inscription->getKey()] = $this->construireLignes(
                $notesParInscription[$inscription->getKey()] ?? [],
                $conduites[$inscription->getKey()] ?? null,
                $programme,
            );
        }

        // 2. Rang par matière (toutes classes confondues : une seule classe ici)
        $rangsParMatiere = $this->calculerRangsParMatiere($lignesParInscription);

        // 3. Classement général de la classe
        $rangGeneral = $this->classer($lignesParInscription)->keyBy('id');

        // 4. Si ce trimestre est le numéro 2, on récupère les moyennes du Semestre 1
        //    pour calculer automatiquement la Moyenne Annuelle béninoise.
        $moyennesSem1 = collect();
        $estSemestre2 = ($trimestre->numero === 2);

        if ($estSemestre2) {
            // Chercher le trimestre 1 de la même année scolaire
            $trimestre1 = Trimestre::query()
                ->where('annee_scolaire_id', $trimestre->annee_scolaire_id)
                ->where('numero', 1)
                ->first();

            if ($trimestre1) {
                $moyennesSem1 = Bulletin::query()
                    ->where('trimestre_id', $trimestre1->getKey())
                    ->whereIn('inscription_id', $inscriptions->modelKeys())
                    ->pluck('moyenne_generale', 'inscription_id');
            }
        }

        // 5. Persistance
        return DB::transaction(function () use (
            $inscriptions,
            $trimestre,
            $lignesParInscription,
            $rangsParMatiere,
            $rangGeneral,
            $estSemestre2,
            $moyennesSem1,
            $cycle,
        ): Collection {
            $bulletins = new EloquentCollection;

            // Calcul du rang annuel si Semestre 2
            $donneesAnnuelles = [];
            if ($estSemestre2 && $moyennesSem1->isNotEmpty()) {
                foreach ($rangGeneral as $inscriptionId => $synthese) {
                    $moySem1 = $moyennesSem1->get($inscriptionId);
                    if ($moySem1 !== null) {
                        $moyAnn = $this->calcul->moyenneAnnuelleBenin((float) $moySem1, $synthese['moyenne_generale']);
                        $donneesAnnuelles[$inscriptionId] = [
                            'moyenne_semestre_precedent' => round((float) $moySem1, 2),
                            'moyenne_annuelle' => $moyAnn,
                        ];
                    }
                }
                // Rang annuel basé sur la moyenne annuelle
                if (! empty($donneesAnnuelles)) {
                    $rowsAnnuels = array_map(fn ($id, $d) => [
                        'id' => $id,
                        'moyenne_generale' => $d['moyenne_annuelle'],
                    ], array_keys($donneesAnnuelles), $donneesAnnuelles);
                    $rangsAnnuels = $this->classement->attribuerRangs($rowsAnnuels)->keyBy('id');
                    foreach ($donneesAnnuelles as $inscId => &$d) {
                        $d['rang_annuel'] = $rangsAnnuels[$inscId]['rang'] ?? null;
                        $d['decision_annuelle'] = Decision::depuisMoyenne($d['moyenne_annuelle'], $cycle)->label();
                    }
                }
            }

            foreach ($inscriptions as $inscription) {
                $lignes = $lignesParInscription[$inscription->getKey()];
                $synthese = $rangGeneral[$inscription->getKey()];
                $annuel = $donneesAnnuelles[$inscription->getKey()] ?? [];

                $bulletin = Bulletin::updateOrCreate(
                    ['inscription_id' => $inscription->getKey(), 'trimestre_id' => $trimestre->getKey()],
                    [
                        'total_coefficients' => $synthese['total_coefficients'],
                        'total_pondere' => $synthese['total_pondere'],
                        'moyenne_generale' => $synthese['moyenne_generale'],
                        'rang' => $synthese['rang'],
                        'effectif_classe' => $inscriptions->count(),
                        'mention' => Mention::depuisMoyenne($synthese['moyenne_generale'])?->value,
                        'decision' => Decision::depuisMoyenne($synthese['moyenne_generale'], $cycle)->value,
                        'genere_le' => now(),
                        // Champs annuels (null si ce n'est pas le Semestre 2)
                        'moyenne_semestre_precedent' => $annuel['moyenne_semestre_precedent'] ?? null,
                        'moyenne_annuelle' => $annuel['moyenne_annuelle'] ?? null,
                        'rang_annuel' => $annuel['rang_annuel'] ?? null,
                        'decision_annuelle' => $annuel['decision_annuelle'] ?? null,
                    ],
                );

                $bulletin->bulletinMatieres()->delete();

                foreach ($lignes as $ligne) {
                    $bulletin->bulletinMatieres()->create([
                        ...$ligne,
                        'moyenne_ponderee' => round($ligne['moyenne_matiere'] * $ligne['coefficient'], 2),
                        'rang_matiere' => $rangsParMatiere[$ligne['matiere_id']][$inscription->getKey()] ?? null,
                    ]);
                }

                $bulletins->push($bulletin->fresh());
            }

            return $bulletins->sortBy('rang')->values();
        });
    }

    /**
     * Programme de la classe : matiere_id => [coefficient, est_conduite, code].
     *
     * @return array<int, array{coefficient: int, est_conduite: bool, code: string}>
     */
    private function chargerProgramme(Classe $classe): array
    {
        return ClasseMatiere::query()
            ->where('classe_id', $classe->getKey())
            ->with('matiere:id,code,est_conduite')
            ->get()
            ->mapWithKeys(fn (ClasseMatiere $cm): array => [
                $cm->matiere_id => [
                    'coefficient' => $cm->coefficient,
                    'est_conduite' => $cm->matiere->est_conduite,
                    'code' => $cm->matiere->code,
                ],
            ])
            ->all();
    }

    /**
     * Notes exploitables du trimestre, groupées par [inscription][matiere][type][].
     *
     * @param  Collection<int, Inscription>  $inscriptions
     * @return array<int, array<int, array<string, array<float>>>>
     */
    private function chargerNotes(Collection $inscriptions, Trimestre $trimestre): array
    {
        $notes = Note::query()
            ->whereNotNull('valeur')
            ->where('statut', NoteStatut::Validee->value)
            ->whereIn('inscription_id', $inscriptions->modelKeys())
            ->whereHas('evaluation', fn ($q) => $q->where('trimestre_id', $trimestre->getKey()))
            ->with('evaluation.classeMatiere:classe_matieres.id,matiere_id')
            ->get(['notes.id', 'notes.valeur', 'notes.evaluation_id', 'notes.inscription_id']);

        $groupes = [];

        foreach ($notes as $note) {
            $groupes[$note->inscription_id][$note->evaluation->classeMatiere->matiere_id][$note->evaluation->type->value][] = (float) $note->valeur;
        }

        return $groupes;
    }

    /**
     * Construit les lignes de bulletin d'un élève (matières évaluées + conduite).
     * Les matières sans aucune note et la conduite non saisie sont exclues.
     *
     * @param  array<int, array<string, array<float>>>  $notesParMatiere
     * @param  array<int, array{coefficient: int, est_conduite: bool, code: string}>  $programme
     * @return array<int, array<string, mixed>>
     */
    private function construireLignes(
        array $notesParMatiere,
        ?float $noteConduite,
        array $programme,
    ): array {
        $lignes = [];

        foreach ($programme as $matiereId => $info) {
            if ($info['est_conduite']) {
                continue; // La conduite est traitée séparément
            }

            $interros = $notesParMatiere[$matiereId]['interrogation'] ?? [];
            $devoirs = $notesParMatiere[$matiereId]['devoir'] ?? [];

            if ($interros === [] && $devoirs === []) {
                continue; // Matière non évaluée : exclue du bulletin et de la MG
            }

            $moyInterros = $interros === [] ? null : round(array_sum($interros) / count($interros), 2);
            $moyDevoirs = $devoirs === [] ? null : round(array_sum($devoirs) / count($devoirs), 2);

            $lignes[] = [
                'matiere_id' => $matiereId,
                'total_interros' => round(array_sum($interros), 2),
                'nb_interros' => count($interros),
                'moyenne_interros' => $moyInterros ?? 0,
                'total_devoirs' => round(array_sum($devoirs), 2),
                'nb_devoirs' => count($devoirs),
                'moyenne_devoirs' => $moyDevoirs ?? 0,
                'moyenne_matiere' => (float) $this->calcul->moyenneMatiere($moyInterros, $moyDevoirs),
                'coefficient' => $info['coefficient'],
                'appreciation' => null,
                'est_conduite' => false,
            ];
        }

        if ($noteConduite !== null) {
            $matiereConduiteId = $this->matiereConduiteId($programme);

            $lignes[] = [
                'matiere_id' => $matiereConduiteId,
                'total_interros' => 0,
                'nb_interros' => 0,
                'moyenne_interros' => 0,
                'total_devoirs' => 0,
                'nb_devoirs' => 0,
                'moyenne_devoirs' => 0,
                'moyenne_matiere' => round($noteConduite, 2),
                'coefficient' => $matiereConduiteId !== null
                    ? $programme[$matiereConduiteId]['coefficient']
                    : 1,
                'appreciation' => null,
                'est_conduite' => true,
            ];
        }

        return $lignes;
    }

    /**
     * Identifie l'id de programme de la matière Conduite.
     *
     * @param  array<int, array{coefficient: int, est_conduite: bool, code: string}>  $programme
     */
    private function matiereConduiteId(array $programme): ?int
    {
        foreach ($programme as $matiereId => $info) {
            if ($info['est_conduite']) {
                return (int) $matiereId;
            }
        }

        return null;
    }

    /**
     * Prépare les lignes pour le classement général :
     * MG pondérée, nb de matières >= 10 (départage), moyenne de Maths (second départage).
     *
     * @param  array<int, array<int, array<string, mixed>>>  $lignesParInscription
     */
    private function classer(array $lignesParInscription): Collection
    {
        $matiereMathsId = Matiere::query()->where('code', 'MATHS')->value('id');

        $rows = [];

        foreach ($lignesParInscription as $inscriptionId => $lignes) {
            $synthese = $this->calcul->moyenneGenerale(collect($lignes)->map(
                fn (array $ligne): array => [
                    'moyenne' => $ligne['moyenne_matiere'],
                    'coefficient' => $ligne['coefficient'],
                ],
            )->all());

            $rows[] = [
                'id' => $inscriptionId,
                'moyenne_generale' => $synthese['moyenne_generale'],
                'nb_matieres_admis' => collect($lignes)
                    ->filter(fn (array $ligne): bool => $ligne['moyenne_matiere'] >= 10)
                    ->count(),
                'moyenne_maths' => collect($lignes)
                    ->first(fn (array $ligne): bool => $ligne['matiere_id'] === (int) $matiereMathsId)['moyenne_matiere'] ?? null,
                'total_coefficients' => $synthese['total_coefficients'],
                'total_pondere' => $synthese['total_pondere'],
            ];
        }

        return $this->classement->attribuerRangs($rows);
    }

    /**
     * Rang par matière : [matiere_id][inscription_id] => rang.
     *
     * @param  array<int, array<int, array<string, mixed>>>  $lignesParInscription
     * @return array<int, array<int, int>>
     */
    private function calculerRangsParMatiere(array $lignesParInscription): array
    {
        $parMatiere = [];

        foreach ($lignesParInscription as $inscriptionId => $lignes) {
            foreach ($lignes as $ligne) {
                $parMatiere[$ligne['matiere_id']][] = [
                    'id' => $inscriptionId,
                    'moyenne_generale' => $ligne['moyenne_matiere'],
                ];
            }
        }

        $rangs = [];

        foreach ($parMatiere as $matiereId => $rows) {
            foreach ($this->classement->attribuerRangs($rows) as $row) {
                $rangs[$matiereId][$row['id']] = $row['rang'];
            }
        }

        return $rangs;
    }
}
