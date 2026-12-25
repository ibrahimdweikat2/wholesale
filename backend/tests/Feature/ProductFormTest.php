<?php

namespace Tests\Feature;

use App\Enums\SellingUnitType;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Stock;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Back office: products, offers and the catalog filters that depend on them. */
class ProductFormTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->actingAs($this->user('admin@lumiere.test'));
    }

    #[TestWith([''])]
    #[TestWith(['0'])]
    #[TestWith(['-5'])]
    #[TestWith(['abc'])]
    public function test_a_unit_that_is_on_needs_a_price(string $price): void
    {
        $perfume = $this->product('AF-9PM-100');

        $this->save($perfume, fn (array $body) => array_replace_recursive($body, ['units' => [2 => ['price' => $price]]]))->assertJsonValidationErrorFor('units.2.price');

        $this->assertSame(54000, $perfume->unit(SellingUnitType::Carton)->fresh()->price_cents);
    }

    public function test_a_unit_that_is_off_or_a_draft_may_miss_its_price(): void
    {
        $perfume = $this->product('AF-9PM-100');

        $this->save($perfume, fn (array $body) => array_replace_recursive($body, ['units' => [2 => ['price' => '', 'enabled' => false]]]))->assertOk();
        $this->save($perfume, fn (array $body) => array_replace_recursive($body, ['status' => 'draft', 'units' => [2 => ['price' => '', 'enabled' => true]]]))->assertOk();
        // Publishing the draft asks for it.
        $this->save($perfume, fn (array $body) => ['status' => 'active'] + $body)->assertJsonValidationErrorFor('units.2.price');
        $this->save($perfume, fn (array $body) => array_replace_recursive($body, ['status' => 'active', 'units' => [2 => ['price' => '$1,234.50']]]))->assertOk();
        $this->assertSame(123450, $this->product('AF-9PM-100')->unit(SellingUnitType::Carton)->price_cents);
    }

    public function test_saving_a_product_keeps_the_units_that_shipped_meanwhile(): void
    {
        $gloss = $this->product('MX425');
        $variant = $gloss->variants->first();
        $opened = $this->form($gloss);
        app(Stock::class)->adjust($variant, -72, 'ship');

        // A typo fix: the stock field was not touched.
        $this->putJson("/api/admin/products/{$gloss->id}", ['name' => 'Berry lip gloss'] + $opened)->assertOk()->assertJsonPath('toast.message', 'Saved. Stores see it now.');
        $this->assertSame(1440 - 72, $variant->fresh()->stock_on_hand);

        // 10 dozen more arrived: they are added to what is there now, and the admin sees the result.
        $opened['variants'][0]['stock'] += 120;
        $this->putJson("/api/admin/products/{$gloss->id}", $opened)->assertOk()->assertJsonPath('toast.message', fn (string $m) => str_contains($m, 'Default 124 dozen'));
        $this->assertSame(1440 - 72 + 120, $variant->fresh()->stock_on_hand);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $variant->id, 'delta' => 120, 'reason' => 'adjust']);

        unset($opened['variants'][0]['stock_was']);
        $this->putJson("/api/admin/products/{$gloss->id}", $opened)->assertJsonValidationErrorFor('variants.0.stock');
    }

    public function test_colors_can_swap_names_and_duplicates_are_refused(): void
    {
        $wood = $this->product('256');
        [$a, $b] = $wood->variants->pluck('id')->all();

        $this->save($wood, fn (array $body) => array_replace_recursive($body, ['variants' => [['name' => 'Dark wood'], ['name' => 'Natural']]]))->assertOk();
        $this->assertSame(['Dark wood', 'Natural'], [ProductVariant::find($a)->name, ProductVariant::find($b)->name]);

        $this->save($wood, fn (array $body) => array_replace_recursive($body, ['variants' => [['name' => 'natural'], ['name' => 'Natural']]]))->assertJsonValidationErrorFor('variants.0.name');

        // The same new color sent twice, as from a form that was open before the first save.
        $opened = $this->form($wood);
        $opened['variants'][] = ['name' => 'Walnut', 'hex' => '#5C4033', 'stock' => 24, 'active' => true];
        $this->putJson("/api/admin/products/{$wood->id}", $opened)->assertOk();
        $this->putJson("/api/admin/products/{$wood->id}", $opened)->assertJsonValidationErrorFor('variants.2.name');
        $this->assertSame(24, $wood->variants()->where('name', 'Walnut')->value('stock_on_hand'));
    }

    public function test_a_form_that_is_older_does_not_take_out_what_a_colleague_added(): void
    {
        $beads = $this->product('321');
        $old = $this->form($beads);
        $photo = $beads->media()->create(['path' => 'products/new.webp', 'alt' => 'New', 'sort' => 9]);
        $color = $beads->variants()->create(['name' => 'Added meanwhile', 'hex' => '#00CED1', 'stock_on_hand' => 0]);
        Storage::disk('public')->put('products/new.webp', 'photo');

        $this->putJson("/api/admin/products/{$beads->id}", $old)->assertOk();
        $this->assertNotNull($photo->fresh());
        $this->assertTrue((bool) $color->fresh()->is_active);
        Storage::disk('public')->assertExists('products/new.webp');

        // Taken out on purpose, in a form that shows both.
        $new = $this->form($beads);
        $new['media_order'] = array_values(array_diff($new['media_order'], [$photo->id]));
        $new['variants'] = array_values(array_filter($new['variants'], fn (array $v) => $v['id'] !== $color->id));
        $this->putJson("/api/admin/products/{$beads->id}", $new)->assertOk();
        $this->assertNull($photo->fresh());
        $this->assertFalse((bool) $color->fresh()->is_active);
        Storage::disk('public')->assertMissing('products/new.webp');
    }

    public function test_a_new_product_is_counted_in_pieces(): void
    {
        $page = $this->getJson('/api/admin/products/create')->assertOk()->json();

        $this->assertSame('Piece', collect($page['units'])->firstWhere('type', 'single')['label']);
    }

    public function test_the_low_stock_filter_counts_and_pages_only_low_products(): void
    {
        $low = fn () => $this->getJson('/api/admin/products?status=low')->assertOk();
        $this->assertContains('321', array_column($low()->json('rows'), 'sku'), 'Orange and Gold hold 18');

        ProductVariant::query()->update(['stock_on_hand' => 100000, 'stock_reserved' => 0]);
        $this->assertSame(0, $low()->json('pagination.total'));

        // 40 newer products push the only low one off the first page of the full list.
        $one = $this->product('MX425');
        $one->variants()->update(['stock_on_hand' => 500, 'stock_reserved' => 300]);
        Product::query()->toBase()->where('id', $one->id)->update(['updated_at' => now()->subYear()]);
        foreach (range(1, 40) as $i) {
            $one->replicate()->fill(['item_number' => "N$i", 'slug' => "n$i"])->save();
        }
        $this->assertSame([['MX425'], 1], [array_column($low()->json('rows'), 'sku'), $low()->json('pagination.total')]);
    }

    public function test_offers_start_and_end_at_midnight_at_the_store(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $body = ['name' => 'Year end', 'type' => 'percent', 'value' => '50', 'target_type' => 'products', 'target_ids' => [$this->product('AF-9PM-100')->id], 'unit_scope' => 'any', 'starts_at' => '2026-12-20', 'ends_at' => '2026-12-31', 'show_on_sales' => true];
        $this->postJson('/api/admin/offers', $body)->assertOk();
        $offer = Offer::where('name', 'Year end')->firstOrFail();

        // America/Chicago is 6 hours behind UTC in December.
        $this->assertSame(['2026-12-20 06:00:00', '2027-01-01 05:59:59'], [$offer->starts_at->format('Y-m-d H:i:s'), $offer->ends_at->format('Y-m-d H:i:s')]);
        foreach (['2026-12-19 23:59' => 'Scheduled', '2026-12-20 00:01' => 'Active', '2026-12-31 23:30' => 'Active', '2027-01-01 00:01' => 'Ended'] as $at => $status) {
            $this->travelTo(now()->parse($at, 'America/Chicago'));
            $this->assertSame($status, $offer->status(), $at);
        }

        $this->travelTo('2026-12-21 12:00:00');
        $page = $this->getJson('/api/admin/offers?edit='.$offer->id)->assertOk();
        $this->assertSame(['2026-12-20', '2026-12-31'], [$page->json('editing.starts_at'), $page->json('editing.ends_at')]);
        $this->assertSame('Dec 20 to Dec 31', collect($page->json('offers'))->firstWhere('id', $offer->id)['dates']);
        $this->assertSame('Ends Dec 31', $offer->endsLabel());
    }

    public function test_the_migration_moves_saved_offers_to_store_midnight(): void
    {
        $form = Offer::create(['name' => 'Form', 'type' => 'percent', 'value' => 100, 'target_type' => 'products', 'unit_scope' => 'any', 'starts_at' => '2026-12-01 00:00:00', 'ends_at' => '2026-12-31 23:59:59']);
        $exact = Offer::create(['name' => 'Exact', 'type' => 'percent', 'value' => 100, 'target_type' => 'products', 'unit_scope' => 'any', 'starts_at' => '2026-12-01 08:30:00', 'ends_at' => null]);

        (require database_path('migrations/2026_12_18_000100_review_fixes.php'))->up();

        $this->assertTrue($form->fresh()->starts_at->equalTo(BusinessCalendar::startOfDay('2026-12-01')));
        $this->assertSame('Dec 31', $form->fresh()->endsOn());
        $this->assertSame('2026-12-01 08:30:00', $exact->fresh()->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_guests_cannot_sort_by_wholesale_price(): void
    {
        $skus = fn (string $url) => array_column($this->getJson($url)->assertOk()->json('products.data'), 'itemNumber');
        $this->assertNotSame($skus('/api/catalog'), $skus('/api/catalog?sort=price'));

        // By the price on the card: a dozen of beads at $1.00 a pack comes after a perfume of $5.00.
        $this->product('AF-9PM-100')->unit(SellingUnitType::Single)->update(['price_cents' => 500]);
        $cards = $this->getJson('/api/catalog?sort=price&show=1000')->json('products.data');
        $shown = array_map(fn (array $p) => collect($p['units'])->firstWhere('id', $p['defaultUnitId'])['effective'], $cards);
        $sorted = $shown;
        sort($sorted);
        $this->assertSame($sorted, $shown);
        $order = array_column($cards, 'itemNumber');
        $this->assertLessThan(array_search('321', $order, true), array_search('AF-9PM-100', $order, true));

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->assertSame($skus('/api/catalog'), $skus('/api/catalog?sort=price'));
        $this->getJson('/api/catalog?sort=price')->assertJsonPath('canSortByPrice', false)->assertJsonPath('filters.sort', 'best');
    }

    public function test_the_bead_size_filter_matches_the_whole_size(): void
    {
        $skus = fn (string $size) => collect($this->getJson('/api/catalog?bead_size[]='.urlencode($size))->assertOk()->json('products.data'))->pluck('itemNumber')->sort()->values()->all();

        $this->assertSame(['238', '486'], $skus('12 mm'));
        $this->assertSame(['321'], $skus('9 mm'));
        $this->assertSame([], $skus('1'));
        $this->assertSame([], $skus('%'));
    }

    #[TestWith(['/api/catalog?q[]=a&sort[]=b&color[][]=c&bead_size[][]=d&brand[][]=e&sold_as[][]=f'])]
    #[TestWith(['/api/admin/orders?q[]=a&status[]=b&selected[]=c'])]
    #[TestWith(['/api/admin/products?q[]=a&status[]=b'])]
    #[TestWith(['/api/admin/customers?q[]=a&status[]=b&selected[]=c'])]
    #[TestWith(['/api/admin/applications?tab[]=a&selected[]=c'])]
    #[TestWith(['/api/admin/payments?tab[]=a'])]
    #[TestWith(['/api/admin/offers?edit[]=a'])]
    public function test_lists_in_the_query_string_are_ignored(string $url): void
    {
        $this->getJson($url)->assertOk();
    }

    private function product(string $sku): Product
    {
        return Product::with(['variants', 'sellingUnits'])->where('item_number', $sku)->firstOrFail();
    }

    /**
     * What the product form sends when nothing was changed.
     *
     * @return array<string, mixed>
     */
    private function form(Product $product): array
    {
        $page = $this->getJson("/api/admin/products/{$product->id}/edit")->assertOk()->json();
        $p = $page['product'];

        return [
            ...collect($p)->only(['name', 'item_number', 'brand_id', 'category_id', 'description', 'base_unit', 'status', 'ground_only', 'ships_free', 'show_new', 'low_stock_threshold', 'variant_label', 'specs', 'packaging'])->all(),
            'units' => $page['units'],
            'variants' => array_map(fn (array $v) => $v + ['stock_was' => $v['stock']], $p['variants']),
            'media_order' => array_column($p['media'], 'id'),
            'media_known' => array_column($p['media'], 'id'),
            'variants_known' => array_column($p['variants'], 'id'),
        ];
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    private function save(Product $product, callable $change): TestResponse
    {
        return $this->putJson("/api/admin/products/{$product->id}", $change($this->form($product)));
    }
}
