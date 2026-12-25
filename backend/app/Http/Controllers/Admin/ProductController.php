<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BaseUnit;
use App\Enums\DozenMode;
use App\Enums\ProductStatus;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductVariant;
use App\Models\SellingUnit;
use App\Services\CatalogPhotos;
use App\Services\DozenRule;
use App\Services\Stock;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    /** $1,000,000.00 for one unit. */
    private const MAX_PRICE_CENTS = 100_000_000;

    public function index(Request $request): JsonResponse
    {
        $q = $this->queryText($request, 'q');
        $status = $this->queryText($request, 'status', 'all');

        $products = Product::with(['brand', 'category', 'media', 'variants', 'sellingUnits'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('item_number', 'like', '%'.$q.'%')))
            // "All" is what the owner works with: a product that was taken out has its own tab.
            ->when(in_array($status, ['active', 'draft', 'archived'], true), fn ($query) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', ProductStatus::Archived))
            ->when($status === 'low', fn ($query) => $query->active()->lowStock())
            ->latest('updated_at')->paginate(30)->withQueryString();

        $rows = collect($products->items())->map(function (Product $p) {
            $variants = $p->activeVariants();
            $low = $variants->filter(fn (ProductVariant $v) => $v->isLow($p->low_stock_threshold, max(1, $variants->count())));

            return [
                'id' => $p->id,
                'img' => $p->coverUrl(),
                'name' => $p->name,
                'sku' => $p->item_number,
                'category' => $p->category->name,
                'price' => $this->priceText($p),
                'stock' => $p->stockText(...$variants->map(fn (ProductVariant $v) => $v->available())->all()),
                'low' => $low->isNotEmpty(),
                'lowColors' => $low->count() < $variants->count() ? $low->pluck('name')->values() : [],
                'state' => $p->status->value,
            ];
        });
        $counts = Product::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $in = (int) ($counts['active'] ?? 0);
        $hidden = (int) ($counts['draft'] ?? 0);

        return $this->page([
            'rows' => $rows,
            'q' => $q,
            'status' => $status,
            'tabs' => [
                ['id' => 'all', 'name' => 'All', 'count' => $in + $hidden],
                ['id' => 'active', 'name' => 'In the store', 'count' => $in],
                ['id' => 'draft', 'name' => 'Hidden', 'count' => $hidden],
                ['id' => 'low', 'name' => 'Almost sold out', 'count' => Product::active()->lowStock()->count()],
                ['id' => 'archived', 'name' => 'Taken out', 'count' => (int) ($counts['archived'] ?? 0)],
            ],
            // Hidden products that nobody can put in the store before they have a price.
            'withoutPrice' => Product::where('status', ProductStatus::Draft)->whereDoesntHave('sellingUnits', fn ($u) => $u->where('is_enabled', true)->where('price_cents', '>', 0))->count(),
            'pagination' => ['prev' => spa_path($products->previousPageUrl()), 'next' => spa_path($products->nextPageUrl()), 'total' => $products->total()],
        ]);
    }

    /** "$20.00 a bottle": the first way it is sold, for what one order step holds. */
    private function priceText(Product $product): ?string
    {
        $unit = $product->enabledUnits()->first(fn (SellingUnit $u) => $u->price_cents > 0);

        return $unit ? Money::format($unit->price_cents * $unit->lot()).' a '.$unit->soldBy($product) : null;
    }

    public function create(): JsonResponse
    {
        return $this->form(null);
    }

    public function edit(Product $product): JsonResponse
    {
        return $this->form($product->load(['media', 'variants', 'sellingUnits', 'brand', 'category']));
    }

    private function form(?Product $product): JsonResponse
    {
        $units = [];
        foreach (SellingUnitType::cases() as $type) {
            $u = $product?->sellingUnits->firstWhere('type', $type);
            $units[] = [
                'type' => $type->value,
                'name' => $type->label(),
                'enabled' => $u->is_enabled ?? ($type !== SellingUnitType::Display && $product === null),
                'label' => $u->label ?? match ($type) {
                    // The word a new product starts with ("What do you call one of it?").
                    SellingUnitType::Single => ucfirst($product?->base_unit->value ?? BaseUnit::Piece->value), SellingUnitType::Display => 'Display of 12', SellingUnitType::Carton => 'Carton'
                },
                'base_qty' => $u->base_qty ?? match ($type) {
                    SellingUnitType::Single => 1, SellingUnitType::Display => 12, SellingUnitType::Carton => 100
                },
                'price' => $u ? number_format($u->price_cents / 100, 2, '.', '') : '',
                'order_step' => $u->order_step ?? 1,
                'min_qty' => $u->min_qty ?? 1,
                'one_variant_per_unit' => $u->one_variant_per_unit ?? ($type === SellingUnitType::Carton),
            ];
        }

        return $this->page([
            'product' => $product ? [
                'id' => $product->id,
                'name' => $product->name,
                'item_number' => $product->item_number,
                'brand_id' => $product->brand_id,
                'category_id' => $product->category_id,
                'description' => $product->description,
                'base_unit' => $product->base_unit->value,
                'status' => $product->status->value,
                'ground_only' => $product->ground_only,
                'ships_free' => $product->ships_free,
                'show_new' => $product->isNew(),
                'low_stock_threshold' => $product->low_stock_threshold,
                'variant_label' => $product->variant_label,
                'specs' => collect($product->specs ?? [])->map(fn ($v, $k) => ['k' => $k, 'v' => (string) $v])->values(),
                'packaging' => collect($product->packaging ?? [])->map(fn ($v, $k) => ['k' => $k, 'v' => (string) $v])->values(),
                'media' => $product->media->map(fn (ProductMedia $m) => ['id' => $m->id, 'url' => $m->url()])->values(),
                'variants' => $product->variants->map(fn (ProductVariant $v) => ['id' => $v->id, 'name' => $v->name, 'hex' => $v->hex, 'stock' => $v->stock_on_hand, 'reserved' => $v->stock_reserved, 'active' => $v->is_active])->values(),
            ] : null,
            'units' => $units,
            // Pieces in one dozen or box, for categories that are sold that way.
            'boxQty' => $product?->sellingUnits->firstWhere('type', SellingUnitType::Single)->box_qty ?? SellingUnit::DOZEN,
            'colors' => Color::orderBy('id')->get(['id', 'name', 'hex', 'code']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get()->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'dozenMode' => $c->dozen_mode->value]),
            'baseUnits' => array_map(fn (BaseUnit $u) => $u->value, BaseUnit::cases()),
        ]);
    }

    public function store(Request $request, Stock $stock): JsonResponse
    {
        $product = $this->save($request, new Product, $stock);
        Audit::log('product.created', $product, ['status' => $product->status->value]);
        $this->toast($product->status === ProductStatus::Active
            ? $product->name.' is in the store now.'
            : $product->name.' is saved, but hidden. Stores do not see it yet.');

        return $this->goTo('/admin/products/'.$product->id.'/edit');
    }

    public function update(Request $request, Product $product, Stock $stock): JsonResponse
    {
        $moved = [];
        $this->save($request, $product, $stock, $moved);
        Audit::log('product.updated', $product, ['status' => $product->status->value]);
        $this->toast('Saved. '.($product->status === ProductStatus::Active ? 'Stores see it now.' : 'Stores do not see it.').($moved === [] ? '' : ' Orders changed the stock while you were editing, so your change was added to it: '.implode(', ', $moved).'.'));

        return $this->done();
    }

    public function archive(Product $product): JsonResponse
    {
        $product->update(['status' => ProductStatus::Archived]);
        Audit::log('product.archived', $product);
        $this->toast($product->name.' is out of the store. You find it under "Taken out".');

        return $this->goTo('/admin/products');
    }

    /** @param list<string> $moved  filled with the colors whose stock changed after the form was opened */
    private function save(Request $request, Product $product, Stock $stock, array &$moved = []): Product
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'item_number' => ['required', 'string', 'max:60', Rule::unique('products', 'item_number')->ignore($product->id)],
            'brand_id' => ['required', 'exists:brands,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:3000'],
            'base_unit' => ['required', Rule::enum(BaseUnit::class)],
            'status' => ['required', Rule::in(['active', 'draft'])],
            'ground_only' => ['boolean'],
            'ships_free' => ['boolean'],
            'show_new' => ['boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variant_label' => ['nullable', 'string', 'max:80'],
            'specs' => ['array', 'max:50'],
            'specs.*.k' => ['nullable', 'string', 'max:60'],
            'specs.*.v' => ['nullable', 'string', 'max:200'],
            'packaging' => ['array', 'max:50'],
            'packaging.*.k' => ['nullable', 'string', 'max:60'],
            'packaging.*.v' => ['nullable', 'string', 'max:200'],
            'box_qty' => ['nullable', 'integer', 'min:2', 'max:10000'],
            'units' => ['required', 'array', 'max:10'],
            'units.*.type' => ['required', Rule::enum(SellingUnitType::class)],
            'units.*.enabled' => ['boolean'],
            'units.*.label' => ['nullable', 'string', 'max:80'],
            'units.*.base_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'units.*.price' => ['nullable', 'string', 'max:20'],
            'units.*.order_step' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'units.*.min_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'units.*.one_variant_per_unit' => ['boolean'],
            'variants' => ['array', 'max:200'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'variants.*.hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            // The stock the form was opened with. Only the difference is applied, so units that shipped since stay shipped.
            'variants.*.stock_was' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'variants.*.active' => ['boolean'],
            'media_order' => ['array'],
            'media_order.*' => ['integer'],
            // What the product had when the form opened. Only those can be taken out here: a color or photo that somebody
            // else added since is not on this form.
            'variants_known' => ['array'],
            'variants_known.*' => ['integer'],
            'media_known' => ['array'],
            'media_known.*' => ['integer'],
            'photos' => ['array', 'max:12'],
            'photos.*' => ['image', 'max:8192'],
        ], [
            'variants.*.name.distinct' => 'Two colors have the same name.',
            'box_qty.*' => 'Write a whole number from 2 to 10,000.',
        ]);

        $mode = Category::query()->whereKey($data['category_id'])->firstOrFail()->dozen_mode;
        /** @var array<int, array<string, mixed>> $units */
        $units = $data['units'];
        $single = collect($units)->firstWhere('type', SellingUnitType::Single->value);
        $box = (int) ($data['box_qty'] ?? $product->sellingUnits()->where('type', SellingUnitType::Single)->value('box_qty') ?? SellingUnit::DOZEN);
        if ($mode !== DozenMode::Off && $data['base_unit'] === BaseUnit::Dozen->value) {
            throw ValidationException::withMessages(['base_unit' => 'This category is already sold by the dozen. Choose what one dozen is made of: pieces, packs or bottles.']);
        }
        if ($mode !== DozenMode::Off && Money::parse($single['price'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['units' => 'This category is sold by the dozen. Set the price of one '.($mode === DozenMode::Whole ? SellingUnit::boxWord($box) : $data['base_unit']).'.']);
        }
        if ($mode === DozenMode::Off && ! collect($units)->contains(fn ($u) => ! empty($u['enabled']))) {
            throw ValidationException::withMessages(['units' => 'Turn on at least one way to sell this product.']);
        }

        $this->checkPrices($units, $mode, $data['status'] === ProductStatus::Active->value);
        $this->checkVariants($data['variants'] ?? [], $product);

        $photos = [];
        foreach ($request->file('photos', []) as $i => $file) {
            $photos[] = app(CatalogPhotos::class)->convert($file, 'photos.'.$i);
        }

        DB::transaction(function () use ($data, $units, $single, $product, $request, $stock, $mode, $box, $photos, &$moved) {
            $isNew = ! $product->exists;
            $pairs = fn (array $rows) => collect($rows)->filter(fn ($r) => filled($r['k'] ?? null) && filled($r['v'] ?? null))
                ->mapWithKeys(fn ($r) => [Str::snake((string) $r['k']) => $r['v']])->all();

            $product->fill([
                'name' => $data['name'],
                'item_number' => $data['item_number'],
                'brand_id' => $data['brand_id'],
                'category_id' => $data['category_id'],
                'description' => $data['description'] ?? null,
                'base_unit' => $data['base_unit'],
                'status' => $data['status'],
                'ground_only' => (bool) ($data['ground_only'] ?? false),
                'ships_free' => (bool) ($data['ships_free'] ?? false),
                'low_stock_threshold' => (int) ($data['low_stock_threshold'] ?? 0),
                'variant_label' => $data['variant_label'] ?? null,
                'specs' => $pairs($data['specs'] ?? []),
                'packaging' => $pairs($data['packaging'] ?? []),
            ]);
            if ($isNew) {
                $product->slug = $this->uniqueSlug($data['name'].' '.$data['item_number']);
            }
            if ($data['status'] === 'active' && ! $product->published_at) {
                $product->published_at = now();
            }
            $product->new_until = ($data['show_new'] ?? false) ? ($product->isNew() ? $product->new_until : now()->addDays(30)) : null;
            $product->save();

            foreach ($mode === DozenMode::Off ? $units : [] as $i => $u) {
                SellingUnit::updateOrCreate(['product_id' => $product->id, 'type' => $u['type']], [
                    'label' => $u['label'] ?: ucfirst($u['type']),
                    'base_qty' => (int) ($u['base_qty'] ?? 1),
                    'price_cents' => max(0, Money::parse($u['price'] ?? 0)),
                    'order_step' => (int) ($u['order_step'] ?? 1),
                    'min_qty' => (int) ($u['min_qty'] ?? 1),
                    'one_variant_per_unit' => (bool) ($u['one_variant_per_unit'] ?? false),
                    'is_enabled' => (bool) ($u['enabled'] ?? false),
                    'sort' => $i,
                ]);
            }
            if ($mode !== DozenMode::Off) {
                // One unit only; DozenRule shapes it and moves open carts to it.
                $price = Money::parse($single['price'] ?? 0);
                $product->sellingUnits()->updateOrCreate(['type' => SellingUnitType::Single], ['label' => ($single['label'] ?? null) ?: ucfirst($data['base_unit'])] + ($isNew ? ['base_qty' => $mode->baseQty($box), 'price_cents' => $price] : []));
                app(DozenRule::class)->apply($product, $mode, $price, $box);
            }

            $variants = $data['variants'] ?? [];
            if ($variants === []) {
                $variants = [['id' => $product->variants()->value('id'), 'name' => 'Default', 'hex' => null, 'stock' => null, 'active' => true]];
            }
            // validate() puts the rows that have an id first: back to the order of the form.
            ksort($variants);
            // Free the names first, so two colors can swap theirs (a name is unique within the product).
            $existing = ProductVariant::where('product_id', $product->id)->get()->keyBy('id');
            foreach ($variants as $v) {
                $variant = $existing->get((int) ($v['id'] ?? 0));
                if ($variant && $variant->name !== $v['name']) {
                    $variant->update(['name' => '#'.$variant->id.' '.Str::random(8)]);
                }
            }
            $keep = [];
            foreach (array_values($variants) as $i => $v) {
                $variant = $existing->get((int) ($v['id'] ?? 0));
                $was = $variant ? (int) ($v['stock_was'] ?? 0) : 0;
                $variant ??= ProductVariant::create(['product_id' => $product->id, 'name' => $v['name'], 'stock_on_hand' => 0]);
                $variant->update(['name' => $v['name'], 'hex' => $v['hex'] ?? null, 'is_active' => (bool) ($v['active'] ?? true), 'sort' => $i]);
                if (isset($v['stock']) && (int) $v['stock'] !== $was) {
                    $now = $stock->adjust($variant, (int) $v['stock'] - $was, 'adjust', $request->user(), 'Changed in product form');
                    if ($now !== (int) $v['stock']) {
                        $moved[] = $v['name'].' '.$product->fresh(['category', 'sellingUnits'])?->stockText($now);
                    }
                }
                $keep[] = $variant->id;
            }
            $others = ProductVariant::where('product_id', $product->id)->whereNotIn('id', $keep);
            (clone $others)->whereIn('id', $data['variants_known'] ?? [])->update(['is_active' => false]);
            foreach ((clone $others)->whereNotIn('id', $data['variants_known'] ?? [])->orderBy('sort')->orderBy('id')->pluck('id') as $i => $id) {
                ProductVariant::whereKey($id)->update(['sort' => count($keep) + $i]);
            }

            $order = array_map('intval', $data['media_order'] ?? []);
            $known = array_map('intval', $data['media_known'] ?? []);
            $next = count($order);
            foreach (ProductMedia::where('product_id', $product->id)->orderBy('sort')->orderBy('id')->get() as $m) {
                $pos = array_search($m->id, $order, true);
                if ($pos === false && in_array($m->id, $known, true)) {
                    app(CatalogPhotos::class)->forget([$m->path]);
                    $m->delete();
                } else {
                    $m->update(['sort' => $pos === false ? $next++ : $pos]);
                }
            }
            foreach ($photos as $photo) {
                ProductMedia::create([
                    'product_id' => $product->id,
                    'path' => app(CatalogPhotos::class)->save($photo, 'products/'.$product->id),
                    'alt' => $product->name,
                    'sort' => $next++,
                ]);
            }
        });

        return $product->refresh();
    }

    /**
     * A unit that buyers can order needs a price above $0. A draft may still miss one; publishing it may not.
     *
     * @param  array<int, array<string, mixed>>  $units
     */
    private function checkPrices(array $units, DozenMode $mode, bool $publish): void
    {
        $errors = [];
        foreach ($units as $i => $u) {
            $sold = $mode === DozenMode::Off ? ! empty($u['enabled']) : $u['type'] === SellingUnitType::Single->value;
            if (! $sold) {
                continue;
            }
            $price = trim((string) ($u['price'] ?? ''));
            if ($price !== '' && ! Money::isAmount($price)) {
                $errors["units.$i.price"] = 'Write the price as 24.50.';
            } elseif ($publish && Money::parse($price) <= 0) {
                $errors["units.$i.price"] = 'Write a price above $0, or turn this way to sell off.';
            } elseif (Money::parse($price) > self::MAX_PRICE_CENTS) {
                $errors["units.$i.price"] = 'This price is too high.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function checkVariants(array $variants, Product $product): void
    {
        if (! $product->exists) {
            return;
        }

        $existing = ProductVariant::where('product_id', $product->id)->get();
        $sent = array_map(fn (array $v) => (int) ($v['id'] ?? 0), $variants);
        $errors = [];
        foreach ($variants as $i => $v) {
            $name = mb_strtolower((string) $v['name']);
            if ($existing->contains(fn (ProductVariant $e) => mb_strtolower($e->name) === $name && ! in_array($e->id, $sent, true))) {
                $errors["variants.$i.name"] = 'This product already has a color named '.$v['name'].'. Reload the page to edit it.';
            }
            if ($existing->contains('id', (int) ($v['id'] ?? 0)) && isset($v['stock']) && ! isset($v['stock_was'])) {
                $errors["variants.$i.stock"] = 'Reload the page before you change the stock.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function uniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'product';
        $slug = $base;
        $i = 2;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
