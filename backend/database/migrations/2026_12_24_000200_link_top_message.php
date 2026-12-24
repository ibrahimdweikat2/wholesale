<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The top message can open one category or one product, and takes itself down after its last day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('top_bar_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('link_id')->nullable()->after('link_target');
            $table->timestamp('ends_at')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('top_bar_messages', function (Blueprint $table) {
            $table->dropColumn(['link_id', 'ends_at']);
        });
    }
};
