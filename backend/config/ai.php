<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI Conversation Provider
    |--------------------------------------------------------------------------
    |
    | i-AI talks to an external AI provider only through the backend. Keep the
    | API key in the server environment and never expose it to the frontend.
    | The model is configurable so it can be changed without editing source.
    |
    */

    'provider' => env('AI_PROVIDER', 'gemini'),

    'model' => env('AI_MODEL', 'gpt-4.1-mini'),

    'request_timeout' => (int) env('AI_REQUEST_TIMEOUT', 60),

    /*
    | Anggaran total satu giliran Gemini, termasuk seluruh putaran function
    | calling. Nilai ini harus lebih rendah dari timeout PHP/proxy hosting.
    */
    'chat_timeout' => (int) env('AI_CHAT_TIMEOUT', 25),

    'connect_timeout' => (int) env('AI_CONNECT_TIMEOUT', 10),

    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 800),

    /*
    |--------------------------------------------------------------------------
    | Conversation Context
    |--------------------------------------------------------------------------
    |
    | Only the latest messages from the active conversation are sent to the
    | provider. The system prompt is always created by the backend.
    |
    */

    'max_context_messages' => (int) env('AI_MAX_CONTEXT_MESSAGES', 20),

    /*
    |--------------------------------------------------------------------------
    | Chat Endpoint Rate Limit
    |--------------------------------------------------------------------------
    */

    'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 20),

    /*
    |--------------------------------------------------------------------------
    | Financial Tool Calling
    |--------------------------------------------------------------------------
    |
    | Safety ceiling for one chat turn. The orchestrator clamps these values,
    | so configuration can only lower the hard limits, never raise them.
    |
    */

    'tool_calling' => [
        'max_rounds' => (int) env('AI_TOOL_CALLING_MAX_ROUNDS', 3),
        'max_calls' => (int) env('AI_TOOL_CALLING_MAX_CALLS', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Smart Action Drafts
    |--------------------------------------------------------------------------
    |
    | Pending drafts expire after this many minutes. The service clamps the
    | configured value so it can never become a hard-coded far-future draft.
    |
    */

    'smart_actions' => [
        'draft_ttl_minutes' => (int) env('AI_SMART_ACTION_DRAFT_TTL_MINUTES', 1440),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'LOW'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

];
