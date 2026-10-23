<?php

namespace App\Services;

use App\Enums\PlanColLyc;
use App\Models\Etablissement;

/**
 * Règles de fond de la demande de devis « Sur mesure ».
 *
 * Le sur mesure n'est pas une porte de contournement : c'est la suite de la
 * grille, celle qui s'ouvre quand la grille s'arrête. Deux cas seulement
 * l'ouvrent.
 *
 * 1. L'effectif actif de l'année en cours dépasse le plafond du Premium
 *    (1 000 élèves) : aucun plan du catalogue ne contient l'école.
 * 2. L'école expose un besoin contractuel qui sort de la grille : plusieurs
 *    sites, une durée ou un périmètre négocié, une intégration particulière.
 *
 * En dehors de ces deux cas, l'école a un plan qui lui suffit : le plan le
 * moins cher qui accueille son effectif. Lui vendre un « sur mesure » en
 * dessous de ce minimum serait lui facturer un contrat bespoke pour acheter
 * ce que Standard ou Pro donnent déjà, et c'est le premier moyen de faire
 * couler la marge de la plateforme.
 *
 * Le décompte se fait sur l'année active, comme le plafond de scolarité : la
 * même arithmétique qui refuse une inscription est celle qui refuse un devis.
 */
final class DevisSurMesure
{
    /**
     * Effectif plafond du dernier plan du catalogue : au-delà, la grille
     * s'arrête et le sur mesure commence.
     */
    public const PlafondCatalogue = 1000;

    /**
     * Mode de règlement d'un devis validé : un accord commercial, pas un
     * versement.
     *
     * Un devis n'a pas de mode de paiement tant que l'école n'a rien versé, et
     * la table des encaissements refuse le vide. Plutôt que d'inventer un
     * règlement qui n'a pas eu lieu, la plateforme acte l'accord lui-même :
     * c'est ce qui autorise l'activation.
     */
    public const ModePaiementAccord = 'negotiation';

    /**
     * Marques d'un besoin contractuel, dans la note libre de l'école.
     *
     * Une liste de mots, volontairement lisible : la règle doit pouvoir être
     * expliquée à un directeur en une phrase, et lue dans le code sans
     * décodage. Le mot-clé ouvre la demande, c'est la plateforme qui décide
     * ensuite, en connaissance de cause, si elle y donne suite.
     *
     * @var list<string>
     */
    private const MarquesBesoin = [
        'multi',
        'site',
        'contrat',
        'spécif',
        'specif',
        'plus de 1000',
        '>1000',
        'hors grille',
    ];

    /**
     * Situation de l'école : son effectif actif et le plan qu'il exige.
     *
     * @return array{eleves_actifs: int, plan_minimal: PlanColLyc}
     */
    public function situation(?Etablissement $etablissement): array
    {
        $elevesActifs = $etablissement?->elevesActifs() ?? 0;

        return [
            'eleves_actifs' => $elevesActifs,
            'plan_minimal' => PlanColLyc::planMinimalPour($elevesActifs),
        ];
    }

    /**
     * La demande de devis est-elle recevable ?
     *
     * Le motif de la demande compte autant que l'effectif : une école de
     * 300 élèves qui veut un contrat particulier n'a pas besoin de payer plus
     * cher, elle a besoin d'un contrat différent, et la plateforme peut
     * l'écouter.
     */
    public function estJustifie(?string $note, int $elevesActifs): bool
    {
        if ($elevesActifs > self::PlafondCatalogue) {
            return true;
        }

        return $this->contientMarque($note);
    }

    /** La note de l'école expose-t-elle un besoin hors grille ? */
    public function contientMarque(?string $note): bool
    {
        $texte = mb_strtolower(trim((string) $note));

        if ($texte === '') {
            return false;
        }

        foreach (self::MarquesBesoin as $marque) {
            if (str_contains($texte, $marque)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Message expliquant à l'école pourquoi sa demande n'est pas retenue, et
     * quel plan lui suffit.
     */
    public function messageRefus(int $elevesActifs, PlanColLyc $planMinimal): string
    {
        return "Pour {$elevesActifs} élèves actifs de l'année en cours, le plan minimum requis est {$planMinimal->label()}. "
            .'Le plan Sur mesure est réservé aux établissements de plus de '.self::PlafondCatalogue.' élèves, ou à un besoin contractuel particulier que vous pouvez préciser dans la note de votre demande.';
    }
}
