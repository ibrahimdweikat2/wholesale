<?php

use Illuminate\Support\Facades\Schedule;

/*
| Background schedule (docs/03 §7). Run `php artisan schedule:work` locally,
| or a cron entry calling `php artisan schedule:run` every minute in production.
*/
Schedule::command('orders:process-holds')->everyFifteenMinutes()->withoutOverlapping();
// At 9 in the time zone of the store; the command looks at the clock itself.
Schedule::command('offers:notify-buyers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('accounts:certificate-reminders')->dailyAt('08:00');
Schedule::command('catalog:refresh-best-sellers')->monthlyOn(1, '02:00');
