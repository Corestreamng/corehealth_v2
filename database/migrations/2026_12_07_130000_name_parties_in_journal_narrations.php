<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Journal narrations said "Patient: Unknown" / "Supplier: Unknown", and credit-bill payments did not name the
 * staff member or organisation. This writes the real names in (patients with file numbers) on every install.
 * Text only: no amount, account, date or status changes; each change goes through Eloquent and is audited.
 * Safe to run again: entries already named are skipped.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            Artisan::call('accounting:fix-narrations', ['--apply' => true]);
            echo Artisan::output();
        } catch (\Throwable $e) {
            // A narration fix must never block a deployment; the command can be re-run by hand
            Log::error('Migration name_parties_in_journal_narrations: ' . $e->getMessage());
            echo 'Narration fix skipped: ' . $e->getMessage() . PHP_EOL;
        }
    }

    public function down(): void
    {
        // Text corrections are not reverted
    }
};
