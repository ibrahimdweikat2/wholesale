<?php

namespace Tests\Feature;

use App\Models\Color;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The owner's own list of colors in the product form (docs/10 ADR-038). */
class ColorListTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->actingAs($this->user('admin@lumiere.test'));
    }

    public function test_the_form_offers_every_color_with_its_code(): void
    {
        $colors = collect($this->getJson('/api/admin/products/create')->assertOk()->json('colors'));

        $this->assertCount(17, $colors);
        $this->assertSame(['name' => 'Pink', 'hex' => '#F7A8C4', 'code' => 'PNK'], collect($colors->firstWhere('name', 'Pink'))->except('id')->all());
    }

    public function test_a_new_color_is_kept_for_the_next_product(): void
    {
        $this->postJson('/api/admin/colors', ['name' => 'Rose gold', 'hex' => '#b76e79', 'code' => ''])->assertOk()
            ->assertJsonPath('color.name', 'Rose gold')->assertJsonPath('color.hex', '#B76E79')->assertJsonPath('color.code', 'RGL');
        $this->postJson('/api/admin/colors', ['name' => 'Lavender', 'hex' => '#B9A2E0', 'code' => 'lav'])->assertOk()->assertJsonPath('color.code', 'LAV');

        $this->assertSame(['Rose gold', 'Lavender'], array_slice(array_column($this->getJson('/api/admin/products/create')->json('colors'), 'name'), -2));
    }

    public function test_names_and_codes_are_used_once(): void
    {
        $this->postJson('/api/admin/colors', ['name' => 'PINK', 'hex' => '#FF00FF'])->assertJsonValidationErrorFor('name');
        $this->postJson('/api/admin/colors', ['name' => 'Baby pink', 'hex' => '#FFD1DC', 'code' => 'PNK'])->assertJsonValidationErrorFor('code');
        $this->postJson('/api/admin/colors', ['name' => 'Baby pink', 'hex' => 'pink'])->assertJsonValidationErrorFor('hex');
        $this->postJson('/api/admin/colors', ['name' => 'Baby pink', 'hex' => '#FFD1DC', 'code' => 'P-1'])->assertJsonValidationErrorFor('code');
        $this->assertSame(17, Color::count());
    }

    #[TestWith(['Pinke', 'PNK2'])]
    #[TestWith(['Aqua', 'AQ'])]
    #[TestWith(['Sky blue', 'SBL'])]
    #[TestWith(['Oo', 'OO'])]
    #[TestWith(['***', 'COL'])]
    public function test_a_code_is_written_from_the_name(string $name, string $code): void
    {
        $this->assertSame($code, Color::newCode($name));
    }

    public function test_products_keep_a_color_that_leaves_the_list(): void
    {
        $pink = Color::named('pink')->firstOrFail();
        $this->deleteJson('/api/admin/colors/'.$pink->id)->assertOk();

        $this->assertModelMissing($pink);
        $beads = Product::where('item_number', '321')->firstOrFail();
        $this->assertSame('#F7A8C4', $beads->variants()->where('name', 'Pink')->value('hex'));
    }

    public function test_the_order_of_the_rows_is_the_order_in_the_store(): void
    {
        $wood = Product::where('item_number', '256')->firstOrFail();
        $page = $this->getJson("/api/admin/products/{$wood->id}/edit")->json();
        $rows = array_map(fn (array $v) => $v + ['stock_was' => $v['stock']], $page['product']['variants']);
        $rows = [['name' => 'Pink', 'hex' => '#F7A8C4', 'stock' => 48, 'active' => true], $rows[1], $rows[0]];

        $this->putJson("/api/admin/products/{$wood->id}", ['units' => $page['units'], 'variants' => $rows] + $page['product'])->assertOk();

        $this->assertSame(['Pink', 'Dark wood', 'Natural'], array_column($this->getJson('/api/products/'.$wood->slug)->json('product.variants'), 'name'));
    }
}
