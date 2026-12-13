<?php

namespace App\Services;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\MixedCarton;
use App\Domain\Pricing\PricedLine;
use App\Domain\Pricing\Shipping;
use App\Domain\Pricing\Tax;
use App\Enums\CartLineKind;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShippingMethod;
use App\Exceptions\BusinessRuleViolation;
use App\Exceptions\InsufficientStock;
use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\BusinessCalendar;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/** Turns the buyer's cart into an order: reprice, reserve stock, snapshot, payment row (docs/05). */
final class PlaceOrder
{
    public function __construct(
        private readonly CartPricer $pricer,
        private readonly CartService $carts,
        private readonly Stock $stock,
        private readonly OrderWorkflow $workflow,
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
        if (Settings::get('payments.zelle_enabled')) {
            $methods[] = PaymentMethod::Zelle;
        }
        if (Settings::get('payments.check_enabled')) {
            $methods[] = PaymentMethod::Check;
        }

        return $methods;
    }

    /**
     * @param  array{address_id?: int|null, shipping_method: string, payment_method: string, po_number?: string|null, warehouse_note?: string|null}  $input
     */
    public function handle(User $user, array $input): Order
    {
        if (! $user->canOrder()) {
            throw new BusinessRuleViolation('Your account cannot place orders right now.');
        }

        $company = $user->company;
        $cart = $this->carts->cartFor($user);
        $summary = $this->pricer->price($cart);

        if ($summary->isEmpty()) {
            throw new BusinessRuleViolation('Your order is empty.');
        }
        if (! $summary->meetsMinimum()) {
            throw new BusinessRuleViolation($summary->progress()['note']);
        }

        $method = PaymentMethod::from($input['payment_method']);
        if (! in_array($method, self::enabledMethods(), true)) {
            throw new BusinessRuleViolation('That payment method is not available.');
        }

        $shipping = ShippingMethod::from($input['shipping_method']);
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

        $shippingCents = Shipping::cost($shipping, $summary->subtotalCents);
        $tax = Tax::quote($company, $summary->subtotalCents, $address?->state);
        $holdUntil = $method->isOffline()
            ? BusinessCalendar::endOfBusinessDayAfter(now(), (int) Settings::get('order_rules.hold_business_days'))
            : null;

        try {
            $order = DB::transaction(function () use ($user, $company, $summary, $method, $shipping, $address, $shippingCents, $tax, $holdUntil, $input, $cart) {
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
                    'total_cents' => $summary->subtotalCents + $shippingCents + $tax['cents'],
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

                $order->payments()->create([
                    'method' => $method,
                    'status' => $method->initialPaymentStatus(),
                    'amount_cents' => $order->total_cents,
                ]);
                $this->workflow->event($order, null, OrderStatus::AwaitingPayment, $user, 'Order placed · '.$method->label());

                $cart->lines()->delete();

                return $order;
            });
        } catch (InsufficientStock $e) {
            throw new BusinessRuleViolation($e->getMessage().' Update your order and try again.');
        }

        Mailer::orderPlaced($order->load('company'));

        return $order;
    }

    /** @param array<int, int> $reserve variant id => base units (accumulated) */
    private function snapshotLine(Order $order, PricedLine $priced, int $sort, array &$reserve): void
    {
        $line = $priced->line;
        $price = $priced->price;

        if ($line->kind === CartLineKind::Mixed) {
            $first = $line->items->first()?->product;
            $rules = MixedCarton::rules();
            $orderLine = $order->lines()->create([
                'kind' => CartLineKind::Mixed,
                'product_id' => null,
                'product_name' => 'Mixed carton · '.($first?->category->name ?? 'assorted'),
                'brand_name' => 'MIXED CARTON',
                'item_number' => null,
                'image_path' => $first?->coverPath(),
                'unit_type' => null,
                'unit_label' => $rules['size'].' pcs · '.$line->items->count().' products',
                'detail' => $line->items->map(fn ($i) => $i->product->item_number.' '.$i->quantity)->implode(' · '),
                'quantity' => $line->quantity,
                'base_qty_per_unit' => (int) $line->items->sum('quantity'),
                'unit_price_cents' => $price->unitPriceCents,
                'line_regular_cents' => $price->regularCents,
                'line_total_cents' => $price->totalCents,
                'sort' => $sort,
            ]);
            foreach ($line->items as $item) {
                $orderLine->items()->create([
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'product_name' => $item->product->name,
                    'variant_name' => $item->variant->name,
                    'quantity' => $item->quantity,
                ]);
                $reserve[$item->variant_id] = ($reserve[$item->variant_id] ?? 0) + $item->quantity * $line->quantity;
            }

            return;
        }

        $product = $line->product;
        $unit = $line->sellingUnit;
        $label = $unit->label.($price->freeUnits > 0 ? ' · '.$price->freeUnits.' free' : '');
        $colors = $product->hasColors()
            ? $line->items->map(fn ($i) => $i->variant->name.' '.$i->quantity)->implode(' · ')
            : null;

        $orderLine = $order->lines()->create([
            'kind' => CartLineKind::Single,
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
            'unit_price_cents' => $price->unitPriceCents,
            'free_units' => $price->freeUnits,
            'line_regular_cents' => $price->regularCents,
            'line_total_cents' => $price->totalCents,
            'offer_id' => $price->offer?->id,
            'offer_label' => $price->offer?->badgeText(),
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
        // "LW-10482" → 10482; SUBSTR(...)+0 is numeric in both SQLite and MySQL.
        $max = (int) Order::query()->selectRaw('MAX(SUBSTR(number, 4) + 0) as n')->value('n');

        return 'LW-'.max(10000, $max + 1);
    }
}
