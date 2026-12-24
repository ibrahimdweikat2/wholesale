<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\AccountApplication;
use App\Models\Company;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Sales;
use App\Services\Visits;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class OverviewController extends Controller
{
    public function __invoke(Request $request, Sales $sales, Visits $visits): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $now = BusinessCalendar::local(now());
        $today = Order::where('placed_at', '>=', $now->startOfDay()->utc())->where('status', '!=', OrderStatus::Cancelled);

        $waiting = Payment::whereIn('status', [PaymentStatus::Waiting, PaymentStatus::Received])
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::AwaitingPayment));
        $toPack = Order::whereIn('status', [OrderStatus::Paid, OrderStatus::Packing]);
        $pending = AccountApplication::where('status', ApplicationStatus::Pending);
        $low = Product::query()->active()->lowStock();
        $ended = Company::query()->whereIn('status', [CompanyStatus::Approved, CompanyStatus::OnHold])->withEndedCertificate();

        return $this->page([
            'today' => $now->format('l, F j'),
            'sales' => $sales->summary(),
            'week' => $sales->week(),
            'best' => $sales->best(),
            'stats' => [
                'ordersToday' => (clone $today)->count(),
                'orderedToday' => Money::format((int) (clone $today)->sum('total_cents')),
                'waitingAmount' => Money::format((int) (clone $waiting)->sum('amount_cents')),
                'waitingCount' => (clone $waiting)->count(),
            ],
            // Only the super admin sees the visitors.
            'visitors' => $user->isSuperAdmin() ? $visits->today() : null,
            'todo' => [
                'payments' => (clone $waiting)->count(),
                'sent' => (clone $waiting)->whereNotNull('buyer_sent_at')->count(),
                'toPack' => (clone $toPack)->count(),
                'oldestToPack' => $this->since($toPack->min('paid_at'), $now),
                'stores' => (clone $pending)->count(),
                'oldestStore' => $this->since($pending->min('submitted_at'), $now),
                'certificates' => Company::whereIn('status', [CompanyStatus::Approved, CompanyStatus::OnHold])->whereHas('certificatesToReview')->count(),
                'endedCertificates' => (clone $ended)->count(),
                'endedStore' => $ended->first(['id', 'display_name'])?->only(['id', 'display_name']),
                'lowStock' => (clone $low)->count(),
                'lowStockNames' => $low->orderBy('name')->take(3)->pluck('name'),
            ],
        ]);
    }

    /** "today", "yesterday" or "3 days ago"; null when nothing waits. */
    private function since(?string $moment, CarbonImmutable $now): ?string
    {
        if ($moment === null) {
            return null;
        }
        $days = (int) BusinessCalendar::local(Carbon::parse($moment, 'UTC'))->startOfDay()->diffInDays($now->startOfDay());

        return match (true) {
            $days <= 0 => 'today',
            $days === 1 => 'yesterday',
            default => $days.' days ago',
        };
    }
}
