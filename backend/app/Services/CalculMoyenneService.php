<?php

namespace App\Services;

use Illuminate\Support\Collection;

final class CalculMoyenneService
{
    /**
     * Poids de la formule officielle béninoise :
     * Moyenne matière = (Moy. interrogations × 1 + Moy. devoirs × 2) / 3
     */
    private const POIDS_INTERROGATIONS = 1;

    private const POIDS_DEVOIRS = 2;

    /**
     * Calcule la moyenne d'une matière à partir des moyennes d'interrogations et de devoirs.
     *
     * Si un seul type d'épreuve est disponible, sa moyenne devient la moyenne
     * de la matière (pratique usuelle des CEG avant la fin du trimestre).
     *
     * @param  float|null  $moyenneInterros  null si aucune interrogation saisie
     * @param  float|null  $moyenneDevoirs  null si aucun devoir saisi
     * @return float|null null si aucune évaluation n'existe pour la période
     */
    public function moyenneMatiere(?float $moyenneInterros, ?float $moyenneDevoirs): ?float
    {
        if ($moyenneInterros === null && $moyenneDevoirs === null) {
            return null;
        }

        if ($moyenneDevoirs === null) {
            return round((float) $moyenneInterros, 2);
        }

        if ($moyenneInterros === null) {
            return round($moyenneDevoirs, 2);
        }

        return round(
            ($moyenneInterros * self::POIDS_INTERROGATIONS + $moyenneDevoirs * self::POIDS_DEVOIRS)
                / (self::POIDS_INTERROGATIONS + self::POIDS_DEVOIRS),
            2,
        );
    }

    /**
     * Calcule la Moyenne Générale pondérée :
     * MG = Σ(moyenne matière × coefficient) / Σ(coefficients)
     *
     * @param  Collection<int, array{moyenne: float, coefficient: int|float}>|array<int, array{moyenne: float, coefficient: int|float}>  $lignes
     * @return array{total_coefficients: float, total_pondere: float, moyenne_generale: float}
     */
    public function moyenneGenerale(Collection|array $lignes): array
    {
        $lignes = collect($lignes);

        $totalCoefficients = (float) $lignes->sum(fn (array $ligne): int|float => $ligne['coefficient']);
        $totalPondere = (float) $lignes->sum(
            fn (array $ligne): float => round($ligne['moyenne'] * $ligne['coefficient'], 2),
        );

        return [
            'total_coefficients' => $totalCoefficients,
            'total_pondere' => round($totalPondere, 2),
            'moyenne_generale' => $totalCoefficients > 0.0
                ? round($totalPondere / $totalCoefficients, 2)
                : 0.0,
        ];
    }

    /**
     * Calcule la Moyenne Générale Annuelle selon la formule officielle béninoise
     * pour un système à 2 semestres :
     *
     *   Moy. Annuelle = (Moy. Sem1 × 1 + Moy. Sem2 × 2) / 3
     *
     * Le 2ème semestre a un poids double car il est plus long et comprend
     * les révisions finales et les examens blancs.
     */
    public function moyenneAnnuelleBenin(float $moySem1, float $moySem2): float
    {
        return round(($moySem1 * 1 + $moySem2 * 2) / 3, 2);
    }
}
