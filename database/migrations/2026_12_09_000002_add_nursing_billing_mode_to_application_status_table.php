<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('application_status') && !Schema::hasColumn('application_status', 'nursing_billing_mode')) {
            Schema::table('application_status', function (Blueprint $table) {
                $table->string('nursing_billing_mode', 20)->default('sheet')->after('default_dose_mode');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_status') && Schema::hasColumn('application_status', 'nursing_billing_mode')) {
            Schema::table('application_status', function (Blueprint $table) {
                $table->dropColumn('nursing_billing_mode');
            });
        }
    }
};
