<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\BestSellerRanking;
use App\Models\OrderLine;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The products that stores buy again and again (docs/05 §9). */
class BestSellers
{
    /** So many are ranked every month, and so many show on the home page. */
    public const TOP = 10;

    /**
     * What was really sold in these days, best first: by the number of stores that ordered the product twice or more,
     * then by units.
     *
     * @return Collection<int, array{product_id: int, reorders: int, units: int}>
     */
    public function sold(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return OrderLine::query()
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->whereIn('order_lines.product_id', Product::active()->select('id'))
            ->whereBetween('orders.placed_at', [$from, $to])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])
            ->groupBy('order_lines.product_id', 'orders.company_id')
            ->select('order_lines.product_id', DB::raw('COUNT(DISTINCT orders.id) as orders_count'), DB::raw('SUM(order_lines.quantity * order_lines.base_qty_per_unit) as units'))
            ->toBase()->get()
            ->groupBy('product_id')->map(fn ($g, $productId) => [
                'product_id' => (int) $productId,
                'reorders' => $g->filter(fn ($r) => $r->orders_count >= 2)->count(),
                'units' => (int) $g->sum('units'),
            ])->sortBy([['reorders', 'desc'], ['units', 'desc']])->values();
    }

    /**
     * The ranking of the month (the hand-picked products before the first one). When it is shorter than ten, the
     * products that sold best since the start of last month come after it.
     *
     * @param  list<string>  $with
     * @return Collection<int, Product>
     */
    public function top(array $with = []): Collection
    {
        $ids = BestSellerRanking::where('period', BestSellerRanking::max('period'))->orderBy('rank')->pluck('product_id');
        if ($ids->isEmpty()) {
            $ids = Product::whereNotNull('best_seller_sort')->orderBy('best_seller_sort')->pluck('id');
        }

        $find = fn (Collection $ids) => Product::active()->with($with)->findMany($ids)->sortBy(fn (Product $p) => $ids->search($p->id))->values();
        $top = $find($ids->take(self::TOP));
        if ($top->count() < self::TOP) {
            $more = $this->sold(now()->subMonthNoOverflow()->startOfMonth(), now())->pluck('product_id')
                ->diff($top->pluck('id'))->take(self::TOP - $top->count())->values();
            $top = $top->concat($find($more));
        }

        return $top->values();
    }
}
