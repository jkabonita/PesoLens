<?php

return [
    'revision' => env('RENDER_GIT_COMMIT'),
    'hosted_refresh' => env('PESOLENS_HOSTED_REFRESH', false),
    'python' => env('SAHOD_PYTHON', base_path('../../.venv/Scripts/python.exe')),
    'scraper' => base_path('../../services/ingestion/refresh.py'),
    'crawl4ai' => [
        'CRAWL4AI_ENABLED' => filter_var(env('CRAWL4AI_ENABLED', false), FILTER_VALIDATE_BOOL) ? 'true' : 'false',
        'CRAWL4AI_API_KEY' => env('CRAWL4AI_API_KEY', ''),
        'CRAWL4AI_MAX_REQUESTS' => (string) env('CRAWL4AI_MAX_REQUESTS', 12),
        'CRAWL4AI_TIMEOUT' => (string) env('CRAWL4AI_TIMEOUT', 45),
    ],
    'llamaparse' => [
        'LLAMAPARSE_ENABLED' => filter_var(env('LLAMAPARSE_ENABLED', false), FILTER_VALIDATE_BOOL) ? 'true' : 'false',
        'LLAMA_CLOUD_API_KEY' => env('LLAMA_CLOUD_API_KEY', ''),
        'LLAMAPARSE_MAX_REQUESTS' => (string) env('LLAMAPARSE_MAX_REQUESTS', 4),
    ],
    'weekly_timezone' => 'Asia/Manila',
    'grok_key' => env('GROK_API_KEY', ''),
    'grok_model' => env('GROK_MODEL', ''),
    'grok_enabled' => filter_var(env('GROK_ENABLED', false), FILTER_VALIDATE_BOOL),
    'grok_max_calls' => (int) env('GROK_MAX_CALLS_PER_RUN', 3),
    'llm_provider' => env('LLM_PROVIDER', 'groq'),
    'groq_key' => env('GROQ_API_KEY', ''),
    'groq_model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
    'ask' => [
        'enabled' => filter_var(env('ASK_GROQ_ENABLED', true), FILTER_VALIDATE_BOOL),
        'model' => env('ASK_GROQ_MODEL', 'qwen/qwen3.8-27b'),
        'daily_calls' => max(0, (int) env('ASK_GROQ_DAILY_CALLS', 100)),
    ],
];
