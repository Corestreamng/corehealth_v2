<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff bills (patient bills charged to a staff member) can be recovered from salary.
 *
 * Billing bills the staff member (BILL_TO_STAFF); after Ops Audit approves the bill, HR's
 * payroll run deducts it as the "Staff Bill Recovery" pay head. Each row reserves part of one
 * bill for one payroll item. The deduction stays in 2050 Salaries Payable until the batch is
 * marked paid; then the bill is settled (DR 2050 Salaries Payable, CR 1130 Accounts Receivable - Staff).
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('staff_bill_payroll_deductions')) {
            Schema::create('staff_bill_payroll_deductions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('staff_bill_id')->index();
                $table->unsignedBigInteger('staff_user_id')->index();
                $table->decimal('amount', 15, 2);
                $table->string('status', 20)->default('reserved')->index(); // reserved, deducted, released
                $table->unsignedBigInteger('payroll_batch_id')->index();
                $table->unsignedBigInteger('payroll_item_id')->nullable()->index();
                $table->unsignedBigInteger('payment_id')->nullable()->index();
                $table->timestamp('deducted_at')->nullable();
                $table->timestamps();
            });
        }

        // Hospital Config: bills charged to staff or organisations wait for Ops Audit (on, default)
        // or become receivables at once (off)
        if (!Schema::hasColumn('application_status', 'credit_bills_require_audit')) {
            Schema::table('application_status', function (Blueprint $table) {
                $table->boolean('credit_bills_require_audit')->nullable()->default(1);
            });
        }

        if (Schema::hasTable('payroll_batches') && !Schema::hasColumn('payroll_batches', 'recover_staff_bills')) {
            Schema::table('payroll_batches', function (Blueprint $table) {
                $table->boolean('recover_staff_bills')->nullable()->default(true)->after('days_worked');
            });
        }

        if (Schema::hasTable('pay_heads') && !DB::table('pay_heads')->where('code', 'STAFF_BILL_RECOVERY')->exists()) {
            DB::table('pay_heads')->insert([
                'name' => 'Staff Bill Recovery',
                'code' => 'STAFF_BILL_RECOVERY',
                'description' => 'Audited hospital bills charged to the staff member, recovered from salary. Added by payroll automatically; not part of salary profiles.',
                'type' => 'deduction',
                'calculation_type' => 'fixed',
                'default_value' => 0,
                'is_taxable' => 0,
                'is_mandatory' => 0,
                'is_active' => 1,
                'liability_account_id' => DB::table('accounts')->where('code', '2050')->value('id'),
                'sort_order' => 99,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_bill_payroll_deductions');
        if (Schema::hasColumn('payroll_batches', 'recover_staff_bills')) {
            Schema::table('payroll_batches', fn (Blueprint $table) => $table->dropColumn('recover_staff_bills'));
        }
        DB::table('pay_heads')->where('code', 'STAFF_BILL_RECOVERY')->delete();
        if (Schema::hasColumn('application_status', 'credit_bills_require_audit')) {
            Schema::table('application_status', fn (Blueprint $table) => $table->dropColumn('credit_bills_require_audit'));
        }
    }
};
