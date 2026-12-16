<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `pharmacy_default_qty_to_one` to `application_status` (on by default).
 *
 * When enabled, the real prescription quantity (`product_requests.qty`) defaults to 1
 * in Pharmacy regardless of any quantity auto-calculated inside the dosage string,
 * unless the prescriber or pharmacist explicitly sets pack/unit quantities.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                if (!Schema::hasColumn('application_status', 'pharmacy_default_qty_to_one')) {
                    $table->boolean('pharmacy_default_qty_to_one')->nullable()->default(true);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                if (Schema::hasColumn('application_status', 'pharmacy_default_qty_to_one')) {
                    $table->dropColumn('pharmacy_default_qty_to_one');
                }
            });
        }
    }
};
