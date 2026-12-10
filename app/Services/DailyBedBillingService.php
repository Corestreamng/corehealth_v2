<?php

namespace App\Services;

use App\Helpers\HmoHelper;
use App\Models\AdmissionRequest;
use App\Models\Bed;
use App\Models\Patient;
use App\Models\ProductOrServiceRequest;
use App\Models\Service;
use App\Models\ServicePrice;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for daily bed billing across shared-hosting pseudo-cron
 * (AppServiceProvider), Artisan command (beds:process-daily-bills), and Nursing/Maternity
 * Billing status & pause/resume controls.
 */
class DailyBedBillingService
{
    /**
     * Run daily bed billing sweep for all un-paused occupied beds if not yet completed today.
     * Safe under concurrent shared-hosting HTTP traffic via non-blocking file lock.
     */
    public function runDailySweepIfDue(bool $force = false): array
    {
        $today = Carbon::today();
        $todayStr = $today->toDateString();

        $config = $this->readGlobalBedConfig();
        if (!$force && !$config['enabled']) {
            return [
                'ran' => false,
                'reason' => 'globally_disabled',
                'created' => 0,
                'skipped' => 0,
                'errors' => 0,
                'date' => $todayStr,
            ];
        }

        if (!$force && $config['last_date'] === $todayStr) {
            return [
                'ran' => false,
                'reason' => 'already_swept_today',
                'created' => 0,
                'skipped' => 0,
                'errors' => 0,
                'date' => $todayStr,
            ];
        }

        $lockFile = storage_path('framework/bed_billing.lock');
        $lockHandle = @fopen($lockFile, 'c+');
        if ($lockHandle === false) {
            return [
                'ran' => false,
                'reason' => 'lock_open_failed',
                'created' => 0,
                'skipped' => 0,
                'errors' => 0,
                'date' => $todayStr,
            ];
        }

        if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
            fclose($lockHandle);

            return [
                'ran' => false,
                'reason' => 'locked_by_concurrent_request',
                'created' => 0,
                'skipped' => 0,
                'errors' => 0,
                'date' => $todayStr,
            ];
        }

        try {
            $config = $this->readGlobalBedConfig();
            if (!$force && !$config['enabled']) {
                return [
                    'ran' => false,
                    'reason' => 'globally_disabled',
                    'created' => 0,
                    'skipped' => 0,
                    'errors' => 0,
                    'date' => $todayStr,
                ];
            }
            if (!$force && $config['last_date'] === $todayStr) {
                return [
                    'ran' => false,
                    'reason' => 'already_swept_today',
                    'created' => 0,
                    'skipped' => 0,
                    'errors' => 0,
                    'date' => $todayStr,
                ];
            }

            $admissions = AdmissionRequest::with(['patient.user', 'patient.hmo', 'bed.service.price'])
                ->where('discharged', 0)
                ->where('status', 1)
                ->whereNotNull('bed_id')
                ->get();

            $created = 0;
            $skipped = 0;
            $paused = 0;
            $errors = 0;
            $details = [];

            foreach ($admissions as $admission) {
                if ((bool) ($admission->auto_bed_billing_paused ?? false)) {
                    $paused++;

                    continue;
                }

                try {
                    $res = $this->billAdmissionForDate($admission, $today, 1, false);
                    if ($res['created']) {
                        $created++;
                        $details[] = $res;
                    } else {
                        $skipped++;
                    }
                } catch (\Throwable $e) {
                    $errors++;
                    Log::error("Error creating bed bill for admission {$admission->id}: " . $e->getMessage());
                }
            }

            $this->stampLastSweep($todayStr);

            if ($created > 0 || $errors > 0) {
                Log::info('Daily bed billing sweep completed', [
                    'date' => $todayStr,
                    'created' => $created,
                    'skipped' => $skipped,
                    'paused' => $paused,
                    'errors' => $errors,
                ]);
            }

            return [
                'ran' => true,
                'reason' => 'completed',
                'created' => $created,
                'skipped' => $skipped,
                'paused' => $paused,
                'errors' => $errors,
                'date' => $todayStr,
                'details' => $details,
            ];
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * Create 1 day's bed bill for a given admission on a target calendar date if not already billed.
     * Runs through Eloquent ProductOrServiceRequest so GL, HMO auto-settle, and audit observers fire.
     */
    public function billAdmissionForDate(
        AdmissionRequest $admission,
        Carbon $targetDate,
        int $actorId = 1,
        bool $ignorePause = false
    ): array {
        if ($admission->discharged) {
            return ['created' => false, 'reason' => 'discharged'];
        }

        if (!$ignorePause && (bool) ($admission->auto_bed_billing_paused ?? false)) {
            return ['created' => false, 'reason' => 'paused'];
        }

        $admission->loadMissing(['patient.user', 'patient.hmo', 'bed.service.price']);
        if (!$admission->patient || !$admission->patient->user) {
            return ['created' => false, 'reason' => 'missing_patient_user'];
        }

        $bed = $admission->bed ?: ($admission->bed_id ? Bed::with('service.price')->find($admission->bed_id) : null);
        $serviceId = $admission->service_id ?: $bed?->service_id;

        if (!$serviceId) {
            return ['created' => false, 'reason' => 'missing_bed_service'];
        }

        // Repair missing metadata from legacy bed assignment paths silently so future queries stay aligned
        $dirtyMeta = false;
        if (!$admission->service_id && $serviceId) {
            $admission->service_id = $serviceId;
            $dirtyMeta = true;
        }
        if (!$admission->bed_assign_date) {
            $admission->bed_assign_date = $admission->created_at ?? Carbon::now();
            $dirtyMeta = true;
        }
        if ($dirtyMeta) {
            $admission->save();
        }

        $dateStr = $targetDate->toDateString();
        $bedCategoryIds = $this->bedCategoryIds();
        $bedServiceIds = $this->bedCategoryServiceIds($bedCategoryIds);
        $checkServiceIds = array_values(array_unique(array_filter(array_merge([$serviceId], $bedServiceIds))));

        $existing = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
            ->whereDate(DB::raw('COALESCE(order_date, created_at)'), $dateStr)
            ->where(function ($q) use ($admission, $serviceId, $checkServiceIds) {
                $q->where(function ($inner) use ($admission, $checkServiceIds) {
                    $inner->where('admission_request_id', $admission->id)
                        ->whereIn('service_id', $checkServiceIds);
                })->orWhere('service_id', $serviceId);
            })
            ->first();

        if ($existing) {
            return [
                'created' => false,
                'reason' => 'already_billed',
                'bill' => $existing,
            ];
        }

        $pricing = $this->determineBedBillPrice($admission, $bed, (int) $serviceId);
        $stamp = $targetDate->isToday() ? Carbon::now() : $targetDate->copy()->endOfDay();

        $bill = new ProductOrServiceRequest();
        $bill->user_id = $admission->patient->user->id;
        $bill->patient_id = $admission->patient_id;
        $bill->admission_request_id = $admission->id;
        $bill->staff_user_id = $actorId;
        $bill->created_by = $actorId;
        $bill->service_id = $serviceId;
        $bill->qty = 1;
        $bill->amount = $pricing['gross_amount'];
        $bill->payable_amount = $pricing['payable_amount'];
        $bill->claims_amount = $pricing['claims_amount'];
        $bill->coverage_mode = $pricing['coverage_mode'];
        $bill->validation_status = $pricing['validation_status'];
        $bill->order_date = $stamp;
        $bill->created_at = $stamp;
        $bill->save();

        return [
            'created' => true,
            'reason' => 'billed',
            'bill' => $bill,
            'patient_name' => $admission->patient->user->surname ?? 'Patient',
            'patient_id' => $admission->patient_id,
        ];
    }

    /**
     * Trigger today's bed bill immediately on nurse request (helpful on shared hosting when a patient
     * was admitted after the day's midnight sweep or auto-billing was briefly paused).
     */
    public function billTodayNow(int $admissionId, int $actorId): array
    {
        $admission = AdmissionRequest::with(['patient.user', 'patient.hmo', 'bed.service.price'])
            ->findOrFail($admissionId);

        if ($admission->discharged) {
            throw new \InvalidArgumentException('Cannot bill a discharged admission.');
        }
        if (!$admission->bed_id) {
            throw new \InvalidArgumentException('Assign a bed before dropping today\'s bed bill.');
        }

        return DB::transaction(fn () => $this->billAdmissionForDate($admission, Carbon::today(), $actorId, true));
    }

    /**
     * Pause or resume daily auto-billing on a single admission with nurse accountability trail.
     */
    public function togglePause(int $admissionId, bool $paused, int $actorId, ?string $reason = null): AdmissionRequest
    {
        $admission = AdmissionRequest::findOrFail($admissionId);

        if ($admission->discharged) {
            throw new \InvalidArgumentException('Cannot modify auto-billing on a discharged admission.');
        }

        $admission->auto_bed_billing_paused = $paused;
        $admission->bed_billing_paused_at = $paused ? Carbon::now() : null;
        $admission->bed_billing_paused_by = $paused ? $actorId : null;
        $admission->bed_billing_pause_reason = $paused ? (trim((string) $reason) ?: 'Paused by nursing staff') : null;
        $admission->save();

        return $admission->fresh(['bed', 'bedBillingPausedBy']);
    }

    /**
     * Build live daily bed billing status, progress, next-drop countdown, and bed bill history
     * for both Sheet Mode and Tabbed Mode.
     */
    public function buildBedBillingStatus(
        Patient $patient,
        ?AdmissionRequest $admission = null,
        ?Collection $preloadedBills = null
    ): array {
        $global = $this->readGlobalBedConfig();
        $now = Carbon::now();
        $today = Carbon::today();
        $nextMidnight = Carbon::tomorrow()->startOfDay();
        $secondsToMidnight = max(0, $now->diffInSeconds($nextMidnight, false));

        if (!$admission) {
            return [
                'has_active_admission' => false,
                'admission_id' => null,
                'ward_name' => null,
                'bed_name' => null,
                'bed_service_id' => null,
                'bed_service_name' => null,
                'admit_date' => null,
                'admit_at_label' => null,
                'days_admitted' => 0,
                'days_billed' => 0,
                'unbilled_days' => 0,
                'progress_percent' => 0,
                'daily_rate_gross' => 0.0,
                'daily_rate_payable' => 0.0,
                'daily_rate_claims' => 0.0,
                'total_bed_gross' => 0.0,
                'total_bed_payable' => 0.0,
                'total_bed_claims' => 0.0,
                'total_bed_paid' => 0.0,
                'today_billed' => false,
                'today_bill_id' => null,
                'today_bill_payable' => 0.0,
                'today_bill_paid' => false,
                'global_enabled' => $global['enabled'],
                'is_paused' => false,
                'auto_billing_active' => false,
                'paused_at_label' => null,
                'paused_by_name' => null,
                'pause_reason' => null,
                'trigger_mode' => 'shared_hosting_pseudo_cron',
                'last_sweep_date' => $global['last_date'],
                'last_sweep_at_label' => $global['last_at'] ? Carbon::parse($global['last_at'])->format('d M Y, h:i a') : ($global['last_date'] ? Carbon::parse($global['last_date'])->format('d M Y') : 'Not yet run'),
                'server_now' => $now->toIso8601String(),
                'next_drop_at' => null,
                'next_drop_seconds' => 0,
                'next_drop_label' => 'Outpatient / no active bed admission',
                'status_code' => 'outpatient',
                'status_label' => 'Outpatient',
                'can_toggle_pause' => false,
                'can_bill_today' => false,
                'history' => [],
            ];
        }

        $admission->loadMissing(['bed.wardRelation', 'bed.service.price', 'bedBillingPausedBy']);
        $bed = $admission->bed;
        $serviceId = $admission->service_id ?: $bed?->service_id;
        $admitDate = Carbon::parse($admission->bed_assign_date ?? $admission->created_at)->startOfDay();
        $daysAdmitted = max(1, $admitDate->diffInDays($today) + 1);

        $bedCatIds = $this->bedCategoryIds();
        $bedServiceIds = $this->bedCategoryServiceIds($bedCatIds);
        $matchServiceIds = array_values(array_unique(array_filter(array_merge($serviceId ? [$serviceId] : [], $bedServiceIds))));

        $billRows = $preloadedBills ?? $this->loadAdmissionBillRows($patient, $admission, $admitDate);
        $bedBills = $billRows->filter(function (ProductOrServiceRequest $row) use ($admission, $matchServiceIds) {
            if (!$row->service_id) {
                return false;
            }
            if ((int) $row->admission_request_id === (int) $admission->id && in_array((int) $row->service_id, $matchServiceIds, true)) {
                return true;
            }

            return in_array((int) $row->service_id, $matchServiceIds, true);
        })->values();

        $daysBilled = (int) $bedBills->sum(fn ($b) => max(1, (int) round((float) ($b->qty ?? 1))));
        $totalGross = 0.0;
        $totalPayable = 0.0;
        $totalClaims = 0.0;
        $totalPaid = 0.0;
        $todayBill = null;
        $todayKey = $today->toDateString();

        $history = [];
        foreach ($bedBills->sortByDesc(fn ($b) => Carbon::parse($b->order_date ?? $b->created_at)->timestamp) as $b) {
            $qty = max(1, (float) ($b->qty ?? 1));
            $unitGross = (float) ($b->amount ?? 0);
            if ($unitGross <= 0) {
                $unitGross = (float) optional(optional($b->service)->price)->sale_price;
            }
            $rowGross = $unitGross * $qty;
            $rowPay = $b->effectivePayable();
            $rowClaims = (float) ($b->claims_amount ?? 0);
            $isPaid = (bool) $b->payment_id;

            $totalGross += $rowGross;
            $totalPayable += $rowPay;
            $totalClaims += $rowClaims;
            if ($isPaid) {
                $totalPaid += $rowPay;
            }

            $billStamp = Carbon::parse($b->order_date ?? $b->created_at);
            if ($billStamp->toDateString() === $todayKey && !$todayBill) {
                $todayBill = $b;
            }

            $history[] = [
                'bill_id' => $b->id,
                'date' => $billStamp->toDateString(),
                'date_label' => $billStamp->format('d M Y'),
                'created_at_label' => $billStamp->format('h:i a'),
                'bed_service_name' => $b->service?->service_name ?? 'Daily Bed Charge',
                'qty' => (int) round($qty),
                'gross' => round($rowGross, 2),
                'payable' => round($rowPay, 2),
                'claims' => round($rowClaims, 2),
                'is_paid' => $isPaid,
                'source' => (int) $b->staff_user_id === 1 ? 'Auto' : 'Staff',
            ];
        }

        $pricing = $serviceId
            ? $this->determineBedBillPrice($admission, $bed, (int) $serviceId)
            : ['gross_amount' => 0.0, 'payable_amount' => 0.0, 'claims_amount' => 0.0];

        $hasBed = (bool) $admission->bed_id;
        $isPaused = (bool) ($admission->auto_bed_billing_paused ?? false);
        $autoActive = $global['enabled'] && !$isPaused && !$admission->discharged && $hasBed;
        $todayBilled = $todayBill !== null;
        $unbilledDays = max(0, $daysAdmitted - $daysBilled);
        $progress = (int) min(100, round(($daysBilled / max(1, $daysAdmitted)) * 100));

        if (!$hasBed) {
            $statusCode = 'no_bed';
            $statusLabel = 'No Bed Assigned';
            $nextDropAt = null;
            $nextDropSec = 0;
            $nextDropLabel = 'Assign a ward bed to activate daily bed billing';
        } elseif (!$global['enabled']) {
            $statusCode = 'disabled_globally';
            $statusLabel = 'Auto-Billing Off (Hospital Config)';
            $nextDropAt = null;
            $nextDropSec = 0;
            $nextDropLabel = 'Disabled facility-wide in Hospital Configuration';
        } elseif ($isPaused) {
            $statusCode = 'paused';
            $statusLabel = 'Auto-Billing PAUSED';
            $nextDropAt = null;
            $nextDropSec = 0;
            $who = $admission->bedBillingPausedBy
                ? trim($admission->bedBillingPausedBy->surname . ' ' . $admission->bedBillingPausedBy->firstname)
                : 'Nurse';
            $reasonTxt = $admission->bed_billing_pause_reason ? ' (' . $admission->bed_billing_pause_reason . ')' : '';
            $nextDropLabel = 'Held by ' . $who . $reasonTxt . ' — resume anytime';
        } elseif ($todayBilled) {
            $statusCode = 'active_billed_today';
            $statusLabel = 'Auto-Billing ON · Today Billed';
            $nextDropAt = $nextMidnight->toIso8601String();
            $nextDropSec = $secondsToMidnight;
            $nextDropLabel = 'Next drop: ' . $nextMidnight->format('D, d M') . ' from 12:00 AM (first hospital visit after midnight)';
        } else {
            $statusCode = 'active_due_today';
            $statusLabel = 'Auto-Billing ON · Today Pending';
            $nextDropAt = $now->toIso8601String();
            $nextDropSec = 0;
            $nextDropLabel = 'Due today (admitted after today\'s sweep) — click Drop Today\'s Bill or auto-bills tomorrow 12:00 AM';
        }

        $wardName = optional($bed?->wardRelation)->name ?? ($bed?->ward ?? 'Ward');
        $bedServiceName = $serviceId ? (Service::withoutGlobalScope('active')->find($serviceId)?->service_name ?? $bed?->getBillingServiceName()) : $bed?->getBillingServiceName();

        return [
            'has_active_admission' => true,
            'admission_id' => $admission->id,
            'ward_name' => $wardName,
            'bed_name' => $bed?->name ?? 'Unassigned',
            'bed_service_id' => $serviceId ? (int) $serviceId : null,
            'bed_service_name' => $bedServiceName,
            'admit_date' => $admitDate->toDateString(),
            'admit_at_label' => $admitDate->format('d M Y'),
            'days_admitted' => $daysAdmitted,
            'days_billed' => $daysBilled,
            'unbilled_days' => $unbilledDays,
            'progress_percent' => $progress,
            'daily_rate_gross' => round($pricing['gross_amount'], 2),
            'daily_rate_payable' => round($pricing['payable_amount'], 2),
            'daily_rate_claims' => round($pricing['claims_amount'], 2),
            'total_bed_gross' => round($totalGross, 2),
            'total_bed_payable' => round($totalPayable, 2),
            'total_bed_claims' => round($totalClaims, 2),
            'total_bed_paid' => round($totalPaid, 2),
            'today_billed' => $todayBilled,
            'today_bill_id' => $todayBill?->id,
            'today_bill_payable' => $todayBill ? round($todayBill->effectivePayable(), 2) : 0.0,
            'today_bill_paid' => $todayBill ? (bool) $todayBill->payment_id : false,
            'global_enabled' => $global['enabled'],
            'is_paused' => $isPaused,
            'auto_billing_active' => $autoActive,
            'paused_at_label' => $admission->bed_billing_paused_at ? $admission->bed_billing_paused_at->format('d M Y, h:i a') : null,
            'paused_by_name' => $admission->bedBillingPausedBy
                ? trim($admission->bedBillingPausedBy->surname . ' ' . $admission->bedBillingPausedBy->firstname . ($admission->bedBillingPausedBy->othername ? ' ' . $admission->bedBillingPausedBy->othername : ''))
                : null,
            'pause_reason' => $admission->bed_billing_pause_reason,
            'trigger_mode' => 'shared_hosting_pseudo_cron',
            'last_sweep_date' => $global['last_date'],
            'last_sweep_at_label' => $global['last_at']
                ? Carbon::parse($global['last_at'])->format('d M Y, h:i a')
                : ($global['last_date'] ? Carbon::parse($global['last_date'])->format('d M Y') : 'Not yet run'),
            'server_now' => $now->toIso8601String(),
            'next_drop_at' => $nextDropAt,
            'next_drop_seconds' => $nextDropSec,
            'next_drop_label' => $nextDropLabel,
            'status_code' => $statusCode,
            'status_label' => $statusLabel,
            'can_toggle_pause' => $hasBed && !$admission->discharged,
            'can_bill_today' => $hasBed && !$admission->discharged && !$todayBilled && (bool) $serviceId,
            'history' => $history,
        ];
    }

    /**
     * Determine unit daily bed price (gross + HMO split).
     */
    public function determineBedBillPrice(AdmissionRequest $admission, ?Bed $bed, int $serviceId): array
    {
        $basePrice = (float) ($bed?->price ?? 0);
        if ($basePrice <= 0) {
            $basePrice = (float) (ServicePrice::where('service_id', $serviceId)->value('sale_price') ?? 0);
        }

        if ($admission->patient && !HmoHelper::isPrivateHmo($admission->patient->hmo_id)) {
            try {
                $hmoData = HmoHelper::applyHmoTariff(
                    $admission->patient_id,
                    null,
                    $serviceId
                );

                if ($hmoData && isset($hmoData['payable_amount'])) {
                    $payable = (float) $hmoData['payable_amount'];
                    $claims = (float) ($hmoData['claims_amount'] ?? 0);

                    return [
                        'gross_amount' => max($basePrice, $payable + $claims),
                        'payable_amount' => $payable,
                        'claims_amount' => $claims,
                        'coverage_mode' => $hmoData['coverage_mode'] ?? null,
                        'validation_status' => $hmoData['validation_status'] ?? null,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("Bed billing HMO tariff fallback for patient {$admission->patient_id}: " . $e->getMessage());
            }
        }

        return [
            'gross_amount' => $basePrice,
            'payable_amount' => $basePrice,
            'claims_amount' => 0.0,
            'coverage_mode' => null,
            'validation_status' => null,
        ];
    }

    private function loadAdmissionBillRows(Patient $patient, AdmissionRequest $admission, Carbon $admitDate): Collection
    {
        return ProductOrServiceRequest::with(['service.price', 'service.category', 'product.price'])
            ->where('user_id', $patient->user_id)
            ->where('is_bundle_item', false)
            ->where(function ($q) use ($admission, $admitDate) {
                $q->where('admission_request_id', $admission->id)
                    ->orWhereRaw('COALESCE(order_date, created_at) >= ?', [$admitDate->copy()->startOfDay()]);
            })
            ->orderByRaw('COALESCE(order_date, created_at) desc')
            ->get();
    }

    private function readGlobalBedConfig(): array
    {
        try {
            $cols = ['last_bed_billing_date'];
            if (Schema::hasColumn('application_status', 'auto_bed_billing_enabled')) {
                $cols[] = 'auto_bed_billing_enabled';
            }
            if (Schema::hasColumn('application_status', 'last_bed_billing_at')) {
                $cols[] = 'last_bed_billing_at';
            }

            $row = DB::table('application_status')->where('id', 1)->first($cols);

            return [
                'enabled' => $row && property_exists($row, 'auto_bed_billing_enabled')
                    ? (bool) $row->auto_bed_billing_enabled
                    : true,
                'last_date' => $row?->last_bed_billing_date,
                'last_at' => ($row && property_exists($row, 'last_bed_billing_at')) ? $row->last_bed_billing_at : null,
            ];
        } catch (\Throwable $e) {
            return ['enabled' => true, 'last_date' => null, 'last_at' => null];
        }
    }

    private function stampLastSweep(string $date): void
    {
        try {
            $updates = ['last_bed_billing_date' => $date];
            if (Schema::hasColumn('application_status', 'last_bed_billing_at')) {
                $updates['last_bed_billing_at'] = Carbon::now();
            }

            DB::table('application_status')->where('id', 1)->update($updates);
        } catch (\Throwable $e) {
            Log::warning('Could not update last_bed_billing_date: ' . $e->getMessage());
        }
    }

    private function bedCategoryIds(): array
    {
        $configured = (int) (appsettings('bed_service_category_id', 3) ?: 3);

        $ids = DB::table('service_categories')
            ->where(function ($q) use ($configured) {
                $q->where('id', $configured)
                    ->orWhere('category_name', 'like', '%bed%')
                    ->orWhere('category_name', 'like', '%admission%')
                    ->orWhere('category_name', 'like', '%ward%');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (!in_array($configured, $ids, true)) {
            $ids[] = $configured;
        }

        return $ids;
    }

    private function bedCategoryServiceIds(array $bedCategoryIds): array
    {
        if (empty($bedCategoryIds)) {
            return [];
        }

        return Service::withoutGlobalScope('active')
            ->whereIn('category_id', $bedCategoryIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
