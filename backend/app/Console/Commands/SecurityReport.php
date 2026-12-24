<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\BusinessCalendar;
use App\Support\Suspicious;
use Illuminate\Console\Command;

/** What App\Support\Suspicious wrote down, newest first. */
class SecurityReport extends Command
{
    protected $signature = 'security:report {--days=7 : How many days back}';

    protected $description = 'Show suspicious activity: tried passwords, tries to open the back office or the data of another store';

    public function handle(): int
    {
        $days = max(1, min(Suspicious::DAYS, (int) $this->option('days')));
        $rows = AuditLog::with('actor')->where('created_at', '>=', now()->subDays($days))
            ->where(fn ($q) => $q->where('action', 'like', Suspicious::PREFIX.'%')->orWhere('action', 'user.sign_in_closed'))
            ->latest('id')->limit(500)->get()
            // The 1st, 10th and 100th time of the same day are one line: the last one has the count.
            ->unique(fn (AuditLog $l) => $l->action.'|'.$l->ip.'|'.$l->actor_id.'|'.$l->subject_id.'|'.$l->created_at->toDateString());

        if ($rows->isEmpty()) {
            $this->info('Nothing suspicious in the last '.$days.' days.');

            return self::SUCCESS;
        }

        $this->table(['When', 'What', 'Times', 'Address', 'Account', 'Page'], $rows->map(fn (AuditLog $l) => [
            BusinessCalendar::local($l->created_at)->format('M j, H:i'),
            $l->action === 'user.sign_in_closed' ? 'Sign-in to an account was closed' : (Suspicious::KINDS[substr($l->action, strlen(Suspicious::PREFIX))] ?? $l->action),
            isset($l->changes['times']) ? $l->changes['times'].($l->changes['times'] >= 10 ? '+' : '') : '',
            $l->ip ?? '',
            $l->actor->email ?? ($l->subject_id ? 'account '.$l->subject_id : ''),
            $l->changes['page'] ?? '',
        ])->all());

        return self::SUCCESS;
    }
}
