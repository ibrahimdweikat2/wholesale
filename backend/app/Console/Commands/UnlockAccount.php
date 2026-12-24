<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SignInLock;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** For somebody who cannot wait and does not get our emails, most of all the super admin. */
class UnlockAccount extends Command
{
    protected $signature = 'account:unlock {email : The address they sign in with}';

    protected $description = 'Open sign-in again for an account that was closed after too many wrong passwords';

    public function handle(SignInLock $lock): int
    {
        $user = User::firstWhere('email', Str::lower((string) $this->argument('email')));
        if (! $user) {
            $this->error('There is no account with this email.');

            return self::FAILURE;
        }

        $lock->open($user);
        $this->info($user->email.' can sign in again.');

        return self::SUCCESS;
    }
}
