<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mixed cartons are no longer sold (docs/10, ADR-018). Carts lose their mixed lines; placed orders
 * keep theirs (order_lines.kind = "mixed") because an order is a record of what was sold.
 */
return new class extends Migration
{
    public function up(): void
    {
        $mixed = DB::table('cart_lines')->where('kind', 'mixed')->pluck('id');
        DB::table('cart_line_items')->whereIn('cart_line_id', $mixed)->delete();
        DB::table('cart_lines')->whereIn('id', $mixed)->delete();

        DB::table('settings')->where('group', 'mixed_carton')->delete();
        Cache::forget('settings.all');

        Schema::table('cart_lines', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('mix_allowed'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('fits_mixed_carton'));
    }

    /** Brings the columns back with their defaults; deleted cart lines and settings are not restored. */
    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('fits_mixed_carton')->default(false));
        Schema::table('categories', fn (Blueprint $table) => $table->boolean('mix_allowed')->default(false));
        Schema::table('cart_lines', fn (Blueprint $table) => $table->string('kind', 16)->default('single'));
    }
};
