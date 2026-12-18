<?php

// NFR-BEZ-08: CORS – dostęp do API wyłącznie z adresu aplikacji klienckiej.
return [
    'paths' => ['api/*', 'up'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_filter(explode(',', (string) env('FRONTEND_URL', 'http://localhost:4200'))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Request-Id', 'Retry-After', 'Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => false,
];
