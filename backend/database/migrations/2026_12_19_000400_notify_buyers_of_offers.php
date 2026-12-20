<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Offers can notify buyers, once. The team no longer gets emails about orders, so their switches go (ADR-031). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->boolean('notify_buyers')->default(false);
            $table->timestamp('notified_at')->nullable();
        });

        DB::table('settings')->where('group', 'alerts')->whereIn('key', ['new_order', 'offline_payment_paid'])->delete();
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['notify_buyers', 'notified_at']);
        });
    }
};
