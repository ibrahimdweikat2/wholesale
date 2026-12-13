<?php

namespace App\Services;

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
            ->with('product')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($variantQty as $variantId => $qty) {
            /** @var ProductVariant|null $variant */
            $variant = $variants->get($variantId);
            if ($variant === null || $variant->available() < $qty) {
                throw new InsufficientStock(($variant?->product->name ?? 'An item').($variant ? ' ('.$variant->name.')' : '').' has only '.($variant?->available() ?? 0).' left.');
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
                ->lockForUpdate()->get();

            foreach ($reservations as $r) {
                ProductVariant::whereKey($r->variant_id)->update([
                    'stock_reserved' => DB::raw('CASE WHEN stock_reserved >= '.(int) $r->quantity.' THEN stock_reserved - '.(int) $r->quantity.' ELSE 0 END'),
                ]);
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
                ->lockForUpdate()->get();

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
                $units = $line->kind->value === 'mixed'
                    ? $item->quantity * $line->quantity
                    : $item->quantity * $line->base_qty_per_unit;
                $qty[$item->variant_id] = ($qty[$item->variant_id] ?? 0) + $units;
            }
        }

        DB::transaction(fn () => $this->reserve($order, $qty, $expiresAt));
    }

    public function adjust(ProductVariant $variant, int $delta, string $reason, ?User $user = null, ?string $note = null): void
    {
        DB::transaction(function () use ($variant, $delta, $reason, $user, $note) {
            $locked = ProductVariant::lockForUpdate()->findOrFail($variant->id);
            $locked->update(['stock_on_hand' => max(0, $locked->stock_on_hand + $delta)]);
            StockMovement::create([
                'variant_id' => $locked->id,
                'delta' => $delta,
                'reason' => $reason,
                'user_id' => $user?->id,
                'note' => $note,
            ]);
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
