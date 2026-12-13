<?php

namespace App\Http\Controllers\Cart;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\CartSummary;
use App\Domain\Pricing\PricedLine;
use App\Enums\CartLineKind;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function show(Request $request, CartService $carts, CartPricer $pricer): Response
    {
        /** @var User $user */
        $user = $request->user();
        $summary = $pricer->price($carts->cartFor($user));

        return Inertia::render('cart/show', [
            'lines' => array_map(fn (PricedLine $l) => self::presentLine($l), $summary->lines),
            'summary' => self::presentSummary($summary, $user),
        ]);
    }

    /** @return array<string, mixed> */
    public static function presentLine(PricedLine $priced): array
    {
        $line = $priced->line;
        $price = $priced->price;

        if ($line->kind === CartLineKind::Mixed) {
            $colors = ['#7FCFB3', '#F2A97C', '#E5CF5E', '#88B7E0', '#F2A0B8', '#B9C98A'];
            $cells = [];
            foreach ($line->items->values() as $i => $item) {
                for ($n = 0; $n < $item->quantity; $n++) {
                    $cells[] = ['img' => $item->product->coverUrl(), 'c' => $colors[$i % count($colors)]];
                }
            }
            $first = $line->items->first()?->product;

            return [
                'id' => $line->id,
                'mixed' => true,
                'brand' => 'MIXED CARTON · '.mb_strtoupper($first?->category->name ?? 'assorted'),
                'name' => 'Your mixed carton',
                'detail' => $line->items->map(fn ($i) => $i->product->item_number.' '.$i->quantity)->implode(' · '),
                'image' => null,
                'cells' => $cells,
                'unit' => 'Mixed carton',
                'tag' => '#F6EBB5',
                'each' => Money::format($price->unitPriceCents).' each · '.count($cells).' pcs',
                'wasEach' => null,
                'deal' => null,
                'hint' => null,
                'q' => $line->quantity,
                'step' => 1,
                'min' => 1,
                'total' => Money::format($price->totalCents),
                'was' => null,
                'href' => '/#mixed',
            ];
        }

        $product = $line->product;
        $unit = $line->sellingUnit;
        $word = $unit->word($product);

        return [
            'id' => $line->id,
            'mixed' => false,
            'brand' => mb_strtoupper($product->brand->name).' · '.$product->item_number,
            'name' => $product->name,
            'detail' => $product->hasColors()
                ? $line->items->map(fn ($i) => $i->variant->name.' '.$i->quantity)->implode(' · ')
                : ($unit->type === SellingUnitType::Display ? $unit->base_qty.' pieces per display' : $unit->label),
            'image' => $product->coverUrl(),
            'cells' => [],
            'unit' => ucfirst($word),
            'tag' => match ($unit->type) {
                SellingUnitType::Display => '#FCDCC5',
                SellingUnitType::Carton => '#D3E6F7',
                SellingUnitType::Single => '#CDEFE3',
            },
            'each' => Money::format($price->effectiveUnitCents).' each',
            'wasEach' => $price->offer && $price->offer->type->value !== 'buy_x_get_one' && $price->effectiveUnitCents < $price->unitPriceCents ? Money::format($price->unitPriceCents) : null,
            'deal' => $price->offer?->badgeText(),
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
            'pieceCount' => array_sum(array_map(fn (PricedLine $l) => $l->line->kind === CartLineKind::Mixed
                ? $l->line->quantity * (int) $l->line->items->sum('quantity')
                : $l->line->quantity * $l->line->sellingUnit->base_qty, $summary->lines)),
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
