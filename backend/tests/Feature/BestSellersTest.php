<?php

namespace Tests\Feature;

use App\Enums\OrderLineKind;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Models\BestSellerRanking;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The ten best sellers of the home page and their monthly ranking (docs/05 §9). */
class BestSellersTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->seedEverything();
        OrderLine::query()->delete();
    }

    public function test_the_home_page_shows_ten_the_ranking_first_and_then_what_sold_most(): void
    {
        $ranked = BestSellerRanking::orderBy('rank')->pluck('product_id')->all();
        $this->assertCount(6, $ranked);
        $others = Product::active()->whereNotIn('id', $ranked)->pluck('id')->all();
        $this->assertCount(8, $others);

        // Nothing sold yet: only the ranking.
        $this->assertSame($ranked, $this->best());

        $this->sell(array_slice($others, 0, 6), '2026-12-05', [10, 60, 30, 50, 20, 40]);
        $this->sell([$others[6]], '2026-12-06', [900], OrderStatus::Cancelled);
        $this->sell([$others[7]], '2026-10-20', [900]); // too long ago
        $expected = [...$ranked, $others[1], $others[3], $others[5], $others[2]];
        $this->assertSame($expected, $this->best());

        // The same for a store that is signed in, with prices.
        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->assertSame($expected, $this->best());
        $this->assertStringContainsString('"price"', (string) json_encode($this->getJson('/api/home')->json('bestSellers')));

        // A product that leaves the store leaves the list, and the next one comes in.
        Product::whereKey($ranked[0])->update(['status' => ProductStatus::Draft]);
        $this->assertSame([...array_slice($expected, 1), $others[4]], $this->best());
    }

    public function test_the_monthly_ranking_holds_the_ten_products_that_stores_reorder(): void
    {
        $ids = Product::active()->orderBy('id')->pluck('id')->all();
        $this->assertCount(14, $ids);
        $this->sell(array_slice($ids, 0, 12), '2026-12-04', range(12, 1));
        $this->sell([$ids[11]], '2026-12-18', [1]); // the same store again: a reorder counts more than units
        $this->sell([$ids[13]], '2026-11-30', [900]);
        Product::whereKey($ids[0])->update(['status' => ProductStatus::Draft]);

        $this->travelTo('2027-01-01 08:00:00');
        $this->artisan('catalog:refresh-best-sellers')->assertSuccessful();

        $this->assertSame(
            [$ids[11], ...array_slice($ids, 1, 9)],
            BestSellerRanking::where('period', BestSellerRanking::max('period'))->orderBy('rank')->pluck('product_id')->all(),
        );
        $this->assertSame([$ids[11], ...array_slice($ids, 1, 9)], $this->best());
    }

    /** @return list<int> */
    private function best(): array
    {
        return $this->getJson('/api/home')->assertOk()->json('bestSellers.*.id');
    }

    /**
     * One order of the demo store with these products.
     *
     * @param  list<int>  $products
     * @param  list<int>  $quantities
     */
    private function sell(array $products, string $day, array $quantities, OrderStatus $status = OrderStatus::Delivered): void
    {
        $order = Order::where('company_id', $this->user('buyer@lumiere.test')->company_id)->firstOrFail()->replicate();
        $order->forceFill(['number' => 'T-'.$day.'-'.$status->value, 'placed_at' => $day.' 12:00:00', 'status' => $status])->save();
        foreach ($products as $i => $id) {
            $product = Product::findOrFail($id);
            OrderLine::forceCreate([
                'order_id' => $order->id, 'kind' => OrderLineKind::Single, 'product_id' => $id, 'product_name' => $product->name,
                'unit_label' => 'Dozen', 'quantity' => $quantities[$i], 'unit_price_cents' => 100,
                'line_regular_cents' => 100 * $quantities[$i], 'line_total_cents' => 100 * $quantities[$i],
            ]);
        }
    }
}
