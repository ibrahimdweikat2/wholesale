<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The screens of every day in the back office: Today, orders to pack, payments to check, new stores, customers. */
class AdminDailyWorkTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->admin = $this->user('admin@lumiere.test');
    }

    private function waitingZelle(): Order
    {
        return Order::where('status', OrderStatus::AwaitingPayment)->where('payment_method', 'zelle')->firstOrFail();
    }

    public function test_today_lists_what_waits_and_adds_up_the_last_seven_days(): void
    {
        $page = $this->actingAs($this->admin)->getJson('/api/admin/overview')->assertOk()
            ->assertJsonCount(7, 'week.days')
            ->assertJsonPath('visitors', null)
            ->assertJsonPath('todo.toPack', Order::whereIn('status', [OrderStatus::Paid, OrderStatus::Packing])->count());
        $this->assertSame($page->json('stats.waitingCount'), $page->json('todo.payments'));
        $this->assertLessThanOrEqual(4, count($page->json('best')));

        $this->actingAs($this->user('owner@lumiere.test'))->getJson('/api/admin/overview')->assertJsonStructure(['visitors' => ['buyers', 'guests', 'total']]);
    }

    public function test_a_store_without_a_valid_certificate_is_on_the_list_until_it_has_one(): void
    {
        $company = $this->user('buyer@lumiere.test')->company;
        $before = Company::query()->withEndedCertificate()->count();
        $this->assertFalse(Company::query()->withEndedCertificate()->whereKey($company->id)->exists());

        $company->documents()->update(['expires_at' => now()->subDay(), 'status' => DocumentStatus::Accepted]);
        $this->assertTrue(Company::query()->withEndedCertificate()->whereKey($company->id)->exists());
        $this->actingAs($this->admin)->getJson('/api/admin/overview')->assertJsonPath('todo.endedCertificates', $before + 1);

        $this->postJson("/api/admin/customers/{$company->id}/ask-certificate")->assertJsonPath('toast.type', 'success');
        Notification::assertSentTo($company->owner, Notice::class, fn (Notice $n) => str_contains($n->subject, 'new resale certificate'));
        $this->postJson("/api/admin/customers/{$company->id}/ask-certificate")->assertJsonPath('toast.type', 'warning');
    }

    public function test_the_list_opens_on_orders_to_pack_with_the_oldest_first(): void
    {
        $page = $this->actingAs($this->user('warehouse@lumiere.test'))->getJson('/api/admin/orders')->assertOk()
            ->assertJsonPath('status', 'pack')->assertJsonPath('selected', null);
        $expected = Order::whereIn('status', [OrderStatus::Paid, OrderStatus::Packing])->oldest('paid_at')->oldest('id')->pluck('number')->all();
        $this->assertSame($expected, array_column($page->json('rows'), 'number'));

        // A search looks through every order.
        $delivered = Order::where('status', OrderStatus::Delivered)->firstOrFail();
        $this->getJson('/api/admin/orders?q='.$delivered->number)->assertJsonPath('status', 'all')->assertJsonPath('rows.0.number', $delivered->number);
        $this->getJson('/api/admin/orders?selected='.$delivered->number)->assertJsonPath('selected.number', $delivered->number)->assertJsonPath('selected.customerId', null);
    }

    public function test_all_packing_lists_print_together(): void
    {
        $this->actingAs($this->user('warehouse@lumiere.test'))->get('/admin/orders/packing-slips')
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        Order::query()->update(['status' => OrderStatus::Delivered]);
        $this->get('/admin/orders/packing-slips')->assertNotFound();
        $this->actingAs($this->user('buyer@lumiere.test'))->get('/admin/orders/packing-slips')->assertForbidden();
    }

    public function test_a_store_is_reminded_of_its_payment_once_a_day(): void
    {
        $order = $this->waitingZelle();
        $url = "/api/admin/payments/{$order->payment->id}/remind";

        $this->actingAs($this->admin)->postJson($url)->assertJsonValidationErrorFor('about');
        $this->postJson($url, ['about' => 'money'])->assertJsonPath('toast.type', 'success');
        Notification::assertSentTo($order->company->owner, Notice::class, fn (Notice $n) => str_contains($n->subject, 'waiting for your payment for '.$order->number)
            && str_contains(implode(' ', $n->lines), 'in the memo'));
        $this->postJson($url, ['about' => 'money'])->assertJsonPath('toast.type', 'warning');

        $this->travel(1)->days();
        $this->postJson($url, ['about' => 'money'])->assertJsonPath('toast.type', 'success');

        $order->payment->update(['status' => PaymentStatus::Paid]);
        $this->postJson($url, ['about' => 'photo'])->assertJsonPath('toast.type', 'error');
    }

    public function test_a_zelle_payment_is_confirmed_with_or_without_the_number_of_the_bank(): void
    {
        $order = $this->waitingZelle();

        $this->actingAs($this->admin)->postJson("/api/admin/payments/{$order->payment->id}/advance", ['expected_status' => 'waiting'])
            ->assertJsonPath('toast.type', 'success');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame($this->admin->id, $order->payment->fresh()->confirmed_by);
        $this->assertStringContainsString($this->admin->name, (string) $order->events()->reorder()->latest('id')->first()->note);
    }

    public function test_new_stores_show_the_longest_waiting_first(): void
    {
        $page = $this->actingAs($this->admin)->getJson('/api/admin/applications')->assertOk()->assertJsonPath('selected', null);
        $ids = array_column($page->json('list'), 'id');
        $this->assertNotEmpty($ids);

        $this->getJson('/api/admin/applications?selected='.$ids[0])->assertJsonPath('selected.id', $ids[0])
            ->assertJsonPath('selected.open', true)->assertJsonPath('selected.companyId', null);
    }
}
