<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The settings of a live server that decide whether it is safe. Reads only, and never prints a secret. */
class SecurityCheck extends Command
{
    protected $signature = 'security:check';

    protected $description = 'Check that the settings of this server are safe for a live store';

    public function handle(): int
    {
        $bad = 0;
        foreach ($this->checks() as $what => [$ok, $fix]) {
            $this->line(($ok ? '<info>OK</info>       ' : '<error>PROBLEM</error>  ').$what.($ok ? '' : ' → '.$fix));
            $bad += $ok ? 0 : 1;
        }
        foreach ($this->notes() as $note) {
            $this->line('<comment>NOTE</comment>     '.$note);
        }
        $this->newLine();
        $bad === 0 ? $this->info('This server is set up safely.') : $this->error($bad.' '.Str::plural('problem', $bad).' to fix.');

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, array{bool, string}> what is checked => whether it is right, and how to make it right */
    private function checks(): array
    {
        $https = fn (string $url) => str_starts_with($url, 'https://');
        $origins = (array) config('cors.allowed_origins');
        $stateful = (array) config('sanctum.stateful');
        $connection = (array) config('database.connections.'.config('database.default'));
        $env = app()->environmentFilePath();

        return [
            'The store runs as a live store' => [app()->isProduction(), 'APP_ENV=production'],
            'Errors do not show code to visitors' => [! config('app.debug'), 'APP_DEBUG=false'],
            'The encryption key is set' => [filled(config('app.key')), 'APP_KEY is empty'],
            'The API has an https address' => [$https((string) config('app.url')), 'APP_URL must start with https://'],
            'The store has an https address' => [$https((string) config('app.frontend_url')), 'FRONTEND_URL must start with https://'],
            'Only our own site may call the API' => [$origins !== [] && collect($origins)->every(fn ($o) => $https((string) $o) && ! str_contains((string) $o, '*')), 'CORS_ALLOWED_ORIGINS must be the https address of the store, never *'],
            'Only our own site signs in with cookies' => [$stateful !== [] && ! Str::contains(implode(',', $stateful), ['*', 'localhost', '127.0.0.1']), 'SANCTUM_STATEFUL_DOMAINS must be the address of the store only'],
            'The session cookie travels over https only' => [config('session.secure') === true, 'SESSION_SECURE_COOKIE=true'],
            'Scripts cannot read the session cookie' => [config('session.http_only') === true, 'SESSION_HTTP_ONLY=true'],
            'Other sites cannot use the session cookie' => [in_array(config('session.same_site'), ['lax', 'strict'], true), 'SESSION_SAME_SITE=lax'],
            'Sessions are encrypted' => [config('session.encrypt') === true, 'SESSION_ENCRYPT=true'],
            'Passwords are hashed slowly enough' => [config('hashing.driver') !== 'bcrypt' || (int) config('hashing.bcrypt.rounds') >= 12, 'BCRYPT_ROUNDS=12'],
            'Links to reset a password end within an hour' => [(int) config('auth.passwords.users.expire') <= 60, 'config/auth.php, passwords.users.expire'],
            'The database has a user and password of its own' => [in_array($connection['driver'] ?? '', ['mysql', 'mariadb'], true) && ($connection['username'] ?? 'root') !== 'root' && filled($connection['password'] ?? null), 'DB_USERNAME must not be root, and DB_PASSWORD must be set'],
            'Payment messages from Stripe are checked' => [blank(config('cashier.secret')) || filled(config('cashier.webhook.secret')), 'STRIPE_WEBHOOK_SECRET is empty'],
            'The file with the secrets is closed to other users' => [PHP_OS_FAMILY === 'Windows' || ! is_file($env) || (fileperms($env) & 0007) === 0, 'chmod 640 '.$env],
            'There are no demo accounts' => [User::where('email', 'like', '%@lumiere.test')->doesntExist(), 'Remove the accounts that end with @lumiere.test: everybody knows their password'],
            'The store has a super admin' => [User::where('role', Role::SuperAdmin)->exists(), 'sudo amana artisan admin:invite'],
            'All updates of the database ran' => [$this->migrated(), 'sudo amana artisan migrate --force'],
        ];
    }

    /** @return list<string> */
    private function notes(): array
    {
        return array_values(array_filter([
            in_array(config('mail.default'), ['log', 'array'], true) ? 'Emails are not sent yet (MAIL_MAILER): nobody can reset a password or hear that an account was closed.' : null,
            blank(config('cashier.secret')) ? 'Card payments are off (STRIPE_SECRET is empty).' : null,
            str_starts_with((string) config('cashier.secret'), 'sk_test_') ? 'Stripe is in test mode: cards are not charged.' : null,
        ]));
    }

    private function migrated(): bool
    {
        $files = array_map(fn (string $f) => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []);

        return array_diff($files, DB::table('migrations')->pluck('migration')->all()) === [];
    }
}
