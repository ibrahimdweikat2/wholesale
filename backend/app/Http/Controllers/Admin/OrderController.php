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
    /** One PDF has at most this many orders, so it is ready in a few seconds. */
    private const MAX_LISTS = 50;

    public function index(Request $request): JsonResponse
    {
        $q = $this->queryText($request, 'q');
        // The list opens on the work of the day; a search looks through every order.
        $status = $this->queryText($request, 'status', $q === '' ? 'pack' : 'all');
        $tabs = [
            'pack' => ['To pack', [OrderStatus::Paid, OrderStatus::Packing]],
            'await' => ['Waiting for payment', [OrderStatus::AwaitingPayment]],
            'shipped' => ['On the way', [OrderStatus::Shipped]],
            'delivered' => ['Delivered', [OrderStatus::Delivered]],
            'cancelled' => ['Cancelled', [OrderStatus::Cancelled]],
            'all' => ['All', OrderStatus::cases()],
        ];
        $status = isset($tabs[$status]) ? $status : 'all';

        $orders = Order::with('company')
            ->when($status !== 'all', fn ($query) => $query->whereIn('status', $tabs[$status][1]))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', '%'.$q.'%')
                ->orWhereHas('company', fn ($c) => $c->where('display_name', 'like', '%'.$q.'%'))))
            // The order that waits the longest is packed first.
            ->when($status === 'pack', fn ($query) => $query->oldest('paid_at')->oldest('id'), fn ($query) => $query->latest('placed_at')->latest('id'))
            ->paginate(25)->withQueryString();

        $counts = Order::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $number = $this->queryText($request, 'selected');
        $selected = $number !== '' ? Order::with(['company', 'lines.items', 'events', 'payment'])->where('number', $number)->first() : null;

        /** @var User $user */
        $user = $request->user();

        return $this->page([
            'filters' => collect($tabs)->map(fn (array $tab, string $id) => [
                'id' => $id, 'name' => $tab[0], 'count' => (int) collect($tab[1])->sum(fn (OrderStatus $s) => (int) ($counts[$s->value] ?? 0)),
            ])->values(),
            'status' => $status,
            'q' => $q,
            'rows' => collect($orders->items())->map(fn (Order $o) => [
                'number' => $o->number,
                'date' => BusinessCalendar::local($o->placed_at)->format('M j'),
                'who' => $o->company->display_name,
                'where' => $o->isPickup() ? 'Picks it up' : trim(($o->ship_to['city'] ?? '').', '.($o->ship_to['state'] ?? ''), ', '),
                'pay' => $o->payment_method->label(),
                'total' => Money::format($o->total_cents),
                'state' => $o->status->value,
                'status' => $this->stateWords($o),
                'late' => $o->hold_expired_at !== null,
            ]),
            'pagination' => ['prev' => spa_path($orders->previousPageUrl()), 'next' => spa_path($orders->nextPageUrl()), 'total' => $orders->total()],
            'selected' => $selected ? BuyerOrderController::presentDetail($selected) + [
                'stateWords' => $this->stateWords($selected),
                'recipient' => $selected->ship_to['recipient'] ?? null,
                'customerId' => $user->isFullAdmin() ? $selected->company_id : null,
                'phone' => $selected->company->phone,
                'paidOn' => $selected->paid_at ? BusinessCalendar::local($selected->paid_at)->format('M j') : null,
                'sentOn' => $selected->shipped_at ? BusinessCalendar::local($selected->shipped_at)->format('M j') : null,
                'arrivedOn' => $selected->delivered_at ? BusinessCalendar::local($selected->delivered_at)->format('M j') : null,
                'storeSaidSent' => $selected->payment?->buyer_sent_at ? BusinessCalendar::local($selected->payment->buyer_sent_at)->format('l, F j') : null,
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
                    'note' => $e->note,
                ]),
            ] : null,
        ]);
    }

    /** The next step of an order. "expected_status" is the status on the admin's screen: a stale or repeated click changes nothing. */
    /** The state in the words of the packing list. */
    private function stateWords(Order $order): string
    {
        return match ($order->status) {
            OrderStatus::AwaitingPayment => $order->hold_expired_at ? 'Not paid in time' : 'Waiting for payment',
            OrderStatus::Paid => 'To pack',
            OrderStatus::Packing => 'Packing now',
            OrderStatus::Shipped => $order->isPickup() ? 'Ready to pick up' : 'On the way',
            OrderStatus::Delivered => $order->isPickup() ? 'Picked up' : 'Delivered',
            OrderStatus::Cancelled => 'Cancelled',
        };
    }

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

        return Pdf::loadView('pdf.packing-slip', ['orders' => [$order]])->stream('packing-list-'.$order->number.'.pdf');
    }

    /** The lists of every order that waits to be packed, one page or more for each order. */
    public function packingSlips(): Response
    {
        $orders = Order::with(['company', 'lines.items'])->whereIn('status', [OrderStatus::Paid, OrderStatus::Packing])
            ->oldest('paid_at')->oldest('id')->take(self::MAX_LISTS)->get();
        abort_if($orders->isEmpty(), 404, 'There is no order to pack.');

        return Pdf::loadView('pdf.packing-slip', ['orders' => $orders])->stream('packing-lists.pdf');
    }
}
