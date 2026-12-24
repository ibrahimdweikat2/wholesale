<?php

namespace Tests\Feature;

use App\Domain\Pricing\CartPricer;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Mailer;
use App\Notifications\Notice;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** What somebody with bad intentions would try (docs/03 §9, security review of 2026-12-18). */
class AbuseTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        Notification::fake(); // forget the emails of the seeded orders
    }

    // --- Taking over an account ---------------------------------------------------

    public function test_typing_a_future_colleagues_address_gives_no_part_in_their_account(): void
    {
        $squatter = User::factory()->unverified()->create(['email' => 'new.manager@amana.test']); // removed from a store, changed their email

        $this->actingAs($this->user('owner@lumiere.test'))->postJson('/api/admin/team/invitations', ['name' => 'New Manager', 'email' => 'new.manager@amana.test', 'role' => 'admin'])->assertOk();
        $this->accept('new.manager@amana.test')->assertOk()->assertJsonPath('redirect', '/admin');

        $manager = $this->user('new.manager@amana.test');
        $this->assertNotSame($squatter->id, $manager->id);
        $this->assertTrue($manager->isFullAdmin());
        $squatter->refresh();
        $this->assertFalse($squatter->isStaff());
        $this->assertSame("unconfirmed-{$squatter->id}@account.invalid", $squatter->email);
        $this->assertTrue(Hash::check('password', $squatter->password), 'their own password, not the manager’s');
    }

    public function test_a_changed_password_also_ends_the_other_sessions_for_private_files(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $photo = $this->checkPhotoOf($buyer->company);

        $this->postJson('/api/auth/login', ['email' => $buyer->email, 'password' => 'password'])->assertOk();
        $this->get($photo)->assertOk();

        $buyer->update(['password' => 'changed-on-another-device']);
        $this->app['auth']->forgetGuards(); // the next request of this browser

        $this->get($photo)->assertRedirect('http://localhost:5173/login');
        $this->assertGuest('web');
    }

    public function test_changing_the_email_needs_the_password_and_warns_the_old_address(): void
    {
        $admin = $this->user('admin@lumiere.test');
        $save = fn (array $data) => $this->patchJson('/api/settings/profile', ['name' => 'Admin', ...$data]);
        $this->actingAs($admin);

        $save(['email' => 'thief@evil.test'])->assertJsonPath('errors.current_password.0', 'Enter your password to change the email address.');
        $save(['email' => 'thief@evil.test', 'current_password' => 'guess'])->assertJsonValidationErrorFor('current_password');
        $save(['email' => 'admin@lumiere.test'])->assertOk();
        $this->assertSame('admin@lumiere.test', $admin->fresh()->email);
        Notification::assertNothingSent();

        $save(['email' => 'new@lumiere.test', 'current_password' => 'password'])->assertOk()
            ->assertJsonPath('toast.message', 'Profile updated. Open the link we sent to new@lumiere.test to confirm it.');
        $this->assertSame(['new@lumiere.test', null], [$admin->fresh()->email, $admin->fresh()->email_verified_at]);
        Notification::assertSentTo($admin->fresh(), VerifyEmailQueued::class);
        Notification::assertSentOnDemand(Notice::class, fn (Notice $n, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'admin@lumiere.test'
            && str_contains($n->lines[0], 'new@lumiere.test'));
        $this->assertSame(1, AuditLog::where('action', 'user.email_changed')->count());
    }

    // --- Emails in our name -------------------------------------------------------

    public function test_only_a_checked_store_sends_invitations(): void
    {
        $invite = fn (User $owner) => $this->actingAs($owner)->postJson('/api/account/team', ['name' => 'Sam', 'email' => 'stranger@example.com']);
        $unverified = $this->user('glow@lumiere.test');
        $unverified->forceFill(['email_verified_at' => null])->save();

        foreach ([$this->user('rose@lumiere.test'), $this->user('twist@lumiere.test'), $unverified] as $owner) {
            $invite($owner)->assertUnprocessable()->assertJsonPath('toast.type', 'error');
            $this->getJson('/api/account/team')->assertJsonPath('canManage', true)->assertJsonPath('canInvite', false);
        }
        Notification::assertNothingSent();

        $invite($this->user('buyer@lumiere.test'))->assertOk();
        $this->getJson('/api/account/team')->assertJsonPath('canInvite', true);
    }

    public function test_a_store_sends_at_most_20_invitations_an_hour(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        $invite = fn (int $i) => $this->postJson('/api/account/team', ['name' => 'Sam', 'email' => "sam$i@example.com"]);

        foreach (range(1, 20) as $i) {
            $invite($i)->assertOk();
        }
        $invite(21)->assertTooManyRequests();

        $this->actingAs($this->user('crown@lumiere.test'))->postJson('/api/account/team', ['name' => 'Kim', 'email' => 'kim@example.com'])->assertOk();
    }

    public function test_text_that_people_typed_is_never_a_link_in_an_email(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        foreach (['[Unlock it](https://evil.example)', 'Sam www.evil.example', 'evil.example/login', '<b>Sam</b>'] as $name) {
            $this->postJson('/api/account/team', ['name' => $name, 'email' => 'sam@example.com'])->assertJsonValidationErrorFor('name');
            $this->patchJson('/api/settings/profile', ['name' => $name, 'email' => 'buyer@lumiere.test'])->assertJsonValidationErrorFor('name');
            $this->travel(1)->hours();
        }
        foreach (["Dr. Anne-Marie O'Neil", 'José Núñez Jr.', 'سارة'] as $name) {
            $this->patchJson('/api/settings/profile', ['name' => $name, 'email' => 'buyer@lumiere.test'])->assertOk();
        }

        // The name of a store can hold anything, and staff get it in the notice of a new application.
        $this->actingAs($this->user('admin@lumiere.test'));
        $company = $this->user('rose@lumiere.test')->company;
        $company->update(['display_name' => '[Open the form](https://evil.example/login) & Sons']);
        Mailer::applicationReceived($company);
        Notification::assertSentTo($this->user('admin@lumiere.test'), Notice::class, function (Notice $n) {
            $mail = $n->toMail($this->user('admin@lumiere.test'));
            $html = (string) $mail->render();
            $this->assertStringNotContainsString('href="https://evil.example', $html);
            $this->assertStringContainsString('[Open the form](https://evil.example/login) &amp; Sons', $html);
            $this->assertStringContainsString('href="http://localhost:5173/admin/applications"', $html, 'our own button still works');

            return true;
        });
    }

    // --- Guessing and flooding ----------------------------------------------------

    public function test_one_computer_cannot_try_a_password_on_many_accounts(): void
    {
        $try = fn (int $i) => $this->postJson('/api/auth/login', ['email' => "store$i@example.com", 'password' => 'Summer2026!']);

        foreach (range(1, 20) as $i) {
            $try($i)->assertUnprocessable();
        }
        $try(21)->assertTooManyRequests();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/api/auth/login', ['email' => 'buyer@lumiere.test', 'password' => 'password'])->assertOk();
    }

    public function test_password_reset_does_not_tell_who_has_an_account(): void
    {
        $ask = fn (string $email) => $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertOk()->json();
        $known = $ask('buyer@lumiere.test');

        $this->assertSame($known, $ask('nobody@example.com'));
        $this->assertSame($known, $ask('buyer@lumiere.test'), 'also when the last link was sent a moment ago');
        Notification::assertSentToTimes($this->user('buyer@lumiere.test'), ResetPasswordQueued::class, 1);

        $reset = fn (string $email) => $this->postJson('/api/auth/reset-password', ['token' => 'x', 'email' => $email, 'password' => 'Store-Pass-2026', 'password_confirmation' => 'Store-Pass-2026'])->assertUnprocessable()->json('errors');
        $this->assertSame($reset('buyer@lumiere.test'), $reset('nobody@example.com'));

        $ask('a@example.com');
        $this->postJson('/api/auth/forgot-password', ['email' => 'b@example.com'])->assertTooManyRequests();
    }

    public function test_certificates_cannot_fill_the_disk(): void
    {
        $rose = $this->user('rose@lumiere.test');
        $this->actingAs($rose);
        $send = fn () => $this->post('/api/account/documents', ['certificate' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')], ['Accept' => 'application/json']);

        foreach (range(1, 4) as $i) { // one came with the application
            $send()->assertOk();
        }
        $send()->assertUnprocessable()->assertJsonPath('toast.message', 'You already sent 5 certificates. We will review those first.');
        $this->assertSame(5, $rose->company->documents()->count());

        foreach (range(1, 5) as $i) {
            $send()->assertUnprocessable();
        }
        $send()->assertTooManyRequests();
    }

    // --- What others can see ------------------------------------------------------

    public function test_stock_numbers_and_staff_notes_stay_with_the_people_they_are_for(): void
    {
        $product = $this->getJson('/api/catalog')->json('products.data.0.slug');
        $this->assertSame([null], collect($this->getJson("/api/products/$product")->json('product.variants'))->pluck('available')->unique()->all());
        $this->getJson("/api/products/$product")->assertJsonPath('product.variants.0.stock', fn (string $s) => in_array($s, ['In stock', 'Low stock', 'Out of stock'], true));

        $buyer = $this->user('glow@lumiere.test');
        $order = Order::where('company_id', $buyer->company_id)->firstOrFail();
        $this->actingAs($buyer)->getJson("/api/products/$product")->assertJsonPath('product.variants.0.available', fn ($n) => is_int($n));
        $this->getJson("/api/account/orders/{$order->number}")->assertOk()->assertJsonMissingPath('order.events');
        $this->actingAs($this->user('admin@lumiere.test'))->getJson("/api/admin/orders?selected={$order->number}")->assertJsonPath('selected.events.0.note', fn (string $n) => str_starts_with($n, 'Order placed'));
    }

    public function test_a_price_that_the_browser_sends_is_ignored(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $line = $buyer->cart->lines()->with(['items', 'sellingUnit'])->firstOrFail();
        $forged = ['price' => 0.01, 'price_cents' => 1, 'unit_price_cents' => 1, 'total' => 1, 'total_cents' => 1, 'subtotal_cents' => 1, 'discount_cents' => 999999, 'shipping_cents' => 0, 'tax_cents' => 0, 'tax_rate_bp' => 0];
        $unitPrice = $line->sellingUnit->price_cents;

        $this->actingAs($buyer);
        $this->patchJson("/api/cart/lines/{$line->id}", ['quantity' => $line->quantity, ...$forged])->assertOk();
        $honest = app(CartPricer::class)->price($buyer->cart->fresh())->subtotalCents;
        $this->postJson('/api/checkout', ['address_id' => $buyer->company->addresses()->firstOrFail()->id, 'shipping_method' => 'ground', 'payment_method' => 'zelle', ...$forged])->assertOk();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame($honest, $order->subtotal_cents);
        $this->assertSame($order->subtotal_cents + $order->shipping_cents + $order->tax_cents, $order->total_cents);
        $this->assertSame($order->total_cents, $order->payment->amount_cents);
        $this->assertSame($unitPrice, $line->sellingUnit->fresh()->price_cents);
    }

    public function test_every_answer_carries_the_security_headers(): void
    {
        $data = "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'";
        foreach (['/api/session' => $data, '/api/admin/overview' => $data, '/api/nothing' => $data, '/up' => "frame-ancestors 'none'"] as $path => $policy) {
            $this->get($path)->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Content-Security-Policy', $policy)->assertHeader('Cross-Origin-Resource-Policy', 'same-site')
                ->assertHeader('Permissions-Policy')->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_the_visitors_address_is_only_taken_from_a_trusted_proxy(): void
    {
        $addressSeen = function (?string $trusted): string {
            config(['trustedproxy.proxies' => $trusted]);
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeader('X-Forwarded-For', '198.51.100.7')->getJson('/api/session')->assertOk();

            return (string) request()->ip();
        };

        $this->assertSame('10.0.0.1', $addressSeen(null), 'otherwise anybody could choose their address');
        $this->assertSame('198.51.100.7', $addressSeen('10.0.0.0/8'));
    }

    // --- A new server -------------------------------------------------------------

    public function test_the_first_super_admin_comes_from_a_link_made_on_the_server(): void
    {
        $this->assertSame(1, Artisan::call('admin:invite', ['email' => 'owner@lumiere.test', 'name' => 'Owner']));
        $this->assertSame(0, Artisan::call('admin:invite', ['email' => 'Boss@Amana.test', 'name' => 'The Boss']));
        $this->assertSame(1, preg_match('~http://localhost:5173/invitations/(\w{48})~', Artisan::output(), $link));

        $this->postJson('/api/invitations/'.$link[1], ['name' => 'The Boss', 'password' => 'Store-Pass-2026', 'password_confirmation' => 'Store-Pass-2026'])->assertOk()->assertJsonPath('redirect', '/admin');
        $this->assertTrue($this->user('boss@amana.test')->isSuperAdmin());
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson('/api/invitations/'.$link[1])->assertNotFound();
    }

    // --- Helpers ------------------------------------------------------------------

    /** Opens the link of the latest invitation for this address, in a browser where nobody is signed in. */
    private function accept(string $email): TestResponse
    {
        TeamInvitation::where('email', $email)->latest('id')->firstOrFail()->update(['token_hash' => hash('sha256', 'token')]);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->postJson('/api/invitations/token', ['name' => 'New Manager', 'password' => 'Store-Pass-2026', 'password_confirmation' => 'Store-Pass-2026']);
    }

    private function checkPhotoOf(Company $company): string
    {
        $payment = Payment::whereHas('order', fn ($q) => $q->where('company_id', $company->id))->firstOrFail();
        Storage::disk('local')->put('checks/photo.jpg', 'photo');
        $payment->update(['check_photo' => 'checks/photo.jpg']);

        return (string) $payment->checkPhotoUrl();
    }
}
