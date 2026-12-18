<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Paying by check: the store uploads a photo, nothing is mailed (docs/05 §8.2). */
class CheckPaymentTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->buyer = $this->user('buyer@lumiere.test');
        $this->admin = $this->user('admin@lumiere.test');
    }

    public function test_a_check_order_goes_from_photo_to_deposited_to_cleared(): void
    {
        $order = $this->placeCheckOrder();
        $payment = $order->payment;
        $this->assertSame(PaymentStatus::Waiting, $payment->status);
        Storage::disk('local')->assertExists($payment->check_photo);

        $this->getJson("/api/orders/{$order->number}/placed")->assertOk()
            ->assertJsonPath('pay', null)
            ->assertJsonPath('doneLine', fn (string $line) => str_contains($line, 'photo of your check'));
        Notification::assertSentTo($this->buyer, Notice::class, fn (Notice $n) => str_contains(implode(' ', $n->lines), 'nothing to mail'));

        $this->as($this->admin);
        $row = collect($this->getJson('/api/admin/payments')->assertOk()->json('open'))->firstWhere('number', $order->number);
        $this->assertSame(['Photo received', 'Mark deposited', true], [$row['stage'], $row['label'], $row['needsRef']]);
        $this->get($row['photo'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // The check number is read from the photo.
        $this->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'waiting'])->assertJsonPath('toast.type', 'error');
        $this->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'waiting', 'reference' => '1042'])->assertOk();
        $this->assertSame(PaymentStatus::Received, $payment->fresh()->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status, 'it ships only once the check clears');

        $this->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'received'])->assertOk();
        $this->assertSame(PaymentStatus::Cleared, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_checkout_needs_the_photo_only_for_checks(): void
    {
        $this->checkout(['payment_method' => 'check'])
            ->assertUnprocessable()->assertJsonPath('errors.check_photo.0', 'Add a photo of your check.');
        $this->checkout(['payment_method' => 'check', 'check_photo' => UploadedFile::fake()->create('check.pdf', 50, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('check_photo');
        $this->checkout(['payment_method' => 'check', 'check_photo' => UploadedFile::fake()->image('check.jpg')->size(11000)])
            ->assertUnprocessable()->assertJsonPath('errors.check_photo.0', 'The check photo must be 10 MB or smaller.');
        $this->assertGreaterThan(0, $this->buyer->cart->lines()->count(), 'the cart is kept');

        $this->checkout(['payment_method' => 'zelle'])->assertOk();
    }

    public function test_the_buyer_can_replace_the_photo_until_the_check_is_deposited(): void
    {
        $order = $this->placeCheckOrder();
        $first = $order->payment->check_photo;

        $this->replace($order)->assertOk();
        $second = $order->payment->fresh()->check_photo;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        $this->getJson("/api/account/orders/{$order->number}")->assertJsonPath('pay.canUploadCheck', true);

        $order->payment->update(['status' => PaymentStatus::Received]);
        $this->replace($order)->assertUnprocessable()->assertJsonPath('message', 'This check is already deposited, so its photo cannot be changed.');
        $this->assertSame($second, $order->payment->fresh()->check_photo);
        $this->getJson("/api/account/orders/{$order->number}")->assertJsonPath('pay.canUploadCheck', false);
    }

    public function test_only_the_store_and_full_admins_see_the_photo(): void
    {
        $order = $this->placeCheckOrder();
        $url = $order->payment->checkPhotoUrl();
        $this->get($url)->assertOk();

        $this->as($this->user('warehouse@lumiere.test'));
        $this->get($url)->assertForbidden();
        $this->getJson('/api/admin/orders?selected='.$order->number)->assertJsonPath('selected.checkPhoto', null);

        $other = User::whereNotNull('company_id')->where('company_id', '!=', $this->buyer->company_id)->get()->first(fn (User $u) => $u->canOrder());
        $this->as($other);
        $this->get($url)->assertForbidden();
        $this->replace($order)->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertRedirect();
    }

    public function test_orders_placed_before_photos_can_still_be_paid(): void
    {
        $order = Order::where('number', 'LW-10479')->firstOrFail();
        $this->assertNull($order->payment->check_photo);

        $this->as($order->company->owner);
        $this->getJson("/api/account/orders/{$order->number}")
            ->assertJsonPath('pay.canUploadCheck', true)
            ->assertJsonPath('pay.text', fn (string $text) => str_contains($text, 'upload a photo'));
        $this->replace($order)->assertOk();
        $this->assertNotNull($order->payment->fresh()->check_photo);
    }

    private function as(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user);
    }

    /** @param array<string, mixed> $input */
    private function checkout(array $input): TestResponse
    {
        return $this->actingAs($this->buyer)->post('/api/checkout', [
            'address_id' => $this->buyer->company->addresses()->first()->id, 'shipping_method' => 'ground', ...$input,
        ], ['Accept' => 'application/json']);
    }

    private function placeCheckOrder(): Order
    {
        $this->checkout(['payment_method' => 'check', 'check_photo' => UploadedFile::fake()->image('check.jpg', 1200, 550)])
            ->assertOk()
            ->assertJsonPath('redirect', fn (string $path) => str_ends_with($path, '/placed'))
            ->assertJsonPath('cartCount', 0);

        return Order::where('company_id', $this->buyer->company_id)->latest('id')->firstOrFail();
    }

    private function replace(Order $order): TestResponse
    {
        return $this->post("/api/account/orders/{$order->number}/check-photo", ['check_photo' => UploadedFile::fake()->image('again.png')], ['Accept' => 'application/json']);
    }
}
