<?php

use App\Support\BusinessCalendar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - orders.warehouse_note takes the 500 characters the checkout allows, and order_lines.detail the split of every
 *   color. SQLite does not check lengths; MySQL refuses the order.
 * - Offers start and end at midnight at the store. They were saved as midnight UTC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->string('warehouse_note', 500)->nullable()->change());
        Schema::table('order_lines', fn (Blueprint $table) => $table->text('detail')->nullable()->change());

        foreach (DB::table('offers')->get(['id', 'starts_at', 'ends_at']) as $offer) {
            DB::table('offers')->where('id', $offer->id)->update([
                'starts_at' => $this->atStore($offer->starts_at, '00:00:00'),
                'ends_at' => $this->atStore($offer->ends_at, '23:59:59'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->string('warehouse_note')->nullable()->change());
        Schema::table('order_lines', fn (Blueprint $table) => $table->string('detail')->nullable()->change());
    }

    /** Only dates saved by the offer form ("2026-12-31 23:59:59") move; any other moment was set on purpose. */
    private function atStore(?string $moment, string $time): ?string
    {
        if ($moment === null || ! str_ends_with($moment, $time)) {
            return $moment;
        }
        $date = substr($moment, 0, 10);

        return ($time === '00:00:00' ? BusinessCalendar::startOfDay($date) : BusinessCalendar::endOfDay($date))->format('Y-m-d H:i:s');
    }
};
