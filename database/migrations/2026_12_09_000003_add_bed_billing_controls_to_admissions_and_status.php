<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('admission_requests')) {
            Schema::table('admission_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('admission_requests', 'auto_bed_billing_paused')) {
                    $table->boolean('auto_bed_billing_paused')->default(false)->after('service_id');
                }
                if (!Schema::hasColumn('admission_requests', 'bed_billing_paused_at')) {
                    $table->timestamp('bed_billing_paused_at')->nullable()->after('auto_bed_billing_paused');
                }
                if (!Schema::hasColumn('admission_requests', 'bed_billing_paused_by')) {
                    $table->unsignedBigInteger('bed_billing_paused_by')->nullable()->after('bed_billing_paused_at');
                }
                if (!Schema::hasColumn('admission_requests', 'bed_billing_pause_reason')) {
                    $table->string('bed_billing_pause_reason', 255)->nullable()->after('bed_billing_paused_by');
                }
            });
        }

        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                if (!Schema::hasColumn('application_status', 'auto_bed_billing_enabled')) {
                    $table->boolean('auto_bed_billing_enabled')->default(true)->after('last_bed_billing_date');
                }
                if (!Schema::hasColumn('application_status', 'last_bed_billing_at')) {
                    $table->timestamp('last_bed_billing_at')->nullable()->after('auto_bed_billing_enabled');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('admission_requests')) {
            Schema::table('admission_requests', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('admission_requests', 'bed_billing_pause_reason') ? 'bed_billing_pause_reason' : null,
                    Schema::hasColumn('admission_requests', 'bed_billing_paused_by') ? 'bed_billing_paused_by' : null,
                    Schema::hasColumn('admission_requests', 'bed_billing_paused_at') ? 'bed_billing_paused_at' : null,
                    Schema::hasColumn('admission_requests', 'auto_bed_billing_paused') ? 'auto_bed_billing_paused' : null,
                ]);
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('application_status', 'last_bed_billing_at') ? 'last_bed_billing_at' : null,
                    Schema::hasColumn('application_status', 'auto_bed_billing_enabled') ? 'auto_bed_billing_enabled' : null,
                ]);
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
