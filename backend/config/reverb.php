<?php

/*
| The WebSocket server (php artisan reverb:start). One process on the server of the API; only the back
| office connects to it. The addresses for Laravel and for browsers are in config/broadcasting.php.
*/

return [

    'default' => 'reverb',

    'servers' => [

        'reverb' => [
            // Only this machine reaches it directly. Browsers come through nginx.
            'host' => env('REVERB_SERVER_HOST', '127.0.0.1'),
            'port' => env('REVERB_SERVER_PORT', env('REVERB_PORT', 8090)),
            'path' => '',
            'hostname' => null,
            'options' => ['tls' => []],
            'max_request_size' => 10_000,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],

    ],

    'apps' => [

        'provider' => 'config',

        'apps' => [
            [
                'key' => env('REVERB_APP_KEY'),
                'secret' => env('REVERB_APP_SECRET'),
                'app_id' => env('REVERB_APP_ID'),
                'options' => [],
                // Only the React app.
                'allowed_origins' => [(string) parse_url((string) env('FRONTEND_URL', 'http://localhost:5173'), PHP_URL_HOST)],
                'ping_interval' => 60,
                'activity_timeout' => 30,
                'max_connections' => null,
                'max_message_size' => 10_000,
                'max_channels_per_connection' => 10,
                // Browsers only listen.
                'accept_client_events_from' => 'none',
                'rate_limiting' => ['enabled' => true, 'max_attempts' => 60, 'decay_seconds' => 60, 'terminate_on_limit' => false],
            ],
        ],

    ],

];
