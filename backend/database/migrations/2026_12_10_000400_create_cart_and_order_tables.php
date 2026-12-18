<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('cart_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('selling_unit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
        });

        Schema::create('cart_line_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->index();
            $table->string('payment_method', 16)->index();
            $table->unsignedInteger('regular_subtotal_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('subtotal_cents');
            $table->string('shipping_method', 16);
            $table->unsignedInteger('shipping_cents')->default(0);
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->unsignedInteger('tax_cents')->default(0);
            $table->boolean('tax_exempt')->default(true);
            $table->unsignedInteger('total_cents');
            $table->json('ship_to');
            $table->string('po_number')->nullable();
            $table->string('warehouse_note')->nullable();
            $table->string('carrier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('hold_expired_at')->nullable();
            $table->timestamp('placed_at')->useCurrent();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('packing_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'placed_at']);
            $table->index(['company_id', 'placed_at']);
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('brand_name')->nullable();
            $table->string('item_number')->nullable();
            $table->string('image_path')->nullable();
            $table->string('unit_type', 16)->nullable();
            $table->string('unit_label');
            $table->string('detail')->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('base_qty_per_unit')->default(1);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('free_units')->default(0);
            $table->unsignedInteger('line_regular_cents');
            $table->unsignedInteger('line_total_cents');
            $table->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('offer_label')->nullable();
            $table->unsignedInteger('sort')->default(0);
        });

        Schema::create('order_line_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('product_name');
            $table->string('variant_name');
            $table->unsignedInteger('quantity');
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('method', 16);
            $table->string('status', 16)->index();
            $table->unsignedInteger('amount_cents');
            $table->string('reference')->nullable();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('card_brand')->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->timestamp('received_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('processed_webhooks', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type');
            $table->timestamp('processed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_webhooks');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_line_items');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_line_items');
        Schema::dropIfExists('cart_lines');
        Schema::dropIfExists('carts');
    }
};
