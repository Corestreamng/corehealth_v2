<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('product_or_service_requests') && !Schema::hasColumn('product_or_service_requests', 'packaging_breakdown')) {
            Schema::table('product_or_service_requests', function (Blueprint $table) {
                $table->json('packaging_breakdown')->nullable()->after('packaging_qty');
            });
        }

        if (Schema::hasTable('medication_schedules')) {
            Schema::table('medication_schedules', function (Blueprint $table) {
                if (!Schema::hasColumn('medication_schedules', 'qty')) {
                    $table->decimal('qty', 12, 4)->nullable()->after('route');
                }
                if (!Schema::hasColumn('medication_schedules', 'packaging_id')) {
                    $table->unsignedBigInteger('packaging_id')->nullable()->after('qty');
                }
                if (!Schema::hasColumn('medication_schedules', 'packaging_qty')) {
                    $table->decimal('packaging_qty', 12, 4)->nullable()->after('packaging_id');
                }
                if (!Schema::hasColumn('medication_schedules', 'packaging_breakdown')) {
                    $table->json('packaging_breakdown')->nullable()->after('packaging_qty');
                }
                if (!Schema::hasColumn('medication_schedules', 'packaging_label')) {
                    $table->string('packaging_label', 255)->nullable()->after('packaging_breakdown');
                }
            });
        }

        if (Schema::hasTable('medication_administrations')) {
            Schema::table('medication_administrations', function (Blueprint $table) {
                if (!Schema::hasColumn('medication_administrations', 'packaging_id')) {
                    $table->unsignedBigInteger('packaging_id')->nullable()->after('qty');
                }
                if (!Schema::hasColumn('medication_administrations', 'packaging_qty')) {
                    $table->decimal('packaging_qty', 12, 4)->nullable()->after('packaging_id');
                }
                if (!Schema::hasColumn('medication_administrations', 'packaging_breakdown')) {
                    $table->json('packaging_breakdown')->nullable()->after('packaging_qty');
                }
                if (!Schema::hasColumn('medication_administrations', 'packaging_label')) {
                    $table->string('packaging_label', 255)->nullable()->after('packaging_breakdown');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('medication_administrations')) {
            Schema::table('medication_administrations', function (Blueprint $table) {
                foreach (['packaging_label', 'packaging_breakdown', 'packaging_qty', 'packaging_id'] as $col) {
                    if (Schema::hasColumn('medication_administrations', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('medication_schedules')) {
            Schema::table('medication_schedules', function (Blueprint $table) {
                foreach (['packaging_label', 'packaging_breakdown', 'packaging_qty', 'packaging_id', 'qty'] as $col) {
                    if (Schema::hasColumn('medication_schedules', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('product_or_service_requests') && Schema::hasColumn('product_or_service_requests', 'packaging_breakdown')) {
            Schema::table('product_or_service_requests', function (Blueprint $table) {
                $table->dropColumn('packaging_breakdown');
            });
        }
    }
};
