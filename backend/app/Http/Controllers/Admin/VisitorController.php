<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountApplication;
use App\Models\Order;
use App\Services\Visits;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Visitors of the site per month, for the super admin. */
class VisitorController extends Controller
{
    public function __invoke(Request $request, Visits $visits): JsonResponse
    {
        $since = $visits->since();
        $period = $this->queryText($request, 'period', '7');
        $period = in_array($period, ['30', 'year'], true) ? $period : '7';
        $today = BusinessCalendar::local(now())->startOfDay();
        $from = $period === 'year' ? $today->startOfYear() : $today->subDays((int) $period - 1);
        // The days before, as many as these. Only when people were counted on all of them.
        $before = $from->subDays((int) $from->diffInDays($today) + 1);
        $start = $from->utc();

        return $this->page([
            'period' => $period,
            'people' => $visits->between($from->toDateString(), $today->toDateString()),
            'before' => $since !== null && $since <= $before->toDateString() ? $visits->between($before->toDateString(), $from->subDay()->toDateString())['total'] : null,
            'applications' => AccountApplication::where('submitted_at', '>=', $start)->count(),
            'orders' => Order::where('placed_at', '>=', $start)->count(),
            'today' => $visits->today(),
            'months' => array_map(
                fn (array $m) => ['label' => CarbonImmutable::parse($m['month'].'-01')->format('F Y')] + $m,
                $visits->months(),
            ),
            'since' => $since ? CarbonImmutable::parse($since)->format('F j, Y') : null,
            'timezone' => BusinessCalendar::timezone(),
        ]);
    }
}
