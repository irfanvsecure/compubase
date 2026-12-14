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

    // Google Analytics 4 and Search Console, read-only. See docs/google-analytics.md.
    // The key file stays outside the project; only its path is configured here.
    'google' => [
        'credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
        'service_account' => env('GOOGLE_SERVICE_ACCOUNT_EMAIL', 'storagekeys-analytics@astral-trees-424608-a0.iam.gserviceaccount.com'),
        'ga4_property_id' => env('GA4_PROPERTY_ID'),
        'gsc_site_url' => env('GSC_SITE_URL'),
        // Chrome UX Report API key, for Core Web Vitals (an API key, not the service account)
        'crux_api_key' => env('CRUX_API_KEY'),
    ],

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
