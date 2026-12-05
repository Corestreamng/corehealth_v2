<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Search and AI discoverability settings, per install (Hospital Config → Branding).
 * Additive and nullable only: a null seo_indexable means "indexable".
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('application_status', function (Blueprint $table) {
            if (!Schema::hasColumn('application_status', 'seo_indexable')) {
                $table->boolean('seo_indexable')->nullable()->after('show_branded_homepage');
            }
            if (!Schema::hasColumn('application_status', 'seo_facility_website')) {
                $table->string('seo_facility_website', 255)->nullable()->after('seo_indexable');
            }
            if (!Schema::hasColumn('application_status', 'seo_google_verification')) {
                $table->string('seo_google_verification', 191)->nullable()->after('seo_facility_website');
            }
            if (!Schema::hasColumn('application_status', 'seo_bing_verification')) {
                $table->string('seo_bing_verification', 191)->nullable()->after('seo_google_verification');
            }
        });
    }

    public function down(): void
    {
        Schema::table('application_status', function (Blueprint $table) {
            foreach (['seo_bing_verification', 'seo_google_verification', 'seo_facility_website', 'seo_indexable'] as $column) {
                if (Schema::hasColumn('application_status', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
