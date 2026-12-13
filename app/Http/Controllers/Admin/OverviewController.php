<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\AccountApplication;
use App\Models\Order;
use App\Models\Payment;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $tz = BusinessCalendar::timezone();
        $startOfToday = now()->setTimezone($tz)->startOfDay()->utc();
        $today = Order::where('placed_at', '>=', $startOfToday)->where('status', '!=', OrderStatus::Cancelled);

        $waiting = Payment::with('order.company')
            ->whereIn('status', [PaymentStatus::Waiting, PaymentStatus::Mailed, PaymentStatus::Received])
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::AwaitingPayment))
            ->oldest()->get();

        $pending = AccountApplication::with('company')->where('status', ApplicationStatus::Pending)->oldest('submitted_at')->get();
        $packing = Order::with(['company', 'lines'])->whereIn('status', [OrderStatus::Paid, OrderStatus::Packing])->oldest('paid_at')->take(8)->get();

        return Inertia::render('admin/overview', [
            'today' => now()->setTimezone($tz)->format('l, F j'),
            'stats' => [
                'ordersToday' => (clone $today)->count(),
                'salesToday' => Money::format((int) (clone $today)->sum('total_cents')),
                'waitingAmount' => Money::format((int) $waiting->sum('amount_cents')),
                'waitingCount' => $waiting->count(),
                'pendingApps' => $pending->count(),
                'oldestApp' => $pending->first() ? 'Oldest waiting '.max(0, (int) $pending->first()->submitted_at->diffInDays(now())).' days' : 'None waiting',
                'toPack' => Order::whereIn('status', [OrderStatus::Paid, OrderStatus::Packing])->count(),
            ],
            'apps' => $pending->take(4)->map(fn (AccountApplication $a) => [
                'id' => $a->id,
                'initial' => $a->company->initial(),
                'name' => $a->company->display_name,
                'meta' => $a->company->business_type->label().' · '.($a->company->addresses()->where('is_storefront', true)->value('city') ?? '').' · '.($a->company->latestCertificate() ? 'certificate uploaded' : 'certificate missing'),
            ]),
            'payments' => $waiting->take(4)->map(fn (Payment $p) => [
                'id' => $p->id,
                'number' => $p->order->number,
                'amount' => Money::format($p->amount_cents),
                'method' => $p->method->label(),
                'color' => $p->method->color(),
                'who' => $p->order->company->display_name.' · placed '.$p->order->placed_at->diffForHumans(),
            ]),
            'packing' => $packing->map(fn (Order $o) => [
                'number' => $o->number,
                'who' => $o->company->display_name,
                'img' => $o->lines->first()?->imageUrl(),
                'items' => $o->itemsSummary(),
                'ship' => $o->shipping_method->shortLabel(),
                'status' => $o->status->adminLabel(),
                'color' => $o->status->color(),
                'next' => $o->status->nextActionLabel($o->isPickup()),
                'needsTracking' => $o->status === OrderStatus::Packing && ! $o->isPickup(),
            ]),
        ]);
    }
}
