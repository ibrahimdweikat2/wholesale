<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\User;
use App\Notifications\Mailer;
use App\Services\CartService;
use App\Services\CheckPhotos;
use App\Services\OrderWorkflow;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\SessionPayload;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;
        $status = $this->queryText($request, 'status', 'all');

        $all = Order::where('company_id', $company->id)->get(['id', 'status']);
        $buckets = ['await' => [OrderStatus::AwaitingPayment], 'proc' => [OrderStatus::Paid, OrderStatus::Packing], 'ship' => [OrderStatus::Shipped], 'done' => [OrderStatus::Delivered]];

        $orders = Order::where('company_id', $company->id)
            ->when(isset($buckets[$status]), fn ($q) => $q->whereIn('status', $buckets[$status]))
            ->with(['lines', 'payment'])->latest('placed_at')->paginate(15)->withQueryString();

        return $this->page([
            'filters' => collect(['all' => 'All', 'await' => 'Waiting for payment', 'proc' => 'Packing', 'ship' => 'On the way', 'done' => 'Delivered'])
                ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'count' => $id === 'all' ? $all->count() : $all->whereIn('status', $buckets[$id])->count()])->values(),
            'status' => $status,
            'orders' => [
                'data' => collect($orders->items())->map(fn (Order $o) => [
                    'number' => $o->number,
                    'date' => $o->placed_at->setTimezone(BusinessCalendar::timezone())->format('F j, Y'),
                    'thumbs' => $o->lines->take(4)->map(fn (OrderLine $l) => $l->imageUrl())->filter()->values(),
                    'items' => $o->itemsSummary(),
                    'total' => Money::format($o->total_cents),
                    'status' => $o->status->value,
                    'statusLabel' => $o->status->buyerLabel(),
                    'payNow' => $o->waitsForBuyer(),
                ]),
                'prev' => spa_path($orders->previousPageUrl()),
                'next' => spa_path($orders->nextPageUrl()),
            ],
        ]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);
        $order->load(['lines.items', 'payment', 'placedBy']);
        $payments = Settings::group('payments');

        return $this->page([
            'order' => self::presentDetail($order),
            'placedBy' => $order->placedBy?->name,
            'canCancel' => $order->buyerMayCancel(),
            'pay' => $order->status === OrderStatus::AwaitingPayment && $order->payment_method->isOffline() ? [
                'method' => $order->payment_method->value,
                'checkPhoto' => $order->payment?->checkPhotoUrl(),
                'canUploadCheck' => (bool) $order->payment?->acceptsCheckPhoto(),
                'total' => Money::format($order->total_cents),
                'zelleTo' => $payments['zelle_handle'],
                'zelleName' => $payments['zelle_name'],
                'checkTo' => $payments['check_payable_to'],
                'canSaySent' => (bool) $order->payment?->acceptsSentNote(),
                'sentOn' => $order->payment?->buyer_sent_at ? BusinessCalendar::local($order->payment->buyer_sent_at)->format('l, F j') : null,
                'holdUntil' => $order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, F j'),
            ] : null,
            'canPayCard' => $order->status === OrderStatus::AwaitingPayment && $order->payment_method->value === 'card',
        ]);
    }

    /** Add or replace the photo of the check, for example when the first one is blurry. */
    public function checkPhoto(Request $request, Order $order, CheckPhotos $checks): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);
        $request->validate(['check_photo' => ['required', ...CheckPhotos::RULES]], CheckPhotos::MESSAGES);

        $payment = $order->payment()->firstOrFail();
        if (! $payment->acceptsCheckPhoto()) {
            throw new BusinessRuleViolation('This check is already deposited, so its photo cannot be changed.');
        }

        $checks->save($payment, $request->file('check_photo'));
        $this->toast('We have the photo of your check for '.$order->number.'.');

        return $this->done();
    }

    /** "I sent the money": a note for the person who checks the bank. The order is paid only when they confirm it. */
    public function sent(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);

        $payment = $order->payment()->firstOrFail();
        if ($payment->buyer_sent_at === null) {
            if (! $payment->acceptsSentNote()) {
                throw new BusinessRuleViolation('This order is not waiting for a Zelle payment.');
            }
            // Pressed twice at the same time: one email.
            if ($order->payment()->whereNull('buyer_sent_at')->update(['buyer_sent_at' => now()])) {
                Mailer::moneySent($order);
            }
        }
        $this->toast('Thank you. We look for your payment and email you when it arrives.');

        return $this->done();
    }

    /** The store changed its mind before it paid. Card orders that are never paid cancel themselves. */
    public function cancel(Request $request, Order $order, OrderWorkflow $workflow): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);
        if (! $order->buyerMayCancel()) {
            throw new BusinessRuleViolation('This order cannot be cancelled here any more. Ask us and we help you.');
        }

        $workflow->cancel($order, $request->user(), 'Cancelled by the store');
        $this->toast('Order '.$order->number.' is cancelled. You do not have to pay it.');

        return $this->done();
    }

    public function reorder(Request $request, Order $order, CartService $carts): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);

        try {
            $notes = $carts->reorder($request->user(), $order);
        } catch (BusinessRuleViolation $e) {
            $notes = [$e->getMessage()];
        }

        $this->toast($notes ? 'Added what we could. '.implode(' ', $notes) : 'Order '.$order->number.' added to your cart at today’s prices.', $notes ? 'warning' : 'success');

        return $this->goTo('/cart', app(SessionPayload::class)->cart($request->user()));
    }

    /** @return array<string, mixed> Shared by buyer and admin order detail. */
    public static function presentDetail(Order $order): array
    {
        $step = $order->status->step();

        return [
            'number' => $order->number,
            'date' => $order->placed_at->setTimezone(BusinessCalendar::timezone())->format('F j, Y'),
            'status' => $order->status->value,
            'statusLabel' => $order->status->adminLabel(),
            'buyerStatus' => $order->status->buyerLabel(),
            'pay' => $order->payment_method->label(),
            'method' => $order->payment_method->value,
            'shipMethod' => $order->shipping_method->value,
            'ship' => $order->shippingDescription(),
            'shipTo' => $order->ship_to,
            'shipToLabel' => $order->shipToLabel(),
            'store' => $order->company->display_name,
            'po' => $order->po_number,
            'note' => $order->warehouse_note,
            'carrier' => $order->carrier,
            'tracking' => $order->tracking_number,
            'cancelReason' => $order->cancel_reason,
            'holdUntil' => $order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('D, M j'),
            'holdExpired' => $order->hold_expired_at !== null,
            'lines' => $order->lines->map(fn (OrderLine $l) => [
                'img' => $l->imageUrl(),
                'name' => $l->product_name,
                'brand' => $l->brand_name,
                'item' => $l->item_number,
                'unit' => $l->unit_label,
                'detail' => $l->detail,
                'q' => $l->quantity,
                'amount' => $l->amount(),
                'colors' => $l->colors(),
                'each' => Money::format($l->unit_price_cents),
                'eachText' => Money::format($l->eachCents()).' a '.$l->word(),
                'deal' => $l->offer_label,
                't' => Money::format($l->line_total_cents),
                'was' => $l->line_regular_cents > $l->line_total_cents ? Money::format($l->line_regular_cents) : null,
                'productId' => $l->product_id,
            ]),
            'regular' => Money::format($order->regular_subtotal_cents),
            'discount' => $order->discount_cents > 0 ? Money::format($order->discount_cents) : null,
            'sub' => Money::format($order->subtotal_cents),
            'shipCost' => $order->shipping_cents === 0 ? 'Free' : Money::format($order->shipping_cents),
            'tax' => Money::format($order->tax_cents),
            'taxExempt' => $order->tax_exempt,
            'total' => Money::format($order->total_cents),
            'steps' => collect(['Placed', 'Paid', 'Packed', 'Shipped', 'Delivered'])->map(fn ($n, $i) => ['name' => $n, 'done' => $order->status !== OrderStatus::Cancelled && $i <= $step])->values(),
        ];
    }
}
