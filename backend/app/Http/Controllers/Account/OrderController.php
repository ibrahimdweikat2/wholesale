<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckPhotos;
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

        $all = Order::where('company_id', $company->id)->get(['id', 'status', 'total_cents', 'payment_method', 'shipped_at']);
        $awaiting = $all->where('status', OrderStatus::AwaitingPayment);
        $buckets = ['await' => [OrderStatus::AwaitingPayment], 'proc' => [OrderStatus::Paid, OrderStatus::Packing], 'ship' => [OrderStatus::Shipped], 'done' => [OrderStatus::Delivered]];

        $orders = Order::where('company_id', $company->id)
            ->when(isset($buckets[$status]), fn ($q) => $q->whereIn('status', $buckets[$status]))
            ->with(['lines', 'payment'])->latest('placed_at')->paginate(15)->withQueryString();

        $cert = $company->currentCertificate() ?? $company->latestCertificate();

        return $this->page([
            'cards' => [
                'account' => ['value' => $company->status->label(), 'sub' => $company->status->seesPrices() ? 'Wholesale pricing is on' : 'Pricing is off'],
                'awaiting' => ['value' => Money::format((int) $awaiting->sum('total_cents')), 'sub' => $awaiting->count().' '.($awaiting->count() === 1 ? 'order' : 'orders').($awaiting->count() ? ' · '.$awaiting->pluck('payment_method')->map->label()->unique()->implode(', ') : '')],
                'onTheWay' => ['value' => $all->where('status', OrderStatus::Shipped)->count().' '.($all->where('status', OrderStatus::Shipped)->count() === 1 ? 'order' : 'orders'), 'sub' => 'Tracking by email'],
                'certificate' => ['value' => $cert?->isCurrent() ? 'On file' : ($cert ? $cert->status->label() : 'Not on file'), 'sub' => $cert?->expires_at ? 'Expires '.$cert->expires_at->format('m/Y') : ($cert ? 'See Business documents' : 'Optional. Add one in Business documents')],
            ],
            'filters' => collect(['all' => 'All', 'await' => 'Awaiting payment', 'proc' => 'Processing', 'ship' => 'Shipped', 'done' => 'Delivered'])
                ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'count' => $id === 'all' ? $all->count() : $all->whereIn('status', $buckets[$id])->count()])->values(),
            'status' => $status,
            'orders' => [
                'data' => collect($orders->items())->map(fn (Order $o) => [
                    'number' => $o->number,
                    'date' => $o->placed_at->format('M j, Y'),
                    'thumbs' => $o->lines->take(3)->map(fn (OrderLine $l) => $l->imageUrl())->filter()->values(),
                    'items' => $o->itemsSummary(),
                    'pay' => $o->payment_method->label(),
                    'total' => Money::format($o->total_cents),
                    'status' => $o->status->buyerLabel(),
                    'color' => $o->status->color(),
                    'payNow' => $o->status === OrderStatus::AwaitingPayment,
                    'payLabel' => $o->payment?->check_photo ? 'View order' : 'How to pay',
                ]),
                'prev' => spa_path($orders->previousPageUrl()),
                'next' => spa_path($orders->nextPageUrl()),
            ],
        ]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->company_id === $request->user()->company_id, 404);
        $order->load(['lines.items', 'payment']);
        $payments = Settings::group('payments');

        return $this->page([
            'order' => self::presentDetail($order),
            'pay' => $order->status === OrderStatus::AwaitingPayment && $order->payment_method->isOffline() ? [
                'method' => $order->payment_method->value,
                'text' => $order->payment_method->value === 'zelle'
                    ? 'Send '.Money::format($order->total_cents).' with Zelle to '.$payments['zelle_handle'].' ('.$payments['zelle_name'].'). Put '.$order->number.' in the memo.'
                    : ($order->payment?->check_photo
                        ? 'We have the photo of your check for '.Money::format($order->total_cents).'. There is nothing to mail. We ship once it clears, usually 3–5 business days.'
                        : 'Make a check payable to '.$payments['check_payable_to'].' for '.Money::format($order->total_cents).' and upload a photo of it here. There is nothing to mail.'),
                'checkPhoto' => $order->payment?->checkPhotoUrl(),
                'canUploadCheck' => (bool) $order->payment?->acceptsCheckPhoto(),
                'holdUntil' => $order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, M j'),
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
            'date' => $order->placed_at->setTimezone(BusinessCalendar::timezone())->format('M j, Y'),
            'status' => $order->status->value,
            'statusLabel' => $order->status->adminLabel(),
            'buyerStatus' => $order->status->buyerLabel(),
            'color' => $order->status->color(),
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
                'each' => Money::format($l->unit_price_cents),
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
