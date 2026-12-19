<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Stores apply without a resale certificate (ADR-028), so approval no longer waits for one. The settings screen saves all
 * of its values together, so an older "required" may be stored without anybody having chosen it. It can be turned on again.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('group', 'tax')->where('key', 'require_certificate_to_approve')->delete();
        Cache::forget('settings.all');
    }

    public function down(): void {}
};
