<?php

namespace App\Providers;

use App\Database\CommenterMySqlGrammar;
use App\Models\Accounting\CashFlowForecastPeriod;
use App\Models\Accounting\CreditNote;
use App\Models\Accounting\FixedAsset;
use App\Models\Accounting\FixedAssetDepreciation;
use App\Models\Accounting\FixedAssetDisposal;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryEdit;
use App\Models\Accounting\LiabilityPaymentSchedule;
use App\Models\Accounting\LiabilitySchedule;
use App\Models\Accounting\PatientDeposit;
use App\Models\Accounting\PettyCashReconciliation;
use App\Models\Accounting\PettyCashTransaction;
use App\Models\Accounting\StatutoryRemittance;
use App\Models\Bank;
use App\Models\Bed;
use App\Models\CapexProjectExpense;
use App\Models\DoctorAppointment;
use App\Models\Expense;
use App\Models\Hmo;
use App\Models\HmoRemittance;
use App\Models\HR\PayrollBatch;
use App\Models\InterAccountTransfer;
use App\Models\Payment;
use App\Models\PharmacyDamage;
use App\Models\PharmacyReturn;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Models\PurchaseOrderReturn;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\StockBatch;
use App\Models\StoreDamage;
use App\Models\StoreRequisitionReturn;
use App\Observers\Accounting\BankObserver;
use App\Observers\Accounting\CapexExpenseObserver;
use App\Observers\Accounting\CashFlowForecastPeriodObserver;
use App\Observers\Accounting\CreditNoteObserver;
use App\Observers\Accounting\DepreciationObserver;
use App\Observers\Accounting\ExpenseObserver;
use App\Observers\Accounting\FixedAssetDisposalObserver;
use App\Observers\Accounting\FixedAssetObserver;
use App\Observers\Accounting\HmoRemittanceObserver;
use App\Observers\Accounting\JournalEntryEditObserver;
use App\Observers\Accounting\JournalEntryObserver;
use App\Observers\Accounting\LiabilityPaymentObserver;
use App\Observers\Accounting\LiabilityScheduleObserver;
use App\Observers\Accounting\PatientDepositObserver;
use App\Observers\Accounting\PaymentObserver;
use App\Observers\Accounting\PayrollBatchObserver;
use App\Observers\Accounting\PettyCashObserver;
use App\Observers\Accounting\PettyCashReconciliationObserver;
use App\Observers\Accounting\PharmacyDamageObserver;
use App\Observers\Accounting\PharmacyReturnObserver;
use App\Observers\Accounting\ProductOrServiceRequestObserver;
use App\Observers\Accounting\PurchaseOrderObserver;
use App\Observers\Accounting\PurchaseOrderPaymentObserver;
use App\Observers\Accounting\PurchaseOrderReturnObserver;
use App\Observers\Accounting\StatutoryRemittanceObserver;
use App\Observers\Accounting\StoreDamageObserver;
use App\Observers\Accounting\StoreRequisitionReturnObserver;
use App\Observers\Accounting\TransferObserver;
use App\Observers\BedObserver;
use App\Observers\DoctorAppointmentObserver;
use App\Observers\HmoObserver;
use App\Observers\PriceObserver;
use App\Observers\ProductObserver;
use App\Observers\ServiceObserver;
use App\Observers\ServicePriceObserver;
use App\Observers\StockBatchObserver;
use App\Services\DepartmentNotificationService;
use App\Support\QueryContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Register the DepartmentNotificationService as a singleton
        $this->app->singleton(DepartmentNotificationService::class, function ($app) {
            return new DepartmentNotificationService();
        });

        // Register StoreContextResolver as a singleton (Plan §10, §B1)
        // Singleton is safe here — the resolver holds no request-specific state between calls;
        // the resolutionTrace is cleared on each resolve() call.
        $this->app->singleton(\App\Services\StoreContextResolver::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // The search term of a list request, whether sent as plain `search=term` or the DataTables way `search[value]=term`
        \Illuminate\Http\Request::macro('searchText', function (): string {
            $search = $this->input('search');
            if (is_array($search)) {
                $search = $search['value'] ?? '';
            }

            return trim((string) $search);
        });

        // Configure polymorphic morph map for expenses and other models
        Relation::morphMap([
            'payroll_batch' => \App\Models\HR\PayrollBatch::class,
            'purchase_order' => \App\Models\PurchaseOrder::class,
            'Migration' => \App\Models\StockBatchTransaction::class, // Prevent Class "Migration" not found during eager loading
        ]);

        // Register HMO tariff auto-generation observers
        Product::observe(ProductObserver::class);
        Service::observe(ServiceObserver::class);
        ServicePrice::observe(ServicePriceObserver::class);
        Price::observe(PriceObserver::class);
        Hmo::observe(HmoObserver::class);

        // Register Accounting observers for automated journal entries and notifications
        JournalEntry::observe(JournalEntryObserver::class);
        CreditNote::observe(CreditNoteObserver::class);
        JournalEntryEdit::observe(JournalEntryEditObserver::class);
        Payment::observe(PaymentObserver::class);
        Expense::observe(ExpenseObserver::class);
        PurchaseOrder::observe(PurchaseOrderObserver::class);
        PayrollBatch::observe(PayrollBatchObserver::class);

        // NEW: Revenue and AR observers for HMO billing
        ProductOrServiceRequest::observe(ProductOrServiceRequestObserver::class);

        // Orders are billed at creation when a department's "requires billing" switch is off
        \App\Models\LabServiceRequest::observe(\App\Observers\ClinicalOrderAutoBillObserver::class);
        \App\Models\ImagingServiceRequest::observe(\App\Observers\ClinicalOrderAutoBillObserver::class);
        \App\Models\ProductRequest::observe(\App\Observers\ClinicalOrderAutoBillObserver::class);
        HmoRemittance::observe(HmoRemittanceObserver::class);
        PurchaseOrderPayment::observe(PurchaseOrderPaymentObserver::class);
        \App\Models\StockBatchPayment::observe(\App\Observers\Accounting\StockBatchPaymentObserver::class);

        // NEW: Petty Cash and Inter-Account Transfer observers
        PettyCashTransaction::observe(PettyCashObserver::class);
        PettyCashReconciliation::observe(PettyCashReconciliationObserver::class);
        InterAccountTransfer::observe(TransferObserver::class);

        // NEW: Patient Deposit observer
        PatientDeposit::observe(PatientDepositObserver::class);

        // NEW: Fixed Asset observers
        FixedAsset::observe(FixedAssetObserver::class);
        FixedAssetDepreciation::observe(DepreciationObserver::class);
        FixedAssetDisposal::observe(FixedAssetDisposalObserver::class);

        // NEW: Bank observer - auto-creates GL accounts for banks
        Bank::observe(BankObserver::class);

        // NEW: Statutory Remittance observer - creates JE when payroll deductions are remitted
        StatutoryRemittance::observe(StatutoryRemittanceObserver::class);

        // NEW: Cash Flow Forecast Period observer - auto-applies recurring patterns to new periods
        CashFlowForecastPeriod::observe(CashFlowForecastPeriodObserver::class);

        // NEW: Pharmacy Returns and Damages observers
        PharmacyReturn::observe(PharmacyReturnObserver::class);
        PharmacyDamage::observe(PharmacyDamageObserver::class);

        // NEW: Store Returns and Damages observers
        StoreDamage::observe(StoreDamageObserver::class);
        StoreRequisitionReturn::observe(StoreRequisitionReturnObserver::class);
        PurchaseOrderReturn::observe(PurchaseOrderReturnObserver::class);

        // NEW: StockBatch observer — auto-syncs store_stocks and global stocks
        StockBatch::observe(StockBatchObserver::class);
        StockBatch::observe(\App\Observers\Accounting\StockBatchAccountingObserver::class);
        StockBatch::observe(\App\Observers\Accounting\StockBatchVoidObserver::class);
        \App\Models\StockBatchTransaction::observe(\App\Observers\Accounting\StockAdjustmentAccountingObserver::class);
        \App\Models\StockBatchTransaction::observe(\App\Observers\Accounting\StockDispenseCostObserver::class);
        \App\Models\StockBatchReturn::observe(\App\Observers\Accounting\StockBatchReturnObserver::class);
        // StockUtilization has no observer of its own: each stock movement it causes is costed at batch cost
        // by StockDispenseCostObserver (see InventoryCostService::costedSources()).

        // NEW: CAPEX Expense observer - creates JE when CAPEX expenses are recorded/approved
        CapexProjectExpense::observe(CapexExpenseObserver::class);

        // NEW: Liability observers - creates JE for loan receipts and payments
        LiabilitySchedule::observe(LiabilityScheduleObserver::class);
        LiabilityPaymentSchedule::observe(LiabilityPaymentObserver::class);

        // NEW: Lease observers (IFRS 16) - creates JE for lease recognition and payments
        \App\Models\Accounting\Lease::observe(\App\Observers\Accounting\LeaseObserver::class);
        \App\Models\Accounting\LeasePaymentSchedule::observe(\App\Observers\Accounting\LeasePaymentObserver::class);

        // NEW: Bed observer - ensures beds have proper services for billing
        Bed::observe(BedObserver::class);

        // NEW: Appointment observer - sends emails, auto no-show marking
        DoctorAppointment::observe(DoctorAppointmentObserver::class);

        // HR Enhancement observers - sync denormalized fields
        \App\Models\HR\StaffPromotion::observe(\App\Observers\HR\StaffPromotionObserver::class);
        \App\Models\HR\StaffMedicalExam::observe(\App\Observers\HR\StaffMedicalExamObserver::class);
        \App\Models\HR\StaffSalaryProfile::observe(\App\Observers\HR\StaffSalaryProfileEnhancedObserver::class);

        // Store Governance observers — auto-create stores for new wards/departments,
        // protect immutable canonical stores from deletion or deactivation.
        \App\Models\Ward::observe(\App\Observers\WardObserver::class);
        \App\Models\Department::observe(\App\Observers\DepartmentObserver::class);
        \App\Models\Store::observe(\App\Observers\StoreObserver::class);
        \App\Models\ChatMessage::observe(\App\Observers\ChatMessageObserver::class);

        // Process daily bed bills - runs once per day automatically
        $this->processDailyBedBills();

        // Process daily database backups - runs once per day automatically
        // This is necessary because shared hosting environments lack a cron daemon to trigger Laravel Scheduler.
        $this->processDailyBackups();

        // Run department notification checks - runs once per hour
        $this->runDepartmentNotificationChecks();

        // Process MySQL slow query logs - runs automatically
        $this->processSlowQueryLogs();

        // Register Global Query Tagging for Console and Queues
        if (App::runningInConsole()) {
            QueryContext::$currentAction = 'Console/' . (isset($_SERVER['argv']) ? implode(' ', $_SERVER['argv']) : 'Unknown');
            $this->applyGlobalGrammar();
        }

        Queue::before(function ($event) {
            QueryContext::$currentAction = 'Job/' . $event->job->resolveName();
            $this->applyGlobalGrammar();
        });
    }

    /**
     * Apply the custom grammar to all MySQL connections globally
     */
    protected function applyGlobalGrammar()
    {
        $grammar = new CommenterMySqlGrammar();
        foreach (config('database.connections') as $name => $config) {
            if (isset($config['driver']) && $config['driver'] === 'mysql') {
                DB::connection($name)->setQueryGrammar($grammar);
            }
        }
    }

    /**
     * Process MySQL slow query logs
     * Runs on every request but uses a cooldown and file locks
     */
    protected function processSlowQueryLogs()
    {
        try {
            $today = Carbon::now();
            $lastCheck = appsettings('last_slow_query_check');

            // Run every 5 minutes
            if ($lastCheck && Carbon::parse($lastCheck)->addMinutes(5)->isFuture()) {
                return;
            }

            // Use file lock to prevent concurrent execution
            $lockFile = storage_path('framework/slow_query_parse.lock');
            $lockHandle = fopen($lockFile, 'c+');

            if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
                fclose($lockHandle);

                return;
            }

            try {
                $service = new \App\Services\SlowQueryService();
                $service->parseLog();
            } finally {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        } catch (\Exception $e) {
            Log::error("Error processing slow query logs: " . $e->getMessage());
        }
    }

    /**
     * Run department notification checks
     * Runs on every request but uses caching to prevent duplicate notifications
     */
    protected function runDepartmentNotificationChecks()
    {
        try {
            $notificationService = app(DepartmentNotificationService::class);
            $notificationService->runChecks();
        } catch (\Exception $e) {
            Log::error("Error running department notification checks: " . $e->getMessage());
        }
    }

    /**
     * Process daily bed billing for all occupied beds.
     * Uses DATABASE-BACKED tracking + file lock for reliability on shared hosting
     * (no system cron required; delegates to DailyBedBillingService).
     */
    protected function processDailyBedBills()
    {
        if (App::runningUnitTests()) {
            return;
        }

        try {
            app(\App\Services\DailyBedBillingService::class)->runDailySweepIfDue();
        } catch (\Exception $e) {
            Log::error('Fatal error in processDailyBedBills: ' . $e->getMessage());
        }
    }

    /**
     * Process daily database backup.
     * Uses DATABASE-BACKED tracking to run once per day reliably on shared hosting.
     *
     * How it works (for future reference):
     * - Runs on every web request but skips immediately if a backup was already created today.
     * - Uses the application_status table to track the last backup date (persisted across restarts).
     * - Employs a file lock (database_backup.lock) to prevent multiple concurrent requests from
     *   triggering the backup simultaneously.
     * - This approach bypasses the need for a system-level cron job, which is typically unavailable
     *   in shared hosting environments.
     */
    protected function processDailyBackups()
    {
        try {
            $backupConfig = $this->getBackupSettings();
            if (!$backupConfig['enabled']) {
                return;
            }

            $today = Carbon::today()->format('Y-m-d');

            // Quick check: Has backup already run today?
            $lastBackupDate = $backupConfig['last_date'];
            if ($lastBackupDate === $today) {
                return; // Already processed today
            }

            // Use file lock to prevent concurrent execution race conditions
            $lockFile = storage_path('framework/database_backup.lock');
            $lockHandle = fopen($lockFile, 'c+');

            if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
                // Another process is already running the backup
                fclose($lockHandle);

                return;
            }

            try {
                // Double-check after acquiring lock (another request might have just completed it)
                $lastBackupDate = $this->getLastDatabaseBackupDate();
                if ($lastBackupDate === $today) {
                    return;
                }

                $params = [];
                if (!$backupConfig['auto_prune'] || $backupConfig['retention_days'] <= 0) {
                    $params['--no-prune'] = true;
                } else {
                    $params['--retention'] = $backupConfig['retention_days'];
                }
                if (!$backupConfig['replicate_external']) {
                    $params['--no-replicate'] = true;
                }

                // Execute the backup command silently
                // This blocks the current request for a few seconds, which is an accepted tradeoff
                // on shared hosting environments where background queues might not be available.
                Artisan::call('backup:database', $params);

                // Update last backup date in database
                $this->setLastDatabaseBackupDate($today);

                Log::info("Daily automated database backup triggered by AppServiceProvider", [
                    'date' => $today,
                    'retention_days' => $backupConfig['retention_days'],
                    'auto_prune' => $backupConfig['auto_prune'],
                    'replicate_external' => $backupConfig['replicate_external'],
                ]);

            } finally {
                // Release lock
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }

        } catch (\Exception $e) {
            Log::error("Fatal error in processDailyBackups: " . $e->getMessage());
        }
    }

    /**
     * Read automated backup settings safely from application_status.
     */
    protected function getBackupSettings(): array
    {
        try {
            $row = DB::table('application_status')->where('id', 1)->first();

            return [
                'enabled' => $row && property_exists($row, 'auto_backup_enabled') ? (bool) $row->auto_backup_enabled : true,
                'retention_days' => $row && property_exists($row, 'backup_retention_days') && $row->backup_retention_days !== null
                    ? (int) $row->backup_retention_days
                    : 7,
                'auto_prune' => $row && property_exists($row, 'backup_auto_prune') ? (bool) $row->backup_auto_prune : true,
                'replicate_external' => $row && property_exists($row, 'backup_replicate_external') ? (bool) $row->backup_replicate_external : true,
                'last_date' => $row && property_exists($row, 'last_database_backup_date') ? $row->last_database_backup_date : null,
            ];
        } catch (\Exception $e) {
            return [
                'enabled' => true,
                'retention_days' => 7,
                'auto_prune' => true,
                'replicate_external' => true,
                'last_date' => null,
            ];
        }
    }

    /**
     * Get the last date database backup was processed (from database)
     */
    protected function getLastDatabaseBackupDate(): ?string
    {
        try {
            $result = DB::table('application_status')
                ->where('id', 1)
                ->value('last_database_backup_date');

            return $result;
        } catch (\Exception $e) {
            // Column might not exist yet - return null to trigger it
            return null;
        }
    }

    /**
     * Set the last date database backup was processed (in database)
     * Handles dynamic schema modification if the column doesn't exist yet.
     */
    protected function setLastDatabaseBackupDate(string $date): void
    {
        try {
            DB::table('application_status')
                ->where('id', 1)
                ->update(['last_database_backup_date' => $date]);
        } catch (\Exception $e) {
            // Column might not exist - try to add it (MySQL specific)
            try {
                DB::statement('ALTER TABLE application_status ADD COLUMN last_database_backup_date DATE NULL');
                DB::table('application_status')
                    ->where('id', 1)
                    ->update(['last_database_backup_date' => $date]);
            } catch (\Exception $e2) {
                Log::warning("Could not update last_database_backup_date: " . $e2->getMessage());
            }
        }
    }
}
