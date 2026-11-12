<?php

/**
 * Configuration CORS de l'API.
 *
 * En développement, le frontend peut être ouvert depuis une IP LAN
 * (ex. http://192.168.1.10:5174) : les motifs ci-dessous autorisent les
 * origines locales usuelles. En production, renseignez CORS_ALLOWED_ORIGINS
 * avec la ou les URLs exactes du frontend (séparées par des virgules).
 */
return [

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'storage/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
    ))),

    'allowed_origins_patterns' => env('CORS_ALLOWED_ORIGINS') === null
        ? [
            '#^https?://localhost(:\d+)?$#',
            '#^https?://127\.0\.0\.1(:\d+)?$#',
            '#^https?://10\.\d+\.\d+\.\d+(:\d+)?$#',
            '#^https?://192\.168\.\d+\.\d+(:\d+)?$#',
            '#^https?://172\.(1[6-9]|2\d|3[01])\.\d+\.\d+(:\d+)?$#',
        ]
        : [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Le navigateur envoie le cookie de session HttpOnly : sans cette option,
    // il le refuserait. Les origines restent limitées par allowed_origins et
    // allowed_origins_patterns ci-dessus (jamais « * » avec credentials).
    'supports_credentials' => true,

];
