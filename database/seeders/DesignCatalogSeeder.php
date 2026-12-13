<?php

namespace Database\Seeders;

use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use App\Enums\ProductStatus;
use App\Enums\TileColor;
use App\Models\BestSellerRanking;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\TopBarMessage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The catalog shown in the design canvas (docs/04 §7). Prices that are placeholders in the
 * design ([$24.00], [qty], perfume prices…) are seeded as illustrative values so the app works;
 * replace them with real prices (docs/10, Q-05/Q-06).
 */
class DesignCatalogSeeder extends Seeder
{
    private const BEADS = [
        ['Clear', '#EEF2F5'], ['White', '#FFFFFF'], ['Black', '#1B1B1B'], ['Pink', '#F7A8C4'], ['Hot pink', '#F2477E'],
        ['Red', '#C81E2B'], ['Orange', '#F28C28'], ['Yellow', '#F6C445'], ['Lime', '#A8D94B'], ['Green', '#2E9E5B'],
        ['Turquoise', '#3CC6C0'], ['Blue', '#2F6FD6'], ['Purple', '#8E3DB8'], ['Gold', '#C9A13B'], ['Silver', '#B9BEC4'],
    ];

    public function run(): void
    {
        $this->copyImages();

        $brands = [];
        foreach ([
            ['A&W Accessories', 'China', 'Hair beads for braids and locs.'],
            ['Afnan', 'United Arab Emirates', 'Perfume house from Dubai.'],
            ['Kayali', 'United States', 'Fragrance brand founded by Mona Kattan.'],
            ['Muxi Lumina', 'China', 'Keychain lip gloss displays.'],
            ['Muxi Beauty', 'China', 'Lip gloss with charms and straps.'],
            ['SarahHoo', 'China', 'Shimmer lip gloss with plush keychains.'],
            ['QIAO XI beauty', 'China', 'Plush keychain lip gloss.'],
            ['emilie', 'China', 'Keychain lip oils.'],
        ] as $i => [$name, $origin, $about]) {
            $brands[$name] = Brand::create(['name' => $name, 'slug' => Str::slug($name), 'origin_country' => $origin, 'about' => $about, 'show_in_strip' => true, 'sort' => $i]);
        }

        $cats = [];
        foreach ([
            ['Lip gloss', 'peach', 'mx4102', 'MX488, MX4102, MX471 and more', true],
            ['Lip oil', 'mint', 'emilie', 'emilie', true],
            ['Hair beads', 'sky', 'b486', '9, 12 and 18 mm, jelly and wood', true],
            ['Perfume', 'butter', 'afnan', 'Afnan and Kayali', false],
        ] as $i => [$name, $color, $cover, $summary, $mix]) {
            $cats[$name] = Category::create([
                'name' => $name, 'slug' => Str::slug($name), 'tile_color' => TileColor::from($color),
                'cover_path' => 'products/design/'.$cover.$this->ext($cover), 'summary' => $summary,
                'show_on_home' => true, 'mix_allowed' => $mix, 'sort' => $i,
            ]);
        }

        $gloss = fn (string $sku, string $brand, string $name, string $label, string $img, int $stock, bool $new, ?int $best) => $this->product([
            'brand' => $brands[$brand], 'category' => $cats['Lip gloss'], 'sku' => $sku, 'name' => $name, 'base' => 'piece',
            'variant_label' => $label, 'images' => [$img], 'new' => $new, 'best' => $best, 'fits' => true, 'low' => 240,
            'description' => $name.'. Sold as a ready-to-shelve display of 12 with keychain charms.',
            'units' => [['single', 'Piece', 1, 200, 1, 1], ['display', 'Display of 12', 12, 2400, 1, 1], ['carton', 'Carton of 60 displays', 720, 144000, 1, 1]],
            'variants' => [['Default', null, $stock]],
            'specs' => ['finish' => $label, 'contents' => '12 pieces per display'],
            'packaging' => ['display' => 'Counter display box of 12', 'carton' => '60 displays (720 pieces)', 'barcode' => 'UPC on every piece'],
        ]);

        $p = [];
        $p['mx488'] = $gloss('MX488', 'Muxi Lumina', 'Bow and pearl keychain lip gloss', 'pink', 'mx488', 2880, false, 2);
        $p['mx4102'] = $gloss('MX4102', 'Muxi Lumina', 'Honey shimmer lip gloss', 'waterproof', 'mx4102', 2160, true, 5);
        $p['mx471'] = $gloss('MX471', 'Muxi Beauty', 'Flower strap moisturizing lip gloss', 'pink', 'mx471', 1440, true, null);
        $p['mx425'] = $gloss('MX425', 'Muxi Beauty', 'Strawberry pom-pom lip gloss', 'pink', 'mx425', 1440, false, null);
        $p['sh188'] = $gloss('SH188-02', 'SarahHoo', 'Plush kitty shimmer lip gloss', '24h lasting', 'sh188', 2160, true, null);
        $p['qx'] = $gloss('QX-PF01', 'QIAO XI beauty', 'Plush friend lip gloss keychain', 'plush keychain', 'qx', 2880, true, null);

        $p['emilie'] = $this->product([
            'brand' => $brands['emilie'], 'category' => $cats['Lip oil'], 'sku' => 'EM-BLO12', 'name' => 'Bunny keychain lip oil', 'base' => 'piece',
            'variant_label' => 'waterproof', 'images' => ['emilie', 'hero'], 'new' => false, 'best' => 4, 'fits' => true, 'low' => 240,
            'description' => 'Bunny keychain lip oil in a pink display box, ready for the counter.',
            'units' => [['single', 'Piece', 1, 200, 1, 1], ['display', 'Display box', 12, 2400, 1, 1]],
            'variants' => [['Default', null, 3600]],
            'specs' => ['finish' => 'Glossy, waterproof', 'contents' => '12 pieces per display'],
            'packaging' => ['display' => 'Pink display box of 12', 'barcode' => 'UPC on every piece'],
        ]);

        $beads = fn (string $sku, string $name, string $img, array $colors, int $price, int $step, string $size, bool $fits, ?int $best, array $extraImgs = []) => $this->product([
            'brand' => $brands['A&W Accessories'], 'category' => $cats['Hair beads'], 'sku' => $sku, 'name' => $name, 'base' => 'pack',
            'variant_label' => count($colors).' '.(str_contains($name, 'Wood') ? 'designs' : 'colors'), 'images' => array_merge([$img], $extraImgs),
            'new' => false, 'best' => $best, 'fits' => $fits, 'low' => 300,
            'description' => $name.' for braids and locs, one color per pack. Hangs on a peg hook with a header card.',
            'units' => [['single', 'Pack', 1, $price, $step, $step], ['carton', 'Carton of 144 packs', 144, (int) round($price * 144 * 0.9), 1, 1]],
            'variants' => array_map(fn ($c, $i) => [$c[0], $c[1], in_array($c[0], ['Orange', 'Gold'], true) ? 18 : 480], $colors, array_keys($colors)),
            'one_color_carton' => true,
            'specs' => ['bead_size' => $size, 'material' => str_contains($name, 'Wood') ? 'Wood' : 'Acrylic', 'colors' => count($colors).', one color per pack', 'best_for' => 'Braids, locs and kids styles'],
            'packaging' => ['pack' => '[pcs] beads in a bag with a header card', 'carton' => '144 packs of one color', 'display' => 'Peg hook ready', 'barcode' => 'UPC on every pack'],
        ]);

        $p['b238'] = $beads('238', 'Jelly hair beads', 'b238', array_values(array_filter(self::BEADS, fn ($c) => in_array($c[0], ['Clear', 'White', 'Black', 'Pink', 'Red', 'Purple', 'Blue'], true))), 60, 12, '12 mm, jelly', true, 1);
        $p['b321'] = $beads('321', 'Hair beads 9 mm value pack', 'b321', self::BEADS, 100, 6, '9 mm, round', true, 3, ['b486', 'b313']);
        $p['b486'] = $beads('486', 'Hair beads 12 mm value pack', 'b486', self::BEADS, 100, 6, '12 mm, round', true, null);
        $p['b313'] = $beads('313', 'Hair beads 18 mm', 'b313', array_slice(self::BEADS, 0, 6), 140, 6, '18 mm, round', true, 6);
        $p['b256'] = $beads('256', 'Wood hair beads 18 mm', 'b256', [['Natural', '#C8A27A'], ['Dark wood', '#6B4A2E']], 83, 6, '18 mm, wood', false, null);

        $perfume = fn (string $brand, string $sku, string $name, array $imgs, string $conc, array $notes, array $specs, array $packaging) => $this->product([
            'brand' => $brands[$brand], 'category' => $cats['Perfume'], 'sku' => $sku, 'name' => $name, 'base' => 'bottle',
            'variant_label' => $conc.' · 100 ml', 'images' => $imgs, 'new' => true, 'best' => null, 'fits' => false, 'ground' => true, 'low' => 24,
            'description' => $brand === 'Afnan'
                ? 'A fruity, spicy evening fragrance in a black textured bottle with gold lettering. Every bottle ships in its own black gift box, ready for the shelf.'
                : 'A warm, sweet gourmand of strawberry, pink marshmallow and whipped vanilla in a frosted pink bottle.',
            'units' => [['single', 'Bottle', 1, $brand === 'Afnan' ? 2450 : 4800, 1, 1], ['carton', 'Carton of 24 bottles', 24, $brand === 'Afnan' ? 54000 : 105600, 1, 1]],
            'variants' => [['100 ml', null, 240]],
            'specs' => $specs, 'packaging' => $packaging, 'scent' => $notes,
        ]);

        $p['afnan'] = $perfume('Afnan', 'AF-9PM-100', '9pm Night Out', ['afnan', 'afnanBox', 'afnanSilk', 'afnanSplash', 'afnanCity'], 'Extrait de Parfum',
            [['title' => 'Top notes', 'notes' => 'Dragon fruit, bergamot, cognac, lavender, apple', 'color' => '#FCDCC5'], ['title' => 'Heart notes', 'notes' => 'Cardamom, mahonial, suede, toffee, cedar', 'color' => '#F6EBB5'], ['title' => 'Base notes', 'notes' => 'Tonka bean, akigalawood, ambrofix, patchouli', 'color' => '#E3E8D0']],
            ['concentration' => 'Extrait de Parfum', 'size' => '100 ml (3.4 oz)', 'for' => 'Unisex', 'scent' => 'Fruity, spicy, warm, woody'],
            ['bottle' => 'Black textured glass, round black cap', 'box' => 'Black gift box with gold print', 'carton' => '24 boxed bottles', 'barcode' => '[UPC]']);

        $p['kayali'] = $perfume('Kayali', 'KY-YBM81-100', 'Yum Boujee Marshmallow | 81', ['kayali', 'kayaliNew', 'kayaliSig', 'kayaliNotes', 'kayaliAuth', 'kayaliBulk'], 'Eau de Parfum Intense',
            [['title' => 'Juicy and bright', 'notes' => 'Strawberry', 'color' => '#F9D3DF'], ['title' => 'Soft and fluffy', 'notes' => 'Pink marshmallow', 'color' => '#FCDCC5'], ['title' => 'Warm and creamy', 'notes' => 'Whipped vanilla', 'color' => '#F6EBB5']],
            ['concentration' => 'Eau de Parfum Intense', 'size' => '100 ml (3.4 fl oz)', 'scent' => 'Warm, sweet gourmand', 'made_in' => 'France'],
            ['bottle' => 'Frosted pink glass, pale blue faceted cap', 'box' => 'Sealed original box', 'carton' => '24 boxed bottles', 'barcode' => '[UPC]']);

        $this->offers($cats, $brands, $p);

        $period = now()->startOfMonth()->toDateString();
        foreach (['b238', 'mx488', 'b321', 'emilie', 'mx4102', 'b313'] as $i => $key) {
            BestSellerRanking::create(['period' => $period, 'product_id' => $p[$key]->id, 'rank' => $i + 1, 'reorder_count' => 12 - $i, 'units_sold' => 400 - $i * 40]);
        }

        foreach (['TX' => 625, 'LA' => 445, 'GA' => 400, 'FL' => 600, 'NY' => 400, 'CA' => 725, 'IL' => 625] as $state => $bp) {
            TaxRate::create(['state' => $state, 'rate_bp' => $bp]);
        }

        TopBarMessage::create(['text_desktop' => 'Now accepting Zelle and business checks · Card through Stripe', 'text_mobile' => 'Zelle, checks and cards accepted', 'color' => 'ink', 'link_target' => 'none', 'is_live' => true, 'published_at' => now()->subDays(40), 'unpublished_at' => now()->subDays(20)]);
        TopBarMessage::create(['text_desktop' => 'Holiday hair beads: 20% off until Dec 31 · Free shipping over $500', 'text_mobile' => 'Hair beads 20% off · Free shipping over $500', 'color' => 'blush', 'link_target' => 'sales', 'link_text' => 'See the sale', 'is_live' => true, 'published_at' => now()->subDays(9), 'unpublished_at' => now()->subDays(2)]);
        TopBarMessage::create(['text_desktop' => 'Wholesale only, for retail stores and salons · Free shipping on orders over $500 · Minimum order $250', 'text_mobile' => 'Wholesale only · Free shipping over $500 · Min. order $250', 'color' => 'ink', 'link_target' => 'none', 'link_text' => 'See this month’s sales', 'is_live' => true, 'published_at' => now()->subDay()]);
    }

    /** @param array<string, mixed> $d */
    private function product(array $d): Product
    {
        $product = Product::create([
            'brand_id' => $d['brand']->id,
            'category_id' => $d['category']->id,
            'name' => $d['name'],
            'slug' => Str::slug($d['name'].' '.$d['sku']),
            'item_number' => $d['sku'],
            'description' => $d['description'],
            'base_unit' => $d['base'],
            'status' => ProductStatus::Active,
            'fits_mixed_carton' => $d['fits'],
            'ground_only' => $d['ground'] ?? false,
            'new_until' => $d['new'] ? now()->addDays(20) : null,
            'low_stock_threshold' => $d['low'],
            'variant_label' => $d['variant_label'],
            'specs' => $d['specs'],
            'packaging' => $d['packaging'],
            'scent_notes' => $d['scent'] ?? null,
            'best_seller_sort' => $d['best'],
            'published_at' => now()->subDays($d['new'] ? 10 : 90),
        ]);

        foreach ($d['images'] as $i => $img) {
            $product->media()->create(['path' => 'products/design/'.$img.$this->ext($img), 'alt' => $d['name'], 'sort' => $i]);
        }
        foreach ($d['units'] as $i => [$type, $label, $base, $price, $step, $min]) {
            $product->sellingUnits()->create([
                'type' => $type, 'label' => $label, 'base_qty' => $base, 'price_cents' => $price,
                'order_step' => $step, 'min_qty' => $min, 'sort' => $i,
                'one_variant_per_unit' => $type === 'carton' && ($d['one_color_carton'] ?? false),
            ]);
        }
        foreach ($d['variants'] as $i => [$name, $hex, $stock]) {
            $product->variants()->create(['name' => $name, 'hex' => $hex, 'stock_on_hand' => $stock, 'sort' => $i]);
        }

        return $product;
    }

    /**
     * @param  array<string, Category>  $cats
     * @param  array<string, Brand>  $brands
     * @param  array<string, Product>  $p
     */
    private function offers(array $cats, array $brands, array $p): void
    {
        $year = now()->year;
        $make = function (string $name, OfferType $type, int $value, OfferTarget $target, array $ids, OfferUnitScope $scope, string $start, string $end, bool $sales = true) {
            $offer = Offer::create([
                'name' => $name, 'type' => $type, 'value' => $value, 'target_type' => $target, 'unit_scope' => $scope,
                'starts_at' => now()->parse($start)->startOfDay(), 'ends_at' => now()->parse($end)->endOfDay(), 'show_on_sales' => $sales,
            ]);
            foreach ($ids as $id) {
                $offer->targets()->create(['target_id' => $id]);
            }
        };

        $make('Holiday hair beads', OfferType::Percent, 2000, OfferTarget::Category, [$cats['Hair beads']->id], OfferUnitScope::Any, "$year-12-01", "$year-12-31");
        $make('Muxi Lumina display deal', OfferType::BuyXGetOne, 5, OfferTarget::Brand, [$brands['Muxi Lumina']->id], OfferUnitScope::Display, "$year-12-05", ($year + 1).'-01-15');
        $make('Lip oil launch', OfferType::Percent, 1500, OfferTarget::Products, [$p['emilie']->id], OfferUnitScope::Display, "$year-12-01", "$year-12-31");
        $make('MX488 carton deal', OfferType::CartonPrice, 129600, OfferTarget::Products, [$p['mx488']->id], OfferUnitScope::Carton, "$year-12-09", ($year + 1).'-01-31');
        $make('Back to school beads', OfferType::Percent, 1000, OfferTarget::Category, [$cats['Hair beads']->id], OfferUnitScope::Any, "$year-08-01", "$year-09-15");
    }

    private function copyImages(): void
    {
        $src = database_path('seeders/images');
        $disk = Storage::disk('public');
        foreach (File::files($src) as $file) {
            $disk->put('products/design/'.$file->getFilename(), File::get($file->getPathname()));
        }
        $disk->put('content/hero.jpg', File::get($src.'/hero.jpg'));
    }

    private function ext(string $key): string
    {
        return File::exists(database_path('seeders/images/'.$key.'.png')) ? '.png' : '.jpg';
    }
}
