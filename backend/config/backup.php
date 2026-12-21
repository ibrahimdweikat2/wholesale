<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | The site only asks for a backup: it writes the request file, and systemd
    | (amana-backup.path) starts "amana backup" as root. That command puts the
    | files and status.json in the folder below, where the site may read them
    | but not change them. See deploy/server/amana.
    |
    */

    'dir' => env('BACKUP_DIR', '/var/backups/amana'),

    'request' => storage_path('framework/backup-request'),

];
