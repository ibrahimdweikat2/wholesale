<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\BestSellerRanking;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request, ProductPresenter $presenter): JsonResponse
    {
        $priced = $this->priced($request);
        /** @var User|null $user */
        $user = $request->user();
        $with = ['brand', 'category', 'media', 'variants', 'sellingUnits'];

        $period = BestSellerRanking::max('period');
        $ranked = $period
            ? BestSellerRanking::with(['product' => fn ($q) => $q->with($with)])->where('period', $period)->orderBy('rank')->get()
                ->filter(fn ($r) => $r->product?->status->value === 'active')->map(fn ($r) => $r->product)->values()
            : collect();
        if ($ranked->isEmpty()) {
            $ranked = Product::active()->with($with)->whereNotNull('best_seller_sort')->orderBy('best_seller_sort')->take(6)->get();
        }

        $new = Product::active()->with($with)->whereDate('new_until', '>=', now()->toDateString())->latest('published_at')->take(8)->get();
        if ($new->isEmpty()) {
            $new = Product::active()->with($with)->latest('published_at')->take(4)->get();
        }

        return $this->page([
            'categories' => Category::query()->where('is_active', true)->where('show_on_home', true)->whereNull('parent_id')
                ->withCount(['products' => fn ($q) => $q->active()])->orderBy('sort')->get()
                ->map(fn (Category $c) => [
                    'name' => $c->name, 'slug' => $c->slug, 'cover' => $c->coverUrl(),
                    'color' => $c->tile_color->hex(), 'summary' => $c->summary ?: $c->products_count.' products',
                ]),
            'bestSellers' => $ranked->take(6)->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
            'newProducts' => $new->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
            'recentOrders' => $user?->isBuyer() && $user->company_id
                ? Order::where('company_id', $user->company_id)->with('lines')->latest('placed_at')->take(2)->get()
                    ->map(fn (Order $o) => ['number' => $o->number, 'summary' => $o->itemsSummary()])
                : [],
            'brands' => Brand::where('show_in_strip', true)->orderBy('sort')->orderBy('name')->pluck('name'),
            'heroImage' => asset('storage/content/home-hero.jpg'),
        ]);
    }
}
