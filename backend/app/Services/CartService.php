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
use App\Support\Words;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cart mutations: lines with color splits, quick order and reorder.
 *
 * Every change holds the cart (change()): two tabs, a double click, or a line that is added while the order is being
 * placed wait for each other, and each one starts from what the one before left behind.
 */
final class CartService
{
    /** Every line costs work: a longer list is sent in parts. */
    public const QUICK_LINES = 300;

    /** @var Collection<int, Product>|null */
    private ?Collection $catalog = null;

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

        return $this->change($this->cartFor($user), function (Cart $cart) use ($product, $unit, $items) {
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
        $line = fn (Cart $cart) => $cart->lines()->where('product_id', $product->id)->where('selling_unit_id', $unit->id);

        if ($items === []) {
            $this->change($this->cartFor($user), fn (Cart $cart) => $line($cart)->delete());

            return null;
        }

        $product->loadMissing(['variants', 'sellingUnits']);
        $this->assertSellable($product, $unit);
        $this->assertQuantities($product, $unit, $items);

        return $this->change($this->cartFor($user), function (Cart $cart) use ($line, $product, $unit, $items) {
            $line = $line($cart)->first() ?? $cart->lines()->create([
                'product_id' => $product->id, 'selling_unit_id' => $unit->id, 'quantity' => 0,
            ]);
            $this->writeItems($line, $product, $items);

            return $line->refresh();
        });
    }

    /** Card steppers: change the line of this product and unit by ±delta, or start it. */
    public function adjust(User $user, Product $product, SellingUnit $unit, int $delta): void
    {
        $this->change($this->cartFor($user), function (Cart $cart) use ($user, $product, $unit, $delta) {
            $line = $cart->lines()->where('product_id', $product->id)->where('selling_unit_id', $unit->id)->first();
            if ($line) {
                $this->setQuantity($line, $line->quantity + $delta);
            } elseif ($delta > 0) {
                $this->addLine($user, $product, $unit, [], $delta);
            }
        });
    }

    /** Change a line's total quantity by stepping (cart page stepper). Null when the line is gone. */
    public function updateQuantity(CartLine $line, int $quantity): ?CartLine
    {
        return $this->change($line->cart, function (Cart $cart) use ($line, $quantity) {
            $line = $cart->lines()->find($line->id); // removed, or ordered, in another tab

            return $line ? $this->setQuantity($line, $quantity) : null;
        });
    }

    private function setQuantity(CartLine $line, int $quantity): ?CartLine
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
        $cart->loadMissing(['lines.product.variants', 'lines.product.category', 'lines.sellingUnit', 'lines.items']);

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
        $lines = $this->quickOrderLines($text);
        $products = $this->productsIn($lines);

        return $this->change($this->cartFor($user), fn () => array_map(fn (string $raw) => $this->quickOrderLine($user, $raw, $products), $lines));
    }

    /**
     * The same lines without adding them: what each one is, or why it cannot be ordered.
     *
     * @return list<array{line: string, ok: bool, message: string, product: Product|null, unit: SellingUnit|null, quantity: int, items: array<int, int>, similar: list<Product>}>
     */
    public function readQuickOrder(string $text): array
    {
        $lines = $this->quickOrderLines($text);
        $products = $this->productsIn($lines);

        return array_map(function (string $raw) use ($products) {
            $read = $this->readQuickOrderLine($raw, $products);
            if ($read['ok'] && $read['product'] && $read['unit']) {
                try {
                    $this->assertSellable($read['product'], $read['unit']);
                    $read['items'] = $this->evenSplit($read['product'], $read['unit'], $read['quantity']);
                    $this->assertQuantities($read['product'], $read['unit'], $read['items']);
                } catch (BusinessRuleViolation $e) {
                    return ['ok' => false, 'message' => $e->getMessage()] + $read;
                }
            }

            return $read;
        }, $lines);
    }

    /** @return list<string> */
    private function quickOrderLines(string $text): array
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\r\n|\r|\n/', $text) ?: []), fn (string $l) => $l !== ''));
        // Only a header such as "SKU, quantity" is skipped; "SKU-100, 2" is an item.
        if ($lines !== [] && preg_match('/^(?:sku|item(?: number)?)(?:[\s,;][a-z\s,;]*)?$/i', $lines[0])) {
            array_shift($lines);
        }
        if (count($lines) > self::QUICK_LINES) {
            throw new BusinessRuleViolation('That is a list of '.count($lines).' lines. Send up to '.self::QUICK_LINES.' at a time.');
        }

        return $lines;
    }

    /**
     * "MX488, 2 dozen" → item number, quantity, word, and the number in "3 boxes of 24".
     *
     * Item numbers are free text ("AB/12.5"): everything up to the separator, or without one up to the last number.
     *
     * @return array{string, int, string, int|null}|null
     */
    private function splitQuickOrderLine(string $raw): ?array
    {
        if (preg_match('/^(.+?)[\s,;]+(\d{1,6})\s*(box(?:es)?)\s+of\s+(\d{1,6})$/i', $raw, $m)) {
            return [trim($m[1]), (int) $m[2], $m[3], (int) $m[4]];
        }

        return preg_match('/^(.+?)\s*[,;\t]\s*(\d{1,6})\s*[,;]?\s*([A-Za-z]*)$/', $raw, $m)
            || preg_match('/^(.+)\s+(\d{1,6})\s*([A-Za-z]*)$/', $raw, $m) ? [trim($m[1]), (int) $m[2], $m[3], null] : null;
    }

    /**
     * The products of all lines in one query.
     *
     * @param  list<string>  $lines
     * @return Collection<string, Product> by item number in small letters
     */
    private function productsIn(array $lines): Collection
    {
        $numbers = array_filter(array_map(fn (string $raw) => mb_strtolower($this->splitQuickOrderLine($raw)[0] ?? ''), $lines), fn (string $n) => $n !== '');

        return Product::active()->with(['variants', 'sellingUnits', 'category', 'media'])
            ->whereIn(DB::raw('lower(item_number)'), array_values(array_unique($numbers)))->get()
            ->toBase()->keyBy(fn (Product $p) => mb_strtolower($p->item_number));
    }

    /**
     * @param  Collection<string, Product>  $products
     * @return array{line: string, ok: bool, message: string}
     */
    private function quickOrderLine(User $user, string $raw, Collection $products): array
    {
        $read = $this->readQuickOrderLine($raw, $products);
        if (! $read['ok'] || ! $read['product'] || ! $read['unit']) {
            return ['line' => $raw, 'ok' => false, 'message' => $read['message']];
        }
        try {
            $this->addLine($user, $read['product'], $read['unit'], $this->evenSplit($read['product'], $read['unit'], $read['quantity']));
        } catch (BusinessRuleViolation $e) {
            return ['line' => $raw, 'ok' => false, 'message' => $e->getMessage()];
        }

        return ['line' => $raw, 'ok' => true, 'message' => $read['message']];
    }

    /**
     * @param  Collection<string, Product>  $products
     * @return array{line: string, ok: bool, message: string, product: Product|null, unit: SellingUnit|null, quantity: int, items: array<int, int>, similar: list<Product>}
     */
    private function readQuickOrderLine(string $raw, Collection $products): array
    {
        /** @param list<Product> $similar */
        $no = fn (string $message, array $similar = []): array => ['line' => $raw, 'ok' => false, 'message' => $message, 'product' => null, 'unit' => null, 'quantity' => 0, 'items' => [], 'similar' => array_values($similar)];

        $parts = $this->splitQuickOrderLine($raw);
        if ($parts === null) {
            return $no('Write it as "item number, quantity", for example "MX488, 2 dozen".');
        }
        [$number, $count, $word, $of] = $parts;

        $product = $products->get(mb_strtolower($number));
        if (! $product) {
            return $no('We could not find “'.$number.'”.', $this->similarItems($number));
        }

        $type = $this->unitFromWord($word);
        $single = $product->unit(SellingUnitType::Single);
        // "3 boxes" are its own boxes when it has no displays.
        $byBox = $type === SellingUnitType::Display && ! $product->unit($type) && $single?->isDozen();
        $type = $byBox ? SellingUnitType::Single : $type;
        $unit = $product->unit($type);
        if (! $unit) {
            return $no($product->name.' is not sold by the '.$type->value.'.'.($single?->isDozen() ? ' Order it by the '.$single->soldBy($product).'.' : ''));
        }
        $holds = $unit->box() ?? $unit->base_qty;
        if ($of !== null && $of !== $holds) {
            return $no('One box of '.$product->name.' holds '.$holds.', not '.$of.'.');
        }

        // "4 dozen" of beads is 48 packs; "24 pieces" of a gloss sold by the dozen is 2 dozen.
        $word = strtolower(rtrim($word, 's'));
        $pieces = $count * match (true) {
            // A product counted in dozens: "2 dozen" is 2 of its base unit, not 24.
            in_array($word, ['dozen', 'dz'], true) && $product->base_unit !== BaseUnit::Dozen => SellingUnit::DOZEN,
            $unit->isWholeDozen() && in_array($word, ['piece', 'pc', 'pack', 'bottle'], true) => 1,
            // A number alone counts what buyers order it by: "238, 4" is 4 dozen, as "MX488, 4" is.
            $word === '' || $byBox => $unit->lot() * $unit->base_qty,
            default => $unit->base_qty,
        };
        if ($type === SellingUnitType::Single && $pieces % $unit->base_qty !== 0) {
            return $no($product->name.' '.$this->boxRule($product, $unit));
        }
        $qty = $type === SellingUnitType::Single ? intdiv($pieces, $unit->base_qty) : $count;

        return ['line' => $raw, 'ok' => true, 'message' => 'Added '.$qty.' '.$unit->words($qty, $product).' of '.$product->name.'.', 'product' => $product, 'unit' => $unit, 'quantity' => $qty, 'items' => [], 'similar' => []];
    }

    /**
     * "Did you mean": item numbers one or two letters away, or that hold what was typed.
     *
     * @return list<Product>
     */
    private function similarItems(string $typed): array
    {
        $typed = mb_strtolower(mb_substr(trim($typed), 0, 60));
        $this->catalog ??= Product::active()->get(['id', 'name', 'item_number'])->toBase();
        $near = $this->catalog->map(function (Product $p) use ($typed) {
            $item = mb_strtolower($p->item_number);
            $holds = strlen($typed) >= 2 && (str_contains($item, $typed) || str_contains($typed, $item) || str_contains(mb_strtolower($p->name), $typed));

            return ['product' => $p, 'far' => $holds ? 0 : levenshtein($typed, $item)];
        })
            ->filter(fn (array $x) => $x['far'] <= min(2, intdiv(strlen($typed), 2)))
            ->sortBy('far')->take(3);

        return array_values($near->pluck('product')->all());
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
                $items = $line->items->mapWithKeys(fn ($i) => [(int) $i->variant_id => $unit->wholeSteps((int) ceil($i->quantity * $line->base_qty_per_unit / $unit->base_qty))])->all();
                $this->addLine($user, $product, $unit, $items);
                if ($unit->isDozen() && array_sum($items) * $unit->base_qty > $line->quantity * $line->base_qty_per_unit) {
                    $notes[] = $product->name.' is now sold by the '.$unit->soldBy($product).', so you get a little more than last time.';
                }
            } catch (BusinessRuleViolation $e) {
                $notes[] = $e->getMessage();
            }
        }

        return $notes;
    }

    // ---------------------------------------------------------------------

    /**
     * Holds the cart while it changes. The cart exists before the transaction starts, and locking it is the first thing
     * inside: MySQL shows a transaction the data as it was at its first ordinary read.
     *
     * @template T
     *
     * @param  Closure(Cart): T  $change
     * @return T
     */
    private function change(Cart $cart, Closure $change): mixed
    {
        return DB::transaction(fn () => $change(Cart::query()->lockForUpdate()->findOrFail($cart->id)), attempts: 3);
    }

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
                    ? $name.' '.$this->boxRule($product, $unit)
                    : $name.' is sold in steps of '.$unit->order_step.' '.$unit->words($unit->order_step, $product).'.');
            }
            $needed = $qty * $unit->base_qty;
            if ($checkStock && $needed > $variant->available()) {
                $max = intdiv($variant->available(), max(1, $unit->base_qty * $unit->lot()));
                throw new BusinessRuleViolation($product->name.($product->hasColors() ? ' ('.$variant->name.')' : '').': only '.Words::count($max, $unit->soldBy($product)).' in stock.');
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

    /** "is sold by the dozen: 12, 24, 36 packs and so on.", or "is sold in boxes of 24: 24, 48, 72 …". */
    private function boxRule(Product $product, SellingUnit $unit): string
    {
        $box = $unit->box() ?? SellingUnit::DOZEN;

        return ($box === SellingUnit::DOZEN ? 'is sold by the dozen' : 'is sold in '.Words::plural($unit->soldBy($product)))
            .': '.$box.', '.(2 * $box).', '.(3 * $box).' '.$product->base_unit->plural(2).' and so on.';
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
