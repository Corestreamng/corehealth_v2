<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Checkouts paid from a patient's account (ACC_WITHDRAW, method ACCOUNT) were booked DR 2200 / CR cash or
 * bank, as if money left the till. This reverses each wrong entry (kept, marked reversed) and posts
 * DR 2200 / CR revenue on the original date, on every install. Entries already corrected are skipped.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            Artisan::call('accounting:repost-account-checkouts', ['--apply' => true]);
            echo Artisan::output();
        } catch (\Throwable $e) {
            Log::error('Migration repost_account_checkouts_to_revenue: ' . $e->getMessage());
            echo 'Account checkout repost skipped: ' . $e->getMessage() . PHP_EOL;
        }
    }

    public function down(): void
    {
        // Ledger corrections are reversed through journal reversals, not by rolling back this migration
    }
};
