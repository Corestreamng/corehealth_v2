<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessDailyBedBills extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'beds:process-daily-bills';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process daily bed billing for all occupied beds';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(\App\Services\DailyBedBillingService $bedBillingService)
    {
        $this->info('Processing daily bed bills...');

        try {
            $result = $bedBillingService->runDailySweepIfDue(true);

            foreach ($result['details'] ?? [] as $detail) {
                $this->info("✓ Created bed bill for patient {$detail['patient_name']} (ID: {$detail['patient_id']})");
            }

            $this->info("\n=== Summary ===");
            $this->info("Bills created: {$result['created']}");
            $this->info("Bills skipped: {$result['skipped']}");
            $this->info('Paused skipped: ' . ($result['paused'] ?? 0));
            $this->info("Errors: {$result['errors']}");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            Log::error('Fatal error in ProcessDailyBedBills: ' . $e->getMessage());
            $this->error('Fatal error: ' . $e->getMessage());

            return Command::FAILURE;
        }
    }
}
