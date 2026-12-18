<?php

namespace App\Services;

use App\Enums\BaseUnit;
use App\Enums\DozenMode;
use App\Enums\ProductStatus;
use App\Enums\SellingUnitType;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SellingUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Cart mutations: lines with color splits, quick order and reorder. */
final class CartService
{
    public function cartFor(User $user): Cart
    {
        return Cart::firstOrCreate(['user_id' => $user->id], ['company_id' => $user->company_id]);
    }

    public function count(User $user): int
    {
        return (int) CartLine::whereHas('cart', fn ($q) => $q->where('user_id', $user->id))->count();
    }

    /**
     * Add (or merge) a single-product line.
     *
     * @param  array<int, int>  $items  variant id => quantity in selling units (empty = default variant)
     */
    public function addLine(User $user, Product $product, SellingUnit $unit, array $items, int $fallbackQty = 0): CartLine
    {
        $product->loadMissing(['variants', 'sellingUnits']);
        $this->assertSellable($product, $unit);

        $items = array_filter(array_map('intval', $items), fn ($q) => $q > 0);
        if ($items === []) {
            $qty = max($fallbackQty, $unit->min_qty, $unit->order_step);
            $items = [$this->defaultVariant($product)->id => $qty];
        }

        return DB::transaction(function () use ($user, $product, $unit, $items) {
            $cart = $this->cartFor($user);
            /** @var CartLine|null $line */
            $line = $cart->lines()->where('product_id', $product->id)->where('selling_unit_id', $unit->id)->first();

            $merged = $items;
            if ($line) {
                foreach ($line->items as $existing) {
                    $merged[$existing->variant_id] = ($merged[$existing->variant_id] ?? 0) + $existing->quantity;
                }
            }

            $this->assertQuantities($product, $unit, $merged);

            $line ??= $cart->lines()->create([
                'product_id' => $product->id,
                'selling_unit_id' => $unit->id,
                'quantity' => 0,
            ]);

            $this->writeItems($line, $product, $merged);
            $cart->touch();

            return $line->refresh();
        });
    }

    /**
     * Replace the color split of a single line ("Add to order" from the product page).
     *
     * @param  array<int, int>  $items  variant id => quantity in selling units
     */
    public function setLineItems(User $user, Product $product, SellingUnit $unit, array $items): ?CartLine
    {
        $items = array_filter(array_map('intval', $items), fn ($q) => $q > 0);
        $cart = $this->cartFor($user);
        $line = $cart->lines()->where('product_id', $product->id)->where('selling_unit_id', $unit->id)->first();

        if ($items === []) {
            $line?->delete();

            return null;
        }

        $product->loadMissing(['variants', 'sellingUnits']);
        $this->assertSellable($product, $unit);
        $this->assertQuantities($product, $unit, $items);

        return DB::transaction(function () use ($cart, $line, $product, $unit, $items) {
            $line ??= $cart->lines()->create([
                'product_id' => $product->id, 'selling_unit_id' => $unit->id, 'quantity' => 0,
            ]);
            $line->items()->delete();
            $this->writeItems($line, $product, $items);

            return $line->refresh();
        });
    }

    /** Change a line's total quantity by stepping (cart page stepper). */
    public function updateQuantity(CartLine $line, int $quantity): ?CartLine
    {
        if ($quantity <= 0) {
            $line->delete();

            return null;
        }

        $line->load(['items', 'product.variants', 'sellingUnit']);
        $items = [];
        foreach ($line->items as $item) {
            $items[$item->variant_id] = $item->quantity;
        }
        $delta = $quantity - array_sum($items);

        if ($delta !== 0 && $items !== []) {
            arsort($items);
            $target = array_key_first($items);
            $items[$target] = max(0, $items[$target] + $delta);
            $items = array_filter($items, fn ($q) => $q > 0);
            if ($items === []) {
                $line->delete();

                return null;
            }
        }

        $this->assertSellable($line->product, $line->sellingUnit);
        // Taking less is always allowed, also when the stock has dropped below what is left in the cart.
        $this->assertQuantities($line->product, $line->sellingUnit, $items, checkStock: $delta > 0);
        $this->writeItems($line, $line->product, $items);

        return $line->refresh();
    }

    /** Products, colors and units can be switched off, and stock can run out, while they wait in a cart. */
    public function assertOrderable(Cart $cart): void
    {
        $cart->loadMissing(['lines.product.variants', 'lines.sellingUnit', 'lines.items']);

        foreach ($cart->lines as $line) {
            try {
                $this->assertSellable($line->product, $line->sellingUnit);
                $this->assertQuantities($line->product, $line->sellingUnit, $line->items->pluck('quantity', 'variant_id')->all());
            } catch (BusinessRuleViolation $e) {
                throw new BusinessRuleViolation($e->getMessage().' Update your order and try again.');
            }
        }
    }

    /**
     * Parse "SKU, qty unit" lines and add the valid ones. Returns per-line results.
     *
     * @return list<array{line: string, ok: bool, message: string}>
     */
    public function quickOrder(User $user, string $text): array
    {
        $results = [];
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\r\n|\r|\n/', $text) ?: []), fn (string $l) => $l !== ''));
        foreach ($lines as $i => $raw) {
            // Only a header such as "SKU, quantity" is skipped; "SKU-100, 2" is an item.
            if ($i === 0 && preg_match('/^sku(?:[\s,;][a-z\s,;]*)?$/i', $raw)) {
                continue;
            }
            $results[] = $this->quickOrderLine($user, $raw);
        }

        return $results;
    }

    /** @return array{line: string, ok: bool, message: string} */
    private function quickOrderLine(User $user, string $raw): array
    {
        // Item numbers are free text ("AB/12.5"): everything up to the separator, or without one up to the last number.
        if (! preg_match('/^(.+?)\s*[,;\t]\s*(\d{1,6})\s*[,;]?\s*([A-Za-z]*)$/', $raw, $m)
            && ! preg_match('/^(.+)\s+(\d{1,6})\s*([A-Za-z]*)$/', $raw, $m)) {
            return ['line' => $raw, 'ok' => false, 'message' => 'Write it as "SKU, quantity unit", for example "MX488, 2 dozen".'];
        }

        $product = Product::active()->with(['variants', 'sellingUnits'])->whereRaw('lower(item_number) = ?', [mb_strtolower(trim($m[1]))])->first();
        if (! $product) {
            return ['line' => $raw, 'ok' => false, 'message' => 'No active product with item number '.$m[1].'.'];
        }

        $type = $this->unitFromWord($m[3]);
        $unit = $product->unit($type);
        if (! $unit) {
            return ['line' => $raw, 'ok' => false, 'message' => $product->name.' is not sold by the '.$type->value.'.'.($product->unit(SellingUnitType::Single)?->isDozen() ? ' Order it by the dozen.' : '')];
        }

        // "4 dozen" of beads is 48 packs; "24 pieces" of a gloss sold by the dozen is 2 dozen.
        $word = strtolower(rtrim($m[3], 's'));
        $pieces = (int) $m[2] * match (true) {
            // A product counted in dozens: "2 dozen" is 2 of its base unit, not 24.
            in_array($word, ['dozen', 'dz'], true) && $product->base_unit !== BaseUnit::Dozen => SellingUnit::DOZEN,
            $unit->isWholeDozen() && in_array($word, ['piece', 'pc', 'pack', 'bottle'], true) => 1,
            default => $unit->base_qty,
        };
        if ($type === SellingUnitType::Single && $pieces % $unit->base_qty !== 0) {
            return ['line' => $raw, 'ok' => false, 'message' => $product->name.' is sold by the dozen: 12, 24, 36 pieces and so on.'];
        }
        $qty = $type === SellingUnitType::Single ? intdiv($pieces, $unit->base_qty) : (int) $m[2];
        try {
            $this->addLine($user, $product, $unit, $this->evenSplit($product, $unit, $qty));
        } catch (BusinessRuleViolation $e) {
            return ['line' => $raw, 'ok' => false, 'message' => $e->getMessage()];
        }

        return ['line' => $raw, 'ok' => true, 'message' => 'Added '.$qty.' '.$unit->words($qty, $product).' of '.$product->name.'.'];
    }

    /**
     * Copy a past order into the cart at today's prices. Returns notes about skipped or capped items.
     *
     * @return list<string>
     */
    public function reorder(User $user, Order $order): array
    {
        $order->load(['lines.items', 'lines.product.variants', 'lines.product.sellingUnits', 'lines.product.category']);
        $notes = [];

        foreach ($order->lines as $line) {
            $product = $line->product;
            if (! $product || $product->status !== ProductStatus::Active) {
                $notes[] = $line->product_name.' is no longer sold.';

                continue;
            }

            try {
                $unit = $product->unit(SellingUnitType::from((string) $line->unit_type));
                if (! $unit && $product->category->dozen_mode !== DozenMode::Off) {
                    $unit = $product->unit(SellingUnitType::Single); // an older display or carton line
                }
                if (! $unit) {
                    $notes[] = $product->name.' is no longer sold by the '.$line->unit_type.'.';

                    continue;
                }
                // The same goods, in the unit the product is sold by today.
                $items = $line->items->mapWithKeys(fn ($i) => [(int) $i->variant_id => (int) ceil($i->quantity * $line->base_qty_per_unit / $unit->base_qty)])->all();
                $this->addLine($user, $product, $unit, $items);
            } catch (BusinessRuleViolation $e) {
                $notes[] = $e->getMessage();
            }
        }

        return $notes;
    }

    // ---------------------------------------------------------------------

    private function assertSellable(Product $product, SellingUnit $unit): void
    {
        if ($product->status !== ProductStatus::Active) {
            throw new BusinessRuleViolation($product->name.' is not available.');
        }
        if ($unit->product_id !== $product->id || ! $unit->is_enabled) {
            throw new BusinessRuleViolation($product->name.' is not sold that way.');
        }
        if ($unit->price_cents <= 0) {
            throw new BusinessRuleViolation($product->name.' has no price yet, so it cannot be ordered.');
        }
    }

    /** @param array<int, int> $items */
    private function assertQuantities(Product $product, SellingUnit $unit, array $items, bool $checkStock = true): void
    {
        $total = array_sum($items);
        if ($total < $unit->min_qty) {
            throw new BusinessRuleViolation('Order at least '.$unit->min_qty.' '.$unit->words($unit->min_qty, $product).' of '.$product->name.'.');
        }

        $variants = $product->variants->keyBy('id');
        foreach ($items as $variantId => $qty) {
            /** @var ProductVariant|null $variant */
            $variant = $variants->get($variantId);
            if (! $variant || ! $variant->is_active) {
                throw new BusinessRuleViolation('That color of '.$product->name.' is not available.');
            }
            if ($unit->order_step > 1 && $qty % $unit->order_step !== 0) {
                $name = $product->name.($product->hasColors() ? ' ('.$variant->name.')' : '');
                throw new BusinessRuleViolation($unit->isDozen()
                    ? $name.' is sold by the dozen: 12, 24, 36 '.$unit->words(2, $product).' and so on.'
                    : $name.' is sold in steps of '.$unit->order_step.' '.$unit->words($unit->order_step, $product).'.');
            }
            $needed = $qty * $unit->base_qty;
            if ($checkStock && $needed > $variant->available()) {
                $max = intdiv($variant->available(), max(1, $unit->base_qty));
                throw new BusinessRuleViolation($product->name.($product->hasColors() ? ' ('.$variant->name.')' : '').': only '.($unit->isDozen() ? $product->stockText($variant->available()) : $max.' '.$unit->words($max, $product)).' in stock.');
            }
        }
    }

    /** @param array<int, int> $items */
    private function writeItems(CartLine $line, Product $product, array $items): void
    {
        $line->items()->delete();
        foreach ($items as $variantId => $qty) {
            $line->items()->create(['product_id' => $product->id, 'variant_id' => $variantId, 'quantity' => $qty]);
        }
        $line->update(['quantity' => array_sum($items)]);
    }

    private function defaultVariant(Product $product): ProductVariant
    {
        $variant = $product->activeVariants()->sortByDesc(fn (ProductVariant $v) => $v->available())->first();
        if (! $variant) {
            throw new BusinessRuleViolation($product->name.' is out of stock.');
        }

        return $variant;
    }

    /** @return array<int, int> */
    private function evenSplit(Product $product, SellingUnit $unit, int $qty): array
    {
        $variants = $product->activeVariants()->filter(fn (ProductVariant $v) => $v->available() > 0)->values();
        if ($variants->count() <= 1) {
            return [($variants->first() ?? $this->defaultVariant($product))->id => $qty];
        }

        // Deal full steps out color by color, as many as each color has in stock.
        $step = max(1, $unit->order_step);
        $room = $variants->mapWithKeys(fn (ProductVariant $v) => [$v->id => intdiv($v->available(), $step * $unit->base_qty)])->all();
        $out = [];
        while ($qty >= $step && array_sum($room) > 0) {
            foreach ($room as $id => $steps) {
                if ($steps > 0 && $qty >= $step) {
                    $out[$id] = ($out[$id] ?? 0) + $step;
                    $room[$id]--;
                    $qty -= $step;
                }
            }
        }
        // Not a full step, or more than the stock: assertQuantities() tells the buyer which.
        if ($qty > 0) {
            $out[$variants[0]->id] = ($out[$variants[0]->id] ?? 0) + $qty;
        }

        return $out;
    }

    private function unitFromWord(string $word): SellingUnitType
    {
        $w = strtolower(rtrim($word, 's'));

        return match ($w) {
            'display', 'box', 'boxe' => SellingUnitType::Display,
            'carton', 'case' => SellingUnitType::Carton,
            default => SellingUnitType::Single,
        };
    }
}
