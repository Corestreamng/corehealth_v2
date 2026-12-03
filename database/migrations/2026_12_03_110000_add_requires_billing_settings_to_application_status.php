<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-department "requires billing" switches. On (default, today's behaviour): orders wait in the
 * department's Billing queue. Off: ClinicalOrdersTrait bills the order the moment it is placed, and
 * it goes straight to Sample Collection (lab), Results (imaging) or Dispense (pharmacy).
 */
return new class () extends Migration {
    private const COLUMNS = ['lab_requires_billing', 'imaging_requires_billing', 'pharmacy_requires_billing'];

    public function up(): void
    {
        Schema::table('application_status', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (!Schema::hasColumn('application_status', $column)) {
                    $table->boolean($column)->nullable()->default(1);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('application_status', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn('application_status', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
