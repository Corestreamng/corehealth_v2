<?php

namespace Tests\Feature\HR;

use App\Models\Accounting\JournalEntry;
use App\Models\HR\PayHead;
use App\Models\HR\PayrollBatch;
use App\Models\HR\StaffSalaryProfile;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\StaffBill;
use App\Models\StaffBillPayrollDeduction;
use App\Models\User;
use App\Services\PayrollService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Billing bills a staff member; Ops Audit approves; HR payroll deducts; paying the payroll settles.
 */
class StaffBillPayrollRecoveryTest extends TestCase
{
    protected User $admin;

    protected Staff $staff;

    protected int $month = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'SUPERADMIN', 'guard_name' => 'web']));
        $this->actingAs($this->admin);

        $user = User::factory()->create(['status' => 1]);
        $this->staff = Staff::firstOrCreate(['user_id' => $user->id], ['employment_status' => 'active', 'status' => 1]);
        StaffSalaryProfile::create([
            'staff_id' => $this->staff->id, 'basic_salary' => 200000, 'pay_frequency' => 'monthly',
            'effective_from' => now()->subYear()->toDateString(), 'is_active' => true, 'created_by' => $this->admin->id,
        ]);
        $this->assertNotNull(PayHead::where('code', 'STAFF_BILL_RECOVERY')->first(), 'migration adds the pay head');
    }

    protected function bill(float $amount, string $status = 'pending'): StaffBill
    {
        return StaffBill::create([
            'patient_id' => Patient::query()->value('id'),
            'staff_user_id' => $this->staff->user_id,
            'payment_id' => Payment::query()->value('id'),
            'total_amount' => $amount,
            'discount_amount' => 0,
            'outstanding_amount' => $amount,
            'status' => $status,
        ]);
    }

    protected function batch(): PayrollBatch
    {
        $service = app(PayrollService::class);
        $start = now()->addYears(8)->addMonths($this->month++)->startOfMonth();
        $batch = $service->createBatch([
            'name' => 'Test payroll ' . $start->format('M Y'),
            'pay_period_start' => $start, 'pay_period_end' => $start->copy()->endOfMonth(),
        ], $this->admin);
        $service->generateBatchItems($batch, [$this->staff->id]);

        return $batch->fresh();
    }

    public function test_audited_bills_are_deducted_and_settled_when_payroll_is_paid(): void
    {
        $first = $this->bill(30000);
        $second = $this->bill(50000);
        $unaudited = $this->bill(20000, 'pending_audit');

        $batch = $this->batch();
        $item = $batch->items()->first();
        $this->assertEquals(80000, (float) $item->details()->where('pay_head_name', 'Staff Bill Recovery')->sum('amount'));
        $this->assertEquals(120000, (float) $item->net_salary, '200,000 basic less 80,000 recovered');
        $this->assertEquals(0, StaffBillPayrollDeduction::where('staff_bill_id', $unaudited->id)->count(), 'unaudited bills are not deducted');

        // Accounts cannot take cash for what payroll already deducted
        $r = $this->postJson('/audit-workbench/settle-bills', [
            'staff_id' => $this->staff->user_id, 'bill_ids' => [$first->id], 'payment_method' => 'CASH', 'amount_paid' => 30000,
        ]);
        $r->assertStatus(422);
        $this->assertStringContainsString($batch->batch_number, $r->json('message'));

        $service = app(PayrollService::class);
        $service->submitBatch($batch, $this->admin);
        $service->approveBatch($batch->fresh(), $this->admin);
        $expense = JournalEntry::where('reference_type', PayrollBatch::class)->where('reference_id', $batch->id)->first();
        $this->assertNotNull($expense, 'salary expense is recognised');
        $this->assertEquals($expense->lines()->sum('debit'), $expense->lines()->sum('credit'));
        $this->assertEquals('pending', $first->fresh()->status, 'approval alone does not settle');

        $service->markBatchAsPaid($batch->fresh(), $this->admin, null, 'cash');

        $this->assertSame('paid', $first->fresh()->status);
        $settlement = JournalEntry::where('reference_type', Payment::class)->where('reference_id', $first->fresh()->settlement_payment_id)->first();
        $this->assertStringContainsString('Recovered from salary', $settlement->description, 'the entry names the staff member and bills');
        $this->assertStringContainsString('#' . $first->id, $settlement->description);
        $this->assertEquals(0, (float) $second->fresh()->outstanding_amount);
        $this->assertSame('pending_audit', $unaudited->fresh()->status);

        $payment = Payment::where('reference_no', 'PAYROLL-' . $batch->batch_number . '-' . $this->staff->user_id)->first();
        $this->assertNotNull($payment);
        $this->assertSame('PAYROLL_DEDUCTION', $payment->payment_method);
        $this->assertEquals(80000, (float) $payment->total);
        $lines = JournalEntry::find($payment->fresh()->journal_entry_id)->lines()->with('account')->get();
        $this->assertEquals(80000, (float) $lines->firstWhere('account.code', '2050')->debit, 'DR Salaries Payable');
        $this->assertEquals(80000, (float) $lines->firstWhere('account.code', '1130')->credit, 'CR Accounts Receivable - Staff');

        // Accounts approves the payroll expense: a record only, the payroll batch already posted the GL
        $expense = \App\Models\Expense::find($batch->fresh()->expense_id);
        $this->assertEquals(120000, (float) $expense->amount);
        $expense->update(['status' => \App\Models\Expense::STATUS_APPROVED]);
        $this->assertFalse(JournalEntry::where('reference_type', \App\Models\Expense::class)->where('reference_id', $expense->id)->exists(), 'salaries are not expensed twice');
    }

    public function test_recovery_is_capped_at_net_pay_and_the_rest_waits_for_the_next_payroll(): void
    {
        $bill = $this->bill(250000);

        $item = $this->batch()->items()->first();
        $this->assertEquals(0, (float) $item->net_salary);
        $this->assertEquals(200000, (float) StaffBillPayrollDeduction::where('staff_bill_id', $bill->id)->sum('amount'));

        $next = $this->batch()->items()->first();
        $this->assertEquals(50000, (float) $next->details()->where('pay_head_name', 'Staff Bill Recovery')->sum('amount'), 'only the 50,000 the first batch does not hold');
        $this->assertEquals(150000, (float) $next->net_salary);
    }

    public function test_create_batch_estimate_includes_audited_staff_bills_capped_at_net_pay(): void
    {
        $service = app(\App\Services\StaffBillPayrollRecovery::class);
        $row = [$this->staff->id => ['user_id' => $this->staff->user_id, 'net' => 200000]];
        $this->assertSame([], $service->estimateForStaff($row), 'no bills, nothing to recover');

        $this->bill(30000);
        $this->bill(5000, 'pending_audit');
        $this->assertEquals(30000, $service->estimateForStaff($row)[$this->staff->id], 'only the audited bill');

        $this->bill(250000);
        $this->assertEquals(200000, $service->estimateForStaff($row)[$this->staff->id], 'capped at net pay');

        $this->batch();
        $this->assertEquals(80000, $service->estimateForStaff($row)[$this->staff->id], 'an unpaid batch holds 200,000 of the 280,000, so 80,000 is left');

        $response = $this->getJson(route('hr.payroll.staff-summary'));
        $response->assertOk()->assertJsonStructure(['staff_bill_recovery', 'by_department' => [['staff_bill_recovery']]]);
    }

    public function test_rejecting_or_regenerating_a_batch_frees_the_bills(): void
    {
        $bill = $this->bill(40000);
        $service = app(PayrollService::class);

        $batch = $this->batch();
        $service->generateBatchItems($batch, [$this->staff->id]);
        $this->assertEquals(40000, (float) StaffBillPayrollDeduction::where('staff_bill_id', $bill->id)->where('status', 'reserved')->sum('amount'), 'regenerating does not double-deduct');

        $service->submitBatch($batch->fresh(), $this->admin);
        $service->rejectBatch($batch->fresh(), $this->admin, 'Wrong month');
        $this->assertEquals(0, StaffBillPayrollDeduction::where('staff_bill_id', $bill->id)->where('status', 'reserved')->count());

        $r = $this->postJson('/audit-workbench/settle-bills', [
            'staff_id' => $this->staff->user_id, 'bill_ids' => [$bill->id], 'payment_method' => 'CASH', 'amount_paid' => 40000,
        ]);
        $this->assertSame(200, $r->status(), substr($r->getContent(), 0, 300));
        $this->assertSame('paid', $bill->fresh()->status);
    }

    public function test_batch_can_skip_staff_bill_recovery(): void
    {
        $this->bill(30000);
        $service = app(PayrollService::class);
        $start = now()->addYears(9)->startOfMonth();
        $batch = $service->createBatch([
            'name' => 'No recovery', 'pay_period_start' => $start, 'pay_period_end' => $start->copy()->endOfMonth(),
            'recover_staff_bills' => false,
        ], $this->admin);
        $service->generateBatchItems($batch, [$this->staff->id]);

        $this->assertEquals(200000, (float) $batch->items()->first()->net_salary);
    }

    public function test_marking_a_staff_bill_audited_makes_it_a_receivable(): void
    {
        $bill = $this->bill(10000, 'pending_audit');
        $this->postJson(route('audit.audit.mark-audited'), ['model_type' => 'StaffBill', 'model_id' => $bill->id])->assertOk();
        $this->assertSame('pending', $bill->fresh()->status);
    }

    public function test_ops_audit_staff_receivables_lists_the_staff_bills_with_their_tick(): void
    {
        $bill = $this->bill(12500, 'pending_audit');
        $r = $this->getJson(route('audit.receivables-debtors.data', 'staff-receivables') . '?draw=1&start=0&length=500');
        $this->assertSame(200, $r->status(), substr($r->getContent(), 0, 300));
        $row = collect($r->json('data'))->first(fn ($d) => str_contains($d['item_details'], 'Staff bill #' . $bill->id));
        $this->assertNotNull($row, 'the staff bill is listed');
        $this->assertStringContainsString('Awaiting audit', $row['amount_formatted']);
        $this->assertStringContainsString('StaffBill', $row['action'], 'the tick stamps the bill itself');
    }

    public function test_every_ops_audit_stamp_path_releases_a_credit_bill(): void
    {
        // The Ops Audit screen's green tick (single stamp)
        $single = $this->bill(10000, 'pending_audit');
        $r = $this->postJson(route('audit.mark.stamp'), ['model_type' => 'StaffBill', 'model_id' => $single->id, 'zone_key' => 'receivables']);
        $this->assertSame(200, $r->status(), substr($r->getContent(), 0, 300));
        $this->assertSame('pending', $single->fresh()->status);
        $this->assertTrue((bool) $single->fresh()->is_audited);

        // Bulk stamp of the visible rows
        $a = $this->bill(5000, 'pending_audit');
        $b = $this->bill(7000, 'pending_audit');
        $r = $this->postJson(route('audit.mark.bulk-stamp'), ['model_type' => 'StaffBill', 'ids' => [$a->id, $b->id], 'zone_key' => 'receivables']);
        $this->assertSame(200, $r->status(), substr($r->getContent(), 0, 300));
        $this->assertSame(['pending', 'pending'], [$a->fresh()->status, $b->fresh()->status]);

        // A settled bill keeps its status when audited later
        $paid = $this->bill(3000, 'paid');
        $this->postJson(route('audit.mark.stamp'), ['model_type' => 'StaffBill', 'model_id' => $paid->id, 'zone_key' => 'receivables'])->assertOk();
        $this->assertSame('paid', $paid->fresh()->status);
    }

    public function test_hospital_config_decides_whether_credit_bills_wait_for_audit(): void
    {
        $config = \App\Models\ApplicationStatu::query()->first();

        $config->update(['credit_bills_require_audit' => true]);
        appsettings(null, true);
        $this->assertSame('pending_audit', StaffBill::initialStatus());

        $config->update(['credit_bills_require_audit' => false]);
        appsettings(null, true);
        $this->assertSame('pending', StaffBill::initialStatus());
    }
}
