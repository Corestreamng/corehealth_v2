<?php

use App\Models\Service;
use App\Models\V1ResultTemplate;
use App\Services\ResultTemplateMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('services', 'v1_result_template_id')) {
            Schema::table('services', function (Blueprint $table) {
                $table->foreignId('v1_result_template_id')
                    ->nullable()
                    ->after('template')
                    ->constrained('v1_result_templates')
                    ->nullOnDelete();
            });
        }

        // Backfill v1_result_template_id via name/heading match against V1ResultTemplate
        // (source of truth at /v1-result-templates/manage) and immediately sync services.template
        // so any edits made in /v1-result-templates/manage propagate to matching service rows.
        $templates = V1ResultTemplate::all(['id', 'name', 'description', 'content', 'template_type', 'is_active']);
        if ($templates->isEmpty()) {
            return;
        }

        $matcher = app(ResultTemplateMatcher::class);

        Service::withoutGlobalScope('active')
            ->where(function ($q) {
                $q->whereNotNull('v1_result_template_id')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('template')->where('template', '!=', '');
                    });
            })
            ->chunkById(200, function ($services) use ($matcher, $templates) {
                foreach ($services as $service) {
                    $matched = $service->v1_result_template_id
                        ? $templates->firstWhere('id', $service->v1_result_template_id)
                        : $matcher->findBestMatch(
                            (string) $service->service_name,
                            $service->category_id ? (int) $service->category_id : null,
                            $service->template,
                            $templates
                        );

                    if ($matched) {
                        $service->v1_result_template_id = $matched->id;
                        $service->template = $matched->is_active ? $matched->content : null;
                        $service->saveQuietly();
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('services', 'v1_result_template_id')) {
            Schema::table('services', function (Blueprint $table) {
                $table->dropForeign(['v1_result_template_id']);
                $table->dropColumn('v1_result_template_id');
            });
        }
    }
};
