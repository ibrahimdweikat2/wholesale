<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OfferTarget;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\Offer;
use App\Models\Product;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function __invoke(Request $request, ProductPresenter $presenter): Response
    {
        $priced = $this->priced($request);
        $offers = Offer::query()->live()->where('show_on_sales', true)->with('targets')->orderBy('ends_at')->get();

        $cards = [];
        $seen = [];
        foreach ($offers as $offer) {
            $ids = $offer->targetIds();
            $products = Product::active()->with(['brand', 'category', 'media', 'variants', 'sellingUnits'])
                ->when($offer->target_type === OfferTarget::Products, fn ($q) => $q->whereIn('id', $ids))
                ->when($offer->target_type === OfferTarget::Category, fn ($q) => $q->whereIn('category_id', $ids))
                ->when($offer->target_type === OfferTarget::Brand, fn ($q) => $q->whereIn('brand_id', $ids))
                ->orderBy('name')->get();

            foreach ($products as $product) {
                $key = $product->id.'-'.$offer->type->value;
                if (isset($seen[$key])) {
                    continue;
                }
                $card = $presenter->saleCard($product, $offer, $priced);
                if ($card !== []) {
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
        ])->map(fn ($k) => $k + ['count' => $k['id'] === 'all' ? count($cards) : count(array_filter($cards, fn ($c) => $c['kind'] === $k['id']))]);

        return Inertia::render('storefront/sales', [
            'headline' => $offers->take(3)->map(fn (Offer $o) => $o->name === $o->badgeText() ? $o->name : $o->badgeText().' · '.$o->name)->values(),
            'kinds' => $kinds,
            'items' => $cards,
            'heroImages' => $offers->take(2)->map(fn (Offer $o) => $this->firstImage($o))->filter()->values(),
        ]);
    }

    private function firstImage(Offer $offer): ?string
    {
        $ids = $offer->targetIds();
        $product = Product::active()->with('media')
            ->when($offer->target_type === OfferTarget::Products, fn ($q) => $q->whereIn('id', $ids))
            ->when($offer->target_type === OfferTarget::Category, fn ($q) => $q->whereIn('category_id', $ids))
            ->when($offer->target_type === OfferTarget::Brand, fn ($q) => $q->whereIn('brand_id', $ids))
            ->first();

        return $product?->coverUrl();
    }
}
