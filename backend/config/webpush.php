<?php

use NotificationChannels\WebPush\PushSubscription;

/*
| Notifications on phones and computers, also when the site is closed (docs/03 §12).
| The keys say which site a notification comes from. Keep them: with other keys, everybody has to turn
| notifications on again. Make them with: php artisan webpush:vapid
*/

return [

    'vapid' => [
        // Who Google, Apple, Mozilla and Microsoft can contact: an https address or mailto:. Apple refuses anything else.
        'subject' => env('VAPID_SUBJECT'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => null,
    ],

    'model' => PushSubscription::class,

    'table_name' => 'push_subscriptions',

    // The default database of the app.
    'database_connection' => null,

    'client_options' => [],

    'automatic_padding' => true,

];
