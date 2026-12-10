<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('admission_requests')) {
            return;
        }

        Schema::table('admission_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('admission_requests', 'bed_release_signoff')) {
                $table->boolean('bed_release_signoff')->default(false)->after('bed_billing_pause_reason');
            }
            if (!Schema::hasColumn('admission_requests', 'bed_release_signoff_reason')) {
                $table->string('bed_release_signoff_reason', 500)->nullable()->after('bed_release_signoff');
            }
            if (!Schema::hasColumn('admission_requests', 'bed_release_signoff_by')) {
                $table->unsignedBigInteger('bed_release_signoff_by')->nullable()->after('bed_release_signoff_reason');
            }
            if (!Schema::hasColumn('admission_requests', 'bed_release_signoff_at')) {
                $table->timestamp('bed_release_signoff_at')->nullable()->after('bed_release_signoff_by');
            }
            if (!Schema::hasColumn('admission_requests', 'bed_release_unpaid_balance')) {
                $table->decimal('bed_release_unpaid_balance', 12, 2)->nullable()->after('bed_release_signoff_at');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('admission_requests')) {
            return;
        }

        Schema::table('admission_requests', function (Blueprint $table) {
            foreach ([
                'bed_release_unpaid_balance',
                'bed_release_signoff_at',
                'bed_release_signoff_by',
                'bed_release_signoff_reason',
                'bed_release_signoff',
            ] as $col) {
                if (Schema::hasColumn('admission_requests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
