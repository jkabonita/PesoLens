<?php

return [
    'revision' => env('RENDER_GIT_COMMIT'),
    'python' => env('SAHOD_PYTHON', base_path('../../.venv/Scripts/python.exe')),
    'scraper' => base_path('../../services/ingestion/refresh.py'),
    'weekly_timezone' => 'Asia/Manila',
    'grok_key' => env('GROK_API_KEY', ''),
    'grok_model' => env('GROK_MODEL', ''),
    'grok_enabled' => filter_var(env('GROK_ENABLED', false), FILTER_VALIDATE_BOOL),
    'grok_max_calls' => (int) env('GROK_MAX_CALLS_PER_RUN', 3),
    'llm_provider' => env('LLM_PROVIDER', 'groq'),
    'groq_key' => env('GROQ_API_KEY', ''),
    'groq_model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
];
