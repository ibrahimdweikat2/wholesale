<?php

use App\Enums\DozenMode;
use App\Enums\OfferTarget;
use App\Enums\OfferUnitScope;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Services\DozenRule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Lip gloss and lip oil follow hair beads: by the dozen only, no displays or cartons (docs/10 ADR-019). */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (Category::whereIn('slug', ['lip-gloss', 'lip-oil'])->get() as $category) {
                $category->update(['dozen_only' => true]);
                foreach ($category->products as $product) {
                    app(DozenRule::class)->apply($product, DozenMode::Each);

                    $packaging = $product->packaging ?? [];
                    unset($packaging['carton']);
                    $packaging['sold_by'] = 'The dozen, 12 '.$product->base_unit->plural(12);
                    $product->update(['packaging' => $packaging]);
                }
            }
            $this->moveOffers();
        });
    }

    /** Running offers on displays move to dozens (a display is 12 pieces); carton offers have nothing left to apply to. */
    private function moveOffers(): void
    {
        $offers = Offer::with('targets')->whereIn('unit_scope', [OfferUnitScope::Display, OfferUnitScope::Carton])
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->get();

        foreach ($offers as $offer) {
            $column = match ($offer->target_type) {
                OfferTarget::Products => 'id',
                OfferTarget::Category => 'category_id',
                OfferTarget::Brand => 'brand_id',
            };
            $products = Product::with('category')->whereIn($column, $offer->targetIds())->get();
            if ($products->isEmpty() || $products->contains(fn (Product $p) => ! $p->category->getAttribute('dozen_only'))) {
                continue;
            }
            $offer->update($offer->unit_scope === OfferUnitScope::Display
                ? ['unit_scope' => OfferUnitScope::Single, 'name' => str_replace('display', 'dozen', $offer->name)]
                : ['paused_at' => $offer->paused_at ?? now()]);
        }
    }

    /** Turns the rule off and the displays and cartons back on; carts and offers stay by the dozen. */
    public function down(): void
    {
        $categories = DB::table('categories')->whereIn('slug', ['lip-gloss', 'lip-oil']);
        $products = DB::table('products')->whereIn('category_id', (clone $categories)->pluck('id'))->pluck('id');
        DB::table('selling_units')->whereIn('product_id', $products)->update(['is_enabled' => true]);
        DB::table('selling_units')->whereIn('product_id', $products)->where('type', 'single')->update(['order_step' => 1, 'min_qty' => 1]);
        $categories->update(['dozen_only' => false]);
    }
};
