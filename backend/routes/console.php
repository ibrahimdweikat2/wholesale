<?php

use App\Models\AuditLog;
use App\Support\Suspicious;
use Illuminate\Support\Facades\Schedule;

/*
| Background schedule (docs/03 §7). Run `php artisan schedule:work` locally,
| or a cron entry calling `php artisan schedule:run` every minute in production.
*/
Schedule::command('orders:process-holds')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('accounts:certificate-reminders')->dailyAt('08:00');
Schedule::command('catalog:refresh-best-sellers')->monthlyOn(1, '02:00');
Schedule::call(fn () => AuditLog::where('action', 'like', Suspicious::PREFIX.'%')->where('created_at', '<', now()->subDays(Suspicious::DAYS))->delete())
    ->name('forget-suspicious')->dailyAt('03:00');
