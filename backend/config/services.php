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

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'transcription' => [
            'model' => env('GEMINI_TRANSCRIPTION_MODEL', 'gemini-3.5-transcribe'),
            'language' => env('GEMINI_TRANSCRIPTION_LANGUAGE', 'id-ID'),
            'timeout' => (int) env('GEMINI_TRANSCRIPTION_TIMEOUT', 90),
            'connect_timeout' => (int) env('GEMINI_TRANSCRIPTION_CONNECT_TIMEOUT', 10),
        ],
        'voice_parsing' => [
            'model' => env('GEMINI_VOICE_PARSING_MODEL', 'gemini-3.1-flash-lite'),
            'timeout' => (int) env('GEMINI_VOICE_PARSING_TIMEOUT', 30),
            'connect_timeout' => (int) env('GEMINI_VOICE_PARSING_CONNECT_TIMEOUT', 10),
        ],
        'receipt_parsing' => [
            'model' => env('GEMINI_RECEIPT_PARSING_MODEL', 'gemini-3.1-flash-lite'),
            'timeout' => (int) env('GEMINI_RECEIPT_PARSING_TIMEOUT', 60),
            'connect_timeout' => (int) env('GEMINI_RECEIPT_PARSING_CONNECT_TIMEOUT', 10),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL', 'http://localhost:8000').'/auth/google/callback'),
        'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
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
