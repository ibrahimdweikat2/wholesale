<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BaseUnit;
use App\Enums\ProductStatus;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductVariant;
use App\Models\SellingUnit;
use App\Services\Stock;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $products = Product::with(['brand', 'category', 'media', 'variants', 'sellingUnits'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('item_number', 'like', '%'.$q.'%')))
            ->when(in_array($status, ['active', 'draft', 'archived'], true), fn ($query) => $query->where('status', $status))
            ->when($status === 'low', fn ($query) => $query->where('status', 'active'))
            ->latest('updated_at')->paginate(30)->withQueryString();

        $rows = collect($products->items())->map(function (Product $p) {
            $variants = $p->activeVariants();
            $low = $variants->contains(fn (ProductVariant $v) => $v->isLow($p->low_stock_threshold, max(1, $variants->count())));

            return [
                'id' => $p->id,
                'img' => $p->coverUrl(),
                'name' => $p->name,
                'sku' => $p->item_number,
                'brand' => $p->brand->name,
                'category' => $p->category->name,
                'stock' => number_format($p->availableStock()).' '.$p->base_unit->plural(2),
                'low' => $low,
                'units' => $p->enabledUnits()->map(fn (SellingUnit $u) => $u->label.' '.Money::format($u->price_cents))->implode(' · '),
                'status' => $p->status->label(),
                'color' => $p->status->color(),
            ];
        });

        if ($status === 'low') {
            $rows = $rows->where('low', true)->values();
        }

        return Inertia::render('admin/products/index', [
            'rows' => $rows,
            'q' => $q,
            'status' => $status,
            'pagination' => ['prev' => $products->previousPageUrl(), 'next' => $products->nextPageUrl(), 'total' => $products->total()],
        ]);
    }

    public function create(ProductPresenter $presenter): Response
    {
        return $this->form(null, $presenter);
    }

    public function edit(Product $product, ProductPresenter $presenter): Response
    {
        return $this->form($product->load(['media', 'variants', 'sellingUnits', 'brand', 'category']), $presenter);
    }

    private function form(?Product $product, ProductPresenter $presenter): Response
    {
        $units = [];
        foreach (SellingUnitType::cases() as $type) {
            $u = $product?->sellingUnits->firstWhere('type', $type);
            $units[] = [
                'type' => $type->value,
                'name' => $type->label(),
                'enabled' => $u?->is_enabled ?? ($type !== SellingUnitType::Display && $product === null),
                'label' => $u->label ?? match ($type) {
                    SellingUnitType::Single => 'Pack', SellingUnitType::Display => 'Display of 12', SellingUnitType::Carton => 'Carton'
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

        return Inertia::render('admin/products/form', [
            'product' => $product ? [
                'id' => $product->id,
                'name' => $product->name,
                'item_number' => $product->item_number,
                'brand_id' => $product->brand_id,
                'category_id' => $product->category_id,
                'description' => $product->description,
                'base_unit' => $product->base_unit->value,
                'status' => $product->status->value,
                'fits_mixed_carton' => $product->fits_mixed_carton,
                'ground_only' => $product->ground_only,
                'show_new' => $product->isNew(),
                'low_stock_threshold' => $product->low_stock_threshold,
                'variant_label' => $product->variant_label,
                'specs' => collect($product->specs ?? [])->map(fn ($v, $k) => ['k' => $k, 'v' => (string) $v])->values(),
                'packaging' => collect($product->packaging ?? [])->map(fn ($v, $k) => ['k' => $k, 'v' => (string) $v])->values(),
                'media' => $product->media->map(fn (ProductMedia $m) => ['id' => $m->id, 'url' => $m->url()])->values(),
                'variants' => $product->variants->map(fn (ProductVariant $v) => ['id' => $v->id, 'name' => $v->name, 'hex' => $v->hex, 'stock' => $v->stock_on_hand, 'reserved' => $v->stock_reserved, 'active' => $v->is_active])->values(),
                'preview' => $presenter->card($product, true),
            ] : null,
            'units' => $units,
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'baseUnits' => array_map(fn (BaseUnit $u) => $u->value, BaseUnit::cases()),
            'recent' => Product::with('media')->latest('id')->take(5)->get()->map(fn (Product $p) => [
                'id' => $p->id, 'img' => $p->coverUrl(), 'name' => $p->name, 'sku' => $p->item_number,
                'stock' => number_format($p->variants()->sum('stock_on_hand')).' '.$p->base_unit->plural(2),
                'status' => $p->status->label(), 'color' => $p->status->color(),
            ]),
        ]);
    }

    public function store(Request $request, Stock $stock): RedirectResponse
    {
        $product = $this->save($request, new Product, $stock);
        Audit::log('product.created', $product, ['status' => $product->status->value]);
        $this->toast($product->status === ProductStatus::Active
            ? 'Published. It is in the catalog now'.($product->isNew() ? ' and under New in the catalog on the home page.' : '.')
            : 'Saved as a draft. Buyers do not see it yet.');

        return redirect('/admin/products/'.$product->id.'/edit');
    }

    public function update(Request $request, Product $product, Stock $stock): RedirectResponse
    {
        $this->save($request, $product, $stock);
        Audit::log('product.updated', $product, ['status' => $product->status->value]);
        $this->toast('Product saved.');

        return back();
    }

    public function archive(Product $product): RedirectResponse
    {
        $product->update(['status' => ProductStatus::Archived]);
        Audit::log('product.archived', $product);
        $this->toast($product->name.' was archived.');

        return redirect('/admin/products');
    }

    private function save(Request $request, Product $product, Stock $stock): Product
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'item_number' => ['required', 'string', 'max:60', Rule::unique('products', 'item_number')->ignore($product->id)],
            'brand_id' => ['required', 'exists:brands,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:3000'],
            'base_unit' => ['required', Rule::enum(BaseUnit::class)],
            'status' => ['required', Rule::in(['active', 'draft'])],
            'fits_mixed_carton' => ['boolean'],
            'ground_only' => ['boolean'],
            'show_new' => ['boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'variant_label' => ['nullable', 'string', 'max:80'],
            'specs' => ['array'],
            'specs.*.k' => ['nullable', 'string', 'max:60'],
            'specs.*.v' => ['nullable', 'string', 'max:200'],
            'packaging' => ['array'],
            'packaging.*.k' => ['nullable', 'string', 'max:60'],
            'packaging.*.v' => ['nullable', 'string', 'max:200'],
            'units' => ['required', 'array'],
            'units.*.type' => ['required', Rule::enum(SellingUnitType::class)],
            'units.*.enabled' => ['boolean'],
            'units.*.label' => ['nullable', 'string', 'max:80'],
            'units.*.base_qty' => ['nullable', 'integer', 'min:1'],
            'units.*.price' => ['nullable', 'string', 'max:20'],
            'units.*.order_step' => ['nullable', 'integer', 'min:1'],
            'units.*.min_qty' => ['nullable', 'integer', 'min:1'],
            'units.*.one_variant_per_unit' => ['boolean'],
            'variants' => ['array'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:60'],
            'variants.*.hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0'],
            'variants.*.active' => ['boolean'],
            'media_order' => ['array'],
            'media_order.*' => ['integer'],
            'photos' => ['array', 'max:12'],
            'photos.*' => ['image', 'max:8192'],
        ]);

        if (! collect($data['units'])->contains(fn ($u) => ! empty($u['enabled']))) {
            abort(back()->withErrors(['units' => 'Turn on at least one way to sell this product.']));
        }

        DB::transaction(function () use ($data, $product, $request, $stock) {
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
                'fits_mixed_carton' => (bool) ($data['fits_mixed_carton'] ?? false),
                'ground_only' => (bool) ($data['ground_only'] ?? false),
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

            foreach ($data['units'] as $i => $u) {
                SellingUnit::updateOrCreate(['product_id' => $product->id, 'type' => $u['type']], [
                    'label' => $u['label'] ?: ucfirst($u['type']),
                    'base_qty' => (int) ($u['base_qty'] ?? 1),
                    'price_cents' => Money::parse($u['price'] ?? 0),
                    'order_step' => (int) ($u['order_step'] ?? 1),
                    'min_qty' => (int) ($u['min_qty'] ?? 1),
                    'one_variant_per_unit' => (bool) ($u['one_variant_per_unit'] ?? false),
                    'is_enabled' => (bool) ($u['enabled'] ?? false),
                    'sort' => $i,
                ]);
            }

            $variants = $data['variants'] ?? [];
            if ($variants === []) {
                $variants = [['id' => $product->variants()->value('id'), 'name' => 'Default', 'hex' => null, 'stock' => null, 'active' => true]];
            }
            $keep = [];
            foreach (array_values($variants) as $i => $v) {
                $variant = ! empty($v['id']) ? ProductVariant::where('product_id', $product->id)->find($v['id']) : null;
                $variant ??= ProductVariant::create(['product_id' => $product->id, 'name' => $v['name'], 'stock_on_hand' => 0]);
                $variant->update(['name' => $v['name'], 'hex' => $v['hex'] ?? null, 'is_active' => (bool) ($v['active'] ?? true), 'sort' => $i]);
                if (isset($v['stock']) && (int) $v['stock'] !== $variant->stock_on_hand) {
                    $stock->adjust($variant, (int) $v['stock'] - $variant->stock_on_hand, 'adjust', $request->user(), 'Set in product form');
                }
                $keep[] = $variant->id;
            }
            ProductVariant::where('product_id', $product->id)->whereNotIn('id', $keep)->update(['is_active' => false]);

            $order = array_map('intval', $data['media_order'] ?? []);
            foreach (ProductMedia::where('product_id', $product->id)->get() as $m) {
                $pos = array_search($m->id, $order, true);
                if ($pos === false) {
                    Storage::disk('public')->delete($m->path);
                    $m->delete();
                } else {
                    $m->update(['sort' => $pos]);
                }
            }
            $next = count($order);
            foreach ($request->file('photos', []) as $file) {
                ProductMedia::create([
                    'product_id' => $product->id,
                    'path' => $file->store('products/'.$product->id, 'public'),
                    'alt' => $product->name,
                    'sort' => $next++,
                ]);
            }
        });

        return $product->refresh();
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
