<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomePoster;
use App\Models\Offer;
use App\Models\Product;
use App\Models\TopBarMessage;
use App\Support\Settings;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** What the owner arranges for the store: lists of products and categories, posters of offers, the top message, colors. */
class AdminStoreFrontTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-19 18:00:00'); // noon in Chicago
        $this->seedEverything();
        Settings::set('store', ['timezone' => 'America/Chicago']);
        $this->actingAs($this->user('admin@lumiere.test'));
    }

    /** @param array<string, mixed> $more */
    private function message(array $more = []): array
    {
        return $more + ['text' => 'Holiday sale', 'link' => 'none', 'live' => true];
    }

    public function test_the_top_message_opens_a_category_or_a_product(): void
    {
        $beads = Category::where('slug', 'hair-beads')->firstOrFail();
        $this->postJson('/api/admin/top-bar', $this->message(['link' => 'category', 'linkId' => $beads->id, 'linkText' => 'See them']))->assertOk();
        $this->getJson('/api/session')->assertJsonPath('topBar.text', 'Holiday sale')->assertJsonPath('topBar.link', '/catalog/hair-beads')->assertJsonPath('topBar.showEverywhere', true);

        $product = Product::active()->firstOrFail();
        $this->postJson('/api/admin/top-bar', $this->message(['link' => 'product', 'linkId' => $product->id, 'linkText' => 'See it']))->assertOk();
        $this->getJson('/api/session')->assertJsonPath('topBar.link', '/products/'.$product->slug);

        // A link to something that left the store goes away; the message stays.
        $product->update(['status' => 'archived']);
        $this->getJson('/api/session')->assertJsonPath('topBar.text', 'Holiday sale')->assertJsonPath('topBar.link', null)->assertJsonPath('topBar.linkText', null);
    }

    public function test_the_top_message_leaves_after_its_last_day(): void
    {
        $this->postJson('/api/admin/top-bar', $this->message(['endsOn' => '2026-12-31']))->assertOk();
        $this->getJson('/api/admin/top-bar')->assertJsonPath('current.endsOn', '2026-12-31')->assertJsonPath('current.shown', true);

        $this->travelTo(now()->parse('2026-12-31 23:30', 'America/Chicago'));
        $this->getJson('/api/session')->assertJsonPath('topBar.text', 'Holiday sale');
        $this->travelTo(now()->parse('2027-01-01 00:01', 'America/Chicago'));
        $this->getJson('/api/session')->assertJsonPath('topBar', null);
        $this->getJson('/api/admin/top-bar')->assertJsonPath('current.live', true)->assertJsonPath('current.shown', false);
    }

    public function test_the_top_message_is_short_and_says_where_its_link_goes(): void
    {
        $count = TopBarMessage::count();
        $this->postJson('/api/admin/top-bar', $this->message(['text' => str_repeat('a', 81)]))->assertJsonValidationErrors('text');
        $this->postJson('/api/admin/top-bar', $this->message(['link' => 'category']))->assertJsonValidationErrors(['linkId', 'linkText']);
        $this->assertSame($count, TopBarMessage::count());
    }

    public function test_the_arrows_move_a_category_among_its_neighbors(): void
    {
        $ids = fn () => Category::whereNull('parent_id')->orderBy('sort')->pluck('id')->all();
        [$first, $second] = $before = $ids();

        $this->postJson("/api/admin/categories/{$second}/move", ['by' => -1])->assertOk();
        $this->assertSame([$second, $first, ...array_slice($before, 2)], $ids());
        // The first one has nowhere to go.
        $this->postJson("/api/admin/categories/{$second}/move", ['by' => -1])->assertOk();
        $this->assertSame([$second, $first, ...array_slice($before, 2)], $ids());
        $this->postJson("/api/admin/categories/{$second}/move", ['by' => 3])->assertJsonValidationErrors('by');

        $page = $this->getJson('/api/admin/categories')->assertOk();
        $this->assertSame([true, false], [$page->json('categories.0.first'), $page->json('categories.0.last')]);
    }

    public function test_a_new_offer_can_have_a_poster(): void
    {
        $body = ['name' => 'Beads week', 'type' => 'percent', 'value' => '10', 'target_type' => 'category', 'target_ids' => [Category::where('slug', 'hair-beads')->value('id')], 'unit_scope' => 'any', 'starts_at' => '2026-12-19', 'ends_at' => '2026-12-31', 'show_on_sales' => true];
        $this->postJson('/api/admin/offers', $body + ['poster' => true])->assertOk();
        $offer = Offer::where('name', 'Beads week')->firstOrFail();
        $this->assertTrue(HomePoster::where('offer_id', $offer->id)->sole()->is_on);
        $this->getJson('/api/admin/offers?edit='.$offer->id)->assertJsonPath('editing.poster', true);

        $this->putJson("/api/admin/offers/{$offer->id}", $body + ['poster' => false])->assertOk();
        $this->assertFalse(HomePoster::where('offer_id', $offer->id)->sole()->is_on);
        $this->getJson('/api/admin/offers?edit='.$offer->id)->assertJsonPath('editing.poster', false);

        $this->postJson('/api/admin/offers', ['name' => 'Quiet one', 'poster' => false] + $body)->assertOk();
        $this->assertFalse(HomePoster::where('offer_id', Offer::where('name', 'Quiet one')->value('id'))->exists());
    }

    public function test_products_are_sorted_into_tabs(): void
    {
        [$hidden, $gone] = Product::active()->take(2)->get();
        $hidden->update(['status' => 'draft']);
        $gone->update(['status' => 'archived']);

        $page = $this->getJson('/api/admin/products')->assertOk();
        $tabs = array_column($page->json('tabs'), 'count', 'id');
        $this->assertSame(Product::where('status', '!=', 'archived')->count(), $tabs['all']);
        $this->assertSame([Product::active()->count(), 1], [$tabs['active'], $tabs['archived']]);

        $rows = $this->getJson('/api/admin/products?status=archived')->assertOk()->json('rows');
        $this->assertSame([$gone->id], array_column($rows, 'id'));
        $this->assertNotContains($gone->id, array_column($page->json('rows'), 'id'));
    }

    public function test_every_color_set_comes_with_all_its_colors_to_try_it(): void
    {
        $this->getJson('/api/admin/appearance')->assertForbidden();

        $palettes = $this->actingAs($this->user('owner@lumiere.test'))->getJson('/api/admin/appearance')->assertOk()->json('palettes');
        $this->assertCount(count(Theme::palettes()), $palettes);
        foreach ($palettes as $palette) {
            $this->assertSame(Theme::cssVariables($palette['key']), $palette['vars']);
            $this->assertCount(3, $palette['colors']);
        }
    }
}
