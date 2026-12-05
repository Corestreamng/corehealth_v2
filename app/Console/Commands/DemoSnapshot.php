<?php

namespace App\Console\Commands;

use App\Services\Demo\DemoDatabase;
use App\Services\Demo\DemoMode;
use App\Services\Demo\PiiAnonymiser;
use Illuminate\Console\Command;

/**
 * Prepares the demo database's baseline, once, on a demo install:
 *  1. replaces every patient and staff identity with its fictional one, in the database itself
 *     (PiiAnonymiser, also available alone as `pii:anonymise`);
 *  2. creates the demo accounts;
 *  3. saves the database as the baseline that `demo:refresh` restores every midnight.
 *
 * Refused on branded installs. Without a baseline, `demo:refresh` does nothing, so no install is
 * ever reset unless someone ran this command on it.
 */
class DemoSnapshot extends Command
{
    protected $signature = 'demo:snapshot {--force : Do not ask for confirmation} {--skip-anonymise : The data is already fictional}';

    protected $description = 'Anonymise the demo database and save it as the baseline restored every midnight (non-branded installs only)';

    public function handle(): int
    {
        if (!DemoMode::active()) {
            $this->error('This install shows the branded welcome page, so it is not a demo. Nothing was changed.');

            return self::FAILURE;
        }

        $db = new DemoDatabase();
        $this->warn('Database: ' . $db->name());
        $this->warn('Every patient and staff name, phone, email and address in it will be replaced with fictional ones, permanently.');
        if (!$this->option('force') && !$this->confirm('Continue?')) {
            return self::FAILURE;
        }

        if (!$this->option('skip-anonymise')) {
            (new PiiAnonymiser(fn (string $line) => $this->line($line)))->run();
        }

        foreach (DemoMode::accounts() as $account) {
            DemoMode::ensure($account);
        }

        $path = $db->dump();
        $this->info('Baseline saved: ' . $path);
        $this->info('demo:refresh will restore it every midnight.');

        return self::SUCCESS;
    }
}
