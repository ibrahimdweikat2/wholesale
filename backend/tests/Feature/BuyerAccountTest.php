<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Notice;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** What a store does by itself in its account: cancel an unpaid order, invite people with their rights. */
class BuyerAccountTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->buyer = $this->user('buyer@lumiere.test');
    }

    private function waitingOrder(): Order
    {
        return Order::where('company_id', $this->buyer->company_id)->where('status', OrderStatus::AwaitingPayment)
            ->where('payment_method', 'zelle')->firstOrFail();
    }

    public function test_a_store_cancels_an_order_it_did_not_pay(): void
    {
        $order = $this->waitingOrder();

        $this->actingAs($this->user('glow@lumiere.test'))->postJson("/api/account/orders/{$order->number}/cancel")->assertNotFound();

        $this->actingAs($this->buyer)->getJson("/api/account/orders/{$order->number}")->assertOk()->assertJsonPath('canCancel', true);
        $this->postJson("/api/account/orders/{$order->number}/cancel")->assertOk()->assertJsonPath('toast.type', 'success');

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(PaymentStatus::Failed, $order->payment->status);
        $this->assertSame($this->buyer->id, $order->events()->reorder()->latest('id')->first()->actor_id);
        $this->getJson("/api/account/orders/{$order->number}")->assertJsonPath('canCancel', false)->assertJsonPath('pay', null);
    }

    public function test_the_team_gets_one_email_when_a_store_says_it_paid(): void
    {
        Notification::fake();
        $order = $this->waitingOrder();
        $admin = $this->user('admin@lumiere.test');
        $this->actingAs($this->buyer)->postJson("/api/account/orders/{$order->number}/sent")->assertOk();
        $this->postJson("/api/account/orders/{$order->number}/sent")->assertOk();

        Notification::assertSentToTimes($admin, Notice::class, 1);
        Notification::assertSentTo($admin, Notice::class, fn (Notice $n) => str_contains($n->subject, 'says it sent the money for '.$order->number));
        Notification::assertNotSentTo($this->user('warehouse@lumiere.test'), Notice::class);
        Notification::assertNotSentTo($this->buyer, Notice::class);
    }

    public function test_the_email_about_sent_money_can_be_turned_off(): void
    {
        Notification::fake();
        Settings::set('alerts', ['money_sent' => false]);
        $this->actingAs($this->buyer)->postJson("/api/account/orders/{$this->waitingOrder()->number}/sent")->assertOk();
        Notification::assertNothingSent();
    }

    public function test_an_order_whose_money_is_on_its_way_is_not_cancelled_by_the_store(): void
    {
        $order = $this->waitingOrder();
        $this->actingAs($this->buyer)->getJson('/api/account/orders?status=await')->assertOk()->assertJsonPath('orders.data.0.payNow', true);
        $this->postJson("/api/account/orders/{$order->number}/sent")->assertOk();

        $this->getJson("/api/account/orders/{$order->number}")->assertJsonPath('canCancel', false);
        $this->getJson('/api/account/orders?status=await')->assertJsonPath('orders.data.0.payNow', false);
        $this->postJson("/api/account/orders/{$order->number}/cancel")->assertJsonPath('toast.type', 'error');
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);
    }

    public function test_the_owner_chooses_what_an_invited_person_may_do(): void
    {
        $invite = fn (array $more) => $this->actingAs($this->buyer)->postJson('/api/account/team', ['name' => 'Sam Hill', 'email' => 'sam@example.com'] + $more);

        $invite([])->assertOk();
        $this->assertSame('member', TeamInvitation::where('email', 'sam@example.com')->sole()->company_role->value);

        $invite(['access' => 'admin'])->assertJsonValidationErrorFor('access');
        $invite(['access' => 'owner'])->assertOk();
        $this->assertSame('owner', TeamInvitation::where('email', 'sam@example.com')->sole()->company_role->value, 'only the newest invitation is open');
        $this->getJson('/api/account/team')->assertJsonPath('invites.0.access', 'owner')->assertJsonPath('members.0.owner', true);

        // The first owner stays the person we write to.
        User::factory()->create(['company_id' => $this->buyer->company_id, 'company_role' => 'owner']);
        $this->assertSame($this->buyer->id, $this->buyer->company->owner()->first()->id);
    }
}
