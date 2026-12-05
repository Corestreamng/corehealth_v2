<?php

namespace App\Console\Commands;

use App\Services\Demo\DemoDatabase;
use App\Services\Demo\DemoMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Restores the demo database to its baseline (scheduled every midnight). Does nothing on a
 * branded install, or on any install without a baseline from `demo:snapshot`.
 */
class DemoRefresh extends Command
{
    protected $signature = 'demo:refresh';

    protected $description = 'Restore the demo database to its baseline (non-branded installs with a demo:snapshot baseline only)';

    public function handle(): int
    {
        if (!DemoMode::active()) {
            $this->line('Branded install: not a demo, nothing to refresh.');

            return self::SUCCESS;
        }

        $db = new DemoDatabase();
        if (!$db->hasBaseline()) {
            $this->warn('No demo baseline for database ' . $db->name() . '. Run `php artisan demo:snapshot` once to create it.');

            return self::SUCCESS;
        }

        $db->restore();
        Cache::forget('app_settings');
        appsettings(null, true);
        Artisan::call('cache:clear');

        foreach (DemoMode::accounts() as $account) {
            DemoMode::ensure($account);
        }

        $this->info('Demo database restored from ' . $db->baselinePath());

        return self::SUCCESS;
    }
}
