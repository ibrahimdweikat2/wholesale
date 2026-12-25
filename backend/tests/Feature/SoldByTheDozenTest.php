<?php

namespace Tests\Feature;

use App\Enums\SellingUnitType;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\OrderLineItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/**
 * Sold by the dozen only (docs/05 §4). Lip gloss and lip oil: one price for the dozen, ordered 1, 2, 3.
 * Hair beads: priced per pack, 12 of a color at a time.
 */
class SoldByTheDozenTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->buyer = User::where('email', 'buyer@lumiere.test')->firstOrFail();
        $this->buyer->cart->lines()->delete();
    }

    private function beads(string $sku = '321'): Product
    {
        return Product::with(['variants', 'sellingUnits', 'category'])->where('item_number', $sku)->firstOrFail();
    }

    private function color(Product $p, string $name): int
    {
        return $p->variants->firstWhere('name', $name)->id;
    }

    public function test_lip_products_and_beads_offer_only_the_dozen(): void
    {
        // slug => [products, price word, step, pieces in the unit, text]
        $lip = ['dozen', 1, 12, '12 pieces, one price'];
        foreach (['lip-gloss' => [6, ...$lip], 'lip-oil' => [1, ...$lip], 'hair-beads' => [5, 'pack', 12, 1, '12 packs of one color']] as $slug => [$count, $word, $step, $base, $sub]) {
            $page = $this->actingAs($this->buyer)->getJson('/api/catalog/'.$slug)->assertOk()->assertJsonPath('facets.soldAs', ['dozen']);
            $this->assertCount($count, $page->json('products.data'));
            foreach ($page->json('products.data') as $p) {
                $this->assertCount(1, $p['units'], $p['name']);
                $u = $p['units'][0];
                $this->assertSame(['single', 'dozen', $word, $step, $base, $sub], [$u['type'], $u['soldBy'], $u['word'], $u['step'], $u['baseQty'], $u['sub']], $p['name']);
            }
        }
        $this->getJson('/api/catalog?sold_as[]=dozen')->assertJsonPath('products.total', 12);
        $this->getJson('/api/catalog?sold_as[]=carton')->assertJsonPath('products.total', 2);
    }

    public function test_a_lip_product_adds_one_whole_dozen_at_a_time_for_one_price(): void
    {
        $p = $this->beads('MX471');
        $unit = $p->unit(SellingUnitType::Single);
        $this->assertSame(2400, $unit->price_cents, '$24.00 covers the 12 pieces');
        $click = fn () => $this->actingAs($this->buyer)->postJson('/api/cart/lines', ['product_id' => $p->id, 'unit_id' => $unit->id, 'mode' => 'adjust', 'delta' => 1])->assertOk();

        $click()->assertJsonPath("cartQty.{$p->id}:{$unit->id}", 1);
        $click()->assertJsonPath("cartQty.{$p->id}:{$unit->id}", 2);

        $cart = $this->getJson('/api/cart')->assertOk();
        $this->assertSame(['dozen', 2, 2, 1, '$24.00 a dozen', '$48.00'], array_map(fn ($k) => $cart->json('lines.0.'.$k), ['word', 'count', 'q', 'step', 'each', 'total']));
    }

    public function test_each_color_must_be_in_dozens(): void
    {
        $p = $this->beads();
        $post = fn (array $items) => $this->actingAs($this->buyer)
            ->postJson('/api/cart/lines', ['product_id' => $p->id, 'unit_id' => $p->unit(SellingUnitType::Single)->id, 'mode' => 'set', 'items' => $items])->assertOk();

        // 6 + 6 is twelve packs, but not a dozen of either color.
        $post([$this->color($p, 'Pink') => 6, $this->color($p, 'Black') => 6])
            ->assertJsonPath('toast.message', 'Hair beads 9 mm value pack (Pink) is sold by the dozen: 12, 24, 36 packs and so on.');
        $this->assertSame(0, $this->buyer->cart->lines()->count());

        $post([$this->color($p, 'Pink') => 12, $this->color($p, 'Black') => 24]);
        $this->assertSame(36, $this->buyer->cart->lines()->first()->quantity);
    }

    public function test_quick_order_understands_dozens_and_splits_colors_by_twelve(): void
    {
        $carts = app(CartService::class);
        $this->assertTrue($carts->quickOrder($this->buyer, '238, 4 dozen')[0]['ok']);
        $line = $this->buyer->cart->lines()->with('items')->first();
        $this->assertSame(48, $line->quantity);
        $this->assertSame([12, 12, 12, 12], $line->items->pluck('quantity')->all());

        // Lip gloss: 2 dozen, 24 pieces and a bare 2 all mean two dozen; 18 pieces is not a dozen.
        foreach (['2 dozen', '24 pieces', '2'] as $i => $text) {
            $this->assertTrue($carts->quickOrder($this->buyer, 'MX471, '.$text)[0]['ok'], $text);
            $this->assertSame(2 * ($i + 1), $this->buyer->cart->lines()->where('product_id', $this->beads('MX471')->id)->first()->quantity, $text);
        }
        $this->assertStringContainsString('sold by the dozen', $carts->quickOrder($this->buyer, 'MX471, 18 pieces')[0]['message']);

        // Orange and Gold hold 18 packs: one dozen each, the rest goes to colors that still have stock.
        $this->assertTrue($carts->quickOrder($this->buyer, '321, 360 packs')[0]['ok']);
        $p = $this->beads();
        $items = $this->buyer->cart->lines()->where('product_id', $p->id)->first()->items;
        $this->assertSame(12, $items->firstWhere('variant_id', $this->color($p, 'Orange'))->quantity);
        $this->assertSame(360, $items->sum('quantity'));

        $this->assertFalse($carts->quickOrder($this->buyer, '238, 6 packs')[0]['ok']);
        $this->assertStringContainsString('not sold by the carton', $carts->quickOrder($this->buyer, '238, 1 carton')[0]['message']);
    }

    public function test_the_rule_holds_for_products_saved_in_the_back_office(): void
    {
        $category = Category::where('slug', 'hair-beads')->first();
        $body = [
            'name' => 'Star beads', 'item_number' => '999', 'brand_id' => $this->beads()->brand_id, 'category_id' => $category->id,
            'base_unit' => 'pack', 'status' => 'active', 'variants' => [['name' => 'Pink', 'hex' => '#F7A8C4', 'stock' => 100, 'active' => true]],
            'units' => [
                ['type' => 'single', 'enabled' => false, 'label' => 'Pack', 'base_qty' => 1, 'price' => '', 'order_step' => 6, 'min_qty' => 6],
                ['type' => 'carton', 'enabled' => true, 'label' => 'Carton', 'base_qty' => 144, 'price' => '90.00', 'order_step' => 1, 'min_qty' => 1],
            ],
        ];
        $this->actingAs(User::where('email', 'owner@lumiere.test')->first());

        $this->postJson('/api/admin/products', $body)->assertUnprocessable()->assertJsonValidationErrors('units');
        $body['units'][0]['price'] = '1.10';
        $this->postJson('/api/admin/products', $body)->assertOk();

        $units = $this->beads('999')->enabledUnits();
        $this->assertCount(1, $units);
        $this->assertTrue($units->first()->isDozen());
        $this->assertSame(110, $units->first()->price_cents);
    }

    public function test_a_product_can_be_counted_in_dozens(): void
    {
        $perfume = $this->beads('AF-9PM-100');
        $body = [
            'name' => 'Gift set', 'item_number' => 'GS-12', 'brand_id' => $perfume->brand_id, 'category_id' => Category::where('slug', 'hair-beads')->value('id'),
            'base_unit' => 'dozen', 'status' => 'active', 'variants' => [['name' => 'Default', 'hex' => null, 'stock' => 50, 'active' => true]],
            'units' => [
                ['type' => 'single', 'enabled' => true, 'label' => 'Dozen', 'base_qty' => 1, 'price' => '30.00', 'order_step' => 1, 'min_qty' => 1],
                ['type' => 'carton', 'enabled' => true, 'label' => 'Carton', 'base_qty' => 10, 'price' => '280.00', 'order_step' => 1, 'min_qty' => 1],
            ],
        ];
        $this->actingAs(User::where('email', 'owner@lumiere.test')->first());

        // A category sold by the dozen already groups 12: "Counted in" names what is inside.
        $this->postJson('/api/admin/products', $body)->assertUnprocessable()->assertJsonValidationErrors('base_unit');

        $body['category_id'] = $perfume->category_id;
        $this->postJson('/api/admin/products', $body)->assertOk();
        $rows = collect($this->getJson('/api/admin/products')->assertOk()->json('rows'));
        $this->assertSame('50 dozen', $rows->firstWhere('sku', 'GS-12')['stock']);

        // "2 dozen" is two of the unit, not 24.
        $this->assertTrue(app(CartService::class)->quickOrder($this->buyer, 'GS-12, 2 dozen')[0]['ok']);
        $this->assertSame(2, $this->buyer->cart->lines()->where('product_id', $this->beads('GS-12')->id)->first()->quantity);
    }

    public function test_turning_the_rule_on_for_a_category_updates_its_products_and_carts(): void
    {
        $perfume = $this->beads('AF-9PM-100');
        $bottle = $perfume->variants->first()->id;
        $carts = app(CartService::class);
        $carts->addLine($this->buyer, $perfume, $perfume->unit(SellingUnitType::Carton), [$bottle => 1]);
        $carts->addLine($this->buyer, $perfume, $perfume->unit(SellingUnitType::Single), [$bottle => 2]);

        $this->actingAs(User::where('email', 'owner@lumiere.test')->first())
            ->putJson("/api/admin/categories/{$perfume->category_id}", $body = ['name' => 'Perfume', 'tile_color' => 'butter', 'show_on_home' => true, 'dozen_mode' => 'each'])->assertOk();

        $line = function () use ($perfume) {
            $this->assertCount(1, $this->beads('AF-9PM-100')->enabledUnits());
            $lines = $this->buyer->cart->lines()->with(['items', 'sellingUnit'])->where('product_id', $perfume->id)->get();
            $this->assertCount(1, $lines, 'the carton and the bottles become one line');

            return [$lines[0]->sellingUnit->price_cents, $lines[0]->quantity, (int) $lines[0]->items->sum('quantity')];
        };
        $this->assertSame([2450, 36, 36], $line(), '24 + 2 bottles, rounded up to 3 dozen');

        // One price for the dozen, and back: prices and carts follow.
        $this->putJson("/api/admin/categories/{$perfume->category_id}", ['dozen_mode' => 'whole'] + $body)->assertOk();
        $this->assertSame([29400, 3, 3], $line());
        $this->putJson("/api/admin/categories/{$perfume->category_id}", $body)->assertOk();
        $this->assertSame([2450, 36, 36], $line());
    }

    public function test_a_product_that_is_counted_in_dozens_is_not_made_into_a_dozen_again(): void
    {
        $perfume = $this->beads('AF-9PM-100');
        $perfume->update(['base_unit' => 'dozen']);
        $price = $perfume->unit(SellingUnitType::Single)->price_cents;

        $this->actingAs(User::where('email', 'owner@lumiere.test')->first())
            ->putJson("/api/admin/categories/{$perfume->category_id}", ['name' => 'Perfume', 'tile_color' => 'butter', 'show_on_home' => true, 'dozen_mode' => 'whole'])
            ->assertJsonPath('errors.dozen_mode.0', fn (string $m) => str_starts_with($m, $perfume->name.' is counted in dozens already.'));

        $this->assertSame($price, $perfume->unit(SellingUnitType::Single)->fresh()->price_cents);
        $this->assertSame('off', Category::find($perfume->category_id)->dozen_mode->value);
    }

    public function test_the_packing_list_counts_every_color_in_dozens(): void
    {
        $beads = $this->beads();
        app(CartService::class)->addLine($this->buyer, $beads, $beads->unit(SellingUnitType::Single), [$this->color($beads, 'Pink') => 24, $this->color($beads, 'Black') => 12]);
        $line = new OrderLine(['kind' => 'single', 'product_name' => $beads->name, 'unit_label' => 'Pack', 'unit_type' => 'single', 'lot_qty' => 12, 'quantity' => 36, 'base_qty_per_unit' => 1]);
        $line->setRelation('items', new Collection([new OrderLineItem(['variant_name' => 'Pink', 'quantity' => 24]), new OrderLineItem(['variant_name' => 'Black', 'quantity' => 12])]));
        $order = Order::with('company')->firstOrFail()->setRelation('lines', new Collection([$line]));

        $html = preg_replace('/\s+/', ' ', view('pdf.packing-slip', ['orders' => [$order]])->render());
        $this->assertStringContainsString('Pink: 2 dozen', $html);
        $this->assertStringContainsString('Black: 1 dozen', $html);
        $this->assertStringContainsString('3 dozen', $html);
    }

    public function test_moving_a_product_to_another_category_keeps_open_carts_right(): void
    {
        $p = $this->beads('238');
        app(CartService::class)->addLine($this->buyer, $p, $p->unit(SellingUnitType::Single), [$this->color($p, 'Pink') => 24]);

        // From hair beads (per pack) to lip gloss (per dozen), with the new price typed in the form.
        $this->actingAs(User::where('email', 'owner@lumiere.test')->first())->putJson("/api/admin/products/{$p->id}", [
            'name' => $p->name, 'item_number' => '238', 'brand_id' => $p->brand_id, 'category_id' => Category::where('slug', 'lip-gloss')->value('id'), 'base_unit' => 'pack', 'status' => 'active',
            'units' => [['type' => 'single', 'enabled' => true, 'label' => 'Pack', 'base_qty' => 1, 'price' => '7.20', 'order_step' => 12, 'min_qty' => 12]],
            'variants' => $p->variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'hex' => $v->hex, 'stock' => $v->stock_on_hand, 'stock_was' => $v->stock_on_hand, 'active' => true])->all(),
        ])->assertOk();

        $unit = $this->beads('238')->enabledUnits()->first();
        $this->assertSame([720, 12, 1, 'Dozen'], [$unit->price_cents, $unit->base_qty, $unit->order_step, $unit->label]);
        $this->assertSame(2, $this->buyer->cart->lines()->first()->quantity, '24 packs are 2 dozen');
    }

    public function test_stock_is_counted_in_dozens(): void
    {
        $set = fn (string $sku, string $color, int $pieces) => $this->beads($sku)->variants()->where('name', $color)->update(['stock_on_hand' => $pieces, 'stock_reserved' => 0]);
        $set('MX425', 'Default', 2880);
        // Wood beads: 41 full dozens of one color, 6 loose packs of the other.
        $set('256', 'Natural', 500);
        $set('256', 'Dark wood', 6);

        $rows = collect($this->actingAs(User::where('email', 'owner@lumiere.test')->first())->getJson('/api/admin/products')->assertOk()->json('rows'));
        $this->assertSame('240 dozen', $rows->firstWhere('sku', 'MX425')['stock']);
        $this->assertSame('41 dozen', $rows->firstWhere('sku', '256')['stock']);
        $this->assertStringEndsWith(' bottles', $rows->firstWhere('sku', 'AF-9PM-100')['stock']);

        $wood = $this->beads('256');
        $this->flushSession();
        $this->actingAs($this->buyer);
        $stock = collect($this->getJson('/api/products/'.$wood->slug)->json('product.variants'))->pluck('stock', 'name')->all();
        $this->assertSame(['Natural' => 'In stock', 'Dark wood' => 'Out of stock'], $stock, 'less than a dozen cannot be bought');

        $this->postJson('/api/cart/lines', ['product_id' => $wood->id, 'unit_id' => $wood->unit(SellingUnitType::Single)->id, 'mode' => 'set', 'items' => [$this->color($wood, 'Natural') => 504]])
            ->assertJsonPath('toast.message', 'Wood hair beads 18 mm (Natural): only 41 dozen in stock.');

        $set('256', 'Natural', 11);
        $found = collect($this->getJson('/api/catalog?in_stock=1')->json('products.data'))->pluck('itemNumber');
        $this->assertFalse($found->contains('256'));
        $this->assertTrue($found->contains('MX425'));
        $this->assertTrue($found->contains('AF-9PM-100'));
    }

    public function test_older_display_and_carton_orders_are_reordered_by_the_dozen(): void
    {
        $gloss = $this->beads('MX488');
        $order = Order::where('number', 'LW-10482')->first();
        $order->lines()->where('product_id', $gloss->id)->first()->update(['unit_type' => 'display', 'unit_label' => 'Display of 12', 'quantity' => 6, 'base_qty_per_unit' => 12]);
        $order->lines()->where('product_id', $gloss->id)->first()->items()->update(['quantity' => 6]);

        $this->actingAs($this->buyer)->postJson('/api/account/orders/LW-10482/reorder')->assertOk();

        $this->assertSame(6, $this->buyer->cart->lines()->where('product_id', $gloss->id)->first()->quantity);
    }

    public function test_offers_are_advertised_by_the_dozen_and_only_when_buyers_can_use_them(): void
    {
        $dead = Offer::create(['name' => 'Gloss carton deal', 'type' => 'carton_price', 'value' => 129600, 'target_type' => 'products', 'unit_scope' => 'carton', 'starts_at' => now()->subDay(), 'ends_at' => now()->addHour(), 'show_on_sales' => true]);
        $dead->targets()->create(['target_id' => $this->beads('MX488')->id]);

        $page = $this->actingAs($this->buyer)->getJson('/api/sales')->assertOk();
        $offers = collect($page->json('offers'));
        $this->assertStringStartsWith('Muxi Lumina, until ', $offers->firstWhere('title', 'Buy 5 dozen, get 1 free')['detail']);
        $this->assertCount(4, $offers); // not the carton deal of a product without cartons

        $card = collect($page->json('items'))->firstWhere('itemNumber', 'MX488');
        $this->assertSame(['Buy 5 dozen, get 1 free', '6 dozen for the price of 5', 2000], [$card['saleBadge'], $card['salePack'], $card['salePrice']['now']]);
    }
}
