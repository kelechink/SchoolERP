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
        // Anthropic permits products for minors when the operator adds the
        // safeguards its usage policy lists; the student chat adds them.
        'allows_minors' => (bool) env('ANTHROPIC_ALLOWS_MINORS', true),
    ],

    // Which AI providers to try, in order. Ones without a key are skipped.
    'ai' => [
        'order' => array_filter(array_map('trim', explode(',', env('AI_PROVIDERS', 'gemini,grok,claude')))),
    ],

    // Google Gemini. Free key: https://aistudio.google.com/apikey
    // Free tier: Google may use prompts and answers to improve its products,
    // and human reviewers may read them. Gemini's terms do not allow it in
    // apps for people under 18, so it is never used for the student chat.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 60),
        'free_tier' => (bool) env('GEMINI_FREE_TIER', true), // false once billing is on (no training on your data)
    ],

    // xAI Grok (OpenAI-compatible API). Key: https://console.x.ai
    'grok' => [
        'key' => env('XAI_API_KEY'),
        'model' => env('GROK_MODEL', 'grok-4-latest'),
        'base_url' => env('XAI_BASE_URL', 'https://api.x.ai/v1'),
        'timeout' => (int) env('GROK_TIMEOUT', 60),
        'data_sharing' => (bool) env('XAI_DATA_SHARING', false), // true if you joined a programme that trains on your data
        'allows_minors' => (bool) env('XAI_ALLOWS_MINORS', false), // leave off unless xAI confirms in writing
    ],

    'termii' => [
        'url' => env('TERMII_URL', 'https://v3.api.termii.com'),
        'key' => env('TERMII_API_KEY'),
        'sender_id' => env('TERMII_SENDER_ID', 'FigureEdu'),
        'route' => env('TERMII_ROUTE', 'dnd'),
    ],

];
