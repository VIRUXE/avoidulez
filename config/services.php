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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => '/auth/google/callback',
    ],

    // Street View Static API. Lookups are free; images are free up to 10,000 a
    // month across the billing account, so the limit here stays well below that.
    'street_view' => [
        'key' => env('GOOGLE_STREET_VIEW_KEY'),
        // Maps Embed API, free without limit. Visible in the admin page, so it is restricted to this site.
        'embed_key' => env('GOOGLE_MAPS_EMBED_KEY'),
        'monthly_images' => (int) env('GOOGLE_STREET_VIEW_MONTHLY_IMAGES', 5000),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => '/auth/facebook/callback',
        // Hides the button on the sign-in page; the sign-in routes keep working.
        'hidden' => (bool) env('FACEBOOK_SIGN_IN_HIDDEN', false),
    ],

];
