<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Sales on the admin overview: money counts once it is confirmed, next to the period before (docs/05 §9). */
class SalesTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private const NONE = ['$0.00', 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        // The paid demo orders are from long ago, so that each test starts at zero.
        Payment::whereNotNull('confirmed_at')->update(['confirmed_at' => '2020-06-01 12:00:00']);
        Settings::set('store', ['timezone' => 'America/Chicago']);
        $this->travelTo('2026-12-19 18:00:00'); // noon in Chicago
        $this->actingAs($this->user('admin@lumiere.test'));
    }

    /** @return list<array{string, int}> Amount and orders of today, this month, last month and this year. */
    private function sales(): array
    {
        return array_map(
            fn (array $s) => [$s['amount'], $s['orders']],
            $this->getJson('/api/admin/overview')->assertOk()->json('sales'),
        );
    }

    /** @return list<array{float|int, string}> The change of today, this month, last month and this year, and what it is compared with. */
    private function changes(): array
    {
        return array_map(
            fn (array $s) => [$s['change']['percent'], $s['change']['against']],
            $this->getJson('/api/admin/overview')->assertOk()->json('sales'),
        );
    }

    /** @param array<string, int> $payments Amount in cents by the moment (UTC) it was confirmed. */
    private function confirmed(array $payments): void
    {
        $rows = Payment::whereRelation('order', 'status', '!=', OrderStatus::Cancelled)->take(count($payments))->get();
        $this->assertCount(count($payments), $rows);
        foreach (array_keys($payments) as $i => $at) {
            $rows[$i]->update(['status' => PaymentStatus::Paid, 'confirmed_at' => $at, 'amount_cents' => $payments[$at], 'refunded_cents' => 0]);
        }
    }

    private function order(string $number): Order
    {
        return Order::where('number', $number)->firstOrFail();
    }

    public function test_admins_and_the_super_admin_see_the_sales(): void
    {
        foreach (['admin@lumiere.test', 'owner@lumiere.test'] as $email) {
            $this->actingAs($this->user($email));
            $sales = $this->getJson('/api/admin/overview')->assertOk()->json('sales');
            $this->assertSame(['Today', 'This month · December 2026', 'Last month · November 2026', 'This year · 2026'], array_column($sales, 'label'));
        }

        $this->actingAs($this->user('warehouse@lumiere.test'));
        $this->getJson('/api/admin/overview')->assertForbidden();
    }

    public function test_a_zelle_order_counts_on_the_day_the_admin_confirms_it(): void
    {
        $order = $this->order('LW-10482');
        $this->assertSame([self::NONE, self::NONE, self::NONE, self::NONE], $this->sales());

        $this->travelTo('2027-01-04 18:00:00');
        $this->postJson("/api/admin/payments/{$order->payment->id}/advance", ['expected_status' => 'waiting', 'reference' => 'ZL-1'])->assertOk();

        $paid = ['$312.04', 1];
        $this->assertSame([$paid, $paid, self::NONE, $paid], $this->sales());
    }

    public function test_a_check_counts_once_it_is_cleared_not_when_it_is_deposited(): void
    {
        $payment = $this->order('LW-10479')->payment;

        $this->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'waiting', 'reference' => '1042'])->assertOk();
        $this->assertSame(PaymentStatus::Received, $payment->fresh()->status);
        $this->assertSame([self::NONE, self::NONE, self::NONE, self::NONE], $this->sales());

        $this->postJson("/api/admin/payments/{$payment->id}/advance", ['expected_status' => 'received'])->assertOk();
        $this->assertSame([Money::format($payment->amount_cents), 1], $this->sales()[0]);
    }

    public function test_the_mark_as_paid_button_of_the_overview_counts_too(): void
    {
        $this->postJson('/api/admin/orders/LW-10482/transition', ['expected_status' => 'awaiting_payment'])->assertOk();

        $this->assertSame(['$312.04', 1], $this->sales()[0]);
    }

    public function test_refunds_are_taken_off(): void
    {
        $payment = Payment::where('method', PaymentMethod::Card)->where('status', PaymentStatus::Paid)->firstOrFail();
        $payment->update(['confirmed_at' => now(), 'amount_cents' => 50000]);
        $this->assertSame(['$500.00', 1], $this->sales()[0]);

        $payment->update(['refunded_cents' => 12000]);
        $this->assertSame(['$380.00', 1], $this->sales()[0]);

        $payment->update(['refunded_cents' => 50000, 'status' => PaymentStatus::Refunded]);
        $this->assertSame(self::NONE, $this->sales()[0]);
    }

    public function test_a_paid_order_that_is_cancelled_is_no_sale(): void
    {
        $this->postJson('/api/admin/orders/LW-10482/transition', ['expected_status' => 'awaiting_payment'])->assertOk();
        $this->postJson('/api/admin/orders/LW-10482/cancel', ['reason' => 'Store asked'])->assertOk();

        $this->assertSame(OrderStatus::Cancelled, $this->order('LW-10482')->status);
        $this->assertSame([self::NONE, self::NONE, self::NONE, self::NONE], $this->sales());
    }

    public function test_periods_follow_the_time_zone_of_the_store(): void
    {
        $this->confirmed([
            '2026-12-19 06:00:00' => 100, // midnight in Chicago: today
            '2026-12-19 05:59:59' => 1000, // yesterday
            '2026-12-01 05:59:59' => 10000, // the last second of November
            '2026-11-01 05:00:00' => 100000, // the first second of November (still summer time)
            '2026-11-01 04:59:59' => 1000000, // October
            '2026-01-01 05:59:59' => 10000000, // last year
        ]);

        $this->assertSame([['$1.00', 1], ['$11.00', 2], ['$1,100.00', 2], ['$11,111.00', 5]], $this->sales());

        // In January the last month belongs to the year before. On the 31st, "last month" is not skipped.
        $this->travelTo('2027-01-31 18:00:00');
        $this->assertSame([self::NONE, self::NONE, ['$11.00', 2], self::NONE], $this->sales());
    }

    public function test_each_period_is_compared_with_the_whole_one_before(): void
    {
        $this->confirmed([
            '2026-12-19 15:00:00' => 15000, // today
            '2026-12-18 15:00:00' => 10000, // yesterday
            '2026-12-18 23:00:00' => 5000, // yesterday, later than it is now: counts too
            '2026-11-10 12:00:00' => 60000,
            '2026-11-25 12:00:00' => 20000, // after the 19th: counts too
            '2026-10-05 12:00:00' => 100000,
            '2025-06-01 12:00:00' => 400000,
            '2025-12-28 12:00:00' => 900000, // after December 19: counts too
        ]);

        $this->assertSame([
            [0, 'yesterday'], // 150 after 150
            [-62.5, 'November'], // 300 after 800
            [-20, 'October'], // 800 after 1000
            [-83.8, '2025'], // 2100 after 13000
        ], $this->changes());
    }

    public function test_without_earlier_sales_the_change_is_zero(): void
    {
        $this->confirmed(['2026-12-19 15:00:00' => 15000]);

        $this->assertSame([0, 0, 0, 0], array_column($this->changes(), 0));
    }

    public function test_comparing_at_the_edges_of_months_and_years(): void
    {
        // On the 31st the month before is February, not the beginning of March.
        $this->confirmed(['2027-02-28 23:00:00' => 10000, '2027-03-02 12:00:00' => 20000]);
        $this->travelTo('2027-03-31 14:00:00');
        $this->assertSame([100, 'February'], $this->changes()[1]);

        $this->travelTo('2027-01-01 18:00:00');
        $this->assertSame(['yesterday', 'December', 'November', '2026'], array_column($this->changes(), 1));
    }

    public function test_orders_today_still_counts_unpaid_orders(): void
    {
        // The demo orders are placed around the real date, which can be after the date of this test.
        Order::query()->update(['placed_at' => '2020-06-01 12:00:00']);
        $this->order('LW-10482')->update(['placed_at' => now()]);

        $this->getJson('/api/admin/overview')->assertOk()
            ->assertJsonPath('stats.ordersToday', 1)
            ->assertJsonPath('stats.orderedToday', '$312.04')
            ->assertJsonPath('sales.0.amount', '$0.00');
    }
}
