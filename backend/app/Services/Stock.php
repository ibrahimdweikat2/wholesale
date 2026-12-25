<?php

namespace App\Services;

use App\Enums\OrderLineKind;
use App\Exceptions\InsufficientStock;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Stock reservations, releases and consumption in base units (docs/05 §7). */
final class Stock
{
    /**
     * Reserve base units per variant for an order. Must run inside a transaction.
     *
     * @param  array<int, int>  $variantQty  variant id => base units
     *
     * @throws InsufficientStock
     */
    public function reserve(Order $order, array $variantQty, ?CarbonInterface $expiresAt = null): void
    {
        $variants = ProductVariant::query()
            ->whereIn('id', array_keys($variantQty))
            ->with(['product.category', 'product.sellingUnits'])
            ->orderBy('id') // always in the same order, so two orders cannot wait for each other
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($variantQty as $variantId => $qty) {
            /** @var ProductVariant|null $variant */
            $variant = $variants->get($variantId);
            if ($variant === null || $variant->available() < $qty) {
                throw new InsufficientStock(($variant?->product->name ?? 'An item').($variant ? ' ('.$variant->name.')' : '').' has only '.($variant?->product->stockText($variant->available()) ?? 'none').' left.');
            }
        }

        foreach ($variantQty as $variantId => $qty) {
            $variant = $variants->get($variantId);
            $variant->increment('stock_reserved', $qty);
            StockReservation::create([
                'order_id' => $order->id,
                'variant_id' => $variantId,
                'quantity' => $qty,
                'expires_at' => $expiresAt,
            ]);
            $this->movement($variantId, 0, 'reserve', $order->id, $qty.' reserved');
        }
    }

    /** Release every active reservation of an order. */
    public function release(Order $order, string $note = 'released'): void
    {
        DB::transaction(function () use ($order, $note) {
            $reservations = StockReservation::where('order_id', $order->id)
                ->whereNull('released_at')->whereNull('consumed_at')
                ->orderBy('variant_id')->lockForUpdate()->get();

            foreach ($reservations as $r) {
                $variant = ProductVariant::query()->lockForUpdate()->find($r->variant_id);
                $variant?->update(['stock_reserved' => max(0, $variant->stock_reserved - $r->quantity)]);
                $r->update(['released_at' => now()]);
                $this->movement($r->variant_id, 0, 'release', $order->id, $r->quantity.' '.$note);
            }
        });
    }

    /** Ship: remove units from stock on hand and close the reservations. */
    public function consume(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $reservations = StockReservation::where('order_id', $order->id)
                ->whereNull('released_at')->whereNull('consumed_at')
                ->orderBy('variant_id')->lockForUpdate()->get();

            foreach ($reservations as $r) {
                $variant = ProductVariant::lockForUpdate()->find($r->variant_id);
                if ($variant === null) {
                    continue;
                }
                $variant->update([
                    'stock_on_hand' => max(0, $variant->stock_on_hand - $r->quantity),
                    'stock_reserved' => max(0, $variant->stock_reserved - $r->quantity),
                ]);
                $r->update(['consumed_at' => now()]);
                $this->movement($r->variant_id, -$r->quantity, 'ship', $order->id);
            }
        });
    }

    /** Re-reserve the units of an order whose hold expired (or that was never reserved). */
    public function rereserve(Order $order, ?CarbonInterface $expiresAt = null): void
    {
        $order->loadMissing('lines.items');
        $qty = [];
        foreach ($order->lines as $line) {
            foreach ($line->items as $item) {
                if ($item->variant_id === null) {
                    continue;
                }
                // Mixed cartons (older orders only) count their items per carton.
                $units = $line->kind === OrderLineKind::Mixed
                    ? $item->quantity * $line->quantity
                    : $item->quantity * $line->base_qty_per_unit;
                $qty[$item->variant_id] = ($qty[$item->variant_id] ?? 0) + $units;
            }
        }

        DB::transaction(fn () => $this->reserve($order, $qty, $expiresAt));
    }

    /**
     * Add (or take away) units by hand. A change, never a new total: units that shipped in the meantime stay shipped.
     *
     * @return int the stock on hand afterwards
     */
    public function adjust(ProductVariant $variant, int $delta, string $reason, ?User $user = null, ?string $note = null): int
    {
        return DB::transaction(function () use ($variant, $delta, $reason, $user, $note) {
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            $before = $locked->stock_on_hand;
            $after = max(0, $before + $delta);
            $locked->update(['stock_on_hand' => $after]);
            StockMovement::create([
                'variant_id' => $locked->id,
                'delta' => $after - $before,
                'reason' => $reason,
                'user_id' => $user?->id,
                'note' => $note,
            ]);

            return $after;
        });
    }

    private function movement(int $variantId, int $delta, string $reason, ?int $orderId, ?string $note = null): void
    {
        StockMovement::create([
            'variant_id' => $variantId,
            'delta' => $delta,
            'reason' => $reason,
            'order_id' => $orderId,
            'user_id' => auth()->id(),
            'note' => $note,
        ]);
    }
}
