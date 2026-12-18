<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Stores upload a photo of their check instead of mailing it (docs/10 ADR-022). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->string('check_photo')->nullable()->after('reference'));
        DB::table('payments')->where('status', 'mailed')->update(['status' => 'waiting']);
    }

    public function down(): void
    {
        DB::table('payments')->where('method', 'check')->where('status', 'waiting')->update(['status' => 'mailed']);
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('check_photo'));
    }
};
