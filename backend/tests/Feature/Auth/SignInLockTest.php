<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\Notice;
use App\Notifications\ResetPasswordQueued;
use App\Services\SignInLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Signing in: the lock, how long it lasts, and what is kept about it (docs/03 §9, ADR-036). */
class SignInLockTest extends TestCase
{
    use RefreshDatabase;

    private const CLOSED = 'Too many wrong passwords. This email cannot sign in for 15 minutes.';

    private int $computer = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_five_wrong_passwords_from_five_computers_close_the_account(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->wrong($user->email, 4);
        $this->try($user->email, 'wrong')->assertUnprocessable()->assertJsonPath('errors.locked.0', self::CLOSED);
        $this->try($user->email, 'password')->assertUnprocessable()->assertJsonPath('errors.locked.0', self::CLOSED);
        $this->try(strtoupper($user->email), 'password')->assertJsonPath('errors.locked.0', self::CLOSED);
        $this->assertGuest();

        $this->assertSame(1, AuditLog::where('action', 'user.sign_in_closed')->where('subject_id', $user->id)->count());
        Notification::assertSentToTimes($user, Notice::class, 1);

        $this->try($other->email, 'password')->assertOk();
    }

    public function test_it_opens_by_itself_after_fifteen_minutes(): void
    {
        $user = User::factory()->create();
        $this->wrong($user->email, 5);

        $this->travel(14)->minutes();
        $this->try($user->email, 'password')->assertJsonPath('errors.locked.0', 'Too many wrong passwords. This email cannot sign in for 1 minute.');

        $this->travel(61)->seconds();
        $this->try($user->email, 'password')->assertOk();
    }

    public function test_somebody_who_keeps_trying_does_not_fill_the_mailbox(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 3) as $_) {
            $this->wrong($user->email, 5);
            $this->travel(16)->minutes();
        }

        $this->assertSame(3, AuditLog::where('action', 'user.sign_in_closed')->count());
        Notification::assertSentToTimes($user, Notice::class, 1);
    }

    public function test_a_right_password_starts_the_count_again(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 2) as $_) {
            $this->wrong($user->email, 4);
            $this->try($user->email, 'password')->assertOk();
            $this->postJson('/api/auth/logout')->assertNoContent();
        }
    }

    public function test_an_email_without_an_account_gets_the_same_answers(): void
    {
        $user = User::factory()->create();
        $answers = fn (string $email) => array_map(fn () => $this->try($email, 'wrong')->assertUnprocessable()->json(), range(1, 7));

        $this->assertSame($answers($user->email), $answers('nobody@example.com'));
    }

    public function test_tries_at_the_same_moment_do_not_slip_through(): void
    {
        $user = User::factory()->create();
        $lock = app(SignInLock::class);
        foreach (range(1, 5) as $_) {
            $lock->begin($user); // their passwords are still being checked
        }

        $this->expectException(ValidationException::class);
        $lock->begin($user);
    }

    public function test_a_new_password_from_the_email_opens_the_account_right_away(): void
    {
        $user = User::factory()->create();
        $this->wrong($user->email, 5);

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();
        $token = Notification::sent($user, ResetPasswordQueued::class)->first()->token;
        $this->postJson('/api/auth/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Store-Pass-2026', 'password_confirmation' => 'Store-Pass-2026'])->assertOk();

        $this->try($user->email, 'Store-Pass-2026')->assertOk();
    }

    public function test_the_server_command_opens_the_account(): void
    {
        $user = User::factory()->create();
        $this->wrong($user->email, 5);

        $this->artisan('account:unlock', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('account:unlock', ['email' => $user->email])->assertSuccessful();

        $this->try($user->email, 'password')->assertOk();
    }

    public function test_only_stores_can_stay_signed_in_and_for_thirty_days(): void
    {
        $cookie = Auth::guard('web')->getRecallerName();

        $answer = $this->try(User::factory()->create()->email, 'password', remember: true)->assertOk();
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $answer->getCookie($cookie)->getExpiresTime(), 60);
        $this->assertTrue($answer->getCookie($cookie)->isHttpOnly());
        $this->postJson('/api/auth/logout')->assertNoContent();

        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->try($admin->email, 'password', remember: true)->assertOk()->assertCookieMissing($cookie);
    }

    public function test_the_session_in_the_database_cannot_be_read(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $this->try($user->email, 'password')->assertOk();

        $saved = base64_decode((string) DB::table('sessions')->where('user_id', $user->id)->value('payload'));
        $this->assertStringNotContainsString('login_web', $saved);
        $this->assertStringContainsString('login_web', decrypt($saved, false) ?: decrypt($saved));
    }

    public function test_the_browser_keeps_nothing_of_a_signed_in_person(): void
    {
        $this->assertStringNotContainsString('no-store', (string) $this->getJson('/api/session')->headers->get('Cache-Control'));

        $this->actingAs(User::factory()->create())->getJson('/api/session')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_a_password_needs_everything_that_the_screens_ask_for(): void
    {
        $this->getJson('/api/session')->assertJsonPath('passwordRules', 'minlength: 12; maxlength: 72; required: lower; required: upper; required: digit; required: special;');
        $ok = fn (string $password) => Validator::make(['p' => $password], ['p' => [Password::defaults()]])->passes();

        $this->assertTrue($ok('Store-Pass-2026'));
        foreach (['abcd1234', 'Store-Pass-1', 'store-pass-2026', 'STORE-PASS-2026', 'Store-Pass-Abcd', 'StorePass2026', 'Aa1!'.str_repeat('x', 69)] as $weak) {
            $this->assertSame($weak === 'Store-Pass-1', $ok($weak), $weak); // exactly 12 is enough
        }
    }

    private function wrong(string $email, int $times): void
    {
        foreach (range(1, $times) as $_) {
            $this->try($email, 'wrong')->assertUnprocessable();
        }
    }

    /** Every try comes from another computer. */
    private function try(string $email, string $password, bool $remember = false): TestResponse
    {
        $this->computer++;

        return $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$this->computer])
            ->postJson('/api/auth/login', ['email' => $email, 'password' => $password, 'remember' => $remember]);
    }
}
