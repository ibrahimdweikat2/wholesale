<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::emailVerification());
    }

    public function test_unverified_users_cannot_open_screens_that_need_a_verified_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->getJson('/api/settings/security')->assertForbidden();
    }

    public function test_email_can_be_verified_and_the_browser_returns_to_the_react_app()
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect('http://localhost:5173/account?verified=1');
    }

    public function test_the_link_goes_on_after_signing_in(): void
    {
        $user = User::factory()->unverified()->create();
        $link = fn (User $of) => URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $of->id, 'hash' => sha1($of->email)]);
        $signIn = fn () => $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        // The link of somebody else, and other addresses, are not opened after signing in.
        $this->get($link(User::factory()->unverified()->create()))->assertRedirect('http://localhost:5173/login');
        $signIn()->assertJsonPath('redirect', '/account');
        $this->postJson('/api/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->get($url = $link($user))->assertRedirect('http://localhost:5173/login');
        $signIn()->assertJsonPath('redirect', $url);
        $this->get($url)->assertRedirect('http://localhost:5173/account?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        // For the app itself, not signed in stays an answer in JSON.
        $this->postJson('/api/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_a_link_that_does_not_work_ends_on_a_page_that_says_why(): void
    {
        $page = 'http://localhost:5173/verify-email?link=';
        $user = User::factory()->unverified()->create();
        $link = fn (User $of, ?string $email = null) => URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $of->id, 'hash' => sha1($email ?? $of->email)]);
        $mine = $link($user);
        $other = $link(User::factory()->unverified()->create());

        // Changed by hand, sent to an address the person had before, or of another account.
        $this->actingAs($user)->get($mine.'0')->assertRedirect($page.'old');
        $this->get($link($user, 'before@lumiere.test'))->assertRedirect($page.'old');
        $this->get($other)->assertRedirect($page.'other');

        $this->travel(61)->minutes();
        $this->get($mine)->assertRedirect($page.'old');
        $this->get($other)->assertRedirect($page.'other');
        // For the app itself it stays an answer in JSON.
        $this->getJson($mine)->assertForbidden()->assertJsonPath('message', 'Invalid signature.');

        // 6 tries an hour (config/fortify.php), whatever is wrong with the link. These are 4 to 7.
        foreach (['old', 'old', 'old', 'wait'] as $why) {
            $this->get($mine)->assertRedirect($page.$why);
        }
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_invalid_hash()
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')],
        );

        $this->actingAs($user)->get($verificationUrl);

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_invalid_user_id(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => 123, 'hash' => sha1($user->email)],
        );

        $this->actingAs($user)->get($verificationUrl);

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_already_verified_user_visiting_verification_link_is_redirected_without_firing_event_again(): void
    {
        $user = User::factory()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->actingAs($user)->get($verificationUrl)
            ->assertRedirect('http://localhost:5173/account?verified=1');

        Event::assertNotDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
}
