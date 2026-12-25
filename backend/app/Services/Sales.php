<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\OrderLine;
use App\Models\Payment;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The money that came in (docs/05 §9): card payments once Stripe charged them, Zelle and checks once an admin
 * confirmed them, on that day. Refunds are taken off; a cancelled order is no sale, its money goes back.
 */
final class Sales
{
    /**
     * Today, this month, last month and this year, each next to the whole period before it, also while the
     * current one is still running.
     *
     * @return list<array{label: string, amount: string, orders: int, change: array{percent: float, against: string}}>
     */
    public function summary(): array
    {
        $day = BusinessCalendar::local(now())->startOfDay();
        $month = $day->startOfMonth();
        $lastMonth = $month->subMonth();
        $monthBefore = $lastMonth->subMonth();
        $year = $day->startOfYear();
        $lastYear = $year->subYear();

        return [
            $this->compare('Today', [$day, $day->addDay()], [$day->subDay(), $day], 'yesterday'),
            $this->compare('This month · '.$month->format('F Y'), [$month, $month->addMonth()], [$lastMonth, $month], $lastMonth->format('F')),
            $this->compare('Last month · '.$lastMonth->format('F Y'), [$lastMonth, $month], [$monthBefore, $lastMonth], $monthBefore->format('F')),
            $this->compare('This year · '.$year->year, [$year, $year->addYear()], [$lastYear, $year], (string) $lastYear->year),
        ];
    }

    /**
     * The last seven days, today included, and how they compare with the seven days before.
     *
     * @return array{amount: string, change: float, days: list<array{day: string, date: string, cents: int, amount: string}>}
     */
    public function week(): array
    {
        $today = BusinessCalendar::local(now())->startOfDay();
        $first = $today->subDays(6);
        $before = $this->cents($first->subDays(7), $first);

        $days = [];
        for ($day = $first; $day->lte($today); $day = $day->addDay()) {
            $cents = $this->cents($day, $day->addDay());
            $days[] = ['day' => $day->format('D'), 'date' => $day->format('M j'), 'cents' => $cents, 'amount' => Money::format($cents)];
        }
        $total = array_sum(array_column($days, 'cents'));

        return [
            'amount' => Money::format($total),
            'change' => $before > 0 ? round(($total - $before) / $before * 100, 1) : 0.0,
            'days' => $days,
        ];
    }

    /**
     * What brought in the most in the last seven days.
     *
     * @return list<array{name: string, image: string|null, amount: string}>
     */
    public function best(int $limit = 4): array
    {
        $today = BusinessCalendar::local(now())->startOfDay();
        $orders = $this->paid($today->subDays(6), $today->addDay())->pluck('order_id');

        // The same product by the bottle and by the carton are two different sales.
        $groups = OrderLine::query()->with('items')->whereIn('order_id', $orders)->whereNotNull('product_id')->get()
            ->groupBy(fn (OrderLine $l) => $l->product_id.'|'.$l->word())
            ->sortByDesc(fn ($lines) => $lines->sum('line_total_cents'))->take($limit);

        $best = [];
        foreach ($groups as $lines) {
            $line = $lines->firstOrFail();
            $best[] = [
                'name' => $line->product_name,
                'image' => $line->imageUrl(),
                'amount' => Words::count((int) $lines->sum(fn (OrderLine $l) => intdiv($l->quantity, $l->lot())), $line->word()),
            ];
        }

        return $best;
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     * @param  array{CarbonImmutable, CarbonImmutable}  $before
     * @return array{label: string, amount: string, orders: int, change: array{percent: float, against: string}}
     */
    private function compare(string $label, array $period, array $before, string $against): array
    {
        $cents = $this->cents(...$period);
        $earlier = $this->cents(...$before);

        return [
            'label' => $label,
            'amount' => Money::format($cents),
            'orders' => $this->paid(...$period)->count(),
            // Without earlier sales there is no percentage: the owner wants to see 0 then.
            'change' => ['percent' => $earlier > 0 ? round(($cents - $earlier) / $earlier * 100, 1) : 0.0, 'against' => $against],
        ];
    }

    private function cents(CarbonImmutable $from, CarbonImmutable $until): int
    {
        return (int) $this->paid($from, $until)->sum('amount_cents') - (int) $this->paid($from, $until)->sum('refunded_cents');
    }

    /** @return Builder<Payment> */
    private function paid(CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        return Payment::query()->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Cleared])
            // Not "has an order that is not cancelled": the database would then start with every order there is.
            ->whereDoesntHave('order', fn ($q) => $q->where('status', OrderStatus::Cancelled))
            ->where('confirmed_at', '>=', $from->utc())
            ->where('confirmed_at', '<', $until->utc());
    }
}
