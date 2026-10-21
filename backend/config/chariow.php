<?php

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;

return [

    /*
    |--------------------------------------------------------------------------
    | Intégration Chariow
    |--------------------------------------------------------------------------
    |
    | Chariow héberge la boutique et encaisse les paiements ; ColLyc crée un
    | lien de paiement, puis reçoit un Pulse (webhook signé) quand la vente
    | aboutit. La clé API reste côté serveur, jamais exposée au frontend.
    |
    | Laisser `api_key` ou `webhook_secret` vides désactive proprement la
    | fonctionnalité : le checkout répond 503 et le webhook refuse les appels,
    | plutôt que de fonctionner sans vérification.
    |
    */

    'api_key' => env('CHARIOW_API_KEY'),

    'base_url' => env('CHARIOW_BASE_URL', 'https://api.chariow.com/v1'),

    /*
    | Secret de signature des Pulses (`whsec_...`). Chaque livraison porte un
    | en-tête `x-chariow-signature` = HMAC-SHA256 du corps brut. À vider, le
    | contrôle est refusé et aucune vente n'est activée.
    */
    'webhook_secret' => env('CHARIOW_WEBHOOK_SECRET'),

    /*
    | Devise de facturation. ColLyc est tarifé en francs CFA ; on la force pour
    | que le montant payé corresponde à la grille `PlanColLyc`, quelle que soit
    | la devise par défaut de la boutique.
    */
    'currency' => env('CHARIOW_CURRENCY', 'XOF'),

    /*
    | Pays du client pour l'API checkout (ISO 3166-1 alpha-2). Le Bénin par
    | défaut : la majorité des écoles vendeuses y sont, et le pays détermine
    | les moyens de paiement proposés.
    */
    'country_code' => env('CHARIOW_COUNTRY_CODE', 'BJ'),

    /*
    | Délai (en minutes) au-delà duquel un lien de paiement non payé est
    | considéré comme expiré dans notre suivi local. C'est un confort
    | d'affichage : seul le Pulse de vente fait foi.
    */
    'expiration_checkout_minutes' => (int) env('CHARIOW_CHECKOUT_EXPIRATION', 120),

    /*
    |--------------------------------------------------------------------------
    | Produits-licences par plan et période
    |--------------------------------------------------------------------------
    |
    | Un identifiant de produit Chariow (`prd_...`) par couple plan × période.
    | C'est le pont entre la grille `PlanColLyc` et ce qui est réellement vendu
    | dans la boutique. Une valeur vide signifie « ce plan n'est pas vendu en
    | ligne » : ColLyc propose alors exclusivement le circuit manuel.
    |
    */

    'produits' => [
        PlanColLyc::Standard->value => [
            PeriodeFacturation::Mensuel->value => env('CHARIOW_PRODUIT_STANDARD_MENSUEL'),
            PeriodeFacturation::Annuel->value => env('CHARIOW_PRODUIT_STANDARD_ANNUEL'),
        ],
        PlanColLyc::Pro->value => [
            PeriodeFacturation::Mensuel->value => env('CHARIOW_PRODUIT_PRO_MENSUEL'),
            PeriodeFacturation::Annuel->value => env('CHARIOW_PRODUIT_PRO_ANNUEL'),
        ],
        PlanColLyc::Premium->value => [
            PeriodeFacturation::Mensuel->value => env('CHARIOW_PRODUIT_PREMIUM_MENSUEL'),
            PeriodeFacturation::Annuel->value => env('CHARIOW_PRODUIT_PREMIUM_ANNUEL'),
        ],
    ],

];
