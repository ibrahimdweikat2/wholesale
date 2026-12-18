<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OfferTarget;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\Offer;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesController extends Controller
{
    public function __invoke(Request $request, ProductPresenter $presenter): JsonResponse
    {
        $priced = $this->priced($request);
        $offers = Offer::query()->live()->where('show_on_sales', true)->with('targets')->orderBy('ends_at')->get();

        $cards = [];
        $advertised = [];
        $seen = [];
        foreach ($offers as $offer) {
            $ids = $offer->targetIds();
            $products = Product::active()->with(['brand', 'category', 'media', 'variants', 'sellingUnits'])
                ->when($offer->target_type === OfferTarget::Products, fn ($q) => $q->whereIn('id', $ids))
                ->when($offer->target_type === OfferTarget::Category, fn ($q) => $q->whereIn('category_id', $ids))
                ->when($offer->target_type === OfferTarget::Brand, fn ($q) => $q->whereIn('brand_id', $ids))
                ->orderBy('name')->get();

            foreach ($products as $product) {
                $card = $presenter->saleCard($product, $offer, $priced);
                if ($card === []) {
                    continue; // none of the product's units can use this offer
                }
                $advertised[$offer->id] ??= ['name' => $offer->name, 'badge' => $card['saleBadge'], 'image' => $product->coverUrl()];
                $key = $product->id.'-'.$offer->type->value;
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $cards[] = $card;
                }
            }
        }

        $kinds = collect([
            ['id' => 'all', 'name' => 'All offers'],
            ['id' => 'pct', 'name' => 'Percent off'],
            ['id' => 'bxgy', 'name' => 'Buy more, get 1 free'],
            ['id' => 'carton', 'name' => 'Carton deals'],
        ])->map(fn ($k) => $k + ['count' => $k['id'] === 'all' ? count($cards) : count(array_filter($cards, fn ($c) => $c['kind'] === $k['id']))])
            ->filter(fn ($k) => $k['id'] === 'all' || $k['count'] > 0)->values();

        return $this->page([
            'headline' => collect($advertised)->take(3)->map(fn ($a) => $a['name'] === $a['badge'] ? $a['name'] : $a['badge'].' · '.$a['name'])->values(),
            'kinds' => $kinds,
            'items' => $cards,
            'heroImages' => collect($advertised)->pluck('image')->filter()->take(2)->values(),
        ]);
    }
}
