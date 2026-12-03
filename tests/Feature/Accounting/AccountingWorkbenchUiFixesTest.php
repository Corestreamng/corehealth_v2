<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountClass;
use App\Models\Accounting\AccountingPeriod;
use App\Models\Accounting\BankReconciliation;
use App\Models\Accounting\CashFlowForecast;
use App\Models\Accounting\CostCenter;
use App\Models\Accounting\CostCenterBudget;
use App\Models\Accounting\CreditNote;
use App\Models\Accounting\FiscalYear;
use App\Models\Bank;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountingWorkbenchUiFixesTest extends TestCase
{
    protected function actingAsSuperAdmin(): User
    {
        $user = User::whereHas('roles', fn ($q) => $q->where('name', 'SUPERADMIN'))->first()
            ?? User::factory()->create(['status' => 1, 'is_admin' => 1]);

        if (!$user->hasRole('SUPERADMIN')) {
            $role = Role::where('name', 'SUPERADMIN')->where('guard_name', 'web')->first();
            if ($role) {
                $user->assignRole($role);
            }
        }

        $this->actingAs($user);

        return $user;
    }

    public function test_cost_center_budgets_allocations_and_exports_work(): void
    {
        $this->actingAsSuperAdmin();

        $this->assertTrue(Schema::hasTable('cost_allocations'));

        $costCenter = CostCenter::create([
            'code' => 'CCT' . mt_rand(1000, 9999),
            'name' => 'Test Cost Center',
            'center_type' => CostCenter::TYPE_COST,
            'hierarchy_level' => 1,
            'is_active' => true,
        ]);

        $fiscalYear = FiscalYear::first() ?? FiscalYear::create([
            'year_name' => 'FY ' . date('Y'),
            'start_date' => date('Y') . '-01-01',
            'end_date' => date('Y') . '-12-31',
            'status' => FiscalYear::STATUS_OPEN,
        ]);

        $accounts = Account::whereHas('accountGroup')->limit(2)->get();
        $this->assertGreaterThanOrEqual(1, $accounts->count());

        CostCenterBudget::create([
            'cost_center_id' => $costCenter->id,
            'fiscal_year_id' => $fiscalYear->id,
            'account_id' => $accounts->first()->id,
            'year' => (int) date('Y'),
            'budgeted_amount' => 100000,
        ]);

        if ($accounts->count() > 1) {
            CostCenterBudget::create([
                'cost_center_id' => $costCenter->id,
                'fiscal_year_id' => $fiscalYear->id,
                'account_id' => $accounts->last()->id,
                'year' => (int) date('Y') - 1,
                'budgeted_amount' => 90000,
            ]);
        }

        $this->get(route('accounting.cost-centers.budgets', $costCenter))
            ->assertStatus(200)
            ->assertViewHas('budgetActuals');

        $this->get(route('accounting.cost-centers.allocations.index'))
            ->assertStatus(200);

        $this->get(route('accounting.cost-centers.export.pdf', ['center_type' => 'cost']))
            ->assertStatus(200);

        $this->get(route('accounting.cost-centers.export.excel', ['center_type' => 'cost']))
            ->assertStatus(200);
    }

    public function test_opening_balances_and_chart_of_accounts_groups_and_api_work(): void
    {
        $this->actingAsSuperAdmin();

        $this->get(route('accounting.opening-balances.index'))
            ->assertStatus(200);

        $this->get(route('accounting.chart-of-accounts.groups.create'))
            ->assertStatus(200);

        $accountClass = AccountClass::first();
        $this->assertNotNull($accountClass);

        $groupCode = 'G' . substr((string) time(), -6);
        $response = $this->post(route('accounting.chart-of-accounts.groups.store'), [
            'account_class_id' => $accountClass->id,
            'group_code' => $groupCode,
            'name' => 'Test Group ' . $groupCode,
            'description' => 'Regression test group',
        ]);

        $response->assertRedirect(route('accounting.chart-of-accounts.index'));
        $this->assertDatabaseHas('account_groups', ['code' => $groupCode]);

        $this->getJson(route('accounting.chart-of-accounts.api.accounts', ['q' => 'a']))
            ->assertStatus(200);
    }

    public function test_kpi_configure_save_and_history_render(): void
    {
        $this->actingAsSuperAdmin();

        $kpiId = DB::table('financial_kpis')->where('is_active', true)->value('id');
        if (!$kpiId) {
            $kpiId = DB::table('financial_kpis')->insertGetId([
                'kpi_code' => 'TEST_KPI_' . uniqid(),
                'kpi_name' => 'Test KPI',
                'category' => 'liquidity',
                'calculation_formula' => '1',
                'unit' => 'ratio',
                'frequency' => 'monthly',
                'display_order' => 1,
                'show_on_dashboard' => true,
                'is_active' => true,
                'chart_type' => 'gauge',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->get(route('accounting.kpi.configure'))
            ->assertStatus(200)
            ->assertViewHas('kpisByCategory');

        $this->postJson(route('accounting.kpi.configure.save'), [
            'kpis' => [
                $kpiId => [
                    'show_on_dashboard' => '1',
                    'display_order' => 2,
                    'chart_type' => 'bar',
                ],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $historyResponse = $this->get(route('accounting.kpi.history', $kpiId));
        $historyResponse->assertStatus(200);
        $historyResponse->assertSee(route('accounting.kpi.calculate.single', $kpiId), false);
    }

    public function test_bank_reconciliation_show_uses_valid_export_pdf_route(): void
    {
        $user = $this->actingAsSuperAdmin();

        $bank = Bank::first();
        $account = Account::first();
        $period = AccountingPeriod::first();

        if ($bank && $account && $period) {
            $recon = BankReconciliation::create([
                'bank_id' => $bank->id,
                'account_id' => $account->id,
                'fiscal_period_id' => $period->id,
                'reconciliation_number' => 'RECON-TEST-' . uniqid(),
                'statement_date' => now()->toDateString(),
                'statement_period_from' => now()->startOfMonth()->toDateString(),
                'statement_period_to' => now()->toDateString(),
                'statement_opening_balance' => 0,
                'statement_closing_balance' => 0,
                'gl_opening_balance' => 0,
                'gl_closing_balance' => 0,
                'variance' => 0,
                'status' => BankReconciliation::STATUS_DRAFT,
                'prepared_by' => $user->id,
            ]);

            $this->get(route('accounting.bank-reconciliation.show', $recon))
                ->assertStatus(200)
                ->assertSee(route('accounting.bank-reconciliation.export.pdf', $recon), false);
        } else {
            $this->assertTrue(true);
        }
    }

    public function test_patient_deposits_export_search_and_credit_notes_flows_work(): void
    {
        $user = $this->actingAsSuperAdmin();

        $this->get(route('accounting.patient-deposits.export'))
            ->assertStatus(200);

        $this->get(route('accounting.patient-deposits.export', ['format' => 'pdf']))
            ->assertStatus(200);

        $this->getJson(route('accounting.patient-deposits.search-patients', ['q' => 'a']))
            ->assertStatus(200)
            ->assertExactJson(['results' => []]);

        $patient = Patient::first();
        if ($patient) {
            $payment = Payment::where('patient_id', $patient->id)->whereNull('voided_at')->first()
                ?? Payment::create([
                    'patient_id' => $patient->id,
                    'reference_no' => 'PAY' . mt_rand(10000, 99999),
                    'total' => 5000,
                    'payment_type' => 'receipt',
                    'payment_method' => 'cash',
                    'user_id' => $user->id,
                ]);

            $creditNote = CreditNote::create([
                'credit_note_number' => 'CNT-' . mt_rand(100000, 999999),
                'patient_id' => $patient->id,
                'original_payment_id' => $payment->id,
                'amount' => 1500,
                'reason' => 'Regression test credit note',
                'refund_method' => CreditNote::REFUND_CASH,
                'status' => CreditNote::STATUS_DRAFT,
                'created_by' => $user->id,
            ]);

            $creditNote->update([
                'status' => CreditNote::STATUS_VOID,
                'voided_by' => $user->id,
                'voided_at' => now(),
                'void_reason' => 'Test void observer',
            ]);

            $this->get(route('accounting.credit-notes.print', $creditNote->id))
                ->assertStatus(200)
                ->assertSee($creditNote->credit_note_number);

            $paymentsResponse = $this->getJson(route('accounting.credit-notes.api.patient-payments', $patient->id));
            $paymentsResponse->assertStatus(200);
            $paymentsPayload = $paymentsResponse->json();
            $this->assertNotEmpty($paymentsPayload);
            $this->assertArrayHasKey('receipt_number', $paymentsPayload[0]);
            $this->assertArrayHasKey('payment_date', $paymentsPayload[0]);
            $this->assertArrayHasKey('payment_method', $paymentsPayload[0]);
            $this->assertArrayHasKey('amount', $paymentsPayload[0]);
        }

        $this->get(route('accounting.credit-notes.create'))
            ->assertStatus(200)
            ->assertSee(route('accounting.patient-deposits.search-patients'), false);
    }

    public function test_accounts_role_can_access_banks_routes(): void
    {
        $role = Role::where('name', 'ACCOUNTS')->where('guard_name', 'web')->first();
        $this->assertNotNull($role);

        $accountsUser = User::factory()->create(['status' => 1, 'is_admin' => 0]);
        $accountsUser->assignRole($role);
        $this->actingAs($accountsUser);

        $this->get(route('banks.index'))->assertStatus(200);
        $this->getJson(route('banks.list'))->assertStatus(200);
    }

    public function test_fiscal_year_set_active_cash_flow_forecast_and_dropdowns(): void
    {
        $user = $this->actingAsSuperAdmin();

        $fiscalYear = FiscalYear::create([
            'year_name' => 'FY-TEST-' . uniqid(),
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'status' => FiscalYear::STATUS_CLOSING,
        ]);

        $this->postJson(route('accounting.fiscal-years.set-active', $fiscalYear->id))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertSame(FiscalYear::STATUS_OPEN, $fiscalYear->fresh()->status);

        CashFlowForecast::create([
            'fiscal_year_id' => $fiscalYear->id,
            'forecast_name' => 'Searchable Forecast ' . uniqid(),
            'forecast_type' => CashFlowForecast::TYPE_MONTHLY,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'scenario' => CashFlowForecast::SCENARIO_BASE,
            'status' => CashFlowForecast::STATUS_ACTIVE,
            'created_by' => $user->id,
        ]);

        $this->getJson(route('accounting.cash-flow-forecast.datatable', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'Searchable'],
            'order' => [['column' => 1, 'dir' => 'asc']],
        ]))->assertStatus(200)->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->get(route('accounting.fixed-assets.create'))->assertStatus(200);
        $this->get(route('accounting.capex.create'))->assertStatus(200);
    }
}
