<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->string('website')->nullable();
            $table->string('origin_country')->nullable();
            $table->text('about')->nullable();
            $table->boolean('show_in_strip')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('tile_color', 16)->default('mint');
            $table->string('cover_path')->nullable();
            $table->string('summary')->nullable();
            $table->boolean('show_on_home')->default(true);
            $table->boolean('mix_allowed')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('item_number')->unique();
            $table->text('description')->nullable();
            $table->string('base_unit', 16)->default('piece');
            $table->string('status', 16)->default('draft')->index();
            $table->boolean('fits_mixed_carton')->default(false);
            $table->boolean('ground_only')->default(false);
            $table->date('new_until')->nullable();
            $table->unsignedInteger('low_stock_threshold')->default(0);
            $table->string('variant_label')->nullable();
            $table->json('specs')->nullable();
            $table->json('packaging')->nullable();
            $table->json('scent_notes')->nullable();
            $table->unsignedInteger('best_seller_sort')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['category_id', 'status']);
            $table->index(['brand_id', 'status']);
        });

        Schema::create('product_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->char('hex', 7)->nullable();
            $table->integer('stock_on_hand')->default(0);
            $table->integer('stock_reserved')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'name']);
        });

        Schema::create('selling_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('label');
            $table->unsignedInteger('base_qty')->default(1);
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('order_step')->default(1);
            $table->unsignedInteger('min_qty')->default(1);
            $table->boolean('one_variant_per_unit')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'type']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->integer('delta');
            $table->string('reason', 16);
            $table->foreignId('order_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('selling_units');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_media');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('brands');
    }
};
