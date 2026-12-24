<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sessions are encrypted from now on, and "keep me signed in" lasts 30 days and not 400 (ADR-036). The old ones end
 * here: everybody signs in once more.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sessions')->delete();
        DB::table('users')->update(['remember_token' => null]);
    }

    public function down(): void {}
};
