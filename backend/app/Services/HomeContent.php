<?php

namespace App\Services;

use App\Domain\Pricing\OfferResolver;
use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Http\Presenters\ProductPresenter;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HomePicture;
use App\Models\HomePoster;
use App\Models\Offer;
use App\Models\Product;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The offer posters, the category pictures and the picture of all products on the home page (docs/05 §11).
 *
 * Until the admin opens Admin → Home page, the posters are made from the live offers. From then on only the saved
 * ones show. The pictures are always the saved ones; the store starts with those of HomePicturesSeeder.
 */
class HomeContent
{
    /** Few people look further than this. */
    private const START = 4;

    private const PRODUCT = ['brand', 'category', 'media', 'variants', 'sellingUnits'];

    public function __construct(private readonly OfferResolver $offers, private readonly ProductPresenter $presenter) {}

    /**
     * The posters people see now: switched on, and on a day of their offer.
     *
     * @return list<array<string, mixed>>
     */
    public function posters(bool $priced): array
    {
        $rows = Settings::get('home.started')
            ? HomePoster::with('offer.targets')->where('is_on', true)->orderBy('sort')->orderBy('id')->get()->filter(fn (HomePoster $p) => $p->offer->isLive())
            : $this->suggestedPosters($this->offers->live()->where('show_on_sales', true)->sortBy('id'));

        return array_values($rows->map(fn (HomePoster $p) => $this->present($p, $priced))->filter()->all());
    }

    /**
     * A poster without a product anybody can buy is left out (null).
     *
     * @return array<string, mixed>|null
     */
    public function present(HomePoster $poster, bool $priced): ?array
    {
        $offer = $poster->offer;
        $products = $this->productsOf($offer);
        if ($products->isEmpty()) {
            return null;
        }

        $draft = $this->draft($offer, $products, $priced);

        return [
            'id' => $poster->id,
            'kind' => $poster->kind,
            'look' => $poster->look,
            'big' => $poster->big ?: $draft['big'],
            'name' => $poster->name ?: $draft['name'],
            'line' => $poster->line ?: $draft['line'],
            'button' => $poster->button ?: $draft['button'],
            'href' => $draft['href'],
            'images' => $draft['images'],
            'buy' => $offer->type === OfferType::BuyXGetOne ? $offer->value : null,
            'image' => $poster->imageUrl(),
            'imagePhone' => $poster->phoneImageUrl(),
            'alt' => $poster->alt,
        ];
    }

    /**
     * The words, link and photos of an offer's poster.
     *
     * @param  Collection<int, Product>|null  $products
     * @return array{big: string, name: string, line: string, button: string, href: string, images: list<string>}
     */
    public function draft(Offer $offer, ?Collection $products = null, bool $priced = false): array
    {
        $products ??= $this->productsOf($offer);
        $first = $products->first();
        $ids = $offer->targetIds();

        [$name, $button, $href] = match ($offer->target_type) {
            OfferTarget::Category => $this->categoryWords(Category::whereIn('id', $ids)->orderBy('sort')->get()),
            OfferTarget::Brand => $this->brandWords(Brand::whereIn('id', $ids)->orderBy('name')->get()),
            OfferTarget::Products => $products->count() === 1 && $first
                ? [$first->name, 'See the product', '/products/'.$first->slug]
                : [$products->count().' products', 'See the products', '/sales'],
        };

        return [
            'big' => $offer->badge ?: match ($offer->type) {
                OfferType::Percent, OfferType::Amount => $offer->autoBadge(),
                OfferType::BuyXGetOne => 'Buy '.$offer->value.', get 1 free',
                OfferType::CartonPrice => 'Carton deal',
            },
            'name' => $name,
            'line' => $this->line($offer, $products, $priced),
            'button' => $button,
            'href' => $href,
            'images' => array_values($products->map(fn (Product $p) => $p->coverUrl())->filter()->take(2)->all()),
        ];
    }

    /**
     * The category pictures that are switched on. A category that is not in the store takes its picture along.
     *
     * @return array{auto: bool, items: list<array{image: string, imagePhone: string, alt: string, href: string}>}
     */
    public function pictures(): array
    {
        $rows = HomePicture::with('category')->where('is_on', true)->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (HomePicture $p) => $p->category->is_active);

        return [
            'auto' => (bool) Settings::get('home.pictures_auto'),
            'items' => array_values($rows->map(fn (HomePicture $p) => [
                'image' => $p->imageUrl(),
                'imagePhone' => $p->phoneImageUrl(),
                'alt' => $p->alt,
                'href' => '/catalog/'.$p->category->slug,
            ])->all()),
        ];
    }

    /** The admin's own picture for "I want to look first". Null: the website shows the one that comes with it. */
    public function lookPicture(): ?string
    {
        $path = Settings::get('home.look_picture');

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** Opening Admin → Home page saves the suggested posters, so there is something to change. */
    public function start(): void
    {
        if (Settings::get('home.started')) {
            return;
        }

        DB::transaction(function () {
            $offers = Offer::with('targets')->where('show_on_sales', true)->whereNull('paused_at')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->orderBy('id')->get();
            foreach ($this->suggestedPosters($offers) as $poster) {
                $poster->save();
            }
            Settings::set('home', ['started' => true]);
        });
    }

    /** @return Collection<int, Product> */
    public function productsOf(Offer $offer): Collection
    {
        $ids = $offer->targetIds();

        return Product::active()->with(self::PRODUCT)
            ->when($offer->target_type === OfferTarget::Products, fn (Builder $q) => $q->whereIn('id', $ids))
            ->when($offer->target_type === OfferTarget::Category, fn (Builder $q) => $q->whereIn('category_id', $ids))
            ->when($offer->target_type === OfferTarget::Brand, fn (Builder $q) => $q->whereIn('brand_id', $ids))
            ->orderByRaw('CASE WHEN best_seller_sort IS NULL THEN 1 ELSE 0 END')->orderBy('best_seller_sort')->orderBy('name')->get();
    }

    // ---------------------------------------------------------------------

    /**
     * @param  Collection<int, Offer>  $offers
     * @return Collection<int, HomePoster>
     */
    private function suggestedPosters(Collection $offers): Collection
    {
        return $offers->take(self::START)->values()->map(function (Offer $offer, int $i) {
            $poster = new HomePoster(['offer_id' => $offer->id, 'kind' => 'ready', 'look' => HomePoster::LOOKS[$i % 3], 'is_on' => true, 'sort' => $i]);

            return $poster->setRelation('offer', $offer);
        });
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return array{string, string, string}
     */
    private function categoryWords(Collection $categories): array
    {
        $names = $categories->map(fn (Category $c) => mb_strtolower($c->name));

        return $categories->count() === 1
            ? ['all '.$names[0], 'See the '.$names[0], '/catalog/'.$categories[0]->slug]
            : ['all '.$names->implode(', ', ' and '), 'See the products', '/sales'];
    }

    /**
     * @param  Collection<int, Brand>  $brands
     * @return array{string, string, string}
     */
    private function brandWords(Collection $brands): array
    {
        return $brands->count() === 1
            ? [$brands[0]->name, 'See '.$brands[0]->name, '/catalog?brand[]='.$brands[0]->id]
            : [$brands->pluck('name')->implode(', '), 'See the products', '/sales'];
    }

    /** @param Collection<int, Product> $products */
    private function line(Offer $offer, Collection $products, bool $priced): string
    {
        $end = $offer->ends_at ? BusinessCalendar::local($offer->ends_at)->format('F j') : null;
        $until = $end ? ', until '.$end.'.' : '.';

        if ($offer->type === OfferType::BuyXGetOne) {
            $unit = $products->first()?->enabledUnits()->first();

            return 'Order '.($offer->value + 1).($unit?->isDozen() ? ' dozen' : '').' and pay for '.$offer->value.$until;
        }

        if (! $priced) {
            return $end ? 'New price until '.$end.'.' : 'New price now.';
        }

        $prices = $products->map(fn (Product $p) => $this->presenter->offerPrice($p, $offer))->filter()->sortBy('now')->values();
        if ($prices->isEmpty()) {
            return $end ? 'Until '.$end.'.' : 'New price now.';
        }

        return $prices->count() === 1
            ? Money::format($prices[0]['now']).' a '.$prices[0]['word'].' in place of '.Money::format($prices[0]['was']).$until
            : 'From '.Money::format($prices[0]['now']).' a '.$prices[0]['word'].$until;
    }
}
