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

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    // Vcloud-Kitbox Books: every invoice is raised there (Settings → API & Webhooks in Books gives the token and webhook secret)
    'books' => [
        'url' => env('VCLOUD_BOOKS_URL', 'https://books.kitbox.cloud'),
        'token' => env('VCLOUD_BOOKS_TOKEN'),
        'webhook_secret' => env('VCLOUD_BOOKS_WEBHOOK_SECRET'),
    ],

    // ResellerClub (domains, hosting, email, SSL, VPS). The key never reaches the browser: every call goes from this server,
    // whose public IP must be whitelisted in ResellerClub → Settings → API. RESELLERCLUB_TEST=true uses the demo API (test.httpapi.com).
    'resellerclub' => [
        'reseller_id' => env('RESELLERCLUB_RESELLER_ID'),
        'api_key' => env('RESELLERCLUB_API_KEY'),
        'test' => (bool) env('RESELLERCLUB_TEST', false),
    ],

    'paystack' => [
        'secret' => env('PAYSTACK_SECRET_KEY'),
        'public' => env('PAYSTACK_PUBLIC_KEY'),
        'url' => env('PAYSTACK_URL', 'https://api.paystack.co'),
    ],

];
