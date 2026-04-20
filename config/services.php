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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        /** Admin-Login (Socialite Standard-Key `redirect`) */
        'redirect' => env('GOOGLE_LOGIN_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
        /** API-Konten: Drive + GCS read-only */
        'redirect_api' => env('GOOGLE_API_REDIRECT_URI', env('APP_URL').'/oauth/google/callback'),
        'allowed_domain' => env('GOOGLE_ALLOWED_DOMAIN'),
    ],

    'vimeo' => [
        'client_id' => env('VIMEO_CLIENT_ID'),
        'client_secret' => env('VIMEO_CLIENT_SECRET'),
        'redirect' => env('VIMEO_REDIRECT_URI', env('APP_URL').'/oauth/vimeo/callback'),
    ],

    'dropbox' => [
        'client_id' => env('DROPBOX_OAUTH_CLIENT_ID'),
        'client_secret' => env('DROPBOX_OAUTH_CLIENT_SECRET'),
        'redirect' => env('DROPBOX_OAUTH_REDIRECT_URI', env('APP_URL').'/oauth/dropbox/callback'),
    ],

];
