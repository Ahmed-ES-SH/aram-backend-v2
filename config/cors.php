<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Adjust these settings to secure your API when communicating with your
    | Next.js frontend. Only trusted origins should be allowed.
    |
    */

    'paths' => [
        'api/*',          // Allow only API routes
        'sanctum/csrf-cookie',
    ],

    'allowed_methods' => ['*'],

    // Comma separated in CORS_ALLOWED_ORIGINS, so production lists only the live domains.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(
        ',', (string) env('CORS_ALLOWED_ORIGINS', 'https://aram-gulf.com,https://www.aram-gulf.com')
    )))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Content-Type',
        'X-Requested-With',
        'Authorization',
        'Accept',
        'Accept-Language',
        'Origin',
    ],

    // Headers the frontend may read: when to retry after a rate limit, and the successor of an old URL.
    'exposed_headers' => ['Retry-After', 'Deprecation', 'Link'],

    'max_age' => 86400, // Cache CORS preflight for 1 day

    'supports_credentials' => true,
];
