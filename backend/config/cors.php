<?php

// NFR-BEZ-08: CORS – dostęp do API wyłącznie z adresu aplikacji klienckiej.
return [
    'paths' => ['api/*', 'up'],
    'allowed_methods' => ['*'],
    // CORS_ALLOWED_ORIGINS: lista adresów po przecinku (np. front na Vercel + http://localhost:4200 dla programisty).
    // Bez niej obowiązuje FRONTEND_URL. FRONTEND_URL to jeden adres, używany też w linkach z maili i do powrotu z płatności.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:4200')))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Request-Id', 'Retry-After', 'Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => false,
];
