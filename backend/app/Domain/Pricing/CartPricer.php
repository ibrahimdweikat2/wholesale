<?php

namespace App\Domain\Pricing;

use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Product;

/** Prices a whole cart: every line, offers, minimum order and free shipping (docs/05 §5). */
final class CartPricer
{
    public function __construct(private readonly OfferResolver $offers) {}

    public function price(Cart $cart): CartSummary
    {
        $cart->loadForPricing();
        $priced = [];

        foreach ($cart->lines as $line) {
            $priced[] = $this->line($line);
        }

        $regular = array_sum(array_map(fn (PricedLine $l) => $l->price->regularCents, $priced));
        $subtotal = array_sum(array_map(fn (PricedLine $l) => $l->price->totalCents, $priced));

        return new CartSummary(
            lines: $priced,
            regularCents: $regular,
            discountCents: $regular - $subtotal,
            subtotalCents: $subtotal,
            minimumCents: OrderRules::minimumCents(),
            freeShippingCents: OrderRules::freeShippingCents(),
            groundOnly: collect($priced)->contains(fn (PricedLine $l) => $l->groundOnly),
            shipsFree: $priced !== [] && collect($priced)->every(fn (PricedLine $l) => $l->shipsFree),
        );
    }

    private function line(CartLine $line): PricedLine
    {
        /** @var Product $product */
        $product = $line->product;
        $unit = $line->sellingUnit;
        $unit->setRelation('product', $product);
        $price = $this->offers->price($product, $unit, $line->quantity);

        return new PricedLine($line, $price, OfferMath::hint($price, $unit->soldBy($product), $unit->lot()), $product->ground_only, $product->ships_free);
    }
}
