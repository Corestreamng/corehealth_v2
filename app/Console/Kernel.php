<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Bed billing now runs automatically via AppServiceProvider
        // No cron/scheduler needed for shared hosting environments

        // Sync HMO executives to messenger group every hour
        $schedule->command('hmo:sync-executives-group')->hourly();

        // Public demo (non-branded installs with a demo:snapshot baseline): back to its baseline every midnight.
        // A no-op on every branded install.
        $schedule->command('demo:refresh')->dailyAt('00:00')->withoutOverlapping()->runInBackground();

        // NOTE: Automated daily database backup logic has been moved to AppServiceProvider.
        // Shared hosting environments typically do not have cron jobs configured,
        // meaning this scheduler would never trigger.
        // We now use a pseudo-cron approach tied to the request lifecycle instead.
        // $schedule->command('backup:database')->dailyAt('02:00')
        //          ->appendOutputTo(storage_path('logs/backup.log'));
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
