<?php

namespace App\Console\Commands;

use App\Http\Presenters\ProductPresenter;
use App\Models\BestSellerRanking;
use App\Services\BestSellers;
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

    public function handle(BestSellers $best): int
    {
        $from = now()->subMonthNoOverflow()->startOfMonth();
        $to = now()->subMonthNoOverflow()->endOfMonth();

        $ranked = $best->sold($from, $to)->take(BestSellers::TOP);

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
