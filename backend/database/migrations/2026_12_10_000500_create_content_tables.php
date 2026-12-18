<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('top_bar_messages', function (Blueprint $table) {
            $table->id();
            $table->string('text_desktop', 200);
            $table->string('text_mobile', 100);
            $table->string('link_target', 16)->default('none');
            $table->string('link_text')->nullable();
            $table->string('color', 16)->default('ink');
            $table->boolean('is_live')->default(true);
            $table->boolean('show_everywhere')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('unpublished_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 32);
            $table->string('key', 64);
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['group', 'key']);
        });

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->char('state', 2)->unique();
            $table->unsignedInteger('rate_bp');
            $table->timestamps();
        });

        Schema::create('best_seller_rankings', function (Blueprint $table) {
            $table->id();
            $table->date('period');
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('rank');
            $table->unsignedInteger('reorder_count')->default(0);
            $table->unsignedInteger('units_sold')->default(0);
            $table->unique(['period', 'rank']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('best_seller_rankings');
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('top_bar_messages');
    }
};
