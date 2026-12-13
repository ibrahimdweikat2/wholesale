<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Account\OrderController as BuyerOrderController;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Support\Audit;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));
        $statuses = ['await' => OrderStatus::AwaitingPayment, 'paid' => OrderStatus::Paid, 'packing' => OrderStatus::Packing, 'shipped' => OrderStatus::Shipped, 'delivered' => OrderStatus::Delivered, 'cancelled' => OrderStatus::Cancelled];

        $orders = Order::with('company')
            ->when(isset($statuses[$status]), fn ($query) => $query->where('status', $statuses[$status]))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', '%'.$q.'%')
                ->orWhereHas('company', fn ($c) => $c->where('display_name', 'like', '%'.$q.'%'))))
            ->latest('placed_at')->paginate(25)->withQueryString();

        $counts = Order::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $selectedNumber = (string) $request->query('selected', $orders->first()?->number ?? '');
        $selected = $selectedNumber !== '' ? Order::with(['company', 'lines.items', 'events', 'payment'])->where('number', $selectedNumber)->first() : null;

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('admin/orders', [
            'filters' => collect(['all' => 'All', 'await' => 'Awaiting payment', 'paid' => 'To pack', 'packing' => 'Packing', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'])
                ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'count' => $id === 'all' ? (int) $counts->sum() : (int) ($counts[$statuses[$id]->value] ?? 0)])->values(),
            'status' => $status,
            'q' => $q,
            'rows' => collect($orders->items())->map(fn (Order $o) => [
                'number' => $o->number,
                'date' => $o->placed_at->format('M j'),
                'who' => $o->company->display_name,
                'pay' => $o->payment_method->label(),
                'total' => Money::format($o->total_cents),
                'status' => $o->status->adminLabel().($o->hold_expired_at ? ' · hold expired' : ''),
                'color' => $o->hold_expired_at ? '#F9D3DF' : $o->status->color(),
            ]),
            'pagination' => ['prev' => $orders->previousPageUrl(), 'next' => $orders->nextPageUrl(), 'total' => $orders->total()],
            'selected' => $selected ? BuyerOrderController::presentDetail($selected) + [
                'next' => $selected->status === OrderStatus::AwaitingPayment
                    ? ($user->isFullAdmin() && $selected->payment_method->isOffline() ? 'Mark as paid' : null)
                    : $selected->status->nextActionLabel($selected->isPickup()),
                'needsTracking' => $selected->status === OrderStatus::Packing && ! $selected->isPickup(),
                'canCancel' => $user->isFullAdmin() && in_array($selected->status, [OrderStatus::AwaitingPayment, OrderStatus::Paid, OrderStatus::Packing], true),
                'canExtendHold' => $user->isFullAdmin() && $selected->status === OrderStatus::AwaitingPayment && $selected->payment_method->isOffline(),
                'paymentRef' => $selected->payment?->reference,
            ] : null,
        ]);
    }

    public function transition(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'carrier' => ['nullable', 'string', 'max:60'],
            'tracking' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            if ($order->status === OrderStatus::AwaitingPayment) {
                abort_unless($request->user()->isFullAdmin(), 403);
                $this->markPaid($order, $request->user(), $workflow);
            } else {
                $workflow->advance($order, $request->user(), $data['carrier'] ?? null, $data['tracking'] ?? null);
            }
            $this->toast($order->number.' is now '.mb_strtolower($order->fresh()->status->adminLabel()).'.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }

    public function cancel(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        try {
            $workflow->cancel($order, $request->user(), $data['reason']);
            $this->toast($order->number.' was cancelled. Stock was released.'.($order->payment_method->value === 'card' && $order->paid_at ? ' Refund the card in Stripe.' : ''));
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }

    public function extendHold(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        try {
            $workflow->extendHold($order, $request->user());
            $this->toast('Stock hold extended for '.$order->number.'.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }

    public function packingSlip(Order $order): \Illuminate\Http\Response
    {
        $order->load(['company', 'lines.items']);

        return Pdf::loadView('pdf.packing-slip', ['order' => $order])->stream('packing-slip-'.$order->number.'.pdf');
    }

    /** Settle an offline payment in one step (overview / orders shortcut). */
    private function markPaid(Order $order, User $actor, OrderWorkflow $workflow): void
    {
        $payment = $order->payment;
        if ($payment && $payment->method->isOffline()) {
            $payment->update([
                'status' => $payment->method->value === 'check' ? PaymentStatus::Cleared : PaymentStatus::Paid,
                'confirmed_at' => now(),
                'confirmed_by' => $actor->id,
            ]);
            Audit::log('payment.marked_paid', $payment, ['order' => $order->number, 'shortcut' => true]);
        }
        $workflow->markPaid($order, $actor, 'Marked paid by '.$actor->name);
    }
}
