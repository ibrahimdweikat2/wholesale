<?php

namespace App\Services;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\PricedLine;
use App\Domain\Pricing\Shipping;
use App\Domain\Pricing\Tax;
use App\Enums\OrderLineKind;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShippingMethod;
use App\Exceptions\BusinessRuleViolation;
use App\Exceptions\InsufficientStock;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Turns the buyer's cart into an order: reprice, reserve stock, snapshot, payment row (docs/05). */
final class PlaceOrder
{
    private const NUMBER_ATTEMPTS = 5;

    public function __construct(
        private readonly CartPricer $pricer,
        private readonly CartService $carts,
        private readonly Stock $stock,
        private readonly OrderWorkflow $workflow,
        private readonly CheckPhotos $checks,
    ) {}

    public static function cardAvailable(): bool
    {
        return (bool) Settings::get('payments.card_enabled')
            && filled(config('cashier.key'))
            && filled(config('cashier.secret'));
    }

    /** @return list<PaymentMethod> */
    public static function enabledMethods(): array
    {
        $methods = [];
        if (self::cardAvailable()) {
            $methods[] = PaymentMethod::Card;
        }
        // Without a payee, or with the sample one, the buyer would not know where to send the money.
        if (Settings::get('payments.zelle_enabled') && Settings::filled('payments.zelle_handle')) {
            $methods[] = PaymentMethod::Zelle;
        }
        if (Settings::get('payments.check_enabled') && Settings::filled('payments.check_payable_to')) {
            $methods[] = PaymentMethod::Check;
        }

        return $methods;
    }

    /**
     * @param  array{address_id?: int|null, shipping_method: string, payment_method: string, po_number?: string|null, warehouse_note?: string|null, check_photo?: UploadedFile|null, expected_total?: int|null}  $input
     */
    public function handle(User $user, array $input): Order
    {
        if (! $user->canOrder()) {
            throw new BusinessRuleViolation('Your account cannot place orders right now.');
        }

        $cart = $this->carts->cartFor($user);

        try {
            return $this->withFreeNumber(fn () => DB::transaction(fn () => $this->place($user, $cart, $input), attempts: 3));
        } catch (InsufficientStock $e) {
            throw new BusinessRuleViolation($e->getMessage().' Update your order and try again.');
        }
    }

    /**
     * Runs inside a transaction that holds the cart: a second submit of the same cart waits here and then finds it empty.
     *
     * @param  array{address_id?: int|null, shipping_method: string, payment_method: string, po_number?: string|null, warehouse_note?: string|null, check_photo?: UploadedFile|null, expected_total?: int|null}  $input
     */
    private function place(User $user, Cart $cart, array $input): Order
    {
        // First of all: MySQL shows a transaction the data as it was at its first ordinary read.
        $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
        $company = $user->company;
        $summary = $this->pricer->price($cart);

        if ($summary->isEmpty()) {
            throw new BusinessRuleViolation('Your order is empty.');
        }
        $this->carts->assertOrderable($cart);
        if (! $summary->meetsMinimum()) {
            throw new BusinessRuleViolation($summary->missingText());
        }

        $method = PaymentMethod::from($input['payment_method']);
        if (! in_array($method, self::enabledMethods(), true)) {
            throw new BusinessRuleViolation('That payment method is not available.');
        }

        // Nothing was asked for these orders, so whatever was sent along does not count.
        $shipping = $summary->shipsFree ? ShippingMethod::Ground : ShippingMethod::from($input['shipping_method']);
        if (! Shipping::isAvailable($shipping, $summary->groundOnly)) {
            throw new BusinessRuleViolation($shipping === ShippingMethod::Express
                ? 'Perfume ships by ground only. Choose Ground or Pickup.'
                : 'That delivery option is not available.');
        }

        $address = null;
        if ($shipping !== ShippingMethod::Pickup) {
            $address = Address::where('company_id', $company->id)->find($input['address_id'] ?? 0);
            if (! $address) {
                throw new BusinessRuleViolation('Choose an address to ship to.');
            }
        }

        $shippingCents = $summary->shippingCents($shipping);
        $tax = Tax::quote($company, $summary->subtotalCents, $address?->state);
        if ($tax['missing'] !== null) {
            throw new BusinessRuleViolation(Tax::missingText($tax['missing']));
        }
        $total = $summary->subtotalCents + $shippingCents + $tax['cents'];
        // An offer that ended or a new price since the checkout opened: the buyer agrees to the number first.
        if (isset($input['expected_total']) && $input['expected_total'] !== $total) {
            throw new BusinessRuleViolation('The total has changed from '.Money::format($input['expected_total']).' to '.Money::format($total).'. Look at your order again. If it is fine, place it now.');
        }
        $holdUntil = $method->isOffline()
            ? BusinessCalendar::endOfBusinessDayAfter(now(), (int) Settings::get('order_rules.hold_business_days'))
            : null;

        $order = Order::create([
            'number' => $this->nextNumber(),
            'company_id' => $company->id,
            'placed_by' => $user->id,
            'status' => OrderStatus::AwaitingPayment,
            'payment_method' => $method,
            'regular_subtotal_cents' => $summary->regularCents,
            'discount_cents' => $summary->discountCents,
            'subtotal_cents' => $summary->subtotalCents,
            'shipping_method' => $shipping,
            'shipping_cents' => $shippingCents,
            'tax_rate_bp' => $tax['rate_bp'],
            'tax_cents' => $tax['cents'],
            'tax_exempt' => $tax['exempt'],
            'total_cents' => $total,
            'ship_to' => $address ? $address->snapshot() + ['store' => $company->display_name] : ['pickup' => true, 'location' => Settings::get('store.warehouse_location'), 'store' => $company->display_name],
            'po_number' => $input['po_number'] ?? null,
            'warehouse_note' => $input['warehouse_note'] ?? null,
            'hold_expires_at' => $holdUntil,
            'placed_at' => now(),
        ]);

        $reserve = [];
        foreach ($summary->lines as $i => $priced) {
            $this->snapshotLine($order, $priced, $i, $reserve);
        }
        $this->stock->reserve($order, $reserve, $holdUntil);

        $payment = $order->payments()->create([
            'method' => $method,
            'status' => $method->initialPaymentStatus(),
            'amount_cents' => $order->total_cents,
        ]);
        if ($method === PaymentMethod::Check && isset($input['check_photo'])) {
            $this->checks->save($payment, $input['check_photo']);
        }
        $this->workflow->event($order, null, OrderStatus::AwaitingPayment, $user, 'Order placed · '.$method->label());

        $cart->lines()->delete();
        DB::afterCommit(fn () => Mailer::orderPlaced($order->load('company')));

        return $order;
    }

    /**
     * Two stores that check out together can read the same highest number. The unique index refuses the
     * second order, which then starts over with the next number.
     *
     * @param  Closure(): Order  $place
     */
    private function withFreeNumber(Closure $place): Order
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $place();
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === self::NUMBER_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /** @param array<int, int> $reserve variant id => base units (accumulated) */
    private function snapshotLine(Order $order, PricedLine $priced, int $sort, array &$reserve): void
    {
        $line = $priced->line;
        $price = $priced->price;

        $product = $line->product;
        $unit = $line->sellingUnit;
        $label = $unit->label.($price->freeUnits > 0 ? ' · '.$price->freeUnits.' free' : '');
        $colors = $product->hasColors()
            ? $line->items->map(fn ($i) => $i->variant->name.' '.$i->quantity)->implode(' · ')
            : null;

        $orderLine = $order->lines()->create([
            'kind' => OrderLineKind::Single,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'brand_name' => $product->brand->name,
            'item_number' => $product->item_number,
            'image_path' => $product->coverPath(),
            'unit_type' => $unit->type->value,
            'unit_label' => $label,
            'detail' => $colors,
            'quantity' => $line->quantity,
            'base_qty_per_unit' => $unit->base_qty,
            'lot_qty' => $unit->lot(),
            'unit_price_cents' => $price->unitPriceCents,
            'free_units' => $price->freeUnits,
            'line_regular_cents' => $price->regularCents,
            'line_total_cents' => $price->totalCents,
            'offer_id' => $price->offer?->id,
            'offer_label' => $price->offer?->badgeText($unit),
            'sort' => $sort,
        ]);
        foreach ($line->items as $item) {
            $orderLine->items()->create([
                'product_id' => $product->id,
                'variant_id' => $item->variant_id,
                'product_name' => $product->name,
                'variant_name' => $item->variant->name,
                'quantity' => $item->quantity,
            ]);
            $reserve[$item->variant_id] = ($reserve[$item->variant_id] ?? 0) + $item->quantity * $unit->base_qty;
        }
    }

    private function nextNumber(): string
    {
        // "AW-10482" → 10482, the same for older orders that start with "LW-". SUBSTR(...)+0 is numeric in SQLite and MySQL.
        $max = (int) Order::withoutGlobalScope(Order::OWN_STORE)->selectRaw('MAX(SUBSTR(number, 4) + 0) as n')->value('n');

        return 'AW-'.max(10000, $max + 1);
    }
}
