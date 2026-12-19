<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Visits;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/** Visitors of the site per month, for the super admin. */
class VisitorController extends Controller
{
    public function __invoke(Visits $visits): JsonResponse
    {
        $since = $visits->since();

        return $this->page([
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
