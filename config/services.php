<?php

return [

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

    'onepass' => [
        'base_url' => rtrim(env('ONEPASS_BASE_URL', 'https://onepass-gdbe.onrender.com'), '/'),
        'client_id' => env('ONEPASS_CLIENT_ID'),
        'client_secret' => env('ONEPASS_CLIENT_SECRET'),
        'redirect_uri' => env('ONEPASS_REDIRECT_URI', env('APP_URL', 'http://localhost').'/auth/onepass/callback'),
        'scopes' => env('ONEPASS_SCOPES', 'openid profile email'),
        'notifications' => [
            'enabled' => (bool) env('ONEPASS_NOTIFICATIONS_ENABLED', false),
            'access_token' => env('ONEPASS_ACCESS_TOKEN'),
            'source_app' => env('ONEPASS_NOTIFICATION_SOURCE_APP', 'Stockroom'),
        ],
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'ics-inventory-2be91'),
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'database' => env('FIREBASE_DATABASE', '(default)'),
    ],

];
