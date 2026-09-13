<?php

namespace App\Services;

use Illuminate\Support\Collection;

final class ClassementService
{
    private const SEUIL_TABLEAU_HONNEUR_DEFAUT = 14.0;

    private const TAILLE_PALMARES_DEFAUT = 3;

    /**
     * Attribue les rangs d'un ensemble d'élèves (classe, niveau ou cycle).
     *
     * Règles officielles ColLyc :
     * 1. Critère principal : Moyenne Générale pondérée décroissante ;
     * 2. Départage ex-æquo : plus grand nombre de matières avec moyenne >= 10 ;
     * 3. Second départage : meilleure note de Mathématiques
     *    (null traité comme la plus faible) ;
     * 4. Égalité parfaite : rang partagé, rang de classement compétitif
     *    (1, 2, 2, 4 — le suivant saute).
     *
     * @param  Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $lignes  Chaque ligne doit contenir « moyenne_generale » et optionnellement « nb_matieres_admis », « moyenne_maths »
     * @return Collection<int, array<string, mixed>> Lignes triées avec la clé « rang » ajoutée
     */
    public function attribuerRangs(Collection|array $lignes): Collection
    {
        $triees = collect($lignes)
            ->map(fn (array $ligne): array => [
                'moyenne_generale' => (float) $ligne['moyenne_generale'],
                'nom' => isset($ligne['nom']) ? strtoupper($ligne['nom']) : '',
                'prenoms' => $ligne['prenoms'] ?? '',
            ] + $ligne)
            ->sort(function (array $a, array $b): int {
                // 1. Moyenne générale (décroissant)
                $cmp = $b['moyenne_generale'] <=> $a['moyenne_generale'];
                if ($cmp !== 0) {
                    return $cmp;
                }

                // 2. Départage : plus grand nombre de matières avec moyenne >= 10
                $nbA = (int) ($a['nb_matieres_admis'] ?? -1);
                $nbB = (int) ($b['nb_matieres_admis'] ?? -1);
                $cmp = $nbB <=> $nbA;
                if ($cmp !== 0) {
                    return $cmp;
                }

                // 3. Second départage : meilleure note de Maths (null = plus faible)
                $mathsA = $a['moyenne_maths'] ?? -INF;
                $mathsB = $b['moyenne_maths'] ?? -INF;
                $cmp = $mathsB <=> $mathsA;
                if ($cmp !== 0) {
                    return $cmp;
                }

                // 4. Nom de famille puis prénoms (croissant - alphabétique)
                $cmpNom = strcmp($a['nom'], $b['nom']);
                if ($cmpNom !== 0) {
                    return $cmpNom;
                }

                return strcmp($a['prenoms'], $b['prenoms']);
            })
            ->values();

        $rangAffiche = 0;
        $clePrecedente = null;

        return $triees->map(function (array $ligne, int $index) use (&$rangAffiche, &$clePrecedente): array {
            $cle = [
                $ligne['moyenne_generale'],
                (int) ($ligne['nb_matieres_admis'] ?? -1),
                $ligne['moyenne_maths'] ?? -INF,
            ];

            if ($index === 0 || $cle !== $clePrecedente) {
                $rangAffiche = $index + 1;
                $clePrecedente = $cle;
                $ligne['est_ex_aequo'] = false;
            } else {
                $ligne['est_ex_aequo'] = true;
            }

            return ['rang' => $rangAffiche] + $ligne;
        });
    }

    /**
     * Premier d'un ensemble (premier de classe si l'ensemble est une classe,
     * premier du niveau si l'ensemble regroupe toutes ses classes, etc.).
     *
     * @param  Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $lignes
     * @return array<string, mixed>|null
     */
    public function premier(Collection|array $lignes): ?array
    {
        return $this->attribuerRangs($lignes)->first();
    }

    /**
     * Palmarès : les N meilleurs d'un ensemble (top 3 par défaut).
     *
     * @param  Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $lignes
     * @return Collection<int, array<string, mixed>>
     */
    public function palmares(Collection|array $lignes, ?int $taille = null): Collection
    {
        return $this->attribuerRangs($lignes)->take($taille ?? self::TAILLE_PALMARES_DEFAUT);
    }

    /**
     * Tableau d'honneur : élèves dont la Moyenne Générale atteint le seuil.
     *
     * @param  Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $lignes
     * @return Collection<int, array<string, mixed>>
     */
    public function tableauHonneur(Collection|array $lignes, ?float $seuil = null): Collection
    {
        $seuil ??= self::SEUIL_TABLEAU_HONNEUR_DEFAUT;

        return $this->attribuerRangs($lignes)
            ->filter(fn (array $ligne): bool => $ligne['moyenne_generale'] >= $seuil)
            ->values();
    }

    /**
     * Moyenne annuelle : moyenne des trimestres disponibles (1 à 3).
     *
     * @param  array<int, float|null>  $moyennesTrimestrielles
     */
    public function moyenneAnnuelle(array $moyennesTrimestrielles): ?float
    {
        $disponibles = array_values(array_filter(
            $moyennesTrimestrielles,
            fn (?float $m): bool => $m !== null,
        ));

        if ($disponibles === []) {
            return null;
        }

        return round(array_sum($disponibles) / count($disponibles), 2);
    }
}
