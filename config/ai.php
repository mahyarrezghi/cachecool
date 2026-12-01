<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Copy assistant provider
    |--------------------------------------------------------------------------
    |
    | The AI copy assistant talks to any OpenAI-compatible chat completions
    | endpoint. Admins set the base URL, model and API key in Admin →
    | Settings → AI. These values are only fallbacks for local setups.
    |
    */

    'base_url' => env('AI_BASE_URL'),

    'api_key' => env('AI_API_KEY'),

    'model' => env('AI_MODEL'),

    'timeout' => (int) env('AI_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | Generation limits
    |--------------------------------------------------------------------------
    |
    | max_tokens is an optional output cap. Leave it at 0 to let the provider
    | use the model's own limit. Reasoning models can spend the whole cap on
    | reasoning tokens and return no copy, so an explicit low cap is risky.
    |
    */

    'max_tokens' => (int) env('AI_MAX_TOKENS', 0),

    'max_pages' => (int) env('AI_MAX_PAGES', 12),

    'prompt_version' => 1,

    /*
    |--------------------------------------------------------------------------
    | Spam detection
    |--------------------------------------------------------------------------
    |
    | Form submissions are classified by a System One model (TypeSafe Jev)
    | through the same base URL and API key. A submission is flagged when the
    | spam probability reaches the threshold.
    |
    */

    'spam_model' => env('AI_SPAM_MODEL', 'jev-1.14.0'),

    'spam_threshold' => (float) env('AI_SPAM_THRESHOLD', 0.7),

];
