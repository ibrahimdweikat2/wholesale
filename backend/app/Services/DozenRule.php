<?php

namespace App\Services;

use App\Enums\DozenMode;
use App\Enums\SellingUnitType;
use App\Models\CartLine;
use App\Models\Product;
use App\Models\SellingUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Sets a product up to be sold by the dozen only: one selling unit, no displays or cartons (docs/05 §4). */
final class DozenRule
{
    /** @param int|null $priceCents price of the new unit; left out, today's price is converted ($2.00 each ↔ $24.00 a dozen) */
    public function apply(Product $product, DozenMode $mode, ?int $priceCents = null): void
    {
        if ($mode === DozenMode::Off) {
            return;
        }

        DB::transaction(function () use ($product, $mode, $priceCents) {
            $unit = $product->sellingUnits()->where('type', SellingUnitType::Single)->first();
            if (! $unit || ($priceCents ?? $unit->price_cents) <= 0) {
                throw new LogicException($product->name.' needs a single price before it can be sold by the dozen.');
            }

            // Read the carts before the unit changes: their quantities are in the old units.
            $carts = CartLine::with(['items', 'sellingUnit'])->where('product_id', $product->id)->orderBy('id')->get()->groupBy('cart_id');
            $pieces = $carts->map(fn ($lines) => $this->pieces($lines));

            $unit->update([
                'price_cents' => $priceCents ?? (int) round($unit->price_cents / $unit->base_qty * $mode->baseQty()),
                'base_qty' => $mode->baseQty(),
                'order_step' => $mode->step(),
                'min_qty' => $mode->step(),
                'label' => $mode === DozenMode::Whole ? 'Dozen' : ($unit->label === 'Dozen' ? ucfirst($product->base_unit->value) : $unit->label),
                'is_enabled' => true,
            ]);
            $product->sellingUnits()->whereKeyNot($unit->id)->update(['is_enabled' => false]);
            $product->unsetRelation('sellingUnits');

            foreach ($carts as $cartId => $lines) {
                $this->rewrite($lines, $unit, $pieces[$cartId]);
            }
        });
    }

    /**
     * Pieces of each color in a cart, rounded up to full dozens.
     *
     * @param  iterable<CartLine>  $lines
     * @return array<int, int> variant id => pieces
     */
    private function pieces(iterable $lines): array
    {
        $colors = [];
        foreach ($lines as $line) {
            foreach ($line->items as $item) {
                $colors[$item->variant_id] = ($colors[$item->variant_id] ?? 0) + $item->quantity * $line->sellingUnit->base_qty;
            }
        }

        return array_map(fn (int $q) => (int) ceil($q / SellingUnit::DOZEN) * SellingUnit::DOZEN, $colors);
    }

    /**
     * One line per cart, with the same goods in the new unit.
     *
     * @param  Collection<int, CartLine>  $lines
     * @param  array<int, int>  $pieces  variant id => pieces
     */
    private function rewrite(Collection $lines, SellingUnit $unit, array $pieces): void
    {
        $keep = $lines->shift();
        $lines->each->delete();
        $keep->items()->delete();
        $units = array_map(fn (int $q) => intdiv($q, $unit->base_qty), $pieces);
        foreach ($units as $variantId => $qty) {
            $keep->items()->create(['product_id' => $unit->product_id, 'variant_id' => $variantId, 'quantity' => $qty]);
        }
        $keep->update(['selling_unit_id' => $unit->id, 'quantity' => array_sum($units)]);
    }
}
