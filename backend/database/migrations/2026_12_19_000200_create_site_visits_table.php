<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per visitor and day (docs/04 §6). Addresses are stored as a keyed hash only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->date('visited_on');
            $table->string('visitor', 80);
            $table->char('ip_hash', 64);
            $table->string('kind', 16);
            $table->unique(['visited_on', 'visitor']);
            $table->index(['visited_on', 'ip_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
