<?php

namespace App\Console\Commands;

use App\Services\ResultTemplateMatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SyncServiceResultTemplateLinks extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'templates:sync-service-links
                            {--db= : Optional target database name (defaults to current connection)}
                            {--dry-run : Preview matches without modifying database records}
                            {--include-empty : Also attempt name matching for Lab/Imaging services that currently have no template}';

    /**
     * The console command description.
     */
    protected $description = 'Name-match services to shared /v1-result-templates/manage records and sync services.template';

    /**
     * Execute the console command.
     */
    public function handle(ResultTemplateMatcher $matcher): int
    {
        $connectionName = config('database.default');
        $targetDb = $this->option('db');

        if ($targetDb) {
            $connectionName = 'template_sync_target';
            config([
                "database.connections.{$connectionName}" => array_merge(
                    config('database.connections.' . config('database.default'), []),
                    ['database' => $targetDb]
                ),
            ]);
            DB::purge($connectionName);
        }

        $schema = Schema::connection($connectionName);
        if (!$schema->hasColumn('services', 'v1_result_template_id')) {
            $this->error("Column services.v1_result_template_id does not exist on [{$connectionName}]. Run migrations first.");

            return self::FAILURE;
        }

        $conn = DB::connection($connectionName);
        $dryRun = (bool) $this->option('dry-run');
        $includeEmpty = (bool) $this->option('include-empty');

        $templates = $conn->table('v1_result_templates')->get(['id', 'name', 'description', 'content', 'template_type', 'is_active']);

        $query = $conn->table('services')->orderBy('id');
        if ($includeEmpty) {
            $query->whereIn('category_id', [2, 6]);
        } else {
            $query->where(function ($q) {
                $q->whereNotNull('v1_result_template_id')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('template')->where('template', '!=', '');
                    });
            });
        }

        $services = $query->get(['id', 'service_name', 'category_id', 'template', 'v1_result_template_id']);

        $alreadyLinked = 0;
        $newlyLinked = 0;
        $contentSynced = 0;
        $unmatched = 0;

        foreach ($services as $service) {
            $matchedTemplate = $service->v1_result_template_id
                ? $templates->firstWhere('id', $service->v1_result_template_id)
                : $matcher->findBestMatch(
                    (string) $service->service_name,
                    $service->category_id ? (int) $service->category_id : null,
                    $service->template,
                    $templates
                );

            if ($service->v1_result_template_id) {
                $alreadyLinked++;
            } elseif ($matchedTemplate) {
                $newlyLinked++;
            } else {
                $unmatched++;
                $this->line("  [unmatched] #{$service->id} {$service->service_name}");

                continue;
            }

            if ($matchedTemplate) {
                $targetContent = $matchedTemplate->is_active ? $matchedTemplate->content : null;
                $needsUpdate = ((int) $service->v1_result_template_id !== (int) $matchedTemplate->id)
                    || ($service->template !== $targetContent);

                if ($service->template !== $targetContent) {
                    $contentSynced++;
                }

                if ($needsUpdate && !$dryRun) {
                    $conn->table('services')
                        ->where('id', $service->id)
                        ->update([
                            'v1_result_template_id' => $matchedTemplate->id,
                            'template' => $targetContent,
                            'updated_at' => now(),
                        ]);
                }
            }
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}Summary for DB [{$conn->getDatabaseName()}]:");
        $this->line("  Already linked:     {$alreadyLinked}");
        $this->line("  Newly name-matched: {$newlyLinked}");
        $this->line("  Content synced:     {$contentSynced}");
        $this->line("  Unmatched:          {$unmatched}");

        return self::SUCCESS;
    }
}
