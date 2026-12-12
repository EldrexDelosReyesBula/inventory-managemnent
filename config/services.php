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
            // Must match a category declared in the OnePass Developer Console manifest.
            'category' => env('ONEPASS_NOTIFICATION_CATEGORY', 'inventory'),
        ],
        'analytics' => [
            // Gates the scheduled push; the artisan command can --force a one-off push.
            'enabled' => (bool) env('ONEPASS_ANALYTICS_ENABLED', false),
            // Server-side service token (op_srv_…) with admin.analytics.push /
            // admin.cardshell.register scope, or an Admin System client token.
            'access_token' => env('ONEPASS_SERVICE_TOKEN') ?: env('ONEPASS_ACCESS_TOKEN'),
            'app_id' => env('ONEPASS_APP_ID') ?: env('ONEPASS_CLIENT_ID'),
        ],
        'adminshell' => [
            'enabled' => (bool) env('ONEPASS_ADMINSHELL_ENABLED', true),
            // Parent origin allowed to embed this app (CSP frame-ancestors).
            'origin' => rtrim((string) env('ONEPASS_ADMINSHELL_ORIGIN', 'https://onepass-gdbe.onrender.com'), '/'),
        ],
        'operator' => [
            // Seconds to cache GET /api/v1/operator-access (docs: seconds, not sessions).
            'cache_seconds' => (int) env('ONEPASS_OPERATOR_CACHE_SECONDS', 30),
        ],
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'ics-inventory-2be91'),
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'database' => env('FIREBASE_DATABASE', '(default)'),
    ],

];
