<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                if (!Schema::hasColumn('application_status', 'auto_backup_enabled')) {
                    $table->boolean('auto_backup_enabled')->default(true)->after('backup_compression');
                }
                if (!Schema::hasColumn('application_status', 'backup_retention_days')) {
                    $table->unsignedSmallInteger('backup_retention_days')->default(7)->after('auto_backup_enabled');
                }
                if (!Schema::hasColumn('application_status', 'backup_auto_prune')) {
                    $table->boolean('backup_auto_prune')->default(true)->after('backup_retention_days');
                }
                if (!Schema::hasColumn('application_status', 'backup_replicate_external')) {
                    $table->boolean('backup_replicate_external')->default(true)->after('backup_auto_prune');
                }
                if (!Schema::hasColumn('application_status', 'last_database_backup_date')) {
                    $table->date('last_database_backup_date')->nullable()->after('backup_replicate_external');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_status')) {
            Schema::table('application_status', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('application_status', 'backup_replicate_external') ? 'backup_replicate_external' : null,
                    Schema::hasColumn('application_status', 'backup_auto_prune') ? 'backup_auto_prune' : null,
                    Schema::hasColumn('application_status', 'backup_retention_days') ? 'backup_retention_days' : null,
                    Schema::hasColumn('application_status', 'auto_backup_enabled') ? 'auto_backup_enabled' : null,
                ]);
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
