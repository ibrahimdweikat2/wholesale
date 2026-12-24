<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\Mailer;
use App\Support\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Closes sign-in to an account for a while after too many wrong passwords, no matter which computers they come from
 * (docs/03 §9). An address without an account is counted the same way, so the answer does not tell who has one.
 */
class SignInLock
{
    public const TRIES = 5;

    public const MINUTES = 15;

    /** Before the password is looked at: a try counts at once, so many tries at the same moment cannot slip through. */
    public function begin(User|string $who): void
    {
        if (Cache::has($this->closedKey($who)) || RateLimiter::increment($this->triesKey($who), self::MINUTES * 60) > self::TRIES) {
            $this->refuse($who);
        }
    }

    public function failed(User|string $who): void
    {
        if (RateLimiter::attempts($this->triesKey($who)) < self::TRIES) {
            return;
        }

        $until = now()->addMinutes(self::MINUTES);
        if (Cache::add($this->closedKey($who), $until->getTimestamp(), $until) && $who instanceof User) {
            // The account is closed already: a problem with the log or the email changes nothing about that.
            rescue(fn () => Audit::log('user.sign_in_closed', $who));
            // One email a day. Somebody who keeps trying must not fill the mailbox, or use up the emails of the shop.
            if (Cache::add('sign-in-closed-mail:'.$who->id, true, now()->addDay())) {
                rescue(fn () => Mailer::signInClosed($who));
            }
        }

        $this->refuse($who);
    }

    /** After a right password, a new password from the reset email, or `artisan account:unlock`. */
    public function open(User|string $who): void
    {
        RateLimiter::clear($this->triesKey($who));
        Cache::forget($this->closedKey($who));
    }

    private function refuse(User|string $who): never
    {
        $until = (int) Cache::get($this->closedKey($who), now()->addMinutes(self::MINUTES)->getTimestamp());
        $minutes = max(1, (int) ceil(($until - now()->getTimestamp()) / 60));

        throw ValidationException::withMessages([
            'locked' => 'Too many wrong passwords. This email cannot sign in for '.$minutes.' '.Str::plural('minute', $minutes).'.',
        ]);
    }

    /** By account and not by the typed address: MySQL finds the same account for "buyer@" and "büyer@". */
    private function key(User|string $who): string
    {
        return $who instanceof User ? 'account:'.$who->id : 'address:'.sha1(Str::lower($who));
    }

    private function triesKey(User|string $who): string
    {
        return 'sign-in-tries:'.$this->key($who);
    }

    private function closedKey(User|string $who): string
    {
        return 'sign-in-closed:'.$this->key($who);
    }
}
