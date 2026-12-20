<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OfferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $editing = Offer::with('targets')->find((int) $this->queryText($request, 'edit'));

        return $this->page([
            'offers' => Offer::with('targets')->orderByRaw('CASE WHEN ends_at IS NOT NULL AND ends_at < ? THEN 1 ELSE 0 END', [now()])->latest('id')->get()
                ->map(fn (Offer $o) => [
                    'id' => $o->id,
                    'name' => $o->name,
                    'what' => $o->badgeText().' · '.$this->scopeText($o).' · '.mb_strtolower($o->unit_scope->label()),
                    'when' => ($o->startsOn() ?? 'Now').' – '.($o->endsOn() ?? 'no end'),
                    'status' => $o->status(),
                    'color' => $o->statusColor(),
                    'paused' => $o->paused_at !== null,
                    'ended' => $o->status() === 'Ended',
                ]),
            'types' => array_map(fn (OfferType $t) => ['id' => $t->value, 'name' => $t->label(), 'valueLabel' => $t->valueLabel()], OfferType::cases()),
            'targetTypes' => array_map(fn (OfferTarget $t) => ['id' => $t->value, 'name' => $t->label()], OfferTarget::cases()),
            'unitScopes' => array_map(fn (OfferUnitScope $u) => ['id' => $u->value, 'name' => $u->label()], OfferUnitScope::cases()),
            'targets' => [
                'products' => Product::active()->with(['media', 'sellingUnits'])->orderBy('name')->get()->map(fn (Product $p) => [
                    'id' => $p->id, 'name' => $p->name, 'img' => $p->coverUrl(),
                    'price' => $p->enabledUnits()->first()->price_cents ?? 0, 'unit' => $p->enabledUnits()->first()?->word($p) ?? 'unit',
                    'categoryId' => $p->category_id, 'brandId' => $p->brand_id,
                    'dozen' => $p->enabledUnits()->first()?->isDozen() ?? false,
                    'cartonPrice' => $p->unit(SellingUnitType::Carton)?->price_cents,
                ]),
                'category' => Category::orderBy('name')->get()->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'img' => $c->coverUrl()]),
                'brand' => Brand::orderBy('name')->get()->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name, 'img' => null]),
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
                'mention_in_top_bar' => $editing->mention_in_top_bar,
                'notify_buyers' => $editing->notify_buyers,
                'notified_on' => $editing->notified_at ? BusinessCalendar::local($editing->notified_at)->format('M j') : null,
            ] : null,
            'today' => BusinessCalendar::local(now())->toDateString(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $offer = $this->save($request, new Offer(['created_by' => $request->user()->id]));
        Audit::log('offer.created', $offer);
        $this->toast($offer->name.' is saved. '.($offer->show_on_sales ? 'It shows on the Sales page from '.($offer->startsOn() ?? 'today').'.' : 'It is hidden from the Sales page.').$this->notify($offer));

        return $this->goTo('/admin/offers');
    }

    public function update(Request $request, Offer $offer): JsonResponse
    {
        $this->save($request, $offer);
        Audit::log('offer.updated', $offer);
        $this->toast($offer->name.' saved.'.$this->notify($offer));

        return $this->goTo('/admin/offers');
    }

    public function toggle(Offer $offer): JsonResponse
    {
        $offer->update(['paused_at' => $offer->paused_at ? null : now()]);
        Audit::log($offer->paused_at ? 'offer.paused' : 'offer.resumed', $offer);
        $this->toast($offer->name.($offer->paused_at ? ' is paused.' : ' is running again.').$this->notify($offer));

        return $this->done();
    }

    /** Tells the buyers when the offer runs already, and says what happens for the message to the admin. */
    private function notify(Offer $offer): string
    {
        if ($offer->notifyBuyers()) {
            return ' Buyers are being notified.';
        }

        return $offer->notify_buyers && $offer->notified_at === null && $offer->status() === 'Scheduled'
            ? ' Buyers are notified on '.$offer->startsOn().' at 9 AM.' : '';
    }

    private function save(Request $request, Offer $offer): Offer
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'badge' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::enum(OfferType::class)],
            'value' => ['required', 'numeric', 'min:0'],
            'min_qty' => ['nullable', 'integer', 'min:1'],
            'target_type' => ['required', Rule::enum(OfferTarget::class)],
            'target_ids' => ['required', 'array', 'min:1'],
            'target_ids.*' => ['integer'],
            'unit_scope' => ['required', Rule::enum(OfferUnitScope::class)],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'show_on_sales' => ['boolean'],
            'mention_in_top_bar' => ['boolean'],
            'notify_buyers' => ['boolean'],
        ], ['target_ids.required' => 'Pick what the offer applies to.']);

        $type = OfferType::from($data['type']);
        $value = match ($type) {
            OfferType::Percent => (int) round((float) $data['value'] * 100),
            OfferType::BuyXGetOne => max(1, (int) $data['value']),
            default => Money::parse((string) $data['value']),
        };
        if ($type === OfferType::Percent && $value > 10000) {
            throw ValidationException::withMessages(['value' => 'A percent offer cannot be more than 100%.']);
        }

        DB::transaction(function () use ($offer, $data, $type, $value) {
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
                'mention_in_top_bar' => (bool) ($data['mention_in_top_bar'] ?? false),
                'notify_buyers' => (bool) ($data['notify_buyers'] ?? false),
            ])->save();

            $offer->targets()->delete();
            foreach (array_unique($data['target_ids']) as $id) {
                $offer->targets()->create(['target_id' => $id]);
            }
        });

        return $offer->refresh();
    }

    private function scopeText(Offer $o): string
    {
        $ids = $o->targetIds();

        return match ($o->target_type) {
            OfferTarget::Products => count($ids) === 1 ? (Product::find($ids[0])->item_number ?? '1 product') : count($ids).' products',
            OfferTarget::Category => Category::whereIn('id', $ids)->pluck('name')->implode(', '),
            OfferTarget::Brand => Brand::whereIn('id', $ids)->pluck('name')->implode(', '),
        };
    }
}
