<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Pricing\OfferResolver;
use App\Enums\OfferTarget;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\BestSellerRanking;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SellingUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(Request $request, ProductPresenter $presenter, OfferResolver $offers, ?Category $category = null): Response
    {
        $priced = $this->priced($request);
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'sort' => (string) $request->query('sort', 'best'),
            'brand' => array_map('intval', (array) $request->query('brand', [])),
            'sold_as' => array_values(array_intersect((array) $request->query('sold_as', []), ['single', 'display', 'carton', 'mixed'])),
            'bead_size' => array_map('strval', (array) $request->query('bead_size', [])),
            'color' => array_map('strval', (array) $request->query('color', [])),
            'in_stock' => $request->boolean('in_stock'),
            'on_sale' => $request->boolean('on_sale'),
        ];

        $categoryIds = $category ? Category::where('id', $category->id)->orWhere('parent_id', $category->id)->pluck('id')->all() : null;
        $scope = Product::active()->when($categoryIds, fn (Builder $q) => $q->whereIn('category_id', $categoryIds));

        $saleIds = $this->saleProductIds($offers);
        $query = (clone $scope)
            ->with(['brand', 'category', 'media', 'variants', 'sellingUnits'])
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.mb_strtolower($filters['q']).'%';
                $q->where(fn (Builder $w) => $w->whereRaw('lower(products.name) like ?', [$term])
                    ->orWhereRaw('lower(item_number) like ?', [$term])
                    ->orWhereHas('brand', fn ($b) => $b->whereRaw('lower(name) like ?', [$term])));
            })
            ->when($filters['brand'], fn (Builder $q) => $q->whereIn('brand_id', $filters['brand']))
            ->when($filters['sold_as'], function (Builder $q) use ($filters) {
                $types = array_values(array_diff($filters['sold_as'], ['mixed']));
                $q->where(function (Builder $w) use ($types, $filters) {
                    if ($types) {
                        $w->whereHas('sellingUnits', fn ($u) => $u->whereIn('type', $types)->where('is_enabled', true));
                    }
                    if (in_array('mixed', $filters['sold_as'], true)) {
                        $w->orWhere(fn ($m) => $m->where('fits_mixed_carton', true)->whereHas('category', fn ($c) => $c->where('mix_allowed', true)));
                    }
                });
            })
            ->when($filters['bead_size'], fn (Builder $q) => $q->where(function (Builder $w) use ($filters) {
                foreach ($filters['bead_size'] as $size) {
                    $w->orWhere('specs', 'like', '%"bead_size":"'.str_replace(['%', '"'], '', $size).'%');
                }
            }))
            ->when($filters['color'], fn (Builder $q) => $q->whereHas('variants', fn ($v) => $v->whereIn('name', $filters['color'])->where('is_active', true)))
            ->when($filters['in_stock'], fn (Builder $q) => $q->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereColumn('stock_on_hand', '>', 'stock_reserved')))
            ->when($filters['on_sale'], fn (Builder $q) => $q->whereIn('products.id', $saleIds ?: [0]));

        $this->applySort($query, $filters['sort']);
        $page = $query->paginate(24)->withQueryString();

        $tabs = Category::query()->whereNull('parent_id')->where('is_active', true)->orderBy('sort')
            ->withCount(['products' => fn ($q) => $q->active()])->get()
            ->map(fn (Category $c) => ['name' => $c->name, 'slug' => $c->slug, 'count' => $c->products_count]);

        $scopeIds = (clone $scope)->pluck('id');

        return Inertia::render('storefront/catalog', [
            'category' => $category ? ['name' => $category->name, 'slug' => $category->slug] : null,
            'tabs' => $tabs,
            'allCount' => Product::active()->count(),
            'filters' => $filters,
            'facets' => [
                'brands' => Brand::query()->whereHas('products', fn ($q) => $q->whereIn('products.id', $scopeIds))
                    ->withCount(['products' => fn ($q) => $q->whereIn('products.id', $scopeIds)])->orderBy('name')->get()
                    ->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name, 'count' => $b->products_count]),
                'beadSizes' => Product::whereIn('id', $scopeIds)->get(['specs'])
                    ->map(fn (Product $p) => $p->spec('bead_size'))->filter()
                    ->map(fn ($s) => preg_replace('/,.*$/', '', (string) $s))->unique()->sort()->values(),
                'colors' => ProductVariant::query()->whereIn('product_id', $scopeIds)->whereNotNull('hex')->where('is_active', true)
                    ->select('name', 'hex')->distinct()->orderBy('name')->get()->unique('name')->values(),
                'onSaleCount' => count(array_intersect($saleIds, $scopeIds->all())),
            ],
            'products' => [
                'data' => collect($page->items())->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
                'total' => $page->total(),
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
        ]);
    }

    /** @param Builder<Product> $query */
    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'newest' => $query->orderByDesc('published_at'),
            'price' => $query->orderBy(SellingUnit::selectRaw('MIN(price_cents)')->whereColumn('selling_units.product_id', 'products.id')->where('is_enabled', true)),
            'item' => $query->orderBy('item_number'),
            default => $query
                ->orderByRaw('CASE WHEN products.id IN ('.(BestSellerRanking::where('period', BestSellerRanking::max('period'))->pluck('product_id')->implode(',') ?: '0').') THEN 0 ELSE 1 END')
                ->orderByRaw('CASE WHEN best_seller_sort IS NULL THEN 1 ELSE 0 END')
                ->orderBy('best_seller_sort')
                ->orderBy('name'),
        };
    }

    /** @return list<int> */
    private function saleProductIds(OfferResolver $offers): array
    {
        $ids = [];
        foreach ($offers->live() as $offer) {
            /** @var Offer $offer */
            $targets = $offer->targetIds();
            $q = Product::active();
            $q = match ($offer->target_type) {
                OfferTarget::Products => $q->whereIn('id', $targets),
                OfferTarget::Category => $q->whereIn('category_id', $targets),
                OfferTarget::Brand => $q->whereIn('brand_id', $targets),
            };
            $ids = array_merge($ids, $q->pluck('id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
