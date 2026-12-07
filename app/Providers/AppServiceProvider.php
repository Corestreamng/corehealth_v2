<?php

namespace App\Providers;

use App\Database\CommenterMySqlGrammar;
use App\Helpers\HmoHelper;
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
use App\Models\AdmissionRequest;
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
use App\Models\User;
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
use Illuminate\Support\Facades\Cache;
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
     * Process daily bed billing for all occupied beds
     * Uses DATABASE-BACKED tracking (not cache) for reliability on shared hosting.
     *
     * How it works:
     * - Runs on every web request but checks if billing already done for today
     * - Uses application_status table to track last billing date (reliable across restarts)
     * - Creates one bed bill per active admission per day
     * - Uses file lock to prevent race conditions from concurrent requests
     */
    protected function processDailyBedBills()
    {
        try {
            $today = Carbon::today()->format('Y-m-d');

            // Quick check: Has billing already run today? (DB-backed, reliable on shared hosting)
            $lastBillingDate = $this->getLastBedBillingDate();
            if ($lastBillingDate === $today) {
                return; // Already processed today
            }

            // Use file lock to prevent concurrent execution (works on shared hosting)
            $lockFile = storage_path('framework/bed_billing.lock');
            $lockHandle = fopen($lockFile, 'c+');

            if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
                // Another process is already running billing
                fclose($lockHandle);

                return;
            }

            try {
                // Double-check after acquiring lock (another request might have completed)
                $lastBillingDate = $this->getLastBedBillingDate();
                if ($lastBillingDate === $today) {
                    return;
                }

                // Get all active admissions with assigned beds
                $admissions = AdmissionRequest::with(['patient.user', 'patient.hmo'])
                    ->where('discharged', 0)
                    ->where('status', 1)
                    ->whereNotNull('bed_id')
                    ->whereNotNull('bed_assign_date')
                    ->whereNotNull('service_id')
                    ->get();

                $billsCreated = 0;
                $errors = [];

                foreach ($admissions as $admission) {
                    try {
                        // Skip if patient/user doesn't exist
                        if (!$admission->patient || !$admission->patient->user) {
                            continue;
                        }

                        // Check if a bill has already been created for today (individual check)
                        $existingBill = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
                            ->where('service_id', $admission->service_id)
                            ->whereDate('created_at', $today)
                            ->exists();

                        if ($existingBill) {
                            continue; // Skip if bill already exists for today
                        }

                        // Create daily bed bill
                        $bill_req = new ProductOrServiceRequest();
                        $bill_req->user_id = $admission->patient->user->id;
                        $bill_req->staff_user_id = 1; // System user
                        $bill_req->service_id = $admission->service_id;
                        $bill_req->qty = 1; // One day
                        $bill_req->created_at = Carbon::now();

                        // Get bed for pricing
                        $bed = Bed::find($admission->bed_id);

                        // Determine price
                        $price = $this->determineBedBillPrice($admission, $bed);
                        $bill_req->payable_amount = $price['payable_amount'];

                        if (isset($price['claims_amount'])) {
                            $bill_req->claims_amount = $price['claims_amount'];
                            $bill_req->coverage_mode = $price['coverage_mode'] ?? null;
                            $bill_req->validation_status = $price['validation_status'] ?? null;
                        }

                        $bill_req->save();
                        $billsCreated++;

                    } catch (\Exception $e) {
                        $errors[] = "Admission {$admission->id}: " . $e->getMessage();
                        Log::error("Error creating bed bill for admission {$admission->id}: " . $e->getMessage());
                    }
                }

                // Update last billing date in database (reliable tracking)
                $this->setLastBedBillingDate($today);

                // Log summary
                if ($billsCreated > 0 || !empty($errors)) {
                    Log::info("Bed billing completed", [
                        'date' => $today,
                        'bills_created' => $billsCreated,
                        'errors' => count($errors),
                    ]);
                }

            } finally {
                // Release lock
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }

        } catch (\Exception $e) {
            Log::error("Fatal error in processDailyBedBills: " . $e->getMessage());
        }
    }

    /**
     * Get the last date bed billing was processed (from database)
     */
    protected function getLastBedBillingDate(): ?string
    {
        try {
            $result = DB::table('application_status')
                ->where('id', 1)
                ->value('last_bed_billing_date');

            return $result;
        } catch (\Exception $e) {
            // Column might not exist yet - return null to trigger billing
            return null;
        }
    }

    /**
     * Set the last date bed billing was processed (in database)
     */
    protected function setLastBedBillingDate(string $date): void
    {
        try {
            DB::table('application_status')
                ->where('id', 1)
                ->update(['last_bed_billing_date' => $date]);
        } catch (\Exception $e) {
            // Column might not exist - try to add it
            try {
                DB::statement('ALTER TABLE application_status ADD COLUMN last_bed_billing_date DATE NULL');
                DB::table('application_status')
                    ->where('id', 1)
                    ->update(['last_bed_billing_date' => $date]);
            } catch (\Exception $e2) {
                Log::warning("Could not update last_bed_billing_date: " . $e2->getMessage());
            }
        }
    }

    /**
     * Determine the price for a bed bill (HMO or direct)
     */
    protected function determineBedBillPrice(AdmissionRequest $admission, ?Bed $bed): array
    {
        $basePrice = $bed->price ?? 0;

        // Fallback: service price if bed price is 0
        if (!$basePrice && $bed && $bed->service_id) {
            $servicePrice = ServicePrice::where('service_id', $bed->service_id)->value('sale_price');
            $basePrice = $servicePrice ?? 0;
        }

        // Apply HMO tariff if patient has HMO
        if (!\App\Helpers\HmoHelper::isPrivateHmo($admission->patient->hmo_id)) {
            try {
                $hmoData = HmoHelper::applyHmoTariff(
                    $admission->patient_id,
                    null,
                    $admission->service_id
                );

                if ($hmoData && isset($hmoData['payable_amount'])) {
                    return [
                        'payable_amount' => $hmoData['payable_amount'],
                        'claims_amount' => $hmoData['claims_amount'] ?? 0,
                        'coverage_mode' => $hmoData['coverage_mode'] ?? null,
                        'validation_status' => $hmoData['validation_status'] ?? null,
                    ];
                }
            } catch (\Exception $e) {
                Log::warning("HMO tariff error for patient {$admission->patient_id}: " . $e->getMessage());
            }
        }

        // Cash patient or HMO failed - use bed price
        return ['payable_amount' => $basePrice];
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
            $today = Carbon::today()->format('Y-m-d');

            // Quick check: Has backup already run today?
            $lastBackupDate = $this->getLastDatabaseBackupDate();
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

                // Execute the backup command silently
                // This blocks the current request for a few seconds, which is an accepted tradeoff
                // on shared hosting environments where background queues might not be available.
                Artisan::call('backup:database');

                // Update last backup date in database
                $this->setLastDatabaseBackupDate($today);

                Log::info("Daily automated database backup triggered by AppServiceProvider", [
                    'date' => $today,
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
