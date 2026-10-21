<?php

namespace Database\Seeders;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Models\ChariowProduit;
use Illuminate\Database\Seeder;

/**
 * Mise en correspondance des produits-licences de la boutique Chariow avec les
 * plans ColLyc.
 *
 * La table `chariow_produits` est la source de vérité du lien « ce plan, cette
 * période, c'est ce produit ». Ce seeder pose les correspondances connues ; les
 * produits créés plus tard côté boutique s'y ajoutent par la même voie.
 *
 * Le seeder est idempotent : il met à jour la correspondance existante au lieu
 * d'en dupliquer.
 */
class ChariowProduitsSeeder extends Seeder
{
    /**
     * Correspondances plan × période → produit de la boutique.
     *
     * Le nom reprend celui du produit en boutique : c'est ce que la direction
     * voit sur le lien de paiement.
     *
     * @var array<int, array{plan: PlanColLyc, periode: PeriodeFacturation, product_id: string, nom: string}>
     */
    private const Correspondances = [
        [
            'plan' => PlanColLyc::Standard,
            'periode' => PeriodeFacturation::Mensuel,
            'product_id' => 'prd_pll3jvmc',
            'nom' => 'ColLyc Standard — Abonnement mensuel',
        ],
        [
            'plan' => PlanColLyc::Standard,
            'periode' => PeriodeFacturation::Annuel,
            'product_id' => 'prd_ni1jm8oi',
            'nom' => 'Abonnement de ColLyc Standard Annuel de la plateforme',
        ],
        [
            'plan' => PlanColLyc::Pro,
            'periode' => PeriodeFacturation::Mensuel,
            'product_id' => 'prd_3youglkk',
            'nom' => 'ColLyc Pro — Accès 1 mois',
        ],
        [
            'plan' => PlanColLyc::Pro,
            'periode' => PeriodeFacturation::Annuel,
            'product_id' => 'prd_c1wjqwab',
            'nom' => 'ColLyc Pro — Accès 12 mois',
        ],
        [
            'plan' => PlanColLyc::Premium,
            'periode' => PeriodeFacturation::Mensuel,
            'product_id' => 'prd_xkxse0md',
            'nom' => 'ColLyc Premium — Accès 1 mois',
        ],
        [
            'plan' => PlanColLyc::Premium,
            'periode' => PeriodeFacturation::Annuel,
            'product_id' => 'prd_k0o6ukvx',
            'nom' => 'ColLyc Premium Annuel— Accès 12 mois',
        ],
    ];

    public function run(): void
    {
        foreach (self::Correspondances as $correspondance) {
            ChariowProduit::query()->updateOrCreate(
                [
                    'plan' => $correspondance['plan']->value,
                    'periode' => $correspondance['periode']->value,
                ],
                [
                    'chariow_product_id' => $correspondance['product_id'],
                    'nom_boutique' => $correspondance['nom'],
                    'actif' => true,
                ],
            );
        }
    }
}
