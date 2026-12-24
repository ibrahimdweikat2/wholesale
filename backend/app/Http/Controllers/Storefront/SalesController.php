<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\Offer;
use App\Models\Product;
use App\Services\HomeContent;
use App\Support\BusinessCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesController extends Controller
{
    public function __invoke(Request $request, ProductPresenter $presenter, HomeContent $home): JsonResponse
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
                $advertised[$offer->id] ??= $this->words($offer, $home->draft($offer, $products)['name'], $card['saleBadge'], $product->coverUrl());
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
            'offers' => array_values($advertised),
            'kinds' => $kinds,
            'items' => $cards,
        ]);
    }

    /**
     * "20% off all hair beads", "Until December 31".
     *
     * @return array{title: string, detail: string, image: string|null}
     */
    private function words(Offer $offer, string $name, string $badge, ?string $image): array
    {
        $until = $offer->ends_at ? 'until '.BusinessCalendar::local($offer->ends_at)->format('F j') : 'no end date';
        $percent = in_array($offer->type, [OfferType::Percent, OfferType::Amount], true);

        return [
            'title' => $percent ? $badge.' '.$name : $badge,
            'detail' => $percent ? ucfirst($until) : $name.', '.$until,
            'image' => $image,
        ];
    }
}
