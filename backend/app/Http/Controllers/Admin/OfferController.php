<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HomePoster;
use App\Models\Offer;
use App\Models\Product;
use App\Services\HomeContent;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use App\Support\Words;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OfferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $editing = Offer::with('targets')->find((int) $this->queryText($request, 'edit'));
        $offers = Offer::with('targets')->orderByRaw('CASE WHEN ends_at IS NOT NULL AND ends_at < ? THEN 1 ELSE 0 END', [now()])->latest('id')->get();
        $products = Product::active()->with(['media', 'sellingUnits'])->orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        // Of offers for one product, which may be out of the store by now.
        $names = Product::whereIn('id', $offers->filter(fn (Offer $o) => $o->target_type === OfferTarget::Products)->flatMap(fn (Offer $o) => $o->targetIds())->unique())->pluck('name', 'id');

        return $this->page([
            'offers' => $offers->map(fn (Offer $o) => [
                'id' => $o->id,
                'name' => $o->name,
                'badge' => $o->badgeText(),
                'on' => $this->scopeText($o, $o->among($products)->count(), match ($o->target_type) {
                    OfferTarget::Products => $names,
                    OfferTarget::Category => $categories->pluck('name', 'id'),
                    OfferTarget::Brand => $brands->pluck('name', 'id'),
                }),
                'dates' => match (true) {
                    $o->endsOn() === null => $o->startsOn() ? 'From '.$o->startsOn() : 'No last day',
                    $o->startsOn() === null => 'Until '.$o->endsOn(),
                    default => $o->startsOn().' to '.$o->endsOn(),
                },
                'state' => $o->status(),
                'starts' => $o->startsOn(),
            ]),
            'targets' => [
                'products' => $products->map(fn (Product $p) => [
                    'id' => $p->id, 'name' => $p->name, 'img' => $p->coverUrl(),
                    // For what one order step holds: 12 packs of beads, one bottle of perfume.
                    'price' => $p->enabledUnits()->first()->price_cents ?? 0, 'lot' => $p->enabledUnits()->first()?->lot() ?? 1,
                    'unit' => $p->enabledUnits()->first()?->soldBy($p) ?? 'piece',
                    'categoryId' => $p->category_id, 'brandId' => $p->brand_id,
                    'units' => Words::plural($p->enabledUnits()->first()?->soldBy($p) ?? 'piece'),
                    'cartonPrice' => $p->unit(SellingUnitType::Carton)?->price_cents,
                ]),
                'category' => $categories->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'img' => $c->coverUrl()]),
                'brand' => $brands->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name, 'img' => null]),
            ],
            'editing' => $editing ? [
                'id' => $editing->id,
                'name' => $editing->name,
                'badge' => $editing->badge,
                'type' => $editing->type->value,
                'value' => $editing->type === OfferType::Percent ? (string) ($editing->value / 100) : ($editing->type === OfferType::BuyXGetOne ? (string) $editing->value : number_format($editing->value / 100, 2, '.', '')),
                'min_qty' => $editing->min_qty,
                'target_type' => $editing->target_type->value,
                'target_ids' => $editing->targetIds(),
                'unit_scope' => $editing->unit_scope->value,
                'starts_at' => $editing->starts_at ? BusinessCalendar::local($editing->starts_at)->toDateString() : null,
                'ends_at' => $editing->ends_at ? BusinessCalendar::local($editing->ends_at)->toDateString() : null,
                'show_on_sales' => $editing->show_on_sales,
                // Before the owner opened Admin → Home page, every offer of the Sales page has one.
                'poster' => Settings::get('home.started') ? HomePoster::where('offer_id', $editing->id)->where('is_on', true)->exists() : $editing->show_on_sales,
            ] : null,
            'today' => BusinessCalendar::local(now())->toDateString(),
        ]);
    }

    public function store(Request $request, HomeContent $home): JsonResponse
    {
        $home->start();
        $offer = $this->save($request, new Offer(['created_by' => $request->user()->id]));
        $this->poster($offer, $request->boolean('poster'));
        Audit::log('offer.created', $offer);
        $this->toast($offer->isLive() ? 'The offer is on now. Stores see the new prices.' : 'Saved. The offer starts by itself on '.$offer->startsOn().'.');

        return $this->goTo('/admin/offers');
    }

    public function update(Request $request, Offer $offer, HomeContent $home): JsonResponse
    {
        $home->start();
        $this->save($request, $offer);
        if ($request->has('poster')) {
            $this->poster($offer, $request->boolean('poster'));
        }
        Audit::log('offer.updated', $offer);
        $this->toast('Saved. '.($offer->isLive() ? 'Stores see it now.' : ''));

        return $this->goTo('/admin/offers');
    }

    public function toggle(Offer $offer): JsonResponse
    {
        $offer->update(['paused_at' => $offer->paused_at ? null : now()]);
        Audit::log($offer->paused_at ? 'offer.paused' : 'offer.resumed', $offer);
        $this->toast($offer->name.($offer->paused_at ? ' is off. The old prices are back.' : ' is on again.'));

        return $this->done();
    }

    /** The ready poster on the home page. Its words and pictures are changed under Home page. */
    private function poster(Offer $offer, bool $on): void
    {
        $posters = HomePoster::where('offer_id', $offer->id);
        if ($posters->exists()) {
            $posters->update(['is_on' => $on]);
        } elseif ($on) {
            $n = HomePoster::count();
            HomePoster::create(['offer_id' => $offer->id, 'kind' => 'ready', 'look' => HomePoster::LOOKS[$n % 3], 'is_on' => true, 'sort' => (int) HomePoster::max('sort') + 1]);
        }
    }

    private function save(Request $request, Offer $offer): Offer
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'badge' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::enum(OfferType::class)],
            'value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'min_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'target_type' => ['required', Rule::enum(OfferTarget::class)],
            'target_ids' => ['required', 'array', 'min:1', 'max:5000'],
            'target_ids.*' => ['integer'],
            'unit_scope' => ['required', Rule::enum(OfferUnitScope::class)],
            'starts_at' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            'ends_at' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            'show_on_sales' => ['boolean'],
            'poster' => ['boolean'],
        ], [
            'target_ids.required' => 'Choose at least one.',
        ]);
        // Not with the rule "after_or_equal:starts_at": it reads the first day even when that is no date.
        if (isset($data['starts_at'], $data['ends_at']) && $data['ends_at'] < $data['starts_at']) {
            throw ValidationException::withMessages(['ends_at' => 'The last day must come after the first day.']);
        }

        $type = OfferType::from($data['type']);
        $value = match ($type) {
            OfferType::Percent => (int) round((float) $data['value'] * 100),
            OfferType::BuyXGetOne => max(1, (int) $data['value']),
            default => Money::parse((string) $data['value']),
        };
        if ($type === OfferType::Percent && $value >= 10000) {
            throw ValidationException::withMessages(['value' => 'With 100% off it would be free. Write a smaller number.']);
        }

        if ($type === OfferType::CartonPrice && $value <= 0) {
            throw ValidationException::withMessages(['value' => 'Write a price above $0.']);
        }

        $ids = array_unique(array_map('intval', $data['target_ids']));
        $target = OfferTarget::from($data['target_type']);
        $found = match ($target) {
            OfferTarget::Category => Category::whereKey($ids),
            OfferTarget::Brand => Brand::whereKey($ids),
            OfferTarget::Products => Product::whereKey($ids),
        };
        if ($found->count() !== count($ids)) {
            throw ValidationException::withMessages(['target_ids' => 'One of these does not exist any more. Open the page again.']);
        }
        if ($type === OfferType::Amount) {
            $this->leavesAPrice($value, Product::active()->whereIn($target->productColumn(), $ids), OfferUnitScope::from($data['unit_scope']));
        }

        DB::transaction(function () use ($offer, $data, $ids, $type, $value) {
            $offer->fill([
                'name' => $data['name'],
                'badge' => $data['badge'] ?? null,
                'type' => $type,
                'value' => $value,
                'min_qty' => $data['min_qty'] ?? null,
                'target_type' => $data['target_type'],
                'unit_scope' => $type === OfferType::CartonPrice ? OfferUnitScope::Carton : $data['unit_scope'],
                'starts_at' => isset($data['starts_at']) ? BusinessCalendar::startOfDay($data['starts_at']) : null,
                'ends_at' => isset($data['ends_at']) ? BusinessCalendar::endOfDay($data['ends_at']) : null,
                'show_on_sales' => (bool) ($data['show_on_sales'] ?? false),
            ])->save();

            $offer->targets()->delete();
            foreach ($ids as $id) {
                $offer->targets()->create(['target_id' => $id]);
            }
        });

        return $offer->refresh();
    }

    /**
     * "$2 off" counts for a dozen, a box or a bottle, and has to leave something to pay on every product.
     *
     * @param  Builder<Product>  $products
     */
    private function leavesAPrice(int $cents, Builder $products, OfferUnitScope $scope): void
    {
        foreach ($products->with('sellingUnits')->orderBy('name')->get() as $product) {
            foreach ($product->enabledUnits() as $unit) {
                $price = $unit->price_cents * $unit->lot();
                if ($scope->matches($unit->type) && $price > 0 && $cents >= $price) {
                    throw ValidationException::withMessages(['value' => $product->name.' costs '.Money::format($price).' a '.$unit->soldBy($product).', so it would be free. Take off less, or choose other products.']);
                }
            }
        }
    }

    /**
     * "Hair beads, 5 products".
     *
     * @param  int  $count  the products in the store that it lowers now
     * @param  Collection<array-key, string>  $all  id => name of the products, categories or brands
     */
    private function scopeText(Offer $o, int $count, Collection $all): string
    {
        $ids = $o->targetIds();
        $products = $count === 1 ? '1 product' : $count.' products';
        $names = $o->target_type === OfferTarget::Products && count($ids) !== 1 ? '' : $all->only($ids)->implode(', ');

        return $names === '' ? $products : ($o->target_type === OfferTarget::Products ? $names : $names.', '.$products);
    }
}
