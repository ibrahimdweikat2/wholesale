<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The email-verification link, sent by the queue worker instead of during the
 * request. A mail problem (wrong SMTP settings, provider down) then never makes
 * applying or signing up fail: the job is retried and shows in failed_jobs.
 */
class VerifyEmailQueued extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between tries */
    public array $backoff = [30, 120];
}
