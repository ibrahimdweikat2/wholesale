<?php

use Database\Seeders\HomePicturesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Wide pictures of the categories take the place of the title and its photos at the top of the home page (ADR-035). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_pictures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->string('image_phone_path');
            $table->string('alt', 200);
            $table->boolean('is_on')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('home_photos');
        $this->renameSetting('photos_auto', 'pictures_auto');

        // A store that already has its categories starts with the pictures that come with the platform.
        (new HomePicturesSeeder)->run();
    }

    public function down(): void
    {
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
        $this->renameSetting('pictures_auto', 'photos_auto');
        Schema::dropIfExists('home_pictures');
    }

    private function renameSetting(string $from, string $to): void
    {
        DB::table('settings')->where('group', 'home')->where('key', $from)->update(['key' => $to]);
        Cache::forget('settings.all');
    }
};
