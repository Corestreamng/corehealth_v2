<?php

namespace App\Console\Commands;

use App\Services\Demo\PiiAnonymiser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Permanently replaces every patient and staff identity in a database with fictional values,
 * so development, test and demo copies hold no real people. Refused in production.
 */
class PiiAnonymise extends Command
{
    protected $signature = 'pii:anonymise
        {--database= : Database to anonymise (default: the configured one)}
        {--force : Do not ask for confirmation}
        {--skip-text : Identity columns only, no sweep of free text}';

    protected $description = 'Permanently replace real patient and staff identities with fictional ones (non-production databases)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refused: APP_ENV is production. This command is for development, test and demo copies.');

            return self::FAILURE;
        }

        if ($database = $this->option('database')) {
            $connection = config('database.default');
            config(["database.connections.{$connection}.database" => $database]);
            DB::purge($connection);
            DB::reconnect($connection);
        }

        $this->warn('Database: ' . DB::getDatabaseName());
        $this->warn('Every real name, phone, email, address and ID number in it will be replaced, permanently.');
        if (!$this->option('force') && !$this->confirm('Continue?')) {
            return self::FAILURE;
        }

        $started = microtime(true);
        (new PiiAnonymiser(fn (string $line) => $this->line($line)))->run(!$this->option('skip-text'));
        Artisan::call('cache:clear');

        $this->info(sprintf('Done in %.0fs.', microtime(true) - $started));

        return self::SUCCESS;
    }
}
