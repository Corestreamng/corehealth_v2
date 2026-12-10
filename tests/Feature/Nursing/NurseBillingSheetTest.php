<?php

namespace Tests\Feature\Nursing;

use App\Helpers\HmoHelper;
use App\Models\AdmissionRequest;
use App\Models\ApplicationStatu;
use App\Models\Hmo;
use App\Models\HmoScheme;
use App\Models\HmoTariff;
use App\Models\NurseBillingSheetItem;
use App\Models\Patient;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\StockBatch;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\User;
use App\Support\ClientSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NurseBillingSheetTest extends TestCase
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

    protected function createStockedConsumable(User $user, float $unitPrice = 400, int $initialQty = 50): array
    {
        $store = Store::first() ?? Store::create([
            'store_name' => 'Test Ward Store ' . uniqid(),
            'store_type' => 'ward',
            'status' => 1,
        ]);

        $product = Product::create([
            'user_id' => $user->id,
            'category_id' => ProductCategory::first()?->id ?? 1,
            'product_name' => 'IV Cannula Sheet Test ' . uniqid(),
            'product_code' => 'IVC-' . mt_rand(1000, 9999),
            'product_type' => 'consumable',
            'base_unit_name' => 'Piece',
            'status' => 1,
        ]);

        Price::create([
            'product_id' => $product->id,
            'initial_sale_price' => $unitPrice,
            'current_sale_price' => $unitPrice,
        ]);

        $pack = ProductPackaging::create([
            'product_id' => $product->id,
            'name' => 'Pack of 5',
            'level' => 1,
            'units_in_parent' => 5,
            'base_unit_qty' => 5,
            'is_default_dispense' => false,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'batch_name' => 'BATCH-' . uniqid(),
            'batch_number' => 'BN-' . mt_rand(1000, 9999),
            'initial_qty' => $initialQty,
            'current_qty' => $initialQty,
            'sold_qty' => 0,
            'cost_price' => 200,
            'received_date' => now(),
            'is_active' => true,
        ]);

        StoreStock::updateOrCreate(
            ['product_id' => $product->id, 'store_id' => $store->id],
            ['current_quantity' => $initialQty, 'is_active' => true]
        );

        return [$store, $product, $pack, $batch];
    }

    public function test_hospital_config_switches_nursing_billing_mode_between_sheet_and_tabbed_across_web_and_mobile(): void
    {
        $user = $this->actingAsSuperAdmin();
        $config = ApplicationStatu::firstOrFail();

        $this->get(route('hospital-config.index'))
            ->assertStatus(200)
            ->assertSee('Nursing &amp; Maternity Billing Mode', false)
            ->assertSee('nursing_billing_mode_sheet', false)
            ->assertSee('nursing_billing_mode_tabbed', false);

        // Switch to Tabbed Mode
        $this->put(route('hospital-config.update'), [
            'site_name' => $config->site_name ?: 'CoreHealth EMR',
            'nursing_billing_mode' => 'tabbed',
        ])->assertRedirect();

        Cache::flush();
        $this->assertSame('tabbed', ClientSettings::workbench()['nursing_billing_mode']);

        $this->get(route('nursing-workbench.index'))
            ->assertStatus(200)
            ->assertSee("billingMode: 'tabbed'", false);

        $this->get(route('maternity-workbench.index'))
            ->assertStatus(200)
            ->assertSee("billingMode: 'tabbed'", false);

        Sanctum::actingAs($user);
        $this->getJson('/api/mobile/staff/settings')
            ->assertStatus(200)
            ->assertJsonPath('data.nursing_billing_mode', 'tabbed');

        // Switch back to Sheet Mode
        $this->put(route('hospital-config.update'), [
            'site_name' => $config->site_name ?: 'CoreHealth EMR',
            'nursing_billing_mode' => 'sheet',
        ])->assertRedirect();

        Cache::flush();
        $this->assertSame('sheet', ClientSettings::workbench()['nursing_billing_mode']);

        $this->get(route('nursing-workbench.index'))
            ->assertStatus(200)
            ->assertSee("billingMode: 'sheet'", false);
    }

    public function test_sheet_mode_pinning_private_and_hmo_accumulation_batch_sign_and_stock_reversal(): void
    {
        $user = $this->actingAsSuperAdmin();
        $selfScheme = HmoScheme::where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->first();
        $selfHmo = $selfScheme ? Hmo::where('hmo_scheme_id', $selfScheme->id)->first() : null;

        $patient = Patient::factory()->create([
            'hmo_id' => $selfHmo?->id,
        ]);

        $admission = AdmissionRequest::create([
            'patient_id' => $patient->id,
            'doctor_id' => $user->id,
            'bed_assign_date' => now()->subDays(2),
            'status' => 1,
            'discharged' => 0,
        ]);

        $service = Service::create([
            'user_id' => $user->id,
            'category_id' => 4,
            'service_name' => 'Bed Making Sheet Test ' . uniqid(),
            'service_code' => 'BEDMK-' . mt_rand(100, 999),
            'status' => 1,
        ]);
        ServicePrice::create([
            'service_id' => $service->id,
            'sale_price' => 300,
            'cost_price' => 0,
        ]);

        [$store, $product, $pack, $batch] = $this->createStockedConsumable($user, 400, 50);

        // Pin both items onto the ward sheet
        $pinSvc = $this->postJson(route('nursing-workbench.billing.sheet-items.store'), [
            'item_type' => 'service',
            'item_id' => $service->id,
            'scope' => 'nursing',
            'group_label' => 'Ward Care',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->postJson(route('nursing-workbench.billing.sheet-items.store'), [
            'item_type' => 'product',
            'item_id' => $product->id,
            'scope' => 'nursing',
            'group_label' => 'Consumables',
        ])->assertStatus(200)->assertJson(['success' => true]);

        // Sheet payload returns admission window + pinned rows + self-pay pricing (no HMO claims)
        $sheetRes = $this->getJson(route('nursing-workbench.billing.sheet', [
            'patientId' => $patient->id,
            'store_id' => $store->id,
            'scope' => 'nursing',
        ]))->assertStatus(200)->assertJson(['success' => true]);

        $this->assertTrue($sheetRes->json('patient.is_private'));
        $this->assertSame($admission->id, $sheetRes->json('admission.id'));
        $this->assertGreaterThanOrEqual(3, count($sheetRes->json('days')));

        // Sign BOTH service (qty=2 => 600) and consumable (1 x Pack of 5 = 5 base units => 2000) in one atomic batch
        $signRes = $this->postJson(route('nursing-workbench.billing.sign-sheet'), [
            'patient_id' => $patient->id,
            'store_id' => $store->id,
            'admission_id' => $admission->id,
            'service_date' => now()->toDateString(),
            'scope' => 'nursing',
            'items' => [
                ['item_type' => 'service', 'item_id' => $service->id, 'qty' => 2],
                ['item_type' => 'product', 'item_id' => $product->id, 'qty' => 1, 'packaging_id' => $pack->id],
            ],
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'signed_count' => 2,
        ]);

        // Verify live bill accumulation & zero-NULL pricing on SELF patient
        $this->assertEquals(600.0, (float) $signRes->json('summary.services_total'));
        $this->assertEquals(2000.0, (float) $signRes->json('summary.consumables_total'));
        $this->assertEquals(2600.0, (float) $signRes->json('summary.patient_payable'));
        $this->assertEquals(2600.0, (float) $signRes->json('summary.balance_due'));
        $this->assertEquals(0.0, (float) $signRes->json('summary.hmo_covered'));

        // Verify stock was deducted by 5 base units (50 -> 45)
        $this->assertSame(45, (int) $batch->fresh()->current_qty);

        // Verify BillingWorkbenchController admission bill detail reflects the exact same total (never 0 on private patient!)
        $admDetail = $this->getJson(route('billing.admission-bill', ['id' => $admission->id]))
            ->assertStatus(200);
        $this->assertEquals(2600.0, (float) $admDetail->json('totals.gross'));
        $this->assertEquals(2600.0, (float) $admDetail->json('totals.balance'));

        // Undo the signed consumable item -> stock reverses cleanly (45 -> 50)
        $consumableBill = ProductOrServiceRequest::where('user_id', $patient->user_id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->deleteJson(route('nursing-workbench.billing.remove', ['id' => $consumableBill->id]))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertSame(50, (int) $batch->fresh()->current_qty);

        // Unpin service item cleanly
        $this->deleteJson(route('nursing-workbench.billing.sheet-items.destroy', ['id' => $pinSvc->json('sheet_item_id')]))
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertDatabaseMissing('nurse_billing_sheet_items', ['id' => $pinSvc->json('sheet_item_id')]);
    }

    public function test_sign_sheet_batch_rolls_back_atomically_when_stock_is_insufficient_and_supports_hmo_tariffs(): void
    {
        $user = $this->actingAsSuperAdmin();

        $nonSelfHmo = Hmo::whereHas('scheme', fn ($q) => $q->where('code', '!=', HmoHelper::SELF_PAY_SCHEME_CODE))->first();
        if (!$nonSelfHmo) {
            $scheme = HmoScheme::create(['name' => 'NHIA Test', 'code' => 'NHIA-' . uniqid(), 'status' => 1]);
            $nonSelfHmo = Hmo::create(['name' => 'NHIA HMO ' . uniqid(), 'hmo_scheme_id' => $scheme->id, 'status' => 1]);
        }

        $patient = Patient::factory()->create(['hmo_id' => $nonSelfHmo->id]);
        $service = Service::create([
            'user_id' => $user->id,
            'category_id' => 4,
            'service_name' => 'Wound Care HMO Test ' . uniqid(),
            'service_code' => 'WC-' . mt_rand(100, 999),
            'status' => 1,
        ]);
        ServicePrice::create(['service_id' => $service->id, 'sale_price' => 2000, 'cost_price' => 0]);

        HmoTariff::updateOrCreate(
            [
                'hmo_id' => $nonSelfHmo->id,
                'service_id' => $service->id,
                'product_id' => null,
            ],
            [
                'payable_amount' => 200,
                'claims_amount' => 1800,
                'coverage_mode' => 'primary',
            ]
        );

        [$store, $product] = $this->createStockedConsumable($user, 500, 2);

        // Attempt to sign service + 10 consumables (only 2 in stock) -> entire transaction must roll back
        $this->postJson(route('nursing-workbench.billing.sign-sheet'), [
            'patient_id' => $patient->id,
            'store_id' => $store->id,
            'items' => [
                ['item_type' => 'service', 'item_id' => $service->id, 'qty' => 1],
                ['item_type' => 'product', 'item_id' => $product->id, 'qty' => 10],
            ],
        ])->assertStatus(422)->assertJson(['success' => false]);

        // Confirm valid service line in failed batch was NOT orphaned in DB
        $this->assertSame(0, ProductOrServiceRequest::where('user_id', $patient->user_id)->count());

        // Sign with valid qty (1) -> HMO splits 200 payable / 1800 claims
        $res = $this->postJson(route('nursing-workbench.billing.sign-sheet'), [
            'patient_id' => $patient->id,
            'items' => [
                ['item_type' => 'service', 'item_id' => $service->id, 'qty' => 1],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->assertEquals(200.0, (float) $res->json('summary.patient_payable'));
        $this->assertEquals(1800.0, (float) $res->json('summary.hmo_covered'));
    }

    public function test_mobile_nursing_maternity_and_surgery_sheet_routes_are_exposed(): void
    {
        $user = $this->actingAsSuperAdmin();
        Sanctum::actingAs($user);
        $patient = Patient::factory()->create();

        foreach (['nursing', 'maternity', 'surgery'] as $ws) {
            $this->getJson("/api/mobile/{$ws}/patient/{$patient->id}/billing-sheet")
                ->assertStatus(200)
                ->assertJson(['success' => true]);
        }

        // Fallback default items work even when custom table has 0 pinned rows
        $countBefore = NurseBillingSheetItem::count();
        if ($countBefore === 0) {
            $res = $this->getJson("/api/mobile/nursing/patient/{$patient->id}/billing-sheet")->assertStatus(200);
            $this->assertIsArray($res->json('items'));
        }
    }

    public function test_shared_hosting_daily_bed_billing_pause_resume_and_immediate_drop(): void
    {
        $user = $this->actingAsSuperAdmin();
        $selfScheme = HmoScheme::where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->first();
        $selfHmo = $selfScheme ? Hmo::where('hmo_scheme_id', $selfScheme->id)->first() : null;
        $patient = Patient::factory()->create(['hmo_id' => $selfHmo?->id]);

        $bedCatId = (int) (appsettings('bed_service_category_id', 3) ?: 3);
        $bedService = Service::create([
            'user_id' => $user->id,
            'category_id' => $bedCatId,
            'service_name' => 'Suite Bed Test ' . uniqid(),
            'service_code' => 'BEDT-' . mt_rand(100, 999),
            'status' => 1,
        ]);
        ServicePrice::create([
            'service_id' => $bedService->id,
            'sale_price' => 7500,
            'cost_price' => 0,
        ]);
        $bed = \App\Models\Bed::create([
            'name' => 'Bed-S' . mt_rand(10, 99),
            'ward' => 'Private Ward',
            'price' => 7500,
            'service_id' => $bedService->id,
            'status' => 1,
            'bed_status' => 'available',
        ]);

        // Create admission request without bed_assign_date/service_id, then assign via nursing endpoint
        $admission = AdmissionRequest::create([
            'patient_id' => $patient->id,
            'doctor_id' => $user->id,
            'status' => 1,
            'discharged' => 0,
        ]);

        $this->postJson(route('nursing-workbench.admission.assign-bed', ['admissionId' => $admission->id]), [
            'bed_id' => $bed->id,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $admission->refresh();
        $this->assertNotNull($admission->bed_assign_date);
        $this->assertSame((int) $bed->service_id, (int) $admission->service_id);

        // Status starts unbilled for today
        $statusRes = $this->getJson(route('nursing-workbench.billing.bed-status', ['patientId' => $patient->id]))
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertTrue($statusRes->json('bed_billing.has_active_admission'));
        $this->assertFalse($statusRes->json('bed_billing.today_billed'));
        $this->assertSame('active_due_today', $statusRes->json('bed_billing.status_code'));
        $this->assertEquals(7500.0, (float) $statusRes->json('bed_billing.daily_rate_payable'));

        // Pause auto-billing -> shared-hosting daily sweep MUST skip this admission
        $pauseRes = $this->postJson(route('nursing-workbench.billing.bed-toggle-pause', ['admissionId' => $admission->id]), [
            'paused' => true,
            'reason' => 'Patient on temporary pass',
        ])->assertStatus(200)->assertJson(['success' => true]);
        $this->assertTrue($pauseRes->json('bed_billing.is_paused'));
        $this->assertSame('paused', $pauseRes->json('bed_billing.status_code'));

        DB::table('application_status')->where('id', 1)->update(['last_bed_billing_date' => now()->subDay()->toDateString()]);
        app(\App\Services\DailyBedBillingService::class)->runDailySweepIfDue(true);

        $this->assertSame(0, ProductOrServiceRequest::where('admission_request_id', $admission->id)->count());

        // Resume auto-billing -> re-running daily sweep creates 1 bed bill for today with explicit amount & payable_amount
        $this->postJson(route('nursing-workbench.billing.bed-toggle-pause', ['admissionId' => $admission->id]), [
            'paused' => false,
        ])->assertStatus(200)->assertJson(['success' => true]);

        DB::table('application_status')->where('id', 1)->update(['last_bed_billing_date' => now()->subDay()->toDateString()]);
        app(\App\Services\DailyBedBillingService::class)->runDailySweepIfDue(true);

        $bedBill = ProductOrServiceRequest::where('admission_request_id', $admission->id)
            ->where('service_id', $bedService->id)
            ->firstOrFail();
        $this->assertEquals(7500.0, (float) $bedBill->amount);
        $this->assertEquals(7500.0, (float) $bedBill->payable_amount);
        $this->assertEquals(0.0, (float) $bedBill->claims_amount);

        // Status now reflects today billed + 1/1 days (100%) + next midnight drop
        $afterRes = $this->getJson(route('nursing-workbench.billing.bed-status', ['patientId' => $patient->id]))
            ->assertStatus(200);
        $this->assertTrue($afterRes->json('bed_billing.today_billed'));
        $this->assertSame('active_billed_today', $afterRes->json('bed_billing.status_code'));
        $this->assertSame(1, $afterRes->json('bed_billing.days_billed'));
        $this->assertSame(100, $afterRes->json('bed_billing.progress_percent'));
        $this->assertGreaterThan(0, (int) $afterRes->json('bed_billing.next_drop_seconds'));

        // Calling bill-today again is idempotent (no duplicate daily bed bill)
        $dupRes = $this->postJson(route('nursing-workbench.billing.bed-bill-today', ['admissionId' => $admission->id]))
            ->assertStatus(200);
        $this->assertFalse($dupRes->json('created'));
        $this->assertSame(1, ProductOrServiceRequest::where('admission_request_id', $admission->id)->count());
    }

    public function test_sheet_catalog_returns_all_consumables_beyond_15_even_with_pinned_items(): void
    {
        $user = $this->actingAsSuperAdmin();
        $patient = Patient::factory()->create();

        [$store, $pinnedProd] = $this->createStockedConsumable($user, 200, 10);
        NurseBillingSheetItem::create([
            'item_type' => 'product',
            'product_id' => $pinnedProd->id,
            'scope' => 'all',
            'group_label' => 'Pinned Sheet',
            'default_qty' => 1,
            'is_active' => true,
        ]);

        // Ensure more than 15 active consumables exist in the DB
        for ($i = 0; $i < 18; $i++) {
            $p = Product::create([
                'user_id' => $user->id,
                'category_id' => ProductCategory::first()?->id ?? 1,
                'product_name' => "Extra Sheet Consumable {$i} " . uniqid(),
                'product_code' => 'EXT-' . mt_rand(10000, 99999),
                'product_type' => 'consumable',
                'base_unit_name' => 'Piece',
                'status' => 1,
            ]);
            Price::create([
                'product_id' => $p->id,
                'initial_sale_price' => 100,
                'current_sale_price' => 100,
            ]);
        }

        $res = $this->getJson(route('nursing-workbench.billing.sheet', [
            'patientId' => $patient->id,
            'store_id' => $store->id,
        ]))->assertStatus(200)->assertJson(['success' => true]);

        $productItems = collect($res->json('items'))->where('item_type', 'product');
        $this->assertGreaterThan(15, $productItems->count());
        $this->assertTrue($productItems->contains(fn ($it) => (int) $it['item_id'] === $pinnedProd->id && $it['is_pinned'] === true));

        // Drug products are also included as billable consumables and product_type filters work in search
        $drug = Product::create([
            'user_id' => $user->id,
            'category_id' => ProductCategory::first()?->id ?? 1,
            'product_name' => 'Ceftriaxone 1g SheetDrug ' . uniqid(),
            'product_code' => 'DRG-' . mt_rand(10000, 99999),
            'product_type' => 'drug',
            'base_unit_name' => 'Vial',
            'status' => 1,
        ]);
        Price::create([
            'product_id' => $drug->id,
            'initial_sale_price' => 1500,
            'current_sale_price' => 1500,
        ]);

        $sheetRes = $this->getJson(route('nursing-workbench.billing.sheet', [
            'patientId' => $patient->id,
            'store_id' => $store->id,
        ]))->assertStatus(200);

        $sheetProducts = collect($sheetRes->json('items'))->where('item_type', 'product');
        $this->assertTrue($sheetProducts->contains(fn ($it) => (int) $it['item_id'] === $drug->id && $it['product_type'] === 'drug'));
        $this->assertContains('drug', $sheetRes->json('product_types') ?? []);

        $drugSearch = $this->getJson(route('nursing-workbench.search-products', [
            'term' => 'SheetDrug',
            'product_type' => 'drug',
        ]))->assertStatus(200);
        $this->assertTrue(collect($drugSearch->json())->contains(fn ($p) => (int) $p['id'] === $drug->id && $p['product_type'] === 'drug'));

        $consOnlySearch = $this->getJson(route('nursing-workbench.search-products', [
            'term' => 'SheetDrug',
            'product_type' => 'consumable',
        ]))->assertStatus(200);
        $this->assertFalse(collect($consOnlySearch->json())->contains(fn ($p) => (int) $p['id'] === $drug->id));
    }
}
