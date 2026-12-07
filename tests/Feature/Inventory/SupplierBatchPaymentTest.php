<?php

namespace Tests\Feature\Inventory;

use App\Models\Accounting\JournalEntry;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockBatchPayment;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A credit batch received without a purchase order is tracked as a payable and paid from Aged Payables.
 */
class SupplierBatchPaymentTest extends TestCase
{
    protected User $accounts;

    protected StockBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $this->accounts->assignRole(Role::firstOrCreate(['name' => 'ACCOUNTS', 'guard_name' => 'web']));
        $this->actingAs($this->accounts);

        $this->batch = app(StockService::class)->createBatch([
            'product_id' => Product::query()->value('id'),
            'store_id' => Store::query()->value('id'),
            'supplier_id' => Supplier::query()->value('id'),
            'qty' => 200,
            'cost_price' => 150,
            'batch_number' => 'TEST-CRB-' . uniqid(),
            'source' => StockBatch::SOURCE_MANUAL,
            'acquisition_type' => StockBatch::ACQUISITION_CREDIT,
        ]);
        $this->assertNotNull($this->batch->fresh()->journal_entry_id, 'the intake posted DR inventory / CR supplier payable');
    }

    public function test_credit_batch_is_listed_and_paid_in_parts(): void
    {
        $row = collect($this->getJson(route('accounting.reports.batch-payables'))->assertOk()->json('data'))->firstWhere('batch_id', $this->batch->id);
        $this->assertEquals(30000, $row['balance'], '200 × ₦150');

        $bank = \App\Models\Bank::query()->first();
        $r = $this->postJson(route('accounting.reports.batch-payables.pay', $this->batch->id), [
            'amount' => 20000, 'payment_method' => $bank ? 'bank_transfer' : 'cash', 'bank_id' => $bank?->id, 'reference_number' => 'TRF-001',
        ]);
        $r->assertOk();
        $this->assertEquals(10000, $r->json('balance'));

        $payment = StockBatchPayment::find($r->json('payment_id'));
        $lines = JournalEntry::find($payment->journal_entry_id)->lines()->with('account')->get();
        $this->assertEquals(20000, (float) $lines->sum('debit'));
        $this->assertEquals(20000, (float) $lines->sum('credit'));
        $this->assertSame('2100', $lines->firstWhere('debit', '>', 0)->account->code, 'DR Accounts Payable');
        $this->assertNotNull($lines->firstWhere('debit', '>', 0)->sub_account_id, 'on the supplier sub-account');

        // More than the balance is refused
        $this->postJson(route('accounting.reports.batch-payables.pay', $this->batch->id), ['amount' => 10000.01, 'payment_method' => 'cash'])->assertStatus(422);

        $this->postJson(route('accounting.reports.batch-payables.pay', $this->batch->id), ['amount' => 10000, 'payment_method' => 'cash'])->assertOk();
        $ids = collect($this->getJson(route('accounting.reports.batch-payables'))->json('data'))->pluck('batch_id');
        $this->assertNotContains($this->batch->id, $ids, 'a paid batch leaves the list');

        // A paid batch can no longer be voided
        $this->expectException(\Exception::class);
        app(StockService::class)->voidBatch($this->batch->id, 'test', $this->accounts->id);
    }

    public function test_aged_payables_report_carries_credit_batches(): void
    {
        $report = app(\App\Services\Accounting\ReportService::class)->getAgedPayables(now()->toDateString());
        $this->assertContains($this->batch->id, array_column($report['categories']['batch_payables']['details'], 'batch_id'));

        $this->get(route('accounting.reports.aged-payables'))->assertOk()->assertSee('Credit Batches')->assertSee($this->batch->batch_number);
    }

    public function test_cash_and_store_roles_cannot_pay(): void
    {
        $store = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $store->assignRole(Role::firstOrCreate(['name' => 'STORE', 'guard_name' => 'web']));
        $this->actingAs($store)->postJson(route('accounting.reports.batch-payables.pay', $this->batch->id), ['amount' => 100, 'payment_method' => 'cash'])->assertForbidden();
    }

    public function test_a_transfer_between_inventory_accounts_moves_the_value(): void
    {
        $pharmacy = Store::where('distribution_role', 'pharmacy_hub')->first();
        $ward = Store::where('distribution_role', 'ward')->first();
        $req = \App\Models\StoreRequisition::create([
            'requisition_number' => 'TEST-REQ-' . uniqid(), 'from_store_id' => $pharmacy->id, 'to_store_id' => $ward->id,
            'requested_by' => $this->accounts->id, 'status' => 'fulfilled',
        ]);
        $batch = app(StockService::class)->createBatch([
            'product_id' => Product::query()->value('id'), 'store_id' => $ward->id, 'qty' => 200, 'cost_price' => 4,
            'batch_number' => 'TEST-TRF-' . uniqid(), 'source' => StockBatch::SOURCE_TRANSFER_IN, 'source_requisition_id' => $req->id,
        ]);

        $lines = JournalEntry::find($batch->fresh()->journal_entry_id)->lines()->with('account')->get();
        $this->assertEquals(800, (float) $lines->firstWhere('account.code', '1310')->debit, 'DR ward inventory (supplies)');
        $this->assertEquals(800, (float) $lines->firstWhere('account.code', '1300')->credit, 'CR pharmacy inventory');
    }

    public function test_a_tally_line_shows_its_batch_document_and_ledger(): void
    {
        $ward = Store::where('distribution_role', 'ward')->first();
        $batch = app(StockService::class)->createBatch([
            'product_id' => Product::query()->value('id'), 'store_id' => $ward->id, 'qty' => 20, 'cost_price' => 50,
            'batch_number' => 'TEST-DET-' . uniqid(),
        ]);
        $util = \App\Models\StockUtilization::create([
            'product_id' => $batch->product_id, 'store_id' => $ward->id, 'qty' => 3, 'reason' => 'Dressing round',
            'utilization_type' => 'internal', 'is_billed' => false, 'created_by' => $this->accounts->id,
        ]);
        $tx = app(StockService::class)->dispenseFromBatch($batch->id, 3, \App\Models\StockUtilization::class, $util->id, 'Departmental use');

        $storeKeeper = User::factory()->create(['status' => 1]);
        $storeKeeper->assignRole('STORE');
        $res = $this->actingAs($storeKeeper)->getJson(route('inventory.store-workbench.tally-card.transaction', $tx->id));
        $res->assertOk();
        $d = $res->json('details');
        $this->assertSame(150.0, (float) $d['movement']['value'], '3 × ₦50');
        $this->assertSame('Departmental use', $d['reference']['kind']);
        $this->assertSame('Dressing round', $d['reference']['fields']['Reason']);
        $this->assertSame($batch->batch_number, $d['batch']['number']);
        $this->assertCount(1, $d['journals']);
        $this->assertEquals(150.0, collect($d['journals'][0]['lines'])->sum('debit'));
        $this->assertFalse($d['audit']['audited']);
    }
}
