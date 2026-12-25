<?php

use App\Models\SellingUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "$2 off" and "only from 3" count what stores order at a time (docs/05 §3.3). For hair beads they counted single packs
 * until now, so saved offers get the same number in dozens or boxes and nobody's price changes. An offer on products of
 * different kinds keeps the number that was typed: one number cannot say both.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->offers() as [$offer, $lot]) {
            DB::table('offers')->where('id', $offer->id)->update([
                'value' => $offer->type === 'amount' ? $offer->value * $lot : $offer->value,
                'min_qty' => $offer->min_qty === null ? null : (int) ceil($offer->min_qty / $lot),
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->offers() as [$offer, $lot]) {
            DB::table('offers')->where('id', $offer->id)->update([
                'value' => $offer->type === 'amount' ? intdiv($offer->value, $lot) : $offer->value,
                'min_qty' => $offer->min_qty === null ? null : $offer->min_qty * $lot,
            ]);
        }
    }

    /** @return list<array{stdClass, int}> offers whose products are all ordered the same number of packs at a time */
    private function offers(): array
    {
        $out = [];
        $offers = DB::table('offers')->whereIn('unit_scope', ['any', 'single'])
            ->where(fn ($q) => $q->where('type', 'amount')->orWhereNotNull('min_qty'))->get();
        foreach ($offers as $offer) {
            $column = ['products' => 'products.id', 'category' => 'products.category_id', 'brand' => 'products.brand_id'][$offer->target_type];
            $lots = DB::table('selling_units')->join('products', 'products.id', '=', 'selling_units.product_id')
                ->where('selling_units.is_enabled', true)
                ->when($offer->unit_scope === 'single', fn ($q) => $q->where('selling_units.type', 'single'))
                ->whereIn($column, DB::table('offer_targets')->where('offer_id', $offer->id)->pluck('target_id'))
                ->get(['selling_units.type', 'order_step', 'box_qty'])
                ->map(fn ($u) => $u->type === 'single' && (int) $u->order_step === (int) ($u->box_qty ?? SellingUnit::DOZEN) ? (int) $u->order_step : 1)
                ->unique();
            if ($lots->count() === 1 && $lots->first() > 1) {
                $out[] = [$offer, $lots->first()];
            }
        }

        return $out;
    }
};
