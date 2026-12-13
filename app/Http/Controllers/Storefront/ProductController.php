<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\CartLineKind;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\CartLine;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function show(Request $request, Product $product, ProductPresenter $presenter): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($product->status === ProductStatus::Active || $user?->isStaff(), 404);

        $priced = $this->priced($request);
        $with = ['brand', 'category', 'media', 'variants', 'sellingUnits'];
        $product->load($with);

        $related = Product::active()->with($with)
            ->where('id', '!=', $product->id)
            ->where(fn ($q) => $q->where('category_id', $product->category_id)->orWhere('brand_id', $product->brand_id))
            ->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [$product->category_id])
            ->take(4)->get();
        if ($related->count() < 4) {
            $related = $related->merge(Product::active()->with($with)->whereNotIn('id', $related->pluck('id')->push($product->id))->latest('published_at')->take(4 - $related->count())->get());
        }

        // Quantities already in the cart, per selling unit, to prefill the color grid.
        $inCart = [];
        if ($user?->isBuyer()) {
            $lines = CartLine::with('items')->where('kind', CartLineKind::Single)->where('product_id', $product->id)
                ->whereHas('cart', fn ($q) => $q->where('user_id', $user->id))->get();
            foreach ($lines as $line) {
                $inCart[$line->selling_unit_id] = $line->items->mapWithKeys(fn ($i) => [$i->variant_id => $i->quantity])->all();
            }
        }

        return Inertia::render('storefront/product', [
            'product' => $presenter->detail($product, $priced),
            'related' => $related->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
            'inCart' => (object) $inCart,
            'breadcrumb' => ['category' => $product->category->name, 'categorySlug' => $product->category->slug],
        ]);
    }
}
