<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a prescribed / billed quantity was composed across packaging levels,
 * e.g. [{"packaging_id": 4, "name": "Box", "count": 2}, {"packaging_id": null, "name": "Tablet", "count": 4}].
 * product_requests.qty stays the source of truth in base units; this column only records the breakdown.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('product_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('product_requests', 'packaging_breakdown')) {
                $table->json('packaging_breakdown')->nullable()->after('packaging_qty');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_requests', function (Blueprint $table) {
            if (Schema::hasColumn('product_requests', 'packaging_breakdown')) {
                $table->dropColumn('packaging_breakdown');
            }
        });
    }
};
