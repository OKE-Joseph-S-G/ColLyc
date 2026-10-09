<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\Bulletin;
use App\Models\BulletinMatiere;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Trimestre;
use Illuminate\Support\Collection;

/**
 * Analyse des performances d'un élève et estimation de ses chances de réussite.
 *
 * Ce n'est pas un réseau de neurones : c'est un moteur de scoring transparent et
 * explicable, calculé sur les données réelles de l'établissement :
 *
 * - la moyenne générale du bulletin courant et son rang dans la classe ;
 * - l'historique des trimestres précédents (moyennes, décisions) ;
 * - la tendance (progression, stagnation, régression) ;
 * - l'assiduité (absences non justifiées) ;
 * - le niveau (« 3eme » pour le BEPC, « term » pour le Bac).
 *
 * Chaque probabilité est bornée et accompagnée de recommandations pédagogiques
 * générées à partir des lignes du bulletin (matières sous ou au-dessus du seuil).
 */
final class AnalyseIaService
{
    private const SEUIL_ADMISSION = 10.0;

    private const BARRE_JURY = 8.0;

    /** @return array<string, mixed>|null */
    public function analyser(Eleve $eleve, ?int $trimestreId = null): ?array
    {
        $inscription = $this->inscriptionCourante($eleve);
        if ($inscription === null) {
            return null;
        }

        $trimestre = $trimestreId !== null
            ? Trimestre::find($trimestreId)
            : $this->trimestreActif($inscription);
        if ($trimestre === null) {
            return null;
        }

        $bulletin = Bulletin::query()
            ->where('inscription_id', $inscription->id)
            ->where('trimestre_id', $trimestre->id)
            ->with(['trimestre.anneeScolaire', 'bulletinMatieres.matiere', 'inscription.classe.niveau'])
            ->first();
        if ($bulletin === null) {
            return null;
        }

        $historique = $this->historique($eleve);
        $moyenne = (float) $bulletin->moyenne_generale;
        $tendance = $this->tendance($historique);
        $absences = $this->absencesNonJustifiees($eleve);
        $ancreAnnuelle = $historique
            ->filter(fn (array $h): bool => (int) $h['annee'] < (int) $inscription->annee_scolaire_id && $h['annee_annuelle'] !== null)
            ->last()['annee_annuelle'] ?? null;
        $probabilites = $this->probabilites($bulletin, $moyenne, $tendance['ecart_points'], $absences, $ancreAnnuelle);

        return [
            'eleve' => [
                'id' => $eleve->id,
                'matricule' => $eleve->matricule,
                'nom_complet' => trim(($eleve->prenoms ?? '').' '.($eleve->nom ?? '')),
                'sexe' => $eleve->sexe?->value,
            ],
            'periode' => [
                'annee' => $inscription->anneeScolaire?->libelle,
                'trimestre' => $trimestre->numero,
                'classe_nom' => $inscription->classe?->nom,
                'niveau' => $inscription->classe?->niveau?->code,
            ],
            'bulletin' => [
                'moyenne_generale' => round($moyenne, 2),
                'total_coefficients' => (int) $bulletin->total_coefficients,
                'total_pondere' => (float) round((float) $bulletin->total_pondere, 2),
                'rang' => $bulletin->rang,
                'effectif_classe' => (int) ($bulletin->effectif_classe ?? 0),
                'decision' => $bulletin->decision?->label(),
                'genere_le' => $bulletin->genere_le?->toDateString(),
            ],
            'historique' => $historique->all(),
            'tendance' => $tendance,
            'assiduite' => ['absences_non_justifiees' => $absences],
            'probabilites' => $probabilites,
            'matieres' => $this->matieres($bulletin),
            'simulations' => $this->simulations($bulletin),
            'recommandations' => $this->recommandations($probabilites, $tendance, $bulletin, $absences),
        ];
    }

    private function inscriptionCourante(Eleve $eleve): ?Inscription
    {
        return $eleve->inscriptions()
            ->with(['classe.niveau', 'anneeScolaire'])
            ->orderByDesc('annee_scolaire_id')
            ->orderByDesc('id')
            ->first();
    }

    private function trimestreActif(Inscription $inscription): ?Trimestre
    {
        return Trimestre::query()
            ->where('annee_scolaire_id', $inscription->annee_scolaire_id)
            ->orderByDesc('actif')
            ->orderByDesc('numero')
            ->first();
    }

    /**
     * Bulletins de toutes les années de l'élève, classés du plus ancien au plus
     * récent, avec leur période (ex. « 2025-2026-T2 »).
     */
    private function historique(Eleve $eleve): Collection
    {
        return Bulletin::query()
            ->join('inscriptions', 'inscriptions.id', '=', 'bulletins.inscription_id')
            ->join('trimestres', 'trimestres.id', '=', 'bulletins.trimestre_id')
            ->where('inscriptions.eleve_id', $eleve->id)
            ->orderBy('inscriptions.annee_scolaire_id')
            ->orderBy('trimestres.numero')
            ->get([
                'bulletins.moyenne_generale',
                'bulletins.moyenne_annuelle',
                'bulletins.rang',
                'bulletins.decision',
                'trimestres.numero',
                'inscriptions.annee_scolaire_id',
            ])
            ->map(fn (Bulletin $b): array => [
                'periode' => 'A'.$b->annee_scolaire_id.'-T'.$b->numero,
                'moyenne' => round((float) $b->moyenne_generale, 2),
                'rang' => $b->rang,
                'decision' => $b->decision?->label(),
                'annee' => (int) $b->annee_scolaire_id,
                'annee_annuelle' => $b->moyenne_annuelle !== null ? round((float) $b->moyenne_annuelle, 2) : null,
            ]);
    }

    /** @return array{sens: string, ecart_points: ?float} */
    private function tendance(Collection $historique): array
    {
        if ($historique->isEmpty()) {
            return ['sens' => 'inconnue', 'ecart_points' => null];
        }

        $derniere = (float) $historique->last()['moyenne'];
        $precedente = $historique->count() >= 2
            ? (float) $historique->get($historique->count() - 2)['moyenne']
            : null;

        $ecart = $precedente === null ? null : round($derniere - $precedente, 2);

        $sens = match (true) {
            $ecart === null => 'inconnue',
            $ecart > 0.5 => 'progression',
            $ecart < -0.5 => 'regression',
            default => 'stabilite',
        };

        return ['sens' => $sens, 'ecart_points' => $ecart];
    }

    /**
     * Probabilité de passage (fin d'année) et, pour les niveaux d'examen,
     * probabilité de réussite au BEPC / Bac. Modèle limpide en cinq paliers
     * (moyenne actuelle), nuancé par la tendance, l'assiduité et l'historique.
     *
     * @return array{passage_annuel: int, examen: ?int, niveau_risque: string, seuil_examen: ?string}
     */
    private function probabilites(Bulletin $bulletin, float $moyenne, ?float $ecart, int $absences, ?float $ancreAnnuelle): array
    {
        $score = $this->scoreDeMoyenne($moyenne);

        // Nuance 1 — tendance récente.
        $score += match (true) {
            $ecart === null => 0,
            $ecart > 0.5 => 6,
            $ecart < -0.5 => -7,
            default => 0,
        };

        // Nuance 2 — assiduité.
        $score += match (true) {
            $absences >= 10 => -12,
            $absences >= 5 => -6,
            $absences >= 3 => -3,
            default => 0,
        };

        // Nuance 3 — la moyenne annuelle de l'année précédente ancre le modèle.
        if ($ancreAnnuelle !== null) {
            $score = (int) round(0.6 * $score + 0.4 * $this->scoreDeMoyenne($ancreAnnuelle));
        }

        // Nuance 4 — confiance réduite sous la barre d'admission.
        if ($moyenne < self::SEUIL_ADMISSION) {
            $score -= 5;
        }

        $passage = max(3, min(98, $score));

        $code = $bulletin->inscription->classe?->niveau?->code;
        $seuilExamen = match ($code) {
            '3eme' => 'BEPC',
            'term' => 'BAC',
            default => null,
        };

        if ($seuilExamen === null) {
            return [
                'passage_annuel' => $passage,
                'examen' => null,
                'seuil_examen' => null,
                'niveau_risque' => $this->niveauRisque($passage),
            ];
        }

        // Un examen ajoute une incertitude : la probabilité est légèrement
        // amputée, surtout sous 12/20 où le jour de l'épreuve compte beaucoup.
        $facteur = $moyenne >= 12 ? 0.94 : 0.86;
        $examen = (int) round(max(2, min(96, $passage * $facteur)));

        return [
            'passage_annuel' => $passage,
            'examen' => $examen,
            'seuil_examen' => $seuilExamen,
            'niveau_risque' => $this->niveauRisque($passage),
        ];
    }

    private function scoreDeMoyenne(float $moyenne): int
    {
        return match (true) {
            $moyenne >= 16 => 97,
            $moyenne >= 14 => 93,
            $moyenne >= 12 => 85,
            $moyenne >= self::SEUIL_ADMISSION => 68,
            $moyenne >= self::BARRE_JURY => 42,
            default => 18,
        };
    }

    private function niveauRisque(int $passage): string
    {
        return match (true) {
            $passage < 40 => 'eleve',
            $passage < 65 => 'moyen',
            $passage < 85 => 'faible',
            default => 'aucun',
        };
    }

    /**
     * Risque calculé sur la seule moyenne générale (pour la vue de synthèse).
     * La fiche détaillée affine ce profil avec tendance, absences et historique.
     */
    public function profilRisque(float $moyenne): string
    {
        $passage = max(3, min(98, $this->scoreDeMoyenne($moyenne) - ($moyenne < self::SEUIL_ADMISSION ? 5 : 0)));

        return $this->niveauRisque($passage);
    }

    /** @return list<array<string, mixed>> */
    private function matieres(Bulletin $bulletin): array
    {
        return $bulletin->bulletinMatieres
            ->map(fn (BulletinMatiere $ligne): array => $this->ligneMatiere($ligne, (int) ($bulletin->effectif_classe ?? 1)))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function ligneMatiere(BulletinMatiere $ligne, int $effectif): array
    {
        $moyenne = (float) $ligne->moyenne_matiere;
        $appreciation = match (true) {
            $moyenne < self::BARRE_JURY => 'critique',
            $moyenne < self::SEUIL_ADMISSION => 'faible',
            $moyenne >= 14 => 'fort',
            default => 'satisfaisant',
        };

        return [
            'matiere' => $ligne->matiere?->nom,
            'abreviation' => $ligne->matiere?->abreviation,
            'moyenne' => round($moyenne, 2),
            'coefficient' => (int) $ligne->coefficient,
            'rang' => $ligne->rang_matiere,
            'effectif' => $effectif,
            'est_conduite' => $ligne->est_conduite,
            'appreciation' => $appreciation,
            'recommandation' => $this->recommandationMatiere($ligne, $moyenne, $effectif),
        ];
    }

    private function recommandationMatiere(BulletinMatiere $ligne, float $moyenne, int $effectif): string
    {
        $nom = $ligne->matiere?->nom ?? 'Cette matière';
        $rang = $ligne->rang_matiere;

        return match (true) {
            $moyenne < self::BARRE_JURY => "{$nom} est critique ({$moyenne}/20".($rang !== null ? ", rang {$rang}/{$effectif}" : '').'). Un soutien ciblé et des révisions dédiées sont recommandés.',
            $moyenne < self::SEUIL_ADMISSION => "{$nom} reste en dessous de la moyenne ({$moyenne}/20".($rang !== null ? ", rang {$rang}/{$effectif}" : '').'). Une consolidation régulière est conseillée.',
            $moyenne >= 14 => "{$nom} est une matière forte ({$moyenne}/20). Il convient de maintenir ce niveau.",
            default => "{$nom} est maîtrisée ({$moyenne}/20).",
        };
    }

    /**
     * « Et si… ? » : pour les trois matières les plus faibles, quel serait
     * l'impact sur la moyenne générale si la note remontait vers 12/20.
     *
     * @return list<array<string, mixed>>
     */
    private function simulations(Bulletin $bulletin): array
    {
        $totalCoefficients = (int) $bulletin->total_coefficients;
        $totalPondere = (float) $bulletin->total_pondere;
        $moyenneActuelle = (float) $bulletin->moyenne_generale;

        if ($totalCoefficients <= 0 || $totalPondere <= 0) {
            return [];
        }

        return $bulletin->bulletinMatieres
            ->filter(fn (BulletinMatiere $l): bool => ! $l->est_conduite && $l->coefficient > 0 && (float) $l->moyenne_matiere < self::SEUIL_ADMISSION)
            ->sortBy(fn (BulletinMatiere $l): float => (float) $l->moyenne_matiere)
            ->take(3)
            ->values()
            ->map(function (BulletinMatiere $ligne) use ($totalCoefficients, $totalPondere, $moyenneActuelle): array {
                $moyenne = (float) $ligne->moyenne_matiere;
                $coefficient = (int) $ligne->coefficient;
                $cible = min(16, max(12, floor($moyenne) + 5));

                $nouveauPondere = $totalPondere - ($moyenne * $coefficient) + ($cible * $coefficient);
                $nouvelleMoyenne = round($nouveauPondere / $totalCoefficients, 2);
                $moyenneFutur = round($moyenneActuelle, 2);

                return [
                    'matiere' => $ligne->matiere?->nom,
                    'moyenne_actuelle' => round($moyenne, 2),
                    'moyenne_simulee' => $cible,
                    'moyenne_generale_avant' => $moyenneFutur,
                    'moyenne_generale_apres' => $nouvelleMoyenne,
                    'impact' => round($nouvelleMoyenne - $moyenneFutur, 2),
                ];
            })
            ->all();
    }

    /** @return list<string> */
    private function recommandations(array $probabilites, array $tendance, Bulletin $bulletin, int $absences): array
    {
        $recommandations = [];

        $critiques = $bulletin->bulletinMatieres
            ->filter(fn (BulletinMatiere $l): bool => ! $l->est_conduite && (float) $l->moyenne_matiere < self::SEUIL_ADMISSION)
            ->sortBy(fn (BulletinMatiere $l): float => (float) $l->moyenne_matiere);

        if ($critiques->isNotEmpty()) {
            $liste = $critiques->take(2)->map(fn (BulletinMatiere $l): string => $l->matiere?->nom ?? 'une matière')->implode(' et ');
            $recommandations[] = "Prioriser un accompagnement sur {$liste} : c'est le levier le plus court pour rattraper la moyenne générale.";
        }

        if ($tendance['sens'] === 'regression') {
            $ecart = $tendance['ecart_points'];
            $recommandations[] = "La moyenne a baissé de {$ecart} point(s) par rapport au trimestre précédent : vérifier les devoirs, le travail à la maison et discuter avec l'élève.";
        } elseif ($tendance['sens'] === 'progression' && $probabilites['niveau_risque'] !== 'eleve') {
            $recommandations[] = 'La tendance est positive : maintenir le rythme de travail et valoriser cette progression auprès de l’élève.';
        }

        if ($absences > 0) {
            $recommandations[] = $absences === 1
                ? 'Une absence non justifiée a été relevée : rappeler l’importance de l’assiduité.'
                : "{$absences} absences non justifiées ont été relevées : l'assiduité doit redevenir une priorité.";
        }

        $conduite = $bulletin->bulletinMatieres->first(fn (BulletinMatiere $l): bool => $l->est_conduite);
        if ($conduite !== null && (float) $conduite->moyenne_matiere < self::SEUIL_ADMISSION) {
            $recommandations[] = 'La note de conduite est insuffisante : un échange avec la famille et l’élève sur le comportement est souhaitable.';
        }

        if ($probabilites['seuil_examen'] !== null) {
            $recommandations[] = 'Classe d’examen : prévoir des épreuves blanches et cibler les matières à fort coefficient.';
        }

        if ($recommandations === []) {
            $recommandations[] = 'Le parcours est maîtrisé : poursuivre le travail régulier et les bonnes habitudes.';
        }

        return $recommandations;
    }

    private function absencesNonJustifiees(Eleve $eleve): int
    {
        return Absence::query()
            ->where('eleve_id', $eleve->id)
            ->where('justifiee', false)
            ->count();
    }
}
