<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The new design (ADR-034): offer posters and photos on the home page, and "I sent the money" for Zelle orders. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_posters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8)->default('ready');
            $table->string('look', 8)->default('purple');
            $table->string('big', 40)->nullable();
            $table->string('name', 80)->nullable();
            $table->string('line', 140)->nullable();
            $table->string('button', 40)->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_phone_path')->nullable();
            $table->string('alt', 200)->nullable();
            $table->boolean('is_on')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('home_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('image_path')->nullable();
            $table->string('label', 80)->nullable();
            $table->string('link_type', 12)->default('product');
            $table->unsignedBigInteger('link_id')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('buyer_sent_at')->nullable()->after('received_at');
        });

        // Purple and gold is the approved look. A palette the owner picked on purpose stays.
        DB::table('settings')->where('group', 'appearance')->where('key', 'palette')
            ->where('value', json_encode('category_pastels'))->delete();
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('buyer_sent_at'));
        Schema::dropIfExists('home_photos');
        Schema::dropIfExists('home_posters');
    }
};
