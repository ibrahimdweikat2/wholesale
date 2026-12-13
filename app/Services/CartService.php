<?php

namespace App\Services;

use App\Domain\Pricing\MixedCarton;
use App\Enums\CartLineKind;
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

/** Cart mutations: single lines with color splits, mixed cartons, quick order and reorder. */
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
            $line = $cart->lines()->where('kind', CartLineKind::Single)
                ->where('product_id', $product->id)->where('selling_unit_id', $unit->id)->first();

            $merged = $items;
            if ($line) {
                foreach ($line->items as $existing) {
                    $merged[$existing->variant_id] = ($merged[$existing->variant_id] ?? 0) + $existing->quantity;
                }
            }

            $this->assertQuantities($product, $unit, $merged);

            $line ??= $cart->lines()->create([
                'kind' => CartLineKind::Single,
                'product_id' => $product->id,
                'selling_unit_id' => $unit->id,
                'quantity' => 0,
            ]);

            $this->writeItems($line, $product, $merged);
            $cart->touch();

            return $line->refresh();
        });
    }

    /** Replace the color split of a single line ("Add to order" from the product page). */
    public function setLineItems(User $user, Product $product, SellingUnit $unit, array $items): ?CartLine
    {
        $items = array_filter(array_map('intval', $items), fn ($q) => $q > 0);
        $cart = $this->cartFor($user);
        $line = $cart->lines()->where('kind', CartLineKind::Single)
            ->where('product_id', $product->id)->where('selling_unit_id', $unit->id)->first();

        if ($items === []) {
            $line?->delete();

            return null;
        }

        $product->loadMissing(['variants', 'sellingUnits']);
        $this->assertSellable($product, $unit);
        $this->assertQuantities($product, $unit, $items);

        return DB::transaction(function () use ($cart, $line, $product, $unit, $items) {
            $line ??= $cart->lines()->create([
                'kind' => CartLineKind::Single, 'product_id' => $product->id, 'selling_unit_id' => $unit->id, 'quantity' => 0,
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

        if ($line->kind === CartLineKind::Mixed) {
            $line->update(['quantity' => $quantity]);

            return $line;
        }

        $line->load(['items', 'product.variants', 'sellingUnit']);
        $items = $line->items->mapWithKeys(fn ($i) => [$i->variant_id => $i->quantity])->all();
        $delta = $quantity - array_sum($items);

        if ($delta !== 0) {
            arsort($items);
            $target = array_key_first($items);
            $items[$target] = max(0, $items[$target] + $delta);
            $items = array_filter($items, fn ($q) => $q > 0);
            if ($items === []) {
                $line->delete();

                return null;
            }
        }

        $this->assertQuantities($line->product, $line->sellingUnit, $items);
        $line->items()->delete();
        $this->writeItems($line, $line->product, $items);

        return $line->refresh();
    }

    /**
     * Add one mixed carton.
     *
     * @param  list<array{product_id: int, variant_id?: int|null}>  $blocks
     */
    public function addMixedCarton(User $user, array $blocks, int $cartons = 1): CartLine
    {
        $rules = MixedCarton::rules();
        $productIds = array_values(array_unique(array_map(fn ($b) => (int) $b['product_id'], $blocks)));
        $products = Product::with(['category', 'variants', 'sellingUnits', 'media'])->findMany($productIds)->keyBy('id')->all();

        $parts = [];
        $variants = [];
        foreach ($blocks as $block) {
            $pid = (int) $block['product_id'];
            $parts[$pid] = ($parts[$pid] ?? 0) + $rules['per'];
            if (! empty($block['variant_id'])) {
                $variants[$pid] = (int) $block['variant_id'];
            }
        }

        if ($error = MixedCarton::validate($parts, $products)) {
            throw new BusinessRuleViolation($error);
        }

        ksort($parts);

        return DB::transaction(function () use ($user, $parts, $products, $variants, $cartons) {
            $cart = $this->cartFor($user);

            // Merge with an identical carton already in the cart.
            foreach ($cart->lines()->where('kind', CartLineKind::Mixed)->with('items')->get() as $existing) {
                $existingParts = $existing->items->mapWithKeys(fn ($i) => [$i->product_id => $i->quantity])->sortKeys()->all();
                if ($existingParts === $parts) {
                    $existing->increment('quantity', $cartons);

                    return $existing;
                }
            }

            $line = $cart->lines()->create(['kind' => CartLineKind::Mixed, 'quantity' => $cartons]);
            foreach ($parts as $pid => $qty) {
                $product = $products[$pid];
                $variant = isset($variants[$pid])
                    ? $product->variants->firstWhere('id', $variants[$pid]) ?? $this->defaultVariant($product)
                    : $this->defaultVariant($product);
                $line->items()->create(['product_id' => $pid, 'variant_id' => $variant->id, 'quantity' => $qty]);
            }
            $cart->touch();

            return $line;
        });
    }

    /**
     * Parse "SKU, qty unit" lines and add the valid ones. Returns per-line results.
     *
     * @return list<array{line: string, ok: bool, message: string}>
     */
    public function quickOrder(User $user, string $text): array
    {
        $results = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $raw) {
            $raw = trim($raw);
            if ($raw === '' || str_starts_with(strtolower($raw), 'sku')) {
                continue;
            }
            $results[] = $this->quickOrderLine($user, $raw);
        }

        return $results;
    }

    /** @return array{line: string, ok: bool, message: string} */
    private function quickOrderLine(User $user, string $raw): array
    {
        if (! preg_match('/^\s*([A-Za-z0-9\-]+)\s*[,;\s]\s*(\d+)\s*([A-Za-z]*)\s*$/', $raw, $m)) {
            return ['line' => $raw, 'ok' => false, 'message' => 'Write it as "SKU, quantity unit", for example "MX488, 2 cartons".'];
        }

        $product = Product::active()->with(['variants', 'sellingUnits'])->whereRaw('lower(item_number) = ?', [strtolower($m[1])])->first();
        if (! $product) {
            return ['line' => $raw, 'ok' => false, 'message' => 'No active product with item number '.$m[1].'.'];
        }

        $type = $this->unitFromWord($m[3]);
        $unit = $product->unit($type);
        if (! $unit) {
            return ['line' => $raw, 'ok' => false, 'message' => $product->name.' is not sold by the '.$type->value.'.'];
        }

        $qty = (int) $m[2];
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
                if ($line->kind === CartLineKind::Mixed) {
                    $per = MixedCarton::rules()['per'];
                    $blocks = [];
                    foreach ($line->items as $item) {
                        for ($i = 0; $i < intdiv($item->quantity, max(1, $per)); $i++) {
                            $blocks[] = ['product_id' => (int) $item->product_id, 'variant_id' => $item->variant_id];
                        }
                    }
                    $this->addMixedCarton($user, $blocks, $line->quantity);
                } else {
                    $unit = $product->unit(SellingUnitType::from((string) $line->unit_type));
                    if (! $unit) {
                        $notes[] = $product->name.' is no longer sold by the '.$line->unit_type.'.';

                        continue;
                    }
                    $items = $line->items->mapWithKeys(fn ($i) => [(int) $i->variant_id => $i->quantity])->all();
                    $this->addLine($user, $product, $unit, $items);
                }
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
    }

    /** @param array<int, int> $items */
    private function assertQuantities(Product $product, SellingUnit $unit, array $items): void
    {
        $total = array_sum($items);
        if ($total < $unit->min_qty) {
            throw new BusinessRuleViolation('Order at least '.$unit->min_qty.' '.$unit->words($unit->min_qty, $product).' of '.$product->name.'.');
        }
        if ($unit->order_step > 1 && $total % $unit->order_step !== 0) {
            throw new BusinessRuleViolation($product->name.' is sold in steps of '.$unit->order_step.' '.$unit->words($unit->order_step, $product).'.');
        }

        $variants = $product->variants->keyBy('id');
        foreach ($items as $variantId => $qty) {
            /** @var ProductVariant|null $variant */
            $variant = $variants->get($variantId);
            if (! $variant || ! $variant->is_active) {
                throw new BusinessRuleViolation('That color of '.$product->name.' is not available.');
            }
            $needed = $qty * $unit->base_qty;
            if ($needed > $variant->available()) {
                $max = intdiv($variant->available(), max(1, $unit->base_qty));
                throw new BusinessRuleViolation($product->name.($product->hasColors() ? ' ('.$variant->name.')' : '').': only '.$max.' '.$unit->words($max, $product).' in stock.');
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

        $step = max(1, $unit->order_step);
        $chunks = intdiv($qty, $step);
        $out = [];
        for ($i = 0; $i < $chunks; $i++) {
            $v = $variants[$i % $variants->count()];
            $out[$v->id] = ($out[$v->id] ?? 0) + $step;
        }
        $rest = $qty - $chunks * $step;
        if ($rest > 0) {
            $out[$variants[0]->id] = ($out[$variants[0]->id] ?? 0) + $rest;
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
