<?php

namespace Tests\Feature;

use App\Enums\SellingUnitType;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** A "dozen" that holds another number than 12, set per product (docs/05 §4, docs/10 ADR-038). */
class BoxSizeTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        Offer::query()->update(['paused_at' => now()]);
        $this->buyer = $this->user('buyer@lumiere.test');
        $this->buyer->cart->lines()->delete();
    }

    public function test_a_lip_gloss_can_come_in_boxes_of_24(): void
    {
        $gloss = $this->product('MX471');
        app(CartService::class)->addLine($this->buyer, $gloss, $gloss->unit(SellingUnitType::Single), [$gloss->variants[0]->id => 3]);
        $gloss->variants[0]->update(['stock_on_hand' => 250, 'stock_reserved' => 0]);

        $this->resize('MX471', 24, '30.00')->assertOk();

        $unit = $this->product('MX471')->unit(SellingUnitType::Single);
        $this->assertSame([24, 24, 1, 3000, 'Box of 24'], [$unit->box_qty, $unit->base_qty, $unit->order_step, $unit->price_cents, $unit->label]);

        $row = collect($this->getJson('/api/admin/products')->json('rows'))->firstWhere('sku', 'MX471');
        $this->assertSame(['10 boxes of 24', '$30.00 a box of 24'], [$row['stock'], $row['price']], '250 pieces are 10 full boxes');

        $this->actingAs($this->buyer);
        $shown = $this->getJson('/api/products/'.$gloss->slug)->assertOk()->json('product');
        $this->assertSame(['box of 24', 'boxes of 24', 1, 24, '24 pieces, one price', 3000], array_map(fn ($k) => $shown['units'][0][$k], ['soldBy', 'soldByPlural', 'lot', 'baseQty', 'sub', 'effective']));
        $this->assertStringStartsWith('By the box of 24 · ', $shown['packText']);

        // 3 dozen that waited in a cart are 36 pieces: 2 boxes.
        $line = $this->getJson('/api/cart')->assertOk()->json('lines.0');
        $this->assertSame(['box of 24', 'boxes of 24', 2, '$30.00 a box of 24', '$60.00'], [$line['word'], $line['words'], $line['count'], $line['each'], $line['total']]);
    }

    public function test_hair_beads_can_go_24_packs_of_a_color_at_a_time(): void
    {
        $this->resize('321', 24)->assertOk();
        $beads = $this->product('321');
        $unit = $beads->unit(SellingUnitType::Single);
        $this->assertSame([24, 1, 24, 24, 100, 'Pack', 24], [$unit->box_qty, $unit->base_qty, $unit->order_step, $unit->min_qty, $unit->price_cents, $unit->label, $unit->lot()]);

        $pink = $beads->variants->firstWhere('name', 'Pink');
        $pink->update(['stock_on_hand' => 490, 'stock_reserved' => 0]);
        $add = fn (int $packs) => $this->actingAs($this->buyer)->postJson('/api/cart/lines', ['product_id' => $beads->id, 'unit_id' => $unit->id, 'mode' => 'set', 'items' => [$pink->id => $packs]])->assertOk();
        $add(36)->assertJsonPath('toast.message', 'Hair beads 9 mm value pack (Pink) is sold in boxes of 24: 24, 48, 72 packs and so on.');
        $add(504)->assertJsonPath('toast.message', 'Hair beads 9 mm value pack (Pink): only 20 boxes of 24 in stock.');
        $add(48);

        $line = $this->getJson('/api/cart')->json('lines.0');
        $this->assertSame([2, 'box of 24', '$24.00 a box of 24', [['name' => 'Pink', 'count' => 2]]], [$line['count'], $line['word'], $line['each'], $line['colors']]);

        // Orange has 18 packs: enough for a dozen, not for a box.
        $stock = collect($this->getJson('/api/products/'.$beads->slug)->json('product.variants'))->pluck('stock', 'name');
        $this->assertSame(['Out of stock', 'In stock'], [$stock['Orange'], $stock['Pink']]);
    }

    public function test_the_catalog_filters_know_the_number(): void
    {
        $this->resize('256', 24)->assertOk();
        $this->product('256')->variants()->update(['stock_on_hand' => 23, 'stock_reserved' => 0]);
        $items = fn (string $filter) => collect($this->getJson('/api/catalog?show=100&'.$filter)->assertOk()->json('products.data'))->pluck('itemNumber');

        $this->assertTrue($items('sold_as[]=dozen')->contains('256'));
        $this->assertFalse($items('sold_as[]=single')->contains('256'));
        $this->assertFalse($items('in_stock=1')->contains('256'));
        $this->product('256')->variants()->update(['stock_on_hand' => 24]);
        $this->assertTrue($items('in_stock=1')->contains('256'));
        $this->getJson('/api/catalog/hair-beads')->assertJsonPath('facets.soldAs', ['dozen']);
    }

    #[TestWith(['2 boxes'])]
    #[TestWith(['2 boxes of 24'])]
    #[TestWith(['4 dozen'])]
    #[TestWith(['48 pieces'])]
    #[TestWith(['2'])]
    public function test_quick_order_reads_boxes(string $text): void
    {
        $this->resize('MX471', 24, '30.00')->assertOk();
        $this->actingAs($this->buyer)->postJson('/api/cart/quick-order/check', ['lines' => 'MX471, '.$text])->assertOk()
            ->assertJsonPath('items.0.quantity', 2)->assertJsonPath('items.0.words', 'boxes of 24')->assertJsonPath('items.0.totalCents', 6000);

        $this->resize('238', 24)->assertOk();
        $this->assertTrue(app(CartService::class)->quickOrder($this->buyer, '238 '.str_replace('pieces', 'packs', $text))[0]['ok']);
        $this->assertSame(48, $this->buyer->cart->lines()->firstOrFail()->quantity);
    }

    public function test_quick_order_explains_what_does_not_fit(): void
    {
        $this->resize('MX471', 24, '30.00')->assertOk();
        $say = fn (string $line) => app(CartService::class)->quickOrder($this->buyer, $line)[0]['message'];

        $this->assertStringEndsWith('is sold in boxes of 24: 24, 48, 72 pieces and so on.', $say('MX471, 3 dozen'));
        $this->assertStringEndsWith('holds 24, not 12.', $say('MX471, 2 boxes of 12'));
        $this->assertStringEndsWith('is not sold by the carton. Order it by the box of 24.', $say('MX471, 1 carton'));
        // A dozen is a box of 12.
        $this->assertSame('Added 2 dozen of Strawberry pom-pom lip gloss.', $say('MX425, 2 boxes of 12'));
        $this->assertSame(0, $this->buyer->cart->lines()->where('product_id', $this->product('MX471')->id)->count());
    }

    public function test_an_order_keeps_the_number_it_was_sold_with(): void
    {
        $this->resize('321', 24)->assertOk();
        $beads = $this->product('321');
        $pink = $beads->variants->firstWhere('name', 'Pink');
        $pink->update(['stock_on_hand' => 2000, 'stock_reserved' => 0]);
        app(CartService::class)->addLine($this->buyer, $beads, $beads->unit(SellingUnitType::Single), [$pink->id => 288]);
        $this->actingAs($this->buyer)->postJson('/api/checkout', [
            'address_id' => $this->buyer->company->addresses()->firstOrFail()->id, 'shipping_method' => 'ground', 'payment_method' => 'zelle',
        ])->assertOk();
        $order = Order::where('company_id', $this->buyer->company_id)->latest('id')->firstOrFail();

        $this->resize('321', 36)->assertOk();

        $this->actingAs($this->buyer);
        $line = $this->getJson('/api/account/orders/'.$order->number)->assertOk()->json('order.lines.0');
        $this->assertSame(['12 boxes of 24', '$24.00 a box of 24'], [$line['amount'], $line['eachText']]);

        // Ordered again, the 288 packs are 8 boxes of today.
        $this->postJson("/api/account/orders/{$order->number}/reorder")->assertOk();
        $this->assertSame(288, $this->buyer->cart->lines()->firstOrFail()->quantity);
        $this->resize('321', 60)->assertOk();
        $this->buyer->cart->lines()->delete();
        $notes = app(CartService::class)->reorder($this->buyer, $order->fresh());
        $this->assertSame(300, $this->buyer->cart->lines()->firstOrFail()->quantity);
        $this->assertSame(['Hair beads 9 mm value pack is now sold by the box of 60, so you get a little more than last time.'], $notes);
    }

    public function test_free_boxes_are_counted_and_named(): void
    {
        $this->resize('MX471', 24, '30.00')->assertOk();
        $gloss = $this->product('MX471');
        Offer::create(['name' => 'Free box', 'type' => 'buy_x_get_one', 'value' => 5, 'target_type' => 'products', 'unit_scope' => 'any', 'starts_at' => now()->subDay(), 'show_on_sales' => true])
            ->targets()->create(['target_id' => $gloss->id]);

        $this->actingAs($this->buyer);
        $card = collect($this->getJson('/api/sales')->assertOk()->json('items'))->firstWhere('itemNumber', 'MX471');
        $this->assertSame(['Buy 5 boxes of 24, get 1 free', '6 boxes of 24 for the price of 5'], [$card['saleBadge'], $card['salePack']]);

        app(CartService::class)->addLine($this->buyer, $gloss, $gloss->unit(SellingUnitType::Single), [$gloss->variants[0]->id => 6]);
        $this->getJson('/api/cart')->assertJsonPath('lines.0.free', '1 of your 6 boxes of 24 is free')->assertJsonPath('lines.0.total', '$150.00');
    }

    public function test_the_number_stays_until_somebody_changes_it(): void
    {
        $this->getJsonAsOwner('MX471')->assertJsonPath('boxQty', 12);
        $this->resize('MX471', 1, '30.00')->assertJsonValidationErrorFor('box_qty');
        $this->resize('MX471', 24, '30.00')->assertOk();
        $this->getJsonAsOwner('MX471')->assertJsonPath('boxQty', 24);

        // A form that does not know the field, and a category that changes how it is sold.
        $this->resize('MX471', null, '30.00')->assertOk();
        $this->assertSame(24, $this->product('MX471')->unit(SellingUnitType::Single)->base_qty);
        $category = Category::where('slug', 'lip-gloss')->firstOrFail();
        $this->putJson('/api/admin/categories/'.$category->id, ['name' => 'Lip gloss', 'dozen_mode' => 'each'])->assertOk();
        $unit = $this->product('MX471')->unit(SellingUnitType::Single);
        $this->assertSame([1, 24, 125, 'Piece'], [$unit->base_qty, $unit->order_step, $unit->price_cents, $unit->label]);
        $other = $this->product('MX425')->unit(SellingUnitType::Single);
        $this->assertSame([1, 12, 200, null], [$other->base_qty, $other->order_step, $other->price_cents, $other->box_qty]);

        // Back to a dozen.
        $this->putJson('/api/admin/categories/'.$category->id, ['name' => 'Lip gloss', 'dozen_mode' => 'whole'])->assertOk();
        $this->resize('MX471', 12, '15.00')->assertOk();
        $unit = $this->product('MX471')->unit(SellingUnitType::Single);
        $this->assertSame([12, 1500, 'Dozen', 'dozen'], [$unit->base_qty, $unit->price_cents, $unit->label, $unit->soldBy()]);
    }

    private function product(string $sku): Product
    {
        return Product::with(['variants', 'sellingUnits', 'category'])->where('item_number', $sku)->firstOrFail();
    }

    private function getJsonAsOwner(string $sku): TestResponse
    {
        return $this->actingAs($this->user('owner@lumiere.test'))->getJson('/api/admin/products/'.$this->product($sku)->id.'/edit')->assertOk();
    }

    /** Saves the product form with another number of pieces, as the owner. Leaves the stock alone. */
    private function resize(string $sku, ?int $box, ?string $price = null): TestResponse
    {
        $page = $this->getJsonAsOwner($sku)->json();
        $p = $page['product'];
        $page['units'][0]['price'] = $price ?? $page['units'][0]['price'];

        return $this->putJson('/api/admin/products/'.$p['id'], [
            ...collect($p)->only(['name', 'item_number', 'brand_id', 'category_id', 'base_unit', 'status', 'low_stock_threshold'])->all(),
            'units' => $page['units'],
            'variants' => array_map(fn (array $v) => $v + ['stock_was' => $v['stock']], $p['variants']),
            'media_order' => array_column($p['media'], 'id'),
        ] + ($box === null ? [] : ['box_qty' => $box]));
    }
}
