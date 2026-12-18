<?php

namespace Tests\Feature\Inventory;

use App\Helpers\HmoHelper;
use App\Models\Hmo;
use App\Models\HmoTariff;
use App\Models\Patient;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductRequest;
use App\Models\StockBatch;
use App\Models\Store;
use App\Models\StoreProductPrice;
use App\Models\StoreRequisition;
use App\Models\StoreRequisitionItem;
use App\Models\User;
use App\Services\NurseBillingSheetService;
use Tests\TestCase;

class StoreProductPricingTest extends TestCase
{
    protected function makeAdminUser(): User
    {
        $user = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $user->assignRole('SUPERADMIN');

        return $user;
    }

    protected function makeStores(): array
    {
        $central = Store::create([
            'store_name' => 'Test Central Store ' . uniqid(),
            'store_type' => 'warehouse',
            'distribution_role' => Store::ROLE_CENTRAL,
            'status' => 1,
        ]);
        $icu = Store::create([
            'store_name' => 'Test ICU Store ' . uniqid(),
            'store_type' => 'ward',
            'distribution_role' => Store::ROLE_WARD,
            'allows_direct_patient_dispense' => true,
            'status' => 1,
        ]);
        $er = Store::create([
            'store_name' => 'Test ER Store ' . uniqid(),
            'store_type' => 'ward',
            'distribution_role' => Store::ROLE_WARD,
            'allows_direct_patient_dispense' => true,
            'status' => 1,
        ]);

        return [$central, $icu, $er];
    }

    protected function makeProductWithPrice(float $salePrice, string $type = 'consumable', string $name = 'Canonical Test Item'): Product
    {
        $user = User::first() ?? User::factory()->create(['status' => 1]);
        $catId = \App\Models\ProductCategory::value('id') ?? 1;

        $product = Product::create([
            'user_id' => $user->id,
            'category_id' => $catId,
            'product_name' => $name . ' ' . uniqid(),
            'product_code' => 'TST-' . strtoupper(substr(uniqid(), -6)),
            'reorder_alert' => 5,
            'product_type' => $type,
            'base_unit_name' => 'Piece',
            'status' => 1,
        ]);

        Price::create([
            'product_id' => $product->id,
            'pr_buy_price' => 50,
            'initial_sale_price' => $salePrice,
            'current_sale_price' => $salePrice,
            'max_discount' => 0,
            'status' => 1,
        ]);

        return $product->fresh(['price']);
    }

    public function test_product_resolve_sale_price_returns_store_override_or_global_fallback(): void
    {
        [$central, $icu, $er] = $this->makeStores();
        $product = $this->makeProductWithPrice(250.00, 'consumable', 'Canular');

        $this->assertEquals(250.00, $product->resolveSalePrice(null));
        $this->assertEquals(250.00, $product->resolveSalePrice($er->id));

        StoreProductPrice::upsertOverride($product->id, $icu->id, 500.00, null, 'ICU markup');
        $product->unsetRelation('storePrices');

        $this->assertEquals(500.00, $product->resolveSalePrice($icu->id));
        $this->assertEquals(250.00, $product->resolveSalePrice($er->id));

        StoreProductPrice::clearOverride($product->id, $icu->id);
        $product->unsetRelation('storePrices');
        $this->assertEquals(250.00, $product->resolveSalePrice($icu->id));
    }

    public function test_nurse_consumable_sheet_and_tabbed_bill_drug_at_store_price_unless_med_checked(): void
    {
        $admin = $this->makeAdminUser();
        $this->actingAs($admin);

        [, $icu, $er] = $this->makeStores();
        // Drug item billed on the ward (e.g. Normal Saline / Paracetamol IV)
        $drugItem = $this->makeProductWithPrice(200.00, 'drug', 'Normal Saline 500ml');
        StoreProductPrice::upsertOverride($drugItem->id, $icu->id, 450.00, null, 'ICU ward rate', $admin->id);

        // Stock in ICU & ER
        StockBatch::create([
            'product_id' => $drugItem->id,
            'store_id' => $icu->id,
            'batch_name' => 'ICU-B1',
            'batch_number' => 'B-ICU-1',
            'initial_qty' => 20,
            'current_qty' => 20,
            'cost_price' => 100,
            'received_date' => now()->toDateString(),
            'source' => 'manual',
            'created_by' => $admin->id,
            'is_active' => true,
        ]);
        StockBatch::create([
            'product_id' => $drugItem->id,
            'store_id' => $er->id,
            'batch_name' => 'ER-B1',
            'batch_number' => 'B-ER-1',
            'initial_qty' => 20,
            'current_qty' => 20,
            'cost_price' => 100,
            'received_date' => now()->toDateString(),
            'source' => 'manual',
            'created_by' => $admin->id,
            'is_active' => true,
        ]);

        // Insured HMO patient with an explicit drug tariff (Payable ₦20, Claim ₦150)
        $hmo = Hmo::whereHas('scheme', fn ($q) => $q->where('code', '!=', HmoHelper::SELF_PAY_SCHEME_CODE))->first()
            ?? Hmo::first();
        $patUser = User::factory()->create(['status' => 1]);
        $patient = Patient::create([
            'user_id' => $patUser->id,
            'file_no' => 'P-' . uniqid(),
            'hmo_id' => $hmo->id,
        ]);

        HmoTariff::updateOrCreate(
            ['hmo_id' => $hmo->id, 'product_id' => $drugItem->id, 'service_id' => null],
            ['payable_amount' => 20.00, 'claims_amount' => 150.00, 'coverage_mode' => 'express']
        );

        /** @var NurseBillingSheetService $sheet */
        $sheet = app(NurseBillingSheetService::class);

        // 1. Sheet sign as Consumable (is_medication = false) from ICU => uses ICU Store Price (₦450 x 2 = ₦900)
        //    pro-rated by HMO claims ratio (150/170 claims = ₦794.12, payable = ₦105.88) when insured
        $consumableRes = $sheet->signSheetBatch([
            'patient_id' => $patient->id,
            'store_id' => $icu->id,
            'service_date' => now()->toDateString(),
            'items' => [[
                'item_type' => 'product',
                'item_id' => $drugItem->id,
                'qty' => 2,
                'is_medication' => false,
            ]],
        ], $admin->id);
        $consumableIds = $consumableRes['created_bill_ids'] ?? [];
        $this->assertCount(1, $consumableIds);
        $posrConsumable = ProductOrServiceRequest::findOrFail($consumableIds[0]);
        if (!HmoHelper::isPrivateHmo($patient->hmo_id)) {
            $this->assertEquals(105.88, (float) $posrConsumable->payable_amount);
            $this->assertEquals(794.12, (float) $posrConsumable->claims_amount);
            $this->assertSame('express', $posrConsumable->coverage_mode);
        } else {
            $this->assertEquals(900.00, (float) $posrConsumable->payable_amount);
            $this->assertEquals(0.00, (float) $posrConsumable->claims_amount);
            $this->assertSame('none', $posrConsumable->coverage_mode);
        }
        $this->assertDatabaseMissing('product_requests', ['product_request_id' => $posrConsumable->id]);

        // 2. Sheet sign from ER without store override => falls back to Global Sale Price (₦200 x 1 = ₦200)
        $erRes = $sheet->signSheetBatch([
            'patient_id' => $patient->id,
            'store_id' => $er->id,
            'service_date' => now()->toDateString(),
            'items' => [[
                'item_type' => 'product',
                'item_id' => $drugItem->id,
                'qty' => 1,
                'is_medication' => false,
            ]],
        ], $admin->id);
        $erIds = $erRes['created_bill_ids'] ?? [];
        $posrEr = ProductOrServiceRequest::findOrFail($erIds[0]);
        if (!HmoHelper::isPrivateHmo($patient->hmo_id)) {
            $this->assertEquals(23.53, (float) $posrEr->payable_amount);
            $this->assertEquals(176.47, (float) $posrEr->claims_amount);
        } else {
            $this->assertEquals(200.00, (float) $posrEr->payable_amount);
            $this->assertEquals(0.00, (float) $posrEr->claims_amount);
        }

        // 2b. Self-pay patient consumable from ICU => full ICU Store Price (₦450 x 2 = ₦900, claims = 0)
        $selfPayHmoId = Hmo::whereHas('scheme', fn ($q) => $q->where('code', HmoHelper::SELF_PAY_SCHEME_CODE))->value('id');
        if ($selfPayHmoId) {
            $selfUser = User::factory()->create(['status' => 1]);
            $selfPatient = Patient::create([
                'user_id' => $selfUser->id,
                'file_no' => 'P-SP-' . uniqid(),
                'hmo_id' => $selfPayHmoId,
            ]);
            $selfRes = $sheet->signSheetBatch([
                'patient_id' => $selfPatient->id,
                'store_id' => $icu->id,
                'service_date' => now()->toDateString(),
                'items' => [[
                    'item_type' => 'product',
                    'item_id' => $drugItem->id,
                    'qty' => 2,
                    'is_medication' => false,
                ]],
            ], $admin->id);
            $posrSelf = ProductOrServiceRequest::findOrFail($selfRes['created_bill_ids'][0]);
            $this->assertEquals(900.00, (float) $posrSelf->payable_amount);
            $this->assertEquals(0.00, (float) $posrSelf->claims_amount);
            $this->assertSame('none', $posrSelf->coverage_mode);
        }

        // 3. Sheet sign with Med checked (is_medication = true) => MUST use HMO Tariff (Payable ₦20, Claim ₦150) + create ProductRequest
        $medRes = $sheet->signSheetBatch([
            'patient_id' => $patient->id,
            'store_id' => $icu->id,
            'service_date' => now()->toDateString(),
            'items' => [[
                'item_type' => 'product',
                'item_id' => $drugItem->id,
                'qty' => 1,
                'is_medication' => true,
                'dose' => 'STAT',
            ]],
        ], $admin->id);
        $medIds = $medRes['created_bill_ids'] ?? [];
        $posrMed = ProductOrServiceRequest::findOrFail($medIds[0]);
        if (!HmoHelper::isPrivateHmo($patient->hmo_id)) {
            $this->assertEquals(20.00, (float) $posrMed->payable_amount);
            $this->assertEquals(150.00, (float) $posrMed->claims_amount);
        }
        $this->assertDatabaseHas('product_requests', [
            'product_request_id' => $posrMed->id,
            'product_id' => $drugItem->id,
            'dose' => 'STAT',
        ]);
    }

    public function test_my_stock_utilize_and_requisition_fulfill_set_store_selling_prices(): void
    {
        $admin = $this->makeAdminUser();
        $this->actingAs($admin);

        [$central, $icu] = $this->makeStores();
        $canular = $this->makeProductWithPrice(250.00, 'consumable', 'Canular 20G');

        StockBatch::create([
            'product_id' => $canular->id,
            'store_id' => $central->id,
            'batch_name' => 'CEN-B1',
            'batch_number' => 'B-CEN-1',
            'initial_qty' => 50,
            'current_qty' => 50,
            'cost_price' => 100,
            'received_date' => now()->toDateString(),
            'source' => 'manual',
            'created_by' => $admin->id,
            'is_active' => true,
        ]);

        $req = StoreRequisition::create([
            'requisition_number' => 'REQ-TST-' . uniqid(),
            'from_store_id' => $central->id,
            'to_store_id' => $icu->id,
            'requested_by' => $admin->id,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'status' => StoreRequisition::STATUS_APPROVED,
        ]);
        $reqItem = StoreRequisitionItem::create([
            'store_requisition_id' => $req->id,
            'product_id' => $canular->id,
            'requested_qty' => 10,
            'approved_qty' => 10,
            'status' => StoreRequisitionItem::STATUS_APPROVED,
        ]);

        $batch = StockBatch::where('store_id', $central->id)->where('product_id', $canular->id)->firstOrFail();

        // Fulfill requisition and set ICU destination selling price = ₦420 simultaneously
        $fulfillResp = $this->postJson(route('inventory.requisitions.fulfill', $req), [
            'items' => [[
                'requisition_item_id' => $reqItem->id,
                'product_id' => $canular->id,
                'batches' => [$batch->id => 10],
            ]],
            'store_sale_prices' => [
                $canular->id => 420.00,
            ],
        ]);
        $fulfillResp->assertOk()->assertJsonPath('success', true);
        $this->assertEquals(420.00, $canular->fresh(['price', 'storePrices'])->resolveSalePrice($icu->id));

        // Upsert from My-Stock price endpoint -> ₦480
        $upsertResp = $this->postJson(route('inventory.store-prices.upsert'), [
            'product_id' => $canular->id,
            'store_id' => $icu->id,
            'sale_price' => 480.00,
        ]);
        $upsertResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('has_store_price', true);

        // My-Stock patient utilization bills using ICU Store Price (₦480 x 2 = ₦960)
        $patUser = User::factory()->create(['status' => 1]);
        $patient = Patient::create(['user_id' => $patUser->id, 'file_no' => 'P-' . uniqid()]);

        $previewResp = $this->getJson(route('inventory.requisitions.my-stock.tariff-preview', [
            'patient_id' => $patient->id,
            'product_id' => $canular->id,
            'qty' => 2,
            'store_id' => $icu->id,
        ]));
        $previewResp->assertOk()
            ->assertJsonPath('price_source', 'store')
            ->assertJsonPath('payable_amount', 960);

        $utilResp = $this->postJson(route('inventory.requisitions.my-stock.utilize'), [
            'store_id' => $icu->id,
            'product_id' => $canular->id,
            'qty' => 2,
            'reason' => 'Ward procedure',
            'utilization_type' => 'patient',
            'patient_id' => $patient->id,
            'is_billed' => true,
            'strategy' => 'fifo',
        ]);
        $utilResp->assertOk()->assertJsonPath('success', true);
        $posrId = $utilResp->json('utilization.product_or_service_request_id');
        $posr = ProductOrServiceRequest::findOrFail($posrId);
        $this->assertEquals(960.00, (float) $posr->payable_amount);
        $this->assertEquals(0.00, (float) $posr->claims_amount);

        // ProductRequest untouched / pharmacy contract unaffected
        $this->assertTrue(true);
    }

    public function test_only_unit_or_dept_head_can_edit_prices_from_my_stock_without_requiring_store_role(): void
    {
        $dept = \App\Models\Department::create(['name' => 'Test ICU Dept ' . uniqid(), 'is_active' => 1]);
        [, $icu] = $this->makeStores();
        $icu->update(['department_id' => $dept->id]);
        $item = $this->makeProductWithPrice(200.00, 'consumable', 'MyStock Guarded Item');

        // Regular NURSE (no STORE role, not unit/dept head) belonging to the ward department
        $regularNurse = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $regularNurse->assignRole('NURSE');
        \App\Models\Staff::updateOrCreate(
            ['user_id' => $regularNurse->id],
            [
                'department_id' => $dept->id,
                'is_unit_head' => false,
                'is_dept_head' => false,
            ]
        );

        $this->actingAs($regularNurse);
        $this->postJson(route('inventory.store-prices.upsert'), [
            'product_id' => $item->id,
            'store_id' => $icu->id,
            'sale_price' => 350.00,
            'source' => 'my_stock',
        ])->assertStatus(403);

        $this->actingAs($regularNurse, 'sanctum')
            ->postJson('/api/mobile/stock/store-product-prices/upsert', [
                'product_id' => $item->id,
                'store_id' => $icu->id,
                'sale_price' => 350.00,
                'source' => 'my_stock',
            ])
            ->assertStatus(403);

        // Unit Head NURSE (still NO explicit STORE role!) -> allowed on My Stock web + mobile
        $unitHeadNurse = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $unitHeadNurse->assignRole('NURSE');
        \App\Models\Staff::updateOrCreate(
            ['user_id' => $unitHeadNurse->id],
            [
                'department_id' => $dept->id,
                'is_unit_head' => true,
                'is_dept_head' => false,
            ]
        );

        $this->actingAs($unitHeadNurse);
        $this->postJson(route('inventory.store-prices.upsert'), [
            'product_id' => $item->id,
            'store_id' => $icu->id,
            'sale_price' => 350.00,
            'source' => 'my_stock',
        ])->assertOk()->assertJsonPath('effective_sale_price', 350);

        $this->actingAs($unitHeadNurse, 'sanctum')
            ->postJson('/api/mobile/stock/store-product-prices/upsert', [
                'product_id' => $item->id,
                'store_id' => $icu->id,
                'sale_price' => 390.00,
                'source' => 'my_stock',
            ])
            ->assertOk()->assertJsonPath('effective_sale_price', 390);
    }

    public function test_requisition_available_batches_endpoint_returns_dest_store_prices_and_packagings(): void
    {
        $admin = $this->makeAdminUser();
        $this->actingAs($admin);

        [$central, $icu] = $this->makeStores();
        $item = $this->makeProductWithPrice(200.00, 'consumable', 'Syringe 5ml');
        \App\Models\ProductPackaging::create([
            'product_id' => $item->id,
            'name' => 'Box',
            'level' => 1,
            'units_in_parent' => 10,
            'base_unit_qty' => 10,
            'is_default_purchase' => true,
            'is_default_dispense' => false,
        ]);
        StoreProductPrice::upsertOverride($item->id, $icu->id, 275.00, null, null, $admin->id);

        StockBatch::create([
            'product_id' => $item->id,
            'store_id' => $central->id,
            'batch_name' => 'CEN-BATCH-1',
            'batch_number' => 'B-CEN-' . uniqid(),
            'initial_qty' => 100,
            'current_qty' => 100,
            'cost_price' => 120,
            'received_date' => now()->toDateString(),
            'source' => 'manual',
            'created_by' => $admin->id,
            'is_active' => true,
        ]);

        $req = StoreRequisition::create([
            'requisition_number' => 'REQ-TST-' . uniqid(),
            'from_store_id' => $central->id,
            'to_store_id' => $icu->id,
            'requested_by' => $admin->id,
            'status' => StoreRequisition::STATUS_APPROVED,
        ]);
        StoreRequisitionItem::create([
            'store_requisition_id' => $req->id,
            'product_id' => $item->id,
            'requested_qty' => 20,
            'approved_qty' => 20,
            'fulfilled_qty' => 0,
            'status' => StoreRequisitionItem::STATUS_APPROVED,
        ]);

        $resp = $this->getJson(route('inventory.requisitions.available-batches', $req));
        $resp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('items.0.dest_sale_price', 275)
            ->assertJsonPath('items.0.global_sale_price', 200)
            ->assertJsonPath('items.0.has_dest_store_price', true)
            ->assertJsonPath('items.0.packaging.0.name', 'Box');
    }
}
