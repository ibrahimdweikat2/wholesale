<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Account\OrderController as BuyerOrderController;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\User;
use App\Services\CardPayments;
use App\Services\OrderWorkflow;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Stripe\Exception\ApiErrorException;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $this->queryText($request, 'status', 'all');
        $q = $this->queryText($request, 'q');
        $statuses = ['await' => OrderStatus::AwaitingPayment, 'paid' => OrderStatus::Paid, 'packing' => OrderStatus::Packing, 'shipped' => OrderStatus::Shipped, 'delivered' => OrderStatus::Delivered, 'cancelled' => OrderStatus::Cancelled];

        $orders = Order::with('company')
            ->when(isset($statuses[$status]), fn ($query) => $query->where('status', $statuses[$status]))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', '%'.$q.'%')
                ->orWhereHas('company', fn ($c) => $c->where('display_name', 'like', '%'.$q.'%'))))
            ->latest('placed_at')->paginate(25)->withQueryString();

        $counts = Order::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $selectedNumber = $this->queryText($request, 'selected', (string) $orders->first()?->number);
        $selected = $selectedNumber !== '' ? Order::with(['company', 'lines.items', 'events.actor', 'payment'])->where('number', $selectedNumber)->first() : null;

        /** @var User $user */
        $user = $request->user();

        return $this->page([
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
            'pagination' => ['prev' => spa_path($orders->previousPageUrl()), 'next' => spa_path($orders->nextPageUrl()), 'total' => $orders->total()],
            'selected' => $selected ? BuyerOrderController::presentDetail($selected) + [
                'next' => $selected->status === OrderStatus::AwaitingPayment
                    ? ($user->isFullAdmin() && $selected->payment_method->isOffline() ? 'Mark as paid' : null)
                    : $selected->status->nextActionLabel($selected->isPickup()),
                'needsTracking' => $selected->status === OrderStatus::Packing && ! $selected->isPickup(),
                'canCancel' => $user->isFullAdmin() && in_array($selected->status, [OrderStatus::AwaitingPayment, OrderStatus::Paid, OrderStatus::Packing], true),
                'canExtendHold' => $user->isFullAdmin() && $selected->status === OrderStatus::AwaitingPayment && $selected->payment_method->isOffline(),
                'paymentRef' => $selected->payment?->reference,
                'checkPhoto' => $user->isFullAdmin() ? $selected->payment?->checkPhotoUrl() : null,
                // Staff only: the notes are ours (bank references, stock, refunds to make).
                'events' => $selected->events->map(fn (OrderEvent $e) => [
                    'to' => OrderStatus::from($e->to_status)->adminLabel(),
                    'at' => $e->created_at->setTimezone(BusinessCalendar::timezone())->format('M j, g:i A'),
                    'note' => $this->note($e, $user),
                ]),
            ] : null,
        ]);
    }

    /** "Marked paid by Sam". The name of a super admin is only for super admins (ADR-032). */
    private function note(OrderEvent $event, User $reader): ?string
    {
        if (! $reader->isSuperAdmin() && $event->actor?->isSuperAdmin() && str_starts_with((string) $event->note, 'Marked paid by ')) {
            return 'Marked paid';
        }

        return $event->note;
    }

    /** The next step of an order. "expected_status" is the status on the admin's screen: a stale or repeated click changes nothing. */
    public function transition(Request $request, Order $order, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'expected_status' => ['required', Rule::enum(OrderStatus::class)],
            'carrier' => ['nullable', 'string', 'max:60'],
            'tracking' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $expected = OrderStatus::from($data['expected_status']);
            if ($expected === OrderStatus::AwaitingPayment) {
                abort_unless($request->user()->isFullAdmin(), 403);
                $workflow->settleOffline($order, $request->user());
            } else {
                $workflow->advance($order, $request->user(), $data['carrier'] ?? null, $data['tracking'] ?? null, $expected);
            }
            $this->toast($order->number.' is now '.mb_strtolower($order->fresh()->status->adminLabel()).'.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function cancel(Request $request, Order $order, OrderWorkflow $workflow, CardPayments $cards): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        try {
            if ($order->payment_method === PaymentMethod::Card && $order->status === OrderStatus::AwaitingPayment) {
                if (! $cards->cancelUnpaid($order, $request->user(), $data['reason'])) {
                    $this->toast('The card payment for '.$order->number.' just went through, so the order was not cancelled.', 'warning');

                    return $this->done();
                }
            } else {
                $workflow->cancel($order, $request->user(), $data['reason']);
            }
            $this->toast($order->number.' was cancelled. Stock was released.'.($order->payment_method->value === 'card' && $order->paid_at ? ' Refund the card in Stripe.' : ''));
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        } catch (ApiErrorException $e) {
            report($e);
            $this->toast('Stripe did not answer, so '.$order->number.' was not cancelled. Try again in a minute.', 'error');
        }

        return $this->done();
    }

    public function extendHold(Request $request, Order $order, OrderWorkflow $workflow): JsonResponse
    {
        try {
            $workflow->extendHold($order, $request->user());
            $this->toast('Stock hold extended for '.$order->number.'.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }

    public function packingSlip(Order $order): Response
    {
        $order->load(['company', 'lines.items']);

        return Pdf::loadView('pdf.packing-slip', ['order' => $order])->stream('packing-slip-'.$order->number.'.pdf');
    }
}
