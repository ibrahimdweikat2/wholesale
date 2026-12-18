<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Http\Presenters\ProductPresenter;
use App\Models\BestSellerRanking;
use App\Models\OrderLine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Monthly "Best sellers this month" (docs/05 §9): rank products by reorders in the previous
 * calendar month (distinct stores that bought the product in 2+ orders), ties by units sold.
 */
class RefreshBestSellers extends Command
{
    protected $signature = 'catalog:refresh-best-sellers';

    protected $description = 'Rebuild the monthly best seller ranking';

    public function handle(): int
    {
        $from = now()->subMonthNoOverflow()->startOfMonth();
        $to = now()->subMonthNoOverflow()->endOfMonth();

        $rows = OrderLine::query()
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->whereNotNull('order_lines.product_id')
            ->whereBetween('orders.placed_at', [$from, $to])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])
            ->groupBy('order_lines.product_id', 'orders.company_id')
            ->select('order_lines.product_id', 'orders.company_id', DB::raw('COUNT(DISTINCT orders.id) as orders_count'), DB::raw('SUM(order_lines.quantity * order_lines.base_qty_per_unit) as units'))
            ->toBase()->get();

        $ranked = $rows->groupBy('product_id')->map(fn ($g, $productId) => [
            'product_id' => (int) $productId,
            'reorders' => $g->filter(fn ($r) => $r->orders_count >= 2)->count(),
            'units' => (int) $g->sum('units'),
        ])->sortBy([['reorders', 'desc'], ['units', 'desc']])->values()->take(6);

        if ($ranked->isEmpty()) {
            $this->warn('No paid orders last month; keeping the current ranking.');

            return self::SUCCESS;
        }

        $period = now()->startOfMonth()->toDateString();
        DB::transaction(function () use ($ranked, $period) {
            BestSellerRanking::where('period', $period)->delete();
            foreach ($ranked as $i => $r) {
                BestSellerRanking::create(['period' => $period, 'product_id' => $r['product_id'], 'rank' => $i + 1, 'reorder_count' => $r['reorders'], 'units_sold' => $r['units']]);
            }
        });
        ProductPresenter::forgetBestSellers();

        $this->info('Ranked '.$ranked->count().' products for '.$period.'.');

        return self::SUCCESS;
    }
}
