<?php

namespace App\Http\Controllers\Cart;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\CartSummary;
use App\Domain\Pricing\PricedLine;
use App\Domain\Pricing\Shipping;
use App\Enums\OfferType;
use App\Enums\SellingUnitType;
use App\Enums\ShippingMethod;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use App\Support\Money;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request, CartService $carts, CartPricer $pricer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $summary = $pricer->price($carts->cartFor($user));

        return $this->page([
            'lines' => array_map(fn (PricedLine $l) => self::presentLine($l), $summary->lines),
            'summary' => self::presentSummary($summary, $user),
        ]);
    }

    /** @return array<string, mixed> */
    public static function presentLine(PricedLine $priced): array
    {
        $line = $priced->line;
        $price = $priced->price;

        $product = $line->product;
        $unit = $line->sellingUnit;

        // Hair beads are priced per pack and ordered a dozen or box at a time: buyers read its price.
        $lot = $unit->lot();
        $word = $unit->soldBy($product);
        $freeOffer = $price->offer?->type === OfferType::BuyXGetOne;
        $count = intdiv($line->quantity, $lot);
        $free = intdiv($price->freeUnits, $lot);

        return [
            'id' => $line->id,
            'name' => $product->name,
            'itemNumber' => $product->item_number,
            'image' => $product->coverUrl(),
            'href' => '/products/'.$product->slug,
            'word' => $word,
            'words' => Words::plural($word),
            'count' => $count,
            'each' => Money::format($freeOffer ? $price->unitPriceCents * $lot : $price->lotCents).' a '.$word,
            'inside' => $unit->type !== SellingUnitType::Single ? $unit->base_qty.' '.$product->base_unit->plural($unit->base_qty).' in 1 '.$word : null,
            'colors' => $product->hasColors()
                ? $line->items->map(fn ($i) => ['name' => $i->variant->name, 'count' => intdiv($i->quantity, $lot)])->values()->all()
                : [],
            'free' => $free > 0 ? $free.' of your '.Words::count($count, $word).' '.($free === 1 ? 'is' : 'are').' free' : null,
            'hint' => $free > 0 || $priced->hint === null ? null : ucfirst($priced->hint),
            'shipsFree' => $priced->shipsFree,
            'q' => $line->quantity,
            'step' => max(1, $unit->order_step),
            'min' => max(1, $unit->min_qty),
            'total' => Money::format($price->totalCents),
            'was' => $price->savingCents() > 0 ? Money::format($price->regularCents) : null,
        ];
    }

    /** Why shipping is free, or why it is not although some products have free shipping. */
    public static function shippingNote(CartSummary $summary): ?string
    {
        if ($summary->shipsFree) {
            return 'All your products ship free, in 3 to 5 business days';
        }
        $some = array_filter($summary->lines, fn (PricedLine $l) => $l->shipsFree) !== [];

        return $some && $summary->cartShippingCents() > 0 ? 'For the products without free shipping' : null;
    }

    /** @return array<string, mixed> */
    public static function presentSummary(CartSummary $summary, User $user): array
    {
        $shipping = $summary->cartShippingCents();
        $exempt = $user->company?->isTaxExempt() ?? false;

        return [
            'regular' => Money::format($summary->subtotalCents + $summary->discountCents),
            'savings' => $summary->discountCents > 0 ? Money::format($summary->discountCents) : null,
            'subtotalCents' => $summary->subtotalCents,
            'shipping' => $shipping === 0 ? 'Free' : Money::format($shipping),
            'shippingNote' => self::shippingNote($summary),
            'shipsFree' => $summary->shipsFree,
            'exempt' => $exempt,
            'total' => Money::format($summary->subtotalCents + $shipping),
            'ready' => $summary->meetsMinimum(),
            // 0 when the owner has switched the rule off.
            'minimum' => $summary->minimumCents,
            'freeShipping' => $summary->freeShippingCents ?? 0,
            // Null when something in the cart may not fly (perfume), or when there is nothing to choose.
            'express' => ! $summary->shipsFree && Shipping::isAvailable(ShippingMethod::Express, $summary->groundOnly)
                ? Money::format(Shipping::cost(ShippingMethod::Express, $summary->subtotalCents)) : null,
        ];
    }
}
