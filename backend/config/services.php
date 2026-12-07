<?php

return [

    'personal_data_hmac_key' => env('PERSONAL_DATA_HMAC_KEY'),
    'delivery_authorization_hmac_key' => env('DELIVERY_AUTHORIZATION_HMAC_KEY'),
    'delivery_authorization_code_ttl_minutes' => (int) env('DELIVERY_AUTHORIZATION_CODE_TTL_MINUTES', 10),
    'delivery_authorization_max_attempts' => (int) env('DELIVERY_AUTHORIZATION_MAX_ATTEMPTS', 5),

    'frontend' => [
        'url' => env('FRONTEND_URL', 'http://localhost:5173'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

];
