<?php

namespace App\Services;

/**
 * Convertit un téléphone ColLyc en numéro national acceptable par Chariow.
 *
 * Chariow attend deux champs : le pays (`country_code`) et le numéro. Le
 * numéro est le **format local d'affichage** du pays, sans indicatif
 * international. Les deux se combinent mal : le même numéro beninois est
 * refusé en `097000000` et accepté en `0197000000`, le même sénégalais en
 * `0770000000` est refusé et accepté en `770000000`. Les formats ci-dessous
 * ont été vérifiés un par un sur l'API Chariow.
 *
 * Deux obstacles se cumulent côté ColLyc :
 *
 * - `SmsService::normaliserTelephone()` ramène les mobiles béninois à
 *   `+22997000000`, c'est-à-dire **sans** le préfixe de raccordement `01` ;
 * - le téléphone de l'établissement est souvent une ligne fixe (`21 30 00 00`),
 *   que le paiement par mobile money refuse.
 *
 * On rétablit donc le format local, et l'appelant doit fournir le mobile du
 * payeur plutôt que le fixe de l'école.
 */
final class ChariowTelephone
{
    /**
     * Format local par pays : indicatif, préfixe à remettre, longueur du
     * numéro significatif, premiers chiffres des lignes fixes.
     *
     * - `prefixe_local` : ce que Chariow attend en tête du numéro local. Il
     *   est vide pour les pays dont le format local ne commence pas par 0
     *   (Sénégal, Togo, Burkina, Mali) ;
     * - `longueur_nsn` : nombre de chiffres du numéro significatif, préfixe
     *   local exclu.
     *
     * @var array<string, array{indicatif: string, prefixe_local: string, longueur_nsn: int, debut_fixe: list<string>}>
     */
    private const Pays = [
        'BF' => ['indicatif' => '226', 'prefixe_local' => '', 'longueur_nsn' => 8, 'debut_fixe' => ['2']],
        'BJ' => ['indicatif' => '229', 'prefixe_local' => '01', 'longueur_nsn' => 8, 'debut_fixe' => ['2']],
        'CI' => ['indicatif' => '225', 'prefixe_local' => '0', 'longueur_nsn' => 9, 'debut_fixe' => ['2']],
        'CM' => ['indicatif' => '237', 'prefixe_local' => '', 'longueur_nsn' => 9, 'debut_fixe' => ['2']],
        'FR' => ['indicatif' => '33', 'prefixe_local' => '0', 'longueur_nsn' => 9, 'debut_fixe' => ['1', '2']],
        'ML' => ['indicatif' => '223', 'prefixe_local' => '', 'longueur_nsn' => 8, 'debut_fixe' => ['2']],
        'SN' => ['indicatif' => '221', 'prefixe_local' => '', 'longueur_nsn' => 9, 'debut_fixe' => ['3']],
        'TG' => ['indicatif' => '228', 'prefixe_local' => '', 'longueur_nsn' => 8, 'debut_fixe' => ['2']],
    ];

    /**
     * Numéro national à porter dans la requête Chariow.
     *
     * @param  string|null  $telephone  Le téléphone du payeur, tel que stocké
     *                                  par ColLyc (peut être absent).
     * @param  string  $codePays  Code ISO 3166-1 alpha-2 du pays de l'acheteur.
     * @return string|null Le numéro au format local attendu par Chariow, ou
     *                     `null` si aucun numéro exploitable ne peut être
     *                     reconstitué.
     */
    public static function national(?string $telephone, string $codePays = 'BJ'): ?string
    {
        $regles = self::Pays[strtoupper($codePays)] ?? null;

        if ($regles === null) {
            return null;
        }

        $numero = preg_replace('/\D+/', '', (string) $telephone) ?? '';

        if ($numero === '') {
            return null;
        }

        $numero = self::retirerIndicatif($numero, $regles['indicatif'], $regles['longueur_nsn']);

        $prefixe = $regles['prefixe_local'];
        $longueur = $regles['longueur_nsn'];

        // Déjà au format local complet : on n'y touche plus.
        if (mb_strlen($numero) === mb_strlen($prefixe) + $longueur
            && ($prefixe === '' || str_starts_with($numero, $prefixe))) {
            return $numero;
        }

        // Un préfixe interurbain tapé en trop : on le retire avant de le
        // remettre, pour ne pas cumuler les deux.
        if (mb_strlen($numero) === $longueur + 1 && str_starts_with($numero, '0')) {
            $numero = mb_substr($numero, 1);
        }

        if (mb_strlen($numero) !== $longueur) {
            return null;
        }

        // Une ligne fixe n'est pas payable en mobile money.
        if (in_array($numero[0], $regles['debut_fixe'], true)) {
            return null;
        }

        return $prefixe.$numero;
    }

    /**
     * Retire l'indicatif du pays s'il est présent.
     *
     * On ne le retire que s'il reste un numéro national plausible : un numéro
     * national déjà complet porterait l'indicatif par hasard, et le retirer le
     * mutilerait.
     */
    private static function retirerIndicatif(string $numero, string $indicatif, int $longueur): string
    {
        if ($indicatif === '' || ! str_starts_with($numero, $indicatif)) {
            return $numero;
        }

        $reste = mb_substr($numero, mb_strlen($indicatif));

        return mb_strlen($reste) >= $longueur ? $reste : $numero;
    }
}
