<?php

/*
| Live updates of the back office over a WebSocket (docs/03 §12). Laravel hands events to Laravel Reverb
| (php artisan reverb:start), which passes them on to the open screens. With "null" the screens work as
| before, without live updates.
*/

return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        // Where Laravel itself reaches Reverb: on the same server, not through nginx.
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', '127.0.0.1'),
                'port' => env('REVERB_PORT', 8090),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            // An order never waits for a WebSocket server that hangs.
            'client_options' => ['connect_timeout' => 1, 'timeout' => 2],
        ],

        'log' => ['driver' => 'log'],

        'null' => ['driver' => 'null'],

    ],

    // Where browsers open the WebSocket. On a server: the domain of the API, port 443, https (nginx passes /app/ on).
    'public' => [
        'host' => env('REVERB_PUBLIC_HOST', 'localhost'),
        'port' => (int) env('REVERB_PUBLIC_PORT', 8090),
        'scheme' => env('REVERB_PUBLIC_SCHEME', 'http'),
    ],

];
