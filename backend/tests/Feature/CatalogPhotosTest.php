<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Services\CatalogPhotos;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Photos of the catalog are made smaller and saved as WebP (docs/03 §7). */
class CatalogPhotosTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private function upload(string $bytes, string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** Left half red, right half blue. */
    private function picture(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, (int) imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, (int) imagecolorallocate($image, 0, 0, 255));

        return $image;
    }

    private function jpeg(int $width, int $height, ?int $orientation = null): string
    {
        ob_start();
        imagejpeg($this->picture($width, $height), null, 92);
        $jpeg = (string) ob_get_clean();
        if ($orientation === null) {
            return $jpeg;
        }
        // One EXIF entry, right after the start of the file: tag 0x0112 (orientation).
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0".chr($orientation)."\0\0\0\0\0\0";

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /** @return array{0: int, 1: int, 2: GdImage} */
    private function open(string $webp): array
    {
        $size = getimagesizefromstring($webp);
        $this->assertIsArray($size);
        $this->assertSame(IMAGETYPE_WEBP, $size[2]);
        $image = imagecreatefromstring($webp);
        $this->assertInstanceOf(GdImage::class, $image);

        return [$size[0], $size[1], $image];
    }

    private function isRed(GdImage $image, int $x, int $y): bool
    {
        $c = imagecolorsforindex($image, (int) imagecolorat($image, $x, $y));

        return $c['red'] > 180 && $c['blue'] < 80;
    }

    public function test_a_big_photo_gets_smaller_and_a_small_one_keeps_its_size(): void
    {
        $photos = new CatalogPhotos;

        [$w, $h] = $this->open($photos->convert($this->upload($this->jpeg(3000, 2000)), 'photo'));
        $this->assertSame([1600, 1067], [$w, $h]);

        [$w, $h] = $this->open($photos->convert($this->upload($this->jpeg(400, 300)), 'photo'));
        $this->assertSame([400, 300], [$w, $h]);
    }

    public function test_a_transparent_png_stays_transparent(): void
    {
        $image = imagecreatetruecolor(1000, 1000);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);

        [, , $webp] = $this->open((new CatalogPhotos)->convert($this->upload((string) ob_get_clean(), 'logo.png'), 'logo', CatalogPhotos::LOGO));

        $this->assertSame(127, imagecolorsforindex($webp, (int) imagecolorat($webp, 10, 10))['alpha']);
    }

    public function test_a_png_with_a_palette_is_accepted(): void
    {
        $image = imagecreate(50, 50);
        imagecolorallocate($image, 255, 0, 0);
        ob_start();
        imagepng($image);

        [, , $webp] = $this->open((new CatalogPhotos)->convert($this->upload((string) ob_get_clean(), 'p.png'), 'photo'));

        $this->assertTrue($this->isRed($webp, 25, 25));
    }

    public function test_a_phone_photo_is_turned_upright(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('Needs the exif extension: php -d extension=exif artisan test');
        }
        // Where the red half (left in the file) belongs: 3 upside down, 6 a quarter turn clockwise, 8 counterclockwise.
        foreach ([1 => [5, 50, 200, 100], 2 => [195, 50, 200, 100], 3 => [195, 50, 200, 100], 4 => [5, 50, 200, 100], 5 => [50, 5, 100, 200], 6 => [50, 5, 100, 200], 7 => [50, 195, 100, 200], 8 => [50, 195, 100, 200]] as $orientation => [$x, $y, $width, $height]) {
            [$w, $h, $image] = $this->open((new CatalogPhotos)->convert($this->upload($this->jpeg(200, 100, $orientation)), 'photo'));
            $this->assertSame([$width, $height], [$w, $h], "Orientation $orientation");
            $this->assertTrue($this->isRed($image, $x, $y), "Orientation $orientation");
        }
    }

    public function test_photos_that_are_too_big_or_broken_are_refused(): void
    {
        // Only the header says 8000 x 6000: nothing may try to open it.
        $png = "\x89PNG\r\n\x1A\n".pack('N', 13).'IHDR'.pack('NN', 8000, 6000)."\x08\x02\0\0\0".pack('N', 0);
        foreach (['40 megapixels' => $png, 'cannot be read' => 'not a photo', 'cannot be read.' => substr($this->jpeg(100, 100), 0, 30)] as $message => $bytes) {
            try {
                (new CatalogPhotos)->convert($this->upload($bytes), 'photos.2');
                $this->fail('Accepted: '.$message);
            } catch (ValidationException $e) {
                $this->assertStringContainsString(rtrim((string) $message, '.'), $e->errors()['photos.2'][0]);
            }
        }
    }

    public function test_a_picture_stays_while_something_still_shows_it(): void
    {
        $this->seedEverything();
        $this->actingAs($this->user('admin@lumiere.test'));
        $disk = Storage::disk('public');
        $line = OrderLine::whereNotNull('image_path')->whereNotNull('product_id')->firstOrFail();
        $product = Product::with('media')->findOrFail($line->product_id);
        $disk->put($line->image_path, 'photo');
        $photo = $product->media->firstWhere('path', $line->image_path);
        $this->assertNotNull($photo);

        // The product gets another photo. The order from before still shows what was bought.
        $photos = app(CatalogPhotos::class);
        $photo->delete();
        $photos->forget([$line->image_path]);
        $disk->assertExists($line->image_path);

        // A category with the photo of a product, and a new cover for it.
        $category = $product->category;
        $category->update(['cover_path' => $line->image_path]);
        $body = ['_method' => 'PUT', 'name' => $category->name, 'tile_color' => $category->tile_color->value, 'show_on_home' => 1, 'dozen_mode' => $category->dozen_mode->value];
        $this->post("/api/admin/categories/{$category->id}", $body + ['cover' => $this->upload($this->jpeg(60, 60))], ['Accept' => 'application/json'])->assertOk();
        $disk->assertExists($line->image_path);
        $own = (string) $category->fresh()->cover_path;
        $disk->assertExists($own);

        // Its own older cover is shown nowhere else, so it goes.
        $this->post("/api/admin/categories/{$category->id}", $body + ['cover' => $this->upload($this->jpeg(60, 60))], ['Accept' => 'application/json'])->assertOk();
        $disk->assertMissing($own);

        // Nothing is deleted when the change is not saved.
        $disk->put('products/x.webp', 'photo');
        try {
            DB::transaction(function () use ($photos) {
                $photos->forget(['products/x.webp']);
                throw new RuntimeException('not saved');
            });
        } catch (RuntimeException) {
        }
        $disk->assertExists('products/x.webp');
    }

    public function test_the_forms_save_webp_and_a_bad_photo_changes_nothing(): void
    {
        $this->seedEverything();
        $this->actingAs($this->user('admin@lumiere.test'));
        $disk = Storage::disk('public');

        $brand = Brand::firstOrFail();
        $this->post("/api/admin/brands/{$brand->id}", ['_method' => 'PUT', 'name' => $brand->name, 'logo' => $this->upload($this->jpeg(1000, 1000))], ['Accept' => 'application/json'])->assertOk();
        $logo = (string) $brand->fresh()->logo_path;
        $this->assertMatchesRegularExpression('#^brands/\w{40}\.webp$#', $logo);
        $this->assertSame(800, $this->open((string) $disk->get($logo))[0]);

        // The old logo stays when the new one cannot be read.
        $this->post("/api/admin/brands/{$brand->id}", ['_method' => 'PUT', 'name' => $brand->name, 'logo' => $this->upload(substr($this->jpeg(100, 100), 0, 30))], ['Accept' => 'application/json'])->assertJsonValidationErrorFor('logo');
        $disk->assertExists($logo);

        $category = Category::firstOrFail();
        $this->post("/api/admin/categories/{$category->id}", ['_method' => 'PUT', 'name' => $category->name, 'tile_color' => $category->tile_color->value, 'dozen_mode' => $category->dozen_mode->value, 'cover' => $this->upload($this->jpeg(2000, 1000))], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1600, $this->open((string) $disk->get((string) $category->fresh()->cover_path))[0]);

        $product = ProductMedia::firstOrFail()->product;
        $form = $this->getJson("/api/admin/products/{$product->id}/edit")->assertOk()->json('product');
        $body = [
            '_method' => 'PUT', 'name' => $form['name'], 'item_number' => $product->item_number, 'brand_id' => $product->brand_id, 'category_id' => $product->category_id,
            'base_unit' => $product->base_unit->value, 'status' => 'draft',
            'units' => $product->sellingUnits->map(fn ($u) => ['type' => $u->type->value, 'label' => $u->label, 'base_qty' => $u->base_qty, 'price' => number_format($u->price_cents / 100, 2, '.', ''), 'order_step' => $u->order_step, 'min_qty' => $u->min_qty, 'enabled' => $u->is_enabled ? 1 : 0])->values()->all(),
            'media_order' => $product->media->pluck('id')->all(),
        ];
        $before = $product->media->count();
        $this->post("/api/admin/products/{$product->id}", [...$body, 'name' => 'Changed', 'photos' => [$this->upload($this->jpeg(50, 50)), $this->upload(substr($this->jpeg(100, 100), 0, 30))]], ['Accept' => 'application/json'])->assertJsonValidationErrorFor('photos.1');
        $this->assertNotSame('Changed', $product->fresh()->name);
        $this->assertSame($before, $product->media()->count());

        $this->post("/api/admin/products/{$product->id}", [...$body, 'photos' => [$this->upload($this->jpeg(2400, 2400)), $this->upload($this->jpeg(50, 50))]], ['Accept' => 'application/json'])->assertOk();
        $saved = $product->media()->orderBy('sort')->get()->slice($before)->values();
        $this->assertCount(2, $saved);
        $this->assertMatchesRegularExpression('#^products/'.$product->id.'/\w{40}\.webp$#', $saved[0]->path);
        $this->assertSame(1600, $this->open((string) $disk->get($saved[0]->path))[0]);
    }
}
