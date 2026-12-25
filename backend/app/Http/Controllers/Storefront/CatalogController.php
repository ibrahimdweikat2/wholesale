<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Pricing\OfferResolver;
use App\Enums\DozenMode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\BestSellerRanking;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SellingUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    /** How many products "Show more" adds. */
    private const STEP = 24;

    private const SOLD_AS = ['single', 'dozen', 'display', 'carton'];

    public function index(Request $request, ProductPresenter $presenter, OfferResolver $offers, ?Category $category = null): JsonResponse
    {
        $priced = $this->priced($request);
        $filters = [
            'q' => $this->queryText($request, 'q'),
            'sort' => $this->queryText($request, 'sort', 'best'),
            'brand' => array_map('intval', $this->queryList($request, 'brand')),
            'sold_as' => array_values(array_intersect($this->queryList($request, 'sold_as'), self::SOLD_AS)),
            'bead_size' => $this->queryList($request, 'bead_size'),
            'color' => $this->queryList($request, 'color'),
            'in_stock' => $request->boolean('in_stock'),
            'on_sale' => $request->boolean('on_sale'),
        ];

        // Sorting by price would show guests which products are cheaper.
        if (! $priced && $filters['sort'] === 'price') {
            $filters['sort'] = 'best';
        }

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
            ->when($filters['sold_as'], fn (Builder $q) => $q->whereHas('sellingUnits', fn ($u) => $u->where('is_enabled', true)->where(function ($w) use ($filters) {
                foreach ($filters['sold_as'] as $kind) {
                    $w->orWhere(fn ($x) => match ($kind) {
                        'dozen' => $x->where('type', 'single')->whereRaw(SellingUnit::BY_THE_BOX),
                        'single' => $x->where('type', 'single')->whereRaw('not '.SellingUnit::BY_THE_BOX),
                        default => $x->where('type', $kind),
                    });
                }
            })))
            ->when($filters['bead_size'], fn (Builder $q) => $q->where(function (Builder $w) use ($filters) {
                // The filter lists the part before the comma of "12 mm, round".
                foreach ($filters['bead_size'] as $size) {
                    $w->orWhere('specs->bead_size', $size)->orWhere('specs->bead_size', 'like', str_replace(['%', '_', '\\'], '', $size).',%');
                }
            }))
            ->when($filters['color'], fn (Builder $q) => $q->whereHas('variants', fn ($v) => $v->whereIn('name', $filters['color'])->where('is_active', true)))
            ->when($filters['in_stock'], fn (Builder $q) => $q->where(function (Builder $w) {
                // Sold by the dozen or box: a color with less than one of it left cannot be bought.
                $has = fn (string $min) => fn ($v) => $v->where('is_active', true)->whereRaw('stock_on_hand >= stock_reserved + '.$min);
                $box = "coalesce((select box_qty from selling_units where selling_units.product_id = product_variants.product_id and type = 'single'), ".SellingUnit::DOZEN.')';
                $w->whereHas('variants', $has($box))
                    ->orWhere(fn (Builder $x) => $x->whereHas('category', fn ($c) => $c->where('dozen_mode', DozenMode::Off))->whereHas('variants', $has('1')));
            }))
            ->when($filters['on_sale'], fn (Builder $q) => $q->whereIn('products.id', $saleIds ?: [0]));

        $this->applySort($query, $filters['sort']);
        $total = (clone $query)->count();
        // "Show more" asks for the products on the screen and the next ones: ?show=48.
        $show = max(self::STEP, min($request->integer('show'), 1000));
        $products = $filters['sort'] === 'price' ? $this->cheapest($query, $presenter, $show) : $query->take($show)->get();

        $tabs = Category::selling()->map(fn (Category $c) => ['name' => $c->name, 'slug' => $c->slug, 'count' => (int) $c->getAttribute('products_count')]);

        $scopeIds = (clone $scope)->pluck('id');

        return $this->page([
            'category' => $category ? ['name' => $category->name, 'slug' => $category->slug] : null,
            'tabs' => $tabs,
            'allCount' => Product::active()->count(),
            'filters' => $filters,
            'canSortByPrice' => $priced,
            'facets' => [
                'brands' => Brand::query()->whereHas('products', fn ($q) => $q->whereIn('products.id', $scopeIds))
                    ->withCount(['products' => fn ($q) => $q->whereIn('products.id', $scopeIds)])->orderBy('name')->get()
                    ->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name, 'count' => $b->products_count]),
                'soldAs' => SellingUnit::whereIn('product_id', $scopeIds)->where('is_enabled', true)->get(['type', 'order_step', 'base_qty', 'box_qty'])
                    ->map(fn (SellingUnit $u) => $u->isDozen() ? 'dozen' : $u->type->value)->unique()
                    ->sortBy(fn ($kind) => array_search($kind, self::SOLD_AS, true))->values(),
                'beadSizes' => Product::whereIn('id', $scopeIds)->get(['specs'])
                    ->map(fn (Product $p) => $p->spec('bead_size'))->filter()
                    ->map(fn ($s) => preg_replace('/,.*$/', '', (string) $s))->unique()->sort()->values(),
                'colors' => ProductVariant::query()->whereIn('product_id', $scopeIds)->whereNotNull('hex')->where('is_active', true)
                    ->select('name', 'hex')->distinct()->orderBy('name')->get()->unique('name')->values(),
                'onSaleCount' => count(array_intersect($saleIds, $scopeIds->all())),
            ],
            'products' => [
                'data' => $products->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
                'total' => $total,
                'more' => min(self::STEP, $total - $products->count()),
            ],
        ]);
    }

    /** @param Builder<Product> $query */
    private function applySort(Builder $query, string $sort): void
    {
        $best = BestSellerRanking::where('period', BestSellerRanking::max('period'))->pluck('product_id')->all() ?: [0];
        match ($sort) {
            'newest' => $query->orderByDesc('published_at'),
            'price' => $query->orderBy('name'), // cheapest() does the rest
            'item' => $query->orderBy('item_number'),
            default => $query
                ->orderByRaw('CASE WHEN products.id IN ('.str_repeat('?,', count($best) - 1).'?) THEN 0 ELSE 1 END', $best)
                ->orderByRaw('CASE WHEN best_seller_sort IS NULL THEN 1 ELSE 0 END')
                ->orderBy('best_seller_sort')
                ->orderBy('name'),
        };
    }

    /**
     * By the price on the card: of a dozen, a box or a bottle, with today's offers. The database only knows the price of
     * one pack, so the prices of all found products are worked out first and the rest is read for the cheapest ones.
     *
     * @param  Builder<Product>  $query
     * @return Collection<int, Product>
     */
    private function cheapest(Builder $query, ProductPresenter $presenter, int $show): Collection
    {
        $ids = (clone $query)->setEagerLoads([])->with('sellingUnits')->get()
            ->sortBy(fn (Product $p) => $presenter->shownCents($p) ?? PHP_INT_MAX)->take($show)->values()->modelKeys();
        $place = array_flip($ids);

        return (clone $query)->whereKey($ids)->get()->sortBy(fn (Product $p) => $place[$p->id])->values();
    }

    /** @return list<int> */
    private function saleProductIds(OfferResolver $offers): array
    {
        return array_values(Product::active()->inOffers($offers->live())->pluck('id')->map(fn ($id) => (int) $id)->all());
    }
}
