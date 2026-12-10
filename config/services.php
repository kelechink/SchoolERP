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

    'paystack' => [
        'url' => env('PAYSTACK_URL', 'https://api.paystack.co'),
        'public' => env('PAYSTACK_PUBLIC_KEY'),
        'secret' => env('PAYSTACK_SECRET_KEY'),
        'dedicated_bank' => env('PAYSTACK_DEDICATED_BANK', 'wema-bank'),
    ],

    'whatsapp' => [
        'url' => env('WHATSAPP_API_URL', 'https://graph.facebook.com/v21.0'),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'template' => env('WHATSAPP_TEMPLATE'),           // approved utility template with one body parameter
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),       // verifies inbound webhooks (M7)
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    ],

    // Milestone 7: the school assistant. Without a key it falls back to simple built-in answers.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ASSISTANT_MODEL', 'claude-opus-5-5'),
        'effort' => env('ASSISTANT_EFFORT', 'low'), // parent chat: short answers; raise for harder work
        'timeout' => (int) env('ASSISTANT_TIMEOUT', 60),
    ],

    'termii' => [
        'url' => env('TERMII_URL', 'https://v3.api.termii.com'),
        'key' => env('TERMII_API_KEY'),
        'sender_id' => env('TERMII_SENDER_ID', 'FigureEdu'),
        'route' => env('TERMII_ROUTE', 'dnd'),
    ],

];
