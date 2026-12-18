<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Categories can be sold by the dozen only; hair beads are (docs/05 §4, docs/10 ADR-018). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->boolean('dozen_only')->default(false));

        DB::table('categories')->where('slug', 'hair-beads')->update(['dozen_only' => true]);
        $products = DB::table('products')
            ->whereIn('category_id', DB::table('categories')->where('dozen_only', true)->pluck('id'))->get(['id', 'packaging']);
        $ids = $products->pluck('id');

        DB::table('selling_units')->whereIn('product_id', $ids)->where('type', 'single')
            ->update(['order_step' => 12, 'min_qty' => 12, 'is_enabled' => true]);
        DB::table('selling_units')->whereIn('product_id', $ids)->where('type', '!=', 'single')->update(['is_enabled' => false]);

        foreach ($products as $product) {
            $packaging = json_decode((string) $product->packaging, true);
            if (is_array($packaging) && isset($packaging['carton'])) {
                unset($packaging['carton']);
                $packaging['sold_by'] = 'The dozen, 12 packs of one color';
                DB::table('products')->where('id', $product->id)->update(['packaging' => json_encode($packaging, JSON_UNESCAPED_UNICODE)]);
            }
        }

        $this->fixCarts($ids->all());
    }

    /**
     * Open carts: drop bead cartons, round each bead color up to full dozens.
     *
     * @param  array<int, int>  $productIds
     */
    private function fixCarts(array $productIds): void
    {
        $lines = DB::table('cart_lines')->join('selling_units', 'selling_units.id', '=', 'cart_lines.selling_unit_id')
            ->whereIn('cart_lines.product_id', $productIds)->get(['cart_lines.id', 'selling_units.type']);

        foreach ($lines as $line) {
            if ($line->type !== 'single') {
                DB::table('cart_line_items')->where('cart_line_id', $line->id)->delete();
                DB::table('cart_lines')->where('id', $line->id)->delete();

                continue;
            }
            foreach (DB::table('cart_line_items')->where('cart_line_id', $line->id)->get(['id', 'quantity']) as $item) {
                DB::table('cart_line_items')->where('id', $item->id)->update(['quantity' => (int) ceil($item->quantity / 12) * 12]);
            }
            DB::table('cart_lines')->where('id', $line->id)
                ->update(['quantity' => (int) DB::table('cart_line_items')->where('cart_line_id', $line->id)->sum('quantity')]);
        }
    }

    /** Beads keep their dozen steps; the old steps (6 or 12) and cart quantities are not restored. */
    public function down(): void
    {
        $ids = DB::table('products')->whereIn('category_id', DB::table('categories')->where('dozen_only', true)->pluck('id'))->pluck('id');
        DB::table('selling_units')->whereIn('product_id', $ids)->where('type', 'carton')->update(['is_enabled' => true]);
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('dozen_only'));
    }
};
