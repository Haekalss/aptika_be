<?php

return [

    'fr009' => [
        'pdf_converter' => env('FR009_PDF_CONVERTER', ''),
        'pdf_timeout' => (int) env('FR009_PDF_TIMEOUT', 60),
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

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
        'from_address' => env('BREVO_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', '')),
        'from_name' => env('BREVO_FROM_NAME', env('MAIL_FROM_NAME', 'APTIKA Tools Diskominfo Jabar')),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        'from_address' => env('RESEND_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', 'onboarding@resend.dev')),
        'from_name' => env('RESEND_FROM_NAME', env('MAIL_FROM_NAME', 'APTIKA Tools Diskominfo Jabar')),
        'frontend_url' => env('FRONTEND_URL', 'https://aptika-fe.vercel.app'),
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
