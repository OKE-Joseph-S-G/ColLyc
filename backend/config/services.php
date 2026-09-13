<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Passerelle SMS
    |--------------------------------------------------------------------------
    |
    | driver : 'log'        → les SMS sont journalisés (dev, aucun envoi réel)
    |          'onoff'      → API Onoff (https://www.onoff.app)
    |          'routesms'   → RouteSMS Bénin/CI/BF (https://www.routensms.com)
    |          'smspartner' → SMS Partner Bénin/Afrique (https://smspartner.africa/bj)
    |
    */

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_SENDER', 'ColLyc'),
        'onoff' => [
            'base_url' => env('ONOFF_API_BASE_URL', 'https://api-sms.onoff.app'),
            'token' => env('ONOFF_API_TOKEN'),
        ],
        'routesms' => [
            'base_url' => env('ROUTESMS_BASE_URL', 'https://www.routensms.com/api/sendSMS.php'),
            'token' => env('ROUTESMS_TOKEN'),
        ],
        'smspartner' => [
            'base_url' => env('SMSPARTNER_BASE_URL', 'https://api.smspartner.fr/v1/send'),
            'api_key' => env('SMSPARTNER_API_KEY'),
        ],
    ],

];
