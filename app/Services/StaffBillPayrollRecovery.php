<?php

namespace App\Services;

use App\Models\HR\PayHead;
use App\Models\HR\PayrollBatch;
use App\Models\HR\PayrollItem;
use App\Models\HR\PayrollItemDetail;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\StaffBill;
use App\Models\StaffBillPayrollDeduction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recovers staff bills from salary.
 *
 * Billing charges a patient's bill to a staff member (BILL_TO_STAFF: DR 1130 Accounts
 * Receivable - Staff). Once Ops Audit approves the bill (status "pending"), HR's payroll run
 * deducts what is still outstanding, up to the staff member's net pay, as the
 * "Staff Bill Recovery" pay head. The deduction sits in 2050 Salaries Payable (its liability
 * account) while the batch is approved; when the batch is marked paid the bills are settled
 * with a STAFF_BILL_SETTLEMENT payment by PAYROLL_DEDUCTION (DR 2050, CR 1130).
 */
class StaffBillPayrollRecovery
{
    public const PAY_HEAD_CODE = 'STAFF_BILL_RECOVERY';
    public const METHOD = 'PAYROLL_DEDUCTION';

    public function payHead(): ?PayHead
    {
        return PayHead::where('code', self::PAY_HEAD_CODE)->where('is_active', true)->first();
    }

    /**
     * Audited bills of a staff user with the amount still free to deduct (outstanding minus
     * what other unpaid payroll batches already reserved), oldest first.
     */
    public function recoverableBills(int $staffUserId): Collection
    {
        $bills = StaffBill::where('staff_user_id', $staffUserId)
            ->where('status', 'pending')
            ->where('outstanding_amount', '>', 0)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $reserved = StaffBillPayrollDeduction::whereIn('staff_bill_id', $bills->pluck('id'))
            ->where('status', StaffBillPayrollDeduction::STATUS_RESERVED)
            ->groupBy('staff_bill_id')
            ->selectRaw('staff_bill_id, SUM(amount) as total')
            ->pluck('total', 'staff_bill_id');

        return $bills->map(function (StaffBill $bill) use ($reserved) {
            $bill->recoverable = round(max(0, (float) $bill->outstanding_amount - (float) ($reserved[$bill->id] ?? 0)), 2);

            return $bill;
        })->filter(fn ($bill) => $bill->recoverable > 0)->values();
    }

    /**
     * Estimated recovery per staff member for the Create Payroll Batch preview: what is still recoverable on
     * their audited bills, capped at their net pay (the same cap generation applies). Keyed by staff id.
     *
     * @param  array<int, array{user_id: int|null, net: float}>  $staff  staff id => user id and net pay
     * @return array<int, float>
     */
    public function estimateForStaff(array $staff): array
    {
        $userIds = array_values(array_filter(array_column($staff, 'user_id')));
        if (empty($userIds)) {
            return [];
        }

        $bills = StaffBill::whereIn('staff_user_id', $userIds)
            ->where('status', 'pending')
            ->where('outstanding_amount', '>', 0)
            ->get(['id', 'staff_user_id', 'outstanding_amount']);
        if ($bills->isEmpty()) {
            return [];
        }

        $reserved = $this->reservedByBill($bills->pluck('id')->all());
        $byUser = [];
        foreach ($bills as $bill) {
            $left = max(0, (float) $bill->outstanding_amount - (float) ($reserved[$bill->id]['amount'] ?? 0));
            $byUser[$bill->staff_user_id] = ($byUser[$bill->staff_user_id] ?? 0) + $left;
        }

        $estimate = [];
        foreach ($staff as $staffId => $row) {
            $amount = min($byUser[$row['user_id']] ?? 0, max(0, (float) $row['net']));
            if ($amount > 0) {
                $estimate[$staffId] = round($amount, 2);
            }
        }

        return $estimate;
    }

    /**
     * Amount of each bill reserved by unpaid payroll batches, keyed by bill id.
     */
    public function reservedByBill(array $billIds): array
    {
        return StaffBillPayrollDeduction::whereIn('staff_bill_id', $billIds)
            ->where('status', StaffBillPayrollDeduction::STATUS_RESERVED)
            ->with('payrollBatch:id,batch_number,status')
            ->get()
            ->groupBy('staff_bill_id')
            ->map(fn ($rows) => [
                'amount' => round((float) $rows->sum('amount'), 2),
                'batches' => $rows->pluck('payrollBatch.batch_number')->filter()->unique()->values()->all(),
            ])
            ->all();
    }

    /**
     * Add the Staff Bill Recovery deduction to a payroll item. Returns the amount deducted.
     */
    public function deduct(PayrollItem $item, Staff $staff, float $netAvailable): float
    {
        if (!$staff->user_id || $netAvailable <= 0 || !($payHead = $this->payHead())) {
            return 0.0;
        }

        $remaining = round($netAvailable, 2);
        $total = 0.0;

        foreach ($this->recoverableBills($staff->user_id) as $bill) {
            if ($remaining <= 0) {
                break;
            }
            $amount = round(min($bill->recoverable, $remaining), 2);

            StaffBillPayrollDeduction::create([
                'staff_bill_id' => $bill->id,
                'staff_user_id' => $staff->user_id,
                'amount' => $amount,
                'status' => StaffBillPayrollDeduction::STATUS_RESERVED,
                'payroll_batch_id' => $item->payroll_batch_id,
                'payroll_item_id' => $item->id,
            ]);

            $remaining = round($remaining - $amount, 2);
            $total = round($total + $amount, 2);
        }

        if ($total > 0) {
            PayrollItemDetail::create([
                'payroll_item_id' => $item->id,
                'pay_head_id' => $payHead->id,
                'type' => PayHead::TYPE_DEDUCTION,
                'pay_head_name' => $payHead->name,
                'amount' => $total,
            ]);
        }

        return $total;
    }

    /**
     * Free the bills reserved by a batch (regenerated or rejected), or by some of its items.
     */
    public function release(?int $batchId = null, array $itemIds = []): int
    {
        $query = StaffBillPayrollDeduction::where('status', StaffBillPayrollDeduction::STATUS_RESERVED);
        if ($batchId) {
            $query->where('payroll_batch_id', $batchId);
        } elseif ($itemIds) {
            $query->whereIn('payroll_item_id', $itemIds);
        } else {
            return 0;
        }

        return $query->update(['status' => StaffBillPayrollDeduction::STATUS_RELEASED, 'updated_at' => now()]);
    }

    /**
     * The batch was paid: settle the reserved bills, one settlement payment per staff member.
     * Returns the settlement payments.
     */
    public function settle(PayrollBatch $batch, User $payer): Collection
    {
        $rows = StaffBillPayrollDeduction::where('payroll_batch_id', $batch->id)
            ->where('status', StaffBillPayrollDeduction::STATUS_RESERVED)
            ->orderBy('id')
            ->get();

        return $rows->groupBy('staff_user_id')->map(function (Collection $staffRows, $staffUserId) use ($batch, $payer) {
            return DB::transaction(function () use ($staffRows, $staffUserId, $batch, $payer) {
                $bills = StaffBill::whereIn('id', $staffRows->pluck('staff_bill_id'))->lockForUpdate()->get()->keyBy('id');

                // Never settle more than is still outstanding (a bill may have been paid in cash meanwhile)
                $allocations = [];
                foreach ($staffRows as $row) {
                    $bill = $bills[$row->staff_bill_id] ?? null;
                    $amount = $bill ? round(min((float) $row->amount, (float) $bill->outstanding_amount), 2) : 0;
                    $allocations[] = [$row, $bill, $amount];
                    if ($bill) {
                        $bill->outstanding_amount = round((float) $bill->outstanding_amount - $amount, 2);
                    }
                }
                $total = round(array_sum(array_column($allocations, 2)), 2);

                $payment = null;
                if ($total > 0) {
                    $payment = Payment::create([
                        'payment_type' => 'STAFF_BILL_SETTLEMENT',
                        'payment_method' => self::METHOD,
                        'total' => $total,
                        'total_discount' => 0,
                        'reference_no' => 'PAYROLL-' . $batch->batch_number . '-' . $staffUserId,
                        'status' => 'settled',
                        'user_id' => $payer->id,
                        'notes' => "Recovered from salary in payroll batch {$batch->batch_number} ({$batch->name})",
                    ]);
                }

                foreach ($allocations as [$row, $bill, $amount]) {
                    if ($bill && $amount > 0) {
                        $bill->status = $bill->outstanding_amount <= 0 ? 'paid' : 'pending';
                        $bill->settled_at = $bill->outstanding_amount <= 0 ? now() : $bill->settled_at;
                        $bill->settlement_payment_id = $payment->id;
                        $bill->save();

                        DB::table('staff_bill_payment_allocations')->insert([
                            'staff_bill_id' => $bill->id,
                            'payment_id' => $payment->id,
                            'amount_allocated' => $amount,
                            'discount_allocated' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $row->update([
                        'status' => StaffBillPayrollDeduction::STATUS_DEDUCTED,
                        'amount' => $amount,
                        'payment_id' => $payment?->id,
                        'deducted_at' => now(),
                    ]);
                }

                if ($payment) {
                    // Name the staff member and the bills on the entry (posted before the bills pointed at it)
                    $billIds = collect($allocations)->filter(fn ($x) => $x[1] && $x[2] > 0)->map(fn ($x) => '#' . $x[1]->id)->implode(', ');
                    \App\Support\Accounting\Narration::appendToPaymentJournal($payment->id, 'Recovered from salary: '
                        . \App\Support\Accounting\Narration::staff(\App\Models\User::find($staffUserId), $staffUserId)
                        . " | Payroll {$batch->batch_number} | Staff bill(s) {$billIds}");
                }

                return $payment;
            });
        })->filter()->values();
    }
}
