<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('badge')->nullable();
            $table->string('type', 24);
            $table->unsignedInteger('value');
            $table->unsignedInteger('min_qty')->nullable();
            $table->string('target_type', 16);
            $table->string('unit_scope', 16)->default('any');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('show_on_sales')->default(true);
            $table->boolean('mention_in_top_bar')->default(false);
            $table->timestamp('paused_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('offer_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('target_id');
            $table->unique(['offer_id', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_targets');
        Schema::dropIfExists('offers');
    }
};
