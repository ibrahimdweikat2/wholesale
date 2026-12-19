<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Support\BusinessCalendar;
use App\Support\Money;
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
            ->whereHas('order', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled))
            ->where('confirmed_at', '>=', $from->utc())
            ->where('confirmed_at', '<', $until->utc());
    }
}
