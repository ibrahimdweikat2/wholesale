<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| The React app (frontend/, http://localhost:5173 in development) calls this
| API from another origin with Sanctum session cookies. Browsers only send
| and accept cookies cross-origin when the response names the exact origin
| (never "*") and sets Access-Control-Allow-Credentials: true.
|
| Keep the frontend and the API on the same site: "localhost" for both in
| development (never mix localhost with 127.0.0.1), shop.com + api.shop.com in
| production with SESSION_DOMAIN=.shop.com. See docs/03-architecture.md.
|
*/

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],

    // "*" is left out: with cookies it would let any site act as the person who is signed in.
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:5173'))),
    ), fn (string $origin) => $origin !== '' && ! str_contains($origin, '*'))),

    'allowed_origins_patterns' => [],

    // What the React app sends (frontend/src/lib/http.ts).
    'allowed_headers' => ['Accept', 'Content-Type', 'X-Requested-With', 'X-XSRF-TOKEN'],

    // Lets the SPA read the file name of PDF and document downloads.
    'exposed_headers' => ['Content-Disposition'],

    // Browsers remember a preflight this long (Chrome caps it at 2 hours), so a change pays for its
    // OPTIONS request once, not on every call. GET requests of the app need no preflight at all.
    'max_age' => (int) env('CORS_MAX_AGE', 7200),

    'supports_credentials' => true,

];
