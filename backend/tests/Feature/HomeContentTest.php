<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomePicture;
use App\Models\HomePoster;
use App\Models\Offer;
use App\Models\Product;
use App\Support\Settings;
use Database\Seeders\HomePicturesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Offer posters and category pictures on the home page, and the screen that manages them (docs/05 §11). */
class HomeContentTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->seedEverything();
    }

    public function test_a_store_without_saved_posters_shows_its_live_offers(): void
    {
        $home = $this->getJson('/api/home')->assertOk();

        $this->assertSame(['20% off', 'Buy 5, get 1 free', '15% off', 'Carton deal'], $home->json('posters.items.*.big'));
        $this->assertSame('all hair beads', $home->json('posters.items.0.name'));
        $this->assertSame('/catalog/hair-beads', $home->json('posters.items.0.href'));
        $this->assertSame(0, HomePoster::count());
    }

    public function test_poster_prices_are_only_for_approved_stores(): void
    {
        $guest = $this->getJson('/api/home')->assertOk();
        $this->assertStringNotContainsString('$', (string) json_encode($guest->json('posters')));

        $this->actingAs($this->user('rose@lumiere.test')); // waits for approval
        $this->assertStringNotContainsString('$', (string) json_encode($this->getJson('/api/home')->json('posters')));

        $this->actingAs($this->user('buyer@lumiere.test'));
        $buyer = $this->getJson('/api/home')->assertOk();
        $this->assertStringContainsString('$', $buyer->json('posters.items.0.line'));
    }

    public function test_visitors_see_new_products_too_without_prices(): void
    {
        Product::query()->update(['new_until' => '2026-12-31']);
        $guest = $this->getJson('/api/home')->assertOk();

        // More than the four that fit side by side: the page makes a swiper of them.
        $this->assertGreaterThan(4, count($guest->json('newProducts')));
        $this->assertLessThanOrEqual(12, count($guest->json('newProducts')));
        $this->assertGreaterThan(4, count($guest->json('bestSellers')));
        $this->assertStringNotContainsString('"price"', (string) json_encode($guest->json('newProducts')));

        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->assertStringContainsString('"price"', (string) json_encode($this->getJson('/api/home')->json('newProducts')));
    }

    public function test_a_poster_leaves_with_its_offer(): void
    {
        $this->actingAs($this->user('owner@lumiere.test'));
        $this->getJson('/api/admin/home-page')->assertOk();
        $this->assertCount(4, $this->getJson('/api/home')->json('posters.items'));

        $this->travelTo('2027-01-02 12:00:00'); // two offers ended on December 31
        $this->app->forgetScopedInstances();
        $this->assertSame(['Buy 5, get 1 free', 'Carton deal'], $this->getJson('/api/home')->json('posters.items.*.big'));
    }

    public function test_a_new_store_starts_with_the_pictures_of_the_platform(): void
    {
        $home = $this->getJson('/api/home')->assertOk()->assertJsonPath('pictures.auto', true);

        $this->assertSame(['/catalog/perfume', '/catalog/lip-gloss', '/catalog/hair-beads'], $home->json('pictures.items.*.href'));
        $this->assertStringStartsWith('Perfume. ', $home->json('pictures.items.0.alt'));
        foreach (HomePicture::all() as $picture) {
            Storage::disk('public')->assertExists([$picture->image_path, $picture->image_phone_path]);
        }

        // A second run adds nothing, also after the admin took some of them off.
        HomePicture::where('sort', '>', 0)->delete();
        $this->seed(HomePicturesSeeder::class);
        $this->assertSame(1, HomePicture::count());
    }

    public function test_signed_in_stores_see_the_category_pictures_too_also_without_an_offer(): void
    {
        $visitor = $this->getJson('/api/home')->json('pictures');
        Offer::query()->update(['paused_at' => now()]);
        $this->app->forgetScopedInstances();

        $this->actingAs($this->user('buyer@lumiere.test'));
        $home = $this->getJson('/api/home')->assertOk()->assertJsonPath('posters.items', []);
        $this->assertCount(3, $home->json('pictures.items'));
        $this->assertSame($visitor, $home->json('pictures'));
    }

    public function test_an_update_gives_a_store_with_categories_its_pictures(): void
    {
        $migration = require database_path('migrations/2026_12_24_000300_create_home_pictures_table.php');
        Settings::set('home', ['pictures_auto' => false]);
        $migration->down();
        $this->assertTrue(Schema::hasTable('home_photos'));
        $this->assertTrue(DB::table('settings')->where('group', 'home')->where('key', 'photos_auto')->exists());

        $migration->up();
        $this->assertFalse(Schema::hasTable('home_photos'));
        $this->assertSame(3, HomePicture::count());
        $this->assertFalse($this->getJson('/api/home')->json('pictures.auto'));
    }

    public function test_the_admin_orders_hides_and_saves(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));
        $page = $this->getJson('/api/admin/home-page')->assertOk();
        $posters = collect($page->json('posters'))->reverse()->values()->map(fn ($p, $i) => ['id' => $p['id'], 'on' => $i !== 1]);
        [$perfume, $gloss, $beads] = $page->json('pictures');

        $save = fn (array $pictures) => $this->putJson('/api/admin/home-page', [
            'posters' => $posters->all(), 'pictures' => $pictures, 'postersAuto' => false, 'picturesAuto' => true,
        ]);
        $save([$beads, ['on' => false] + $gloss, $perfume])->assertOk();

        $home = $this->getJson('/api/home')->assertOk()->assertJsonPath('posters.auto', false)->assertJsonPath('pictures.auto', true);
        $this->assertSame(['Carton deal', 'Buy 5, get 1 free', '20% off'], $home->json('posters.items.*.big'));
        $this->assertSame(['/catalog/hair-beads', '/catalog/perfume'], $home->json('pictures.items.*.href'));

        // A hidden category takes its picture along; the admin still sees it, with the reason.
        Category::where('slug', 'perfume')->update(['is_active' => false]);
        $this->assertSame(['/catalog/hair-beads'], $this->getJson('/api/home')->json('pictures.items.*.href'));
        $this->assertFalse(collect($this->getJson('/api/admin/home-page')->json('categories'))->firstWhere('id', $perfume['category_id'])['inStore']);

        // The home page works without a picture too.
        $save([])->assertOk();
        $this->assertSame([], $this->getJson('/api/home')->json('pictures.items'));
        Storage::disk('public')->assertMissing([$gloss['path'], $gloss['path_phone']]);
    }

    public function test_the_admin_adds_a_category_picture(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));
        $ready = $this->getJson('/api/admin/home-page')->assertOk()->json('pictures');
        $upload = fn (string $size, int $width, int $height) => $this->postJson('/api/admin/home-page/pictures', ['size' => $size, 'picture' => UploadedFile::fake()->image('oil.jpg', $width, $height)]);

        $upload('poster', 100, 100)->assertJsonValidationErrors('size');
        $path = $upload('computer', 2576, 880)->assertOk()->json('path');
        $phone = $upload('phone', 2160, 2700)->assertOk()->json('path');
        $this->assertSame([2576, 880], array_slice((array) getimagesize(Storage::disk('public')->path($path)), 0, 2));
        $this->assertSame([1080, 1350], array_slice((array) getimagesize(Storage::disk('public')->path($phone)), 0, 2));

        $oil = ['category_id' => Category::where('slug', 'lip-oil')->value('id'), 'path' => $path, 'path_phone' => $phone, 'alt' => 'Lip oil. Six colors.', 'on' => true];
        $save = fn (array ...$pictures) => $this->putJson('/api/admin/home-page', ['posters' => [], 'pictures' => $pictures]);
        $save(['alt' => ''] + $oil)->assertJsonValidationErrors('pictures.0.alt');
        $save(['category_id' => 999] + $oil)->assertJsonValidationErrors('pictures.0.category_id');
        $save(['path' => 'products/design/b238.jpg'] + $oil)->assertJsonValidationErrors('pictures.0.path');
        $save(...array_fill(0, 13, $oil))->assertJsonValidationErrors('pictures');
        $save($oil, ...$ready)->assertOk();

        $this->assertSame('/catalog/lip-oil', $this->getJson('/api/home')->json('pictures.items.0.href'));

        // Taken off the page: its files go too, and the others stay.
        $save(...$ready)->assertOk();
        Storage::disk('public')->assertMissing([$path, $phone]);
        Storage::disk('public')->assertExists([$ready[0]['path'], $ready[0]['path_phone']]);
        $this->assertSame(3, HomePicture::count());
    }

    public function test_the_admin_changes_the_picture_of_all_products(): void
    {
        // Nothing saved: the website shows the picture that comes with it.
        $this->getJson('/api/home')->assertOk()->assertJsonPath('lookPicture', null);

        // The super admin and the other full admins.
        foreach (['owner@lumiere.test', 'admin@lumiere.test'] as $email) {
            $this->actingAs($this->user($email));
            $page = $this->getJson('/api/admin/home-page')->assertOk();
            $save = fn (array $body) => $this->putJson('/api/admin/home-page', ['posters' => [], 'pictures' => $page->json('pictures')] + $body);
            $upload = fn () => $this->postJson('/api/admin/home-page/pictures', ['size' => 'look', 'picture' => UploadedFile::fake()->image('all.jpg', 3000, 1440)])->assertOk()->json('path');

            $first = $upload();
            $this->assertSame([1500, 720], array_slice((array) getimagesize(Storage::disk('public')->path($first)), 0, 2));
            $save(['look' => 'products/design/b238.jpg'])->assertJsonValidationErrors('look');
            $save(['look' => $first])->assertOk();
            $this->assertStringEndsWith($first, (string) $this->getJson('/api/home')->json('lookPicture'));
            $this->getJson('/api/admin/home-page')->assertJsonPath('look.path', $first);

            // A new one takes the place of the old file; a save without it changes nothing.
            $second = $upload();
            $save(['look' => $second])->assertOk();
            Storage::disk('public')->assertMissing($first);
            $save([])->assertOk();
            Storage::disk('public')->assertExists($second);
            $this->assertStringEndsWith($second, (string) $this->getJson('/api/home')->json('lookPicture'));

            // Back to the picture of the platform.
            $save(['look' => null])->assertOk();
            Storage::disk('public')->assertMissing($second);
            $this->getJson('/api/home')->assertJsonPath('lookPicture', null);
        }
        $this->assertSame(3, HomePicture::count());
    }

    public function test_the_admin_makes_posters(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));
        $form = $this->getJson('/api/admin/home-page/poster')->assertOk();
        $offer = Offer::where('name', 'Lip oil launch')->firstOrFail();
        $draft = collect($form->json('offers'))->firstWhere('id', $offer->id)['draft'];

        // Our own words are not stored, so the poster follows the offer.
        $this->postJson('/api/admin/home-page/posters', ['offer_id' => $offer->id, 'kind' => 'ready', 'look' => 'gold', 'big' => 'Last days', 'name' => $draft['name'], 'line' => $draft['line']])->assertOk();
        $poster = HomePoster::latest('id')->firstOrFail();
        $this->assertSame(['Last days', null, null], [$poster->big, $poster->name, $poster->line]);

        $own = ['offer_id' => $offer->id, 'kind' => 'own', 'look' => 'purple'];
        $this->postJson('/api/admin/home-page/posters', $own)->assertJsonValidationErrors(['alt', 'image', 'image_phone']);
        $this->post('/api/admin/home-page/posters', $own + ['alt' => '15% off lip oil', 'image' => UploadedFile::fake()->image('w.jpg', 2200, 450), 'image_phone' => UploadedFile::fake()->image('p.jpg', 1080, 1080)], ['Accept' => 'application/json'])->assertOk();
        $poster = HomePoster::latest('id')->firstOrFail();
        Storage::disk('public')->assertExists([$poster->image_path, $poster->image_phone_path]);

        $this->deleteJson('/api/admin/home-page/posters/'.$poster->id)->assertOk();
        Storage::disk('public')->assertMissing([$poster->image_path]);
        $this->assertNotNull($offer->fresh());
    }

    public function test_only_full_admins_open_the_screen(): void
    {
        $this->getJson('/api/admin/home-page')->assertUnauthorized();
        $this->actingAs($this->user('warehouse@lumiere.test'));
        $this->getJson('/api/admin/home-page')->assertForbidden();
        $this->actingAs($this->user('buyer@lumiere.test'));
        $this->putJson('/api/admin/home-page', [])->assertForbidden();
        $this->assertFalse((bool) Settings::get('home.started'));
    }
}
