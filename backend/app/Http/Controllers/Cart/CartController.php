<?php

namespace App\Http\Controllers\Cart;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\CartSummary;
use App\Domain\Pricing\PricedLine;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Models\SellingUnit;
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
        $word = $unit->word($product);

        return [
            'id' => $line->id,
            'brand' => mb_strtoupper($product->brand->name).' · '.$product->item_number,
            'name' => $product->name,
            'detail' => $product->hasColors()
                ? $line->items->map(fn ($i) => $i->variant->name.' '.$i->quantity)->implode(' · ')
                : ($unit->type === SellingUnitType::Display ? $unit->base_qty.' pieces per display' : match (true) {
                    $unit->isWholeDozen() => $unit->base_qty.' '.$product->base_unit->plural($unit->base_qty).' per dozen',
                    $unit->stepsByDozen() => intdiv($line->quantity, SellingUnit::DOZEN).' dozen',
                    default => $unit->label,
                }),
            'image' => $product->coverUrl(),
            'unit' => ucfirst($word),
            'tag' => match ($unit->type) {
                SellingUnitType::Display => '#FCDCC5',
                SellingUnitType::Carton => '#D3E6F7',
                SellingUnitType::Single => '#CDEFE3',
            },
            'each' => Money::format($price->effectiveUnitCents).' each',
            'wasEach' => $price->offer && $price->offer->type->value !== 'buy_x_get_one' && $price->effectiveUnitCents < $price->unitPriceCents ? Money::format($price->unitPriceCents) : null,
            'deal' => $price->offer?->badgeText($unit),
            'hint' => $priced->hint,
            'q' => $line->quantity,
            'step' => max(1, $unit->order_step),
            'min' => max(1, $unit->min_qty),
            'total' => Money::format($price->totalCents),
            'was' => $price->savingCents() > 0 ? Money::format($price->regularCents) : null,
            'href' => '/products/'.$product->slug,
        ];
    }

    /** @return array<string, mixed> */
    public static function presentSummary(CartSummary $summary, User $user): array
    {
        $progress = $summary->progress();
        $shipping = $summary->cartShippingCents();
        $exempt = $user->company?->isTaxExempt() ?? false;

        return [
            'lineCount' => count($summary->lines),
            'pieceCount' => array_sum(array_map(fn (PricedLine $l) => $l->line->quantity * $l->line->sellingUnit->base_qty, $summary->lines)),
            'progress' => $progress,
            'savings' => $summary->discountCents > 0 ? Money::format($summary->discountCents) : null,
            'subtotal' => Money::format($summary->subtotalCents),
            'subtotalCents' => $summary->subtotalCents,
            'shipping' => $summary->isEmpty() ? '—' : ($shipping === 0 ? 'Free' : Money::format($shipping)),
            'shipNote' => $summary->hasFreeShipping() ? 'Free over '.Money::format($summary->freeShippingCents) : 'Ground, 3–5 business days',
            'tax' => '$0.00',
            'taxNote' => $exempt ? 'Exempt with your resale certificate' : 'Calculated at checkout',
            'total' => Money::format($summary->subtotalCents + $shipping),
            'ready' => $summary->meetsMinimum(),
            'groundOnly' => $summary->groundOnly,
        ];
    }
}
