<?php

use App\Enums\DozenMode;
use App\Models\Category;
use App\Services\DozenRule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two ways to sell by the dozen (docs/10 ADR-020). Lip gloss and lip oil: one price for the 12 pieces, ordered
 * 1, 2, 3 dozen. Hair beads stay priced per pack, 12 of a color at a time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->string('dozen_mode', 8)->default(DozenMode::Off->value));
        DB::table('categories')->where('dozen_only', true)->update(['dozen_mode' => DozenMode::Each->value]);
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('dozen_only'));

        $this->switchLip(DozenMode::Whole);
    }

    public function down(): void
    {
        $this->switchLip(DozenMode::Each);

        Schema::table('categories', fn (Blueprint $table) => $table->boolean('dozen_only')->default(false));
        DB::table('categories')->where('dozen_mode', '!=', DozenMode::Off->value)->update(['dozen_only' => true]);
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('dozen_mode'));
    }

    /** Converts prices ($2.00 a piece ↔ $24.00 a dozen) and open carts (72 pieces ↔ 6 dozen). */
    private function switchLip(DozenMode $mode): void
    {
        DB::transaction(function () use ($mode) {
            foreach (Category::whereIn('slug', ['lip-gloss', 'lip-oil'])->get() as $category) {
                $category->update(['dozen_mode' => $mode]);
                $category->products->each(fn ($product) => app(DozenRule::class)->apply($product, $mode));
            }
        });
    }
};
