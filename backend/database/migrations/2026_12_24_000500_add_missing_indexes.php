<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Found with 60,000 orders in a trial database: these screens read whole tables (docs/04, Indexes). Foreign keys are
 * not here, because MySQL and MariaDB index them themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('placed_at');
            // (status, placed_at) already starts with the status.
            $table->dropIndex(['status']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->index(['status', 'confirmed_at']);
            $table->index(['method', 'created_at']);
            $table->dropIndex(['status']);
        });
        Schema::table('business_documents', function (Blueprint $table) {
            $table->index(['type', 'status', 'company_id']);
        });
        Schema::table('account_applications', function (Blueprint $table) {
            $table->index('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('account_applications', fn (Blueprint $table) => $table->dropIndex(['submitted_at']));
        Schema::table('business_documents', fn (Blueprint $table) => $table->dropIndex(['type', 'status', 'company_id']));
        Schema::table('payments', function (Blueprint $table) {
            $table->index('status');
            $table->dropIndex(['method', 'created_at']);
            $table->dropIndex(['status', 'confirmed_at']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->index('status');
            $table->dropIndex(['placed_at']);
        });
    }
};
