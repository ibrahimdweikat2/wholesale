<?php

use App\Models\Color;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The owner's own list of colors, to pick from in the product form (docs/10 ADR-038). */
return new class extends Migration
{
    private const COLORS = [
        ['Clear', '#EEF2F5', 'CLR'],
        ['White', '#FFFFFF', 'WHT'],
        ['Black', '#1B1B1B', 'BLK'],
        ['Pink', '#F7A8C4', 'PNK'],
        ['Hot pink', '#F2477E', 'HPK'],
        ['Red', '#C81E2B', 'RED'],
        ['Orange', '#F28C28', 'ORG'],
        ['Yellow', '#F6C445', 'YLW'],
        ['Lime', '#A8D94B', 'LIM'],
        ['Green', '#2E9E5B', 'GRN'],
        ['Turquoise', '#3CC6C0', 'TRQ'],
        ['Blue', '#2F6FD6', 'BLU'],
        ['Purple', '#8E3DB8', 'PRP'],
        ['Gold', '#C9A13B', 'GLD'],
        ['Silver', '#B9BEC4', 'SLV'],
        ['Natural', '#C8A27A', 'NAT'],
        ['Dark wood', '#6B4A2E', 'DWD'],
    ];

    public function up(): void
    {
        Schema::create('colors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->char('hex', 7);
            // For item numbers: AW-JELLY-PNK.
            $table->string('code', 6)->unique();
            $table->timestamps();
        });

        foreach (self::COLORS as [$name, $hex, $code]) {
            Color::create(['name' => $name, 'hex' => $hex, 'code' => $code]);
        }
        // Colors that somebody typed into a product by hand.
        foreach (DB::table('product_variants')->whereNotNull('hex')->orderBy('id')->get(['name', 'hex']) as $used) {
            if (! Color::named($used->name)->exists()) {
                Color::create(['name' => $used->name, 'hex' => $used->hex, 'code' => Color::newCode($used->name)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('colors');
    }
};
