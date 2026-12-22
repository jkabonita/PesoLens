<?php

return [
    // Only trusted server integrations receive this credential. Never expose it in HTML, JS or mobile builds.
    // Leaving it empty disables the integration API. Public website tools use session/CSRF routes.
    'api_token' => env('PESOLENS_API_TOKEN', ''),
];
