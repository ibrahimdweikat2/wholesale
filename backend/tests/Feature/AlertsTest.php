<?php

namespace Tests\Feature;

use App\Enums\AdminScope;
use App\Enums\CompanyStatus;
use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use App\Enums\PushTopic;
use App\Events\AdminAlerted;
use App\Events\StaffDataChanged;
use App\Jobs\AnnounceOffer;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Notice;
use App\Notifications\PushAlert;
use App\Support\Settings;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\WebPushChannel;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\FakesStripe;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Notifications on phones and computers, and the live updates of the back office (docs/05 §8.4). */
class AlertsTest extends TestCase
{
    use FakesStripe, RefreshDatabase, SeedsDemo;

    private const PHONE = 'https://fcm.googleapis.com/fcm/send/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['webpush.vapid.public_key' => 'public', 'webpush.vapid.private_key' => 'private']);
        $this->seedEverything();
        Event::fake([AdminAlerted::class, StaffDataChanged::class]);
        foreach (User::all() as $user) {
            $user->updatePushSubscription(self::PHONE.$user->id, 'key', 'token', 'aes128gcm');
        }
    }

    // --- Orders and applications, for the admins --------------------------------------

    #[TestWith(['zelle'])]
    #[TestWith(['check'])]
    public function test_a_zelle_or_check_order_alerts_the_admins_at_once(string $method): void
    {
        $order = $this->place($method);

        Event::assertDispatched(AdminAlerted::class, fn (AdminAlerted $e) => $e->title === 'New order '.$order->number.' · $312.04' && $e->url === '/admin/orders?selected='.$order->number);
        $this->assertSame(['admin@lumiere.test'], $this->notified('New order '.$order->number));
        $this->assertNull(Notification::sent($this->user('admin@lumiere.test'), PushAlert::class)->sole()->queue);

        // Confirming the payment is no news.
        $this->as('admin@lumiere.test')->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'awaiting_payment'])->assertOk();
        Event::assertDispatchedTimes(AdminAlerted::class, 1);
    }

    public function test_a_card_order_alerts_the_admins_once_it_is_paid(): void
    {
        $this->fakeStripe();
        $order = $this->place('card');
        $this->getJson("/api/checkout/orders/{$order->number}/pay")->assertOk();
        Event::assertNotDispatched(AdminAlerted::class);
        $this->assertSame([], $this->notified('New order'));

        $this->stripe->pay('pi_1');
        $this->getJson("/api/orders/{$order->number}/placed")->assertOk();
        $this->getJson("/api/orders/{$order->number}/placed")->assertOk();

        Event::assertDispatchedTimes(AdminAlerted::class, 1);
        $this->assertSame(['admin@lumiere.test'], $this->notified('New order '.$order->number));
    }

    public function test_an_application_alerts_the_admins(): void
    {
        $this->postJson('/api/apply', [
            'store_name' => 'Nour Beauty', 'business_type' => 'beauty_supply', 'ein' => '12-3456789', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX',
            'zip' => '78701', 'phone' => '5550100', 'name' => 'Nour Ali', 'email' => 'nour@store.test', 'password' => 'password123', 'attest' => '1',
        ])->assertOk();

        Event::assertDispatched(AdminAlerted::class, fn (AdminAlerted $e) => $e->title === 'New account application' && str_starts_with($e->body, 'Nour Beauty'));
        $this->assertSame(['admin@lumiere.test'], $this->notified('New account application'));
    }

    public function test_the_team_gets_no_emails_about_orders(): void
    {
        $order = $this->place('zelle');
        $this->as('admin@lumiere.test')->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'awaiting_payment'])->assertOk();

        foreach (['owner@lumiere.test', 'admin@lumiere.test', 'warehouse@lumiere.test'] as $email) {
            Notification::assertNotSentTo($this->user($email), Notice::class);
        }
        // The store still gets its own.
        Notification::assertSentTo($this->user('buyer@lumiere.test'), Notice::class, fn (Notice $n) => $n->subject === 'Payment received for '.$order->number);
        $this->getJson('/api/admin/settings')->assertJsonPath('settings.alerts', ['new_application' => true]);
    }

    public function test_an_admin_who_lost_the_role_gets_nothing_that_was_still_queued(): void
    {
        $admin = $this->user('admin@lumiere.test');
        $alert = new PushAlert(PushTopic::Store, 'New order', '', '/admin', 'x');
        $this->assertTrue($alert->shouldSend($admin));

        User::whereKey($admin->id)->update(['admin_scope' => AdminScope::Packing]);
        $this->assertFalse($alert->shouldSend($admin));
    }

    // --- Shipped orders, for the buyers ------------------------------------------------

    public function test_the_store_is_told_the_tracking_number_when_its_order_ships(): void
    {
        $order = Order::where('number', 'LW-10476')->firstOrFail(); // Island Beauty Mart, being packed
        $member = User::factory()->create(['email' => 'member@island.test', 'role' => 'buyer', 'company_id' => $order->company_id, 'company_role' => 'member']);
        $member->updatePushSubscription(self::PHONE.'member', 'key', 'token', 'aes128gcm');
        $ship = fn (array $input) => $this->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'packing', ...$input]);

        // Without the number nothing ships and nobody is told.
        $this->as('warehouse@lumiere.test');
        $ship(['carrier' => 'UPS'])->assertJsonPath('toast.type', 'error');
        $this->assertSame([], $this->notified('Order'));

        $ship(['carrier' => 'UPS', 'tracking' => '1Z999AA10123456784'])->assertOk();
        $this->assertSame(['island@lumiere.test', 'member@island.test'], $this->notified('Order LW-10476 shipped'));
        $alert = Notification::sent($member, PushAlert::class)->sole();
        $this->assertSame(['UPS · Tracking number 1Z999AA10123456784', '/account/orders/LW-10476'], [$alert->body, $alert->url]);
        Notification::assertSentTo($member, Notice::class, fn (Notice $n) => $n->subject === 'Order LW-10476 shipped');

        // A second click, and the delivery, send nothing more.
        $ship(['carrier' => 'UPS', 'tracking' => '1Z999AA10123456784'])->assertJsonPath('toast.type', 'error');
        $this->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'shipped'])->assertOk();
        $this->assertCount(1, Notification::sent($member, PushAlert::class));
    }

    public function test_a_pickup_order_has_no_tracking_number_to_tell(): void
    {
        $order = Order::where('number', 'LW-10480')->firstOrFail();
        $this->assertTrue($order->isPickup());
        $this->as('admin@lumiere.test');
        foreach (['paid', 'packing'] as $status) {
            $this->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => $status])->assertOk();
        }

        $this->assertSame([], $this->notified('Order'));
        Notification::assertSentTo($order->company->owner, Notice::class, fn (Notice $n) => str_contains($n->subject, 'ready for pickup'));
    }

    public function test_a_store_on_hold_hears_of_its_shipment_but_not_of_offers(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $shipped = new PushAlert(PushTopic::Orders, 'Order shipped', '', '/account/orders', 'x');
        $offer = new PushAlert(PushTopic::Offers, 'New offer', '', '/sales', 'y');
        $this->assertSame([true, true], [$shipped->shouldSend($buyer), $offer->shouldSend($buyer)]);

        $buyer->company->update(['status' => CompanyStatus::OnHold]);
        $this->assertSame([true, false], [$shipped->shouldSend($buyer), $offer->shouldSend($buyer)]);

        // Removed from the team between queueing and sending.
        User::whereKey($buyer->id)->update(['company_id' => null]);
        $this->assertSame([false, false], [$shipped->shouldSend($buyer), $offer->shouldSend($buyer)]);
    }

    // --- Live updates -----------------------------------------------------------------

    public function test_the_open_screens_hear_of_every_change_once_per_request(): void
    {
        $order = $this->place('zelle');
        Event::assertDispatchedTimes(StaffDataChanged::class, 1);

        $this->as('admin@lumiere.test')->postJson("/api/admin/orders/{$order->number}/transition", ['expected_status' => 'awaiting_payment'])->assertOk();
        Event::assertDispatchedTimes(StaffDataChanged::class, 2);

        $this->getJson('/api/admin/orders')->assertOk();
        Event::assertDispatchedTimes(StaffDataChanged::class, 2);
        $this->assertSame([], (new StaffDataChanged)->broadcastWith(), 'it says nothing: the screens ask the API');
    }

    #[TestWith(['admin@lumiere.test', true, true])]
    #[TestWith(['owner@lumiere.test', true, false])]
    #[TestWith(['warehouse@lumiere.test', true, false])]
    #[TestWith(['buyer@lumiere.test', false, false])]
    public function test_who_may_listen(string $email, bool $changes, bool $alerts): void
    {
        $this->useReverb();

        $this->listen('staff')->assertUnauthorized();
        $this->as($email);
        $this->assertSame($changes ? 200 : 403, $this->listen('staff')->status());
        $this->assertSame($alerts ? 200 : 403, $this->listen('admin-alerts')->status());

        $live = $this->getJson('/api/session')->assertOk()->json('live');
        $this->assertSame($changes ? ['key' => 'app-key', 'host' => 'localhost', 'port' => 8090, 'scheme' => 'http', 'alerts' => $alerts] : null, $live);
        $this->assertStringNotContainsString('app-secret', (string) $this->getJson('/api/session')->getContent());
    }

    public function test_a_server_without_websocket_or_keys_works_as_before(): void
    {
        config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);
        $this->place('zelle');
        $this->assertSame([], $this->notified('New order'));

        $this->as('admin@lumiere.test')->getJson('/api/session')->assertJsonPath('live', null)->assertJsonPath('push', null);
    }

    public function test_an_order_goes_through_when_the_websocket_server_is_down(): void
    {
        $this->useReverb();
        config(['broadcasting.connections.reverb.options.port' => 1]);
        Event::swap(Event::getFacadeRoot()->dispatcher); // the real events again
        Exceptions::fake();

        $this->place('zelle');
        Exceptions::assertReported(BroadcastException::class);
    }

    // --- Turning notifications on and off ---------------------------------------------

    /** @param list<string> $topics */
    #[TestWith(['admin@lumiere.test', ['store']])]
    #[TestWith(['buyer@lumiere.test', ['orders', 'offers']])]
    #[TestWith(['owner@lumiere.test', []])]
    #[TestWith(['warehouse@lumiere.test', []])]
    #[TestWith(['rose@lumiere.test', []])]
    public function test_admins_and_approved_buyers_can_turn_notifications_on(string $email, array $topics): void
    {
        $this->subscribe(self::PHONE.'new')->assertUnauthorized();

        $this->as($email)->getJson('/api/session')->assertJsonPath('push', $topics ? ['key' => 'public', 'topics' => $topics] : null);
        $this->assertSame($topics ? 200 : 403, $this->subscribe(self::PHONE.'new')->status());
        $this->assertSame($topics !== [], $this->user($email)->pushSubscriptions()->where('endpoint', self::PHONE.'new')->exists());

        $this->deleteJson('/api/push-subscription', ['endpoint' => self::PHONE.'new'])->assertOk();
        $this->assertFalse($this->user($email)->pushSubscriptions()->where('endpoint', self::PHONE.'new')->exists());
    }

    public function test_only_the_services_of_browsers_are_called(): void
    {
        $this->as('buyer@lumiere.test');
        foreach ([
            'http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://169.254.169.254/latest', 'https://evil.example/x',
            'https://fcm.googleapis.com.evil.example/x', 'https://fcm.googleapis.com@evil.example/x', 'https://evil.example/https://fcm.googleapis.com/x',
            'https://fcm.googleapis.com:8443/x',
        ] as $endpoint) {
            $this->subscribe($endpoint)->assertJsonValidationErrorFor('endpoint');
        }
        foreach ([
            'https://fcm.googleapis.com/fcm/send/a:b', 'https://updates.push.services.mozilla.com/wpush/v2/a',
            'https://web.push.apple.com/a', 'https://wns2-par02p.notify.windows.com/w/?token=a',
        ] as $endpoint) {
            $this->subscribe($endpoint)->assertOk();
        }
    }

    public function test_a_device_belongs_to_whoever_turned_it_on_last(): void
    {
        $this->as('admin@lumiere.test');
        $this->subscribe(self::PHONE.'shared')->assertOk();
        $this->as('buyer@lumiere.test');
        $this->subscribe(self::PHONE.'shared')->assertOk();
        $this->assertFalse($this->user('admin@lumiere.test')->pushSubscriptions()->where('endpoint', self::PHONE.'shared')->exists());

        // Nobody turns off a device of somebody else.
        $this->as('admin@lumiere.test')->deleteJson('/api/push-subscription', ['endpoint' => self::PHONE.'shared'])->assertOk();
        $this->assertTrue($this->user('buyer@lumiere.test')->pushSubscriptions()->where('endpoint', self::PHONE.'shared')->exists());
    }

    public function test_signing_out_ends_the_notifications_of_this_device_only(): void
    {
        $this->as('admin@lumiere.test');
        $this->subscribe(self::PHONE.'office')->assertOk();
        $this->subscribe(self::PHONE.'phone')->assertOk();
        $others = $this->user('buyer@lumiere.test')->pushSubscriptions()->count();

        $this->postJson('/api/auth/logout', ['push_endpoint' => self::PHONE.'office'])->assertSuccessful();
        $left = $this->user('admin@lumiere.test')->pushSubscriptions()->pluck('endpoint');
        $this->assertNotContains(self::PHONE.'office', $left);
        $this->assertContains(self::PHONE.'phone', $left);

        // Without one, and with the device of somebody else, signing out just signs out.
        foreach ([[], ['push_endpoint' => self::PHONE.$this->user('buyer@lumiere.test')->id], ['push_endpoint' => ['x']]] as $body) {
            $this->as('admin@lumiere.test')->postJson('/api/auth/logout', $body)->assertSuccessful();
        }
        $this->assertSame($others, $this->user('buyer@lumiere.test')->pushSubscriptions()->count());
    }

    public function test_an_order_goes_through_when_notifications_fail(): void
    {
        Notification::swap(new class
        {
            public function send(mixed $to, object $notification): void
            {
                if ($notification instanceof PushAlert) {
                    throw new RuntimeException('The queue is full.');
                }
            }
        });

        $this->assertSame('awaiting_payment', $this->place('zelle')->status->value);
    }

    public function test_old_devices_and_a_new_password_end_the_notifications(): void
    {
        $this->as('buyer@lumiere.test');
        foreach (range(1, 12) as $i) {
            $this->travel(1)->minutes();
            $this->subscribe(self::PHONE.'device-'.$i)->assertOk();
        }
        $buyer = $this->user('buyer@lumiere.test');
        $this->assertSame(10, $buyer->pushSubscriptions()->count());
        $this->assertTrue($buyer->pushSubscriptions()->where('endpoint', self::PHONE.'device-12')->exists());

        $buyer->update(['name' => 'Same password']);
        $this->assertSame(10, $buyer->pushSubscriptions()->count());
        $buyer->update(['password' => 'another password']);
        $this->assertSame(0, $buyer->pushSubscriptions()->count());
    }

    /** The whole way to the service of the browser, with real encryption. */
    public function test_the_message_is_encrypted_and_signed(): void
    {
        if (@openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]) === false) {
            $this->markTestSkipped('PHP finds no openssl.cnf here. Set OPENSSL_CONF (scripts/php.mjs does).');
        }
        $keys = VAPID::createVapidKeys();
        config(['webpush.vapid' => ['subject' => 'https://amana.test', 'public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'pem_file' => null]]);
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push('', 201)->push('', 410)]);

        $admin = $this->user('admin@lumiere.test');
        $admin->pushSubscriptions()->delete();
        $admin->updatePushSubscription(self::PHONE.'real', VAPID::createVapidKeys()['publicKey'], rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'aes128gcm');
        $alert = new PushAlert(PushTopic::Store, 'New order LW-1', 'Body', '/admin/orders?selected=LW-1', 'order-LW-1');
        $this->assertSame(['url' => '/admin/orders?selected=LW-1'], $alert->toWebPush($admin, $alert)->toArray()['data']);

        // Four bytes per letter, twelve in JSON: still under the 4 KB of the push services.
        $long = new PushAlert(PushTopic::Offers, str_repeat('💄', 200), str_repeat('💄', 600), '/sales', 'offer-1');
        $this->assertLessThan(4000, strlen((string) json_encode($long->toWebPush($admin, $long)->toArray())));

        $send = fn () => app(WebPushChannel::class)->send($admin->fresh(), $alert);
        $this->assertTrue($send()[0]->isSuccess());
        Http::assertSent(fn ($request) => $request->url() === self::PHONE.'real'
            && str_starts_with($request->header('Authorization')[0], 'vapid t=') && $request->header('Urgency') === ['high']
            && ! str_contains($request->body(), 'LW-1'));

        // 410: the person removed the site from this device.
        $send();
        $this->assertSame(0, $admin->pushSubscriptions()->count());
    }

    // --- Offers, for the buyers -------------------------------------------------------

    public function test_an_offer_that_runs_notifies_approved_buyers_once(): void
    {
        $this->travelTo('2026-12-21 18:00:00');
        $this->user('glow@lumiere.test')->company->update(['status' => CompanyStatus::OnHold]);
        $this->user('crown@lumiere.test')->pushSubscriptions()->delete();

        $this->as('admin@lumiere.test');
        $this->saveOffer(['notify_buyers' => true, 'starts_at' => '2026-12-21', 'ends_at' => '2026-12-31'])
            ->assertJsonPath('toast.message', fn (string $m) => str_ends_with($m, 'Buyers are being notified.'));

        $expected = User::where('role', 'buyer')->whereRelation('company', 'status', CompanyStatus::Approved)->has('pushSubscriptions')->orderBy('email')->pluck('email')->all();
        $this->assertContains('buyer@lumiere.test', $expected);
        $this->assertNotContains('glow@lumiere.test', $expected);
        $this->assertNotContains('crown@lumiere.test', $expected);
        $this->assertSame($expected, $this->notified('New offer: 15% off'));

        $alert = Notification::sent($this->user('buyer@lumiere.test'), PushAlert::class)->sole();
        $this->assertSame([Category::orderBy('id')->first()->name.' · Until Dec 31', '/sales'], [$alert->body, $alert->url]);
        $this->assertStringNotContainsString('Secret', $alert->title.$alert->body, 'its name is for admins only');
        $this->assertSame('bulk', $alert->queue, 'new orders go first');

        // Changed, paused and resumed: no second one.
        $offer = Offer::latest('id')->first();
        $this->saveOffer(['notify_buyers' => true, 'value' => '25'], $offer);
        $this->postJson("/api/admin/offers/{$offer->id}/toggle")->assertOk();
        $this->postJson("/api/admin/offers/{$offer->id}/toggle")->assertOk();
        $this->artisan('offers:notify-buyers')->assertSuccessful();
        $this->assertCount(1, Notification::sent($this->user('buyer@lumiere.test'), PushAlert::class));
        $this->getJson('/api/admin/offers?edit='.$offer->id)->assertJsonPath('editing.notified_on', 'Dec 21');
    }

    public function test_saving_an_offer_does_not_wait_for_its_notifications(): void
    {
        Bus::fake([AnnounceOffer::class]);
        $this->as('admin@lumiere.test');
        $this->saveOffer(['notify_buyers' => true]);

        Bus::assertDispatchedTimes(AnnounceOffer::class, 1);
        Bus::assertDispatched(AnnounceOffer::class, fn (AnnounceOffer $job) => $job->queue === 'bulk');
        $this->assertSame([], $this->notified('New offer'));
    }

    public function test_an_offer_with_the_switch_off_is_silent(): void
    {
        $this->as('admin@lumiere.test');
        $this->saveOffer([]);
        $this->saveOffer(['notify_buyers' => false]);
        $this->artisan('offers:notify-buyers')->assertSuccessful();

        $this->assertSame([], $this->notified('New offer'));
        $this->assertNull(Offer::latest('id')->first()->notified_at);
    }

    public function test_a_scheduled_offer_waits_for_nine_in_the_morning_of_its_first_day(): void
    {
        Settings::set('store', ['timezone' => 'America/Chicago']);
        $this->travelTo('2026-12-21 18:00:00');
        $this->as('admin@lumiere.test');
        $this->saveOffer(['notify_buyers' => true, 'starts_at' => '2026-12-24'])
            ->assertJsonPath('toast.message', fn (string $m) => str_ends_with($m, 'Buyers are notified on Dec 24 at 9 AM.'));

        foreach (['2026-12-23 15:00:00', '2026-12-24 06:15:00', '2026-12-24 14:45:00'] as $early) {
            $this->travelTo($early);
            $this->artisan('offers:notify-buyers')->assertSuccessful();
            $this->assertSame([], $this->notified('New offer'), $early);
        }

        $this->travelTo('2026-12-24 15:00:00'); // 9:00 in Chicago
        $this->artisan('offers:notify-buyers')->assertSuccessful();
        $this->artisan('offers:notify-buyers')->assertSuccessful();
        $this->assertCount(1, Notification::sent($this->user('buyer@lumiere.test'), PushAlert::class));
    }

    public function test_a_paused_offer_notifies_when_it_is_turned_on(): void
    {
        $offer = Offer::create([
            'name' => 'Waiting', 'type' => OfferType::Percent, 'value' => 1000, 'target_type' => OfferTarget::Category, 'unit_scope' => OfferUnitScope::Any,
            'show_on_sales' => false, 'mention_in_top_bar' => false, 'notify_buyers' => true, 'paused_at' => now(),
        ]);
        $offer->targets()->create(['target_id' => Category::value('id')]);

        $this->travelTo('2026-12-21 18:00:00');
        $this->artisan('offers:notify-buyers')->assertSuccessful();
        $this->assertSame([], $this->notified('New offer'));

        $this->as('admin@lumiere.test')->postJson("/api/admin/offers/{$offer->id}/toggle")->assertOk();
        $alert = Notification::sent($this->user('buyer@lumiere.test'), PushAlert::class)->sole();
        $this->assertSame('/catalog', $alert->url, 'it is hidden from the Sales page');
    }

    // ---------------------------------------------------------------------------------

    private function as(string $email): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->user($email));
    }

    /** @return list<string> Who got a notification with this title. */
    private function notified(string $title): array
    {
        return User::orderBy('email')->get()
            ->filter(fn (User $u) => Notification::sent($u, PushAlert::class, fn (PushAlert $a) => str_starts_with($a->title, $title))->isNotEmpty())
            ->pluck('email')->values()->all();
    }

    private function place(string $method): Order
    {
        $buyer = $this->user('buyer@lumiere.test');
        if ($method === 'check') {
            // The photo of the check has its own tests (CheckPaymentTest).
            $input = ['check_photo' => UploadedFile::fake()->image('check.jpg', 1200, 550)];
        }
        $this->as('buyer@lumiere.test')->post('/api/checkout', [
            'address_id' => $buyer->company->addresses()->first()->id, 'shipping_method' => 'ground', 'payment_method' => $method, ...($input ?? []),
        ], ['Accept' => 'application/json'])->assertOk();

        return Order::where('company_id', $buyer->company_id)->latest('id')->firstOrFail();
    }

    private function subscribe(string $endpoint): TestResponse
    {
        return $this->postJson('/api/push-subscription', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'key', 'auth' => 'token']]);
    }

    private function useReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'app-key',
            'broadcasting.connections.reverb.secret' => 'app-secret', 'broadcasting.connections.reverb.app_id' => 'app-id',
        ]);
        require base_path('routes/channels.php');
    }

    private function listen(string $channel): TestResponse
    {
        return $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$channel]);
    }

    /** @param array<string, mixed> $input */
    private function saveOffer(array $input, ?Offer $offer = null): TestResponse
    {
        return $this->json($offer ? 'PUT' : 'POST', '/api/admin/offers'.($offer ? '/'.$offer->id : ''), [
            'name' => 'Secret plan', 'type' => 'percent', 'value' => '15', 'target_type' => 'category',
            'target_ids' => [Category::orderBy('id')->value('id')], 'unit_scope' => 'any', 'show_on_sales' => true, ...$input,
        ])->assertOk();
    }
}
