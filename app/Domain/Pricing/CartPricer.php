<?php

namespace App\Domain\Pricing;

use App\Enums\CartLineKind;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Product;
use App\Support\Settings;

/** Prices a whole cart: every line, offers, minimum order and free-shipping progress (docs/05 §5). */
final class CartPricer
{
    public function __construct(private readonly OfferResolver $offers) {}

    public function price(Cart $cart): CartSummary
    {
        $cart->loadForPricing();
        $priced = [];

        foreach ($cart->lines as $line) {
            $priced[] = $line->kind === CartLineKind::Mixed ? $this->mixed($line) : $this->single($line);
        }

        $regular = array_sum(array_map(fn (PricedLine $l) => $l->price->regularCents, $priced));
        $subtotal = array_sum(array_map(fn (PricedLine $l) => $l->price->totalCents, $priced));

        return new CartSummary(
            lines: $priced,
            regularCents: $regular,
            discountCents: $regular - $subtotal,
            subtotalCents: $subtotal,
            minimumCents: (int) Settings::get('order_rules.minimum_cents'),
            freeShippingCents: (int) Settings::get('order_rules.free_shipping_cents'),
            groundOnly: collect($priced)->contains(fn (PricedLine $l) => $l->groundOnly),
        );
    }

    private function single(CartLine $line): PricedLine
    {
        /** @var Product $product */
        $product = $line->product;
        $unit = $line->sellingUnit;
        $unit->setRelation('product', $product);
        $price = $this->offers->price($product, $unit, $line->quantity);

        return new PricedLine($line, $price, OfferMath::hint($price, $unit->word($product)), $product->ground_only);
    }

    private function mixed(CartLine $line): PricedLine
    {
        $parts = [];
        $products = [];
        foreach ($line->items as $item) {
            $parts[$item->product_id] = ($parts[$item->product_id] ?? 0) + $item->quantity;
            $products[$item->product_id] = $item->product;
        }
        $cartonCents = MixedCarton::price($parts, $products);
        $total = $cartonCents * $line->quantity;

        return new PricedLine($line, new LinePrice($line->quantity, $cartonCents, $cartonCents, $total, $total), null, false);
    }
}
