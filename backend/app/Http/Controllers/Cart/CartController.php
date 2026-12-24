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

        // Hair beads are priced per pack and ordered 12 at a time: buyers read the price of a dozen.
        $lot = $unit->lot();
        $freeOffer = $price->offer?->type === OfferType::BuyXGetOne;
        $count = intdiv($line->quantity, $lot);
        $free = intdiv($price->freeUnits, $lot);

        return [
            'id' => $line->id,
            'name' => $product->name,
            'itemNumber' => $product->item_number,
            'image' => $product->coverUrl(),
            'href' => '/products/'.$product->slug,
            'word' => $unit->soldBy($product),
            'words' => $lot > 1 ? 'dozen' : $unit->words(2, $product),
            'count' => $count,
            'each' => Money::format(($freeOffer ? $price->unitPriceCents : $price->effectiveUnitCents) * $lot).' a '.$unit->soldBy($product),
            'inside' => $unit->type !== SellingUnitType::Single ? $unit->base_qty.' '.$product->base_unit->plural($unit->base_qty).' in 1 '.$unit->soldBy($product) : null,
            'colors' => $product->hasColors()
                ? $line->items->map(fn ($i) => ['name' => $i->variant->name, 'count' => intdiv($i->quantity, $lot)])->values()->all()
                : [],
            'free' => $free > 0 ? $free.' of your '.$count.' '.($lot > 1 ? 'dozen' : $unit->words($count, $product)).' '.($free === 1 ? 'is' : 'are').' free' : null,
            'hint' => $free > 0 || $priced->hint === null ? null : ucfirst($priced->hint),
            'q' => $line->quantity,
            'step' => max(1, $unit->order_step),
            'min' => max(1, $unit->min_qty),
            'total' => Money::format($price->totalCents),
            'was' => $price->savingCents() > 0 ? Money::format($price->regularCents) : null,
        ];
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
            'exempt' => $exempt,
            'total' => Money::format($summary->subtotalCents + $shipping),
            'ready' => $summary->meetsMinimum(),
            // Null when something in the cart may not fly (perfume).
            'express' => Shipping::isAvailable(ShippingMethod::Express, $summary->groundOnly)
                ? Money::format(Shipping::cost(ShippingMethod::Express, $summary->subtotalCents)) : null,
        ];
    }
}
