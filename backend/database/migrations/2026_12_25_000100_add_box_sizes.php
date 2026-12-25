<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A "dozen" may hold another number than 12, set per product (docs/10 ADR-038). Null everywhere means 12, so products,
 * carts and orders that are already there stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selling_units', fn (Blueprint $table) => $table->unsignedInteger('box_qty')->nullable()->after('base_qty'));
        Schema::table('order_lines', fn (Blueprint $table) => $table->unsignedInteger('lot_qty')->nullable()->after('base_qty_per_unit'));
    }

    public function down(): void
    {
        Schema::table('order_lines', fn (Blueprint $table) => $table->dropColumn('lot_qty'));
        Schema::table('selling_units', fn (Blueprint $table) => $table->dropColumn('box_qty'));
    }
};
