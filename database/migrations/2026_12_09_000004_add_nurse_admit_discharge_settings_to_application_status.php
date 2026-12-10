<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                if (!Schema::hasColumn('application_status', 'nurse_can_admit')) {
                    $table->boolean('nurse_can_admit')->default(true)->after('doctor_full_discharge');
                }
                if (!Schema::hasColumn('application_status', 'nurse_can_discharge')) {
                    $table->boolean('nurse_can_discharge')->default(true)->after('nurse_can_admit');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('application_status', 'nurse_can_discharge') ? 'nurse_can_discharge' : null,
                    Schema::hasColumn('application_status', 'nurse_can_admit') ? 'nurse_can_admit' : null,
                ]);
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
