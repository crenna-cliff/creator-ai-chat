<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Reply provider
    |--------------------------------------------------------------------------
    |
    | "stub" is a deterministic provider that needs no credentials. It is the
    | default so the app starts, and the tests run, with no API key.
    |
    */

    'provider' => env('AI_PROVIDER', 'stub'),

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The chat model and the eval judge model of each live provider. AI_MODEL and
    | AI_JUDGE_MODEL, when set, override them for the selected provider only.
    |
    */

    'models' => [
        'openai' => [
            'chat' => env('OPENAI_MODEL', 'gpt-6.2-sol'),
            'judge' => env('OPENAI_JUDGE_MODEL', 'gpt-6.2-astra'),
        ],
        'anthropic' => [
            'chat' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
            'judge' => env('ANTHROPIC_JUDGE_MODEL', 'claude-opus-5-5'),
        ],
    ],

    'model' => env('AI_MODEL'),

    'judge_model' => env('AI_JUDGE_MODEL'),

    'timeout_ms' => (int) env('AI_TIMEOUT_MS', 20000),

    'anthropic_api_key' => env('ANTHROPIC_API_KEY'),

    'openai_api_key' => env('OPENAI_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Persona
    |--------------------------------------------------------------------------
    |
    | The key of the versioned persona in config/persona. The version is stored
    | on every Generation.
    |
    */

    'persona' => 'nova.v1',

    /*
    |--------------------------------------------------------------------------
    | Conversation window
    |--------------------------------------------------------------------------
    |
    | How many of the most recent messages are handed to the provider.
    |
    */

    'context_messages' => 20,

];
