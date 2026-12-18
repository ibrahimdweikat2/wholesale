<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\TeamInvitation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The first super admin of a new server. Prints the invitation link instead of mailing it, so it works before
 * email is set up and no password is typed in a terminal. Everybody else is invited in Admin → Settings.
 */
class InviteSuperAdmin extends Command
{
    protected $signature = 'admin:invite {email : The address they will sign in with} {name : Their name}';

    protected $description = 'Make an invitation link for a super admin, for example the first one on a new server';

    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));
        $check = Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:190', TeamInvitation::freeEmail()]], ['email.unique' => 'This email already has an account.']);
        if ($check->fails()) {
            $this->error($check->errors()->first());

            return self::FAILURE;
        }

        $token = TeamInvitation::issue(['email' => $email, 'name' => (string) $this->argument('name'), 'role' => Role::SuperAdmin]);

        $this->info('Open this link within 7 days to choose a password. Anyone who has it becomes super admin, so keep it private:');
        $this->line(frontend_url('/invitations/'.$token));

        return self::SUCCESS;
    }
}
