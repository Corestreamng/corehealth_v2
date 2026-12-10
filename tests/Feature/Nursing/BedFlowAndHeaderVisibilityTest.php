<?php

namespace Tests\Feature\Nursing;

use App\Helpers\HmoHelper;
use App\Models\AdmissionRequest;
use App\Models\Bed;
use App\Models\Hmo;
use App\Models\HmoScheme;
use App\Models\MedicationAdministration;
use App\Models\MedicationSchedule;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\StockBatch;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\User;
use App\Support\ClientSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BedFlowAndHeaderVisibilityTest extends TestCase
{
    protected function actingAsRole(string $roleName): User
    {
        $user = User::factory()->create(['status' => 1, 'is_admin' => $roleName === 'SUPERADMIN' ? 1 : 0]);
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    protected function makeAdmittedPatient(User $actor): array
    {
        $selfScheme = HmoScheme::where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->first();
        $selfHmo = $selfScheme ? Hmo::where('hmo_scheme_id', $selfScheme->id)->first() : null;
        $patient = Patient::factory()->create(['hmo_id' => $selfHmo?->id]);

        $bedCatId = (int) (appsettings('bed_service_category_id', 3) ?: 3);
        $bedService = Service::create([
            'user_id' => $actor->id,
            'category_id' => $bedCatId,
            'service_name' => 'Header Bed Test ' . uniqid(),
            'service_code' => 'HBED-' . mt_rand(100, 999),
            'status' => 1,
        ]);
        ServicePrice::create([
            'service_id' => $bedService->id,
            'sale_price' => 8000,
            'cost_price' => 0,
        ]);

        $bed = Bed::create([
            'name' => 'Bed-H' . mt_rand(10, 99),
            'ward' => 'Female Surgical',
            'price' => 8000,
            'service_id' => $bedService->id,
            'status' => 1,
            'bed_status' => 'available',
        ]);

        $admission = AdmissionRequest::create([
            'patient_id' => $patient->id,
            'doctor_id' => $actor->id,
            'status' => 1,
            'discharged' => 0,
        ]);

        $this->postJson(route('nursing-workbench.admission.assign-bed', ['admissionId' => $admission->id]), [
            'bed_id' => $bed->id,
        ])->assertStatus(200);

        $admission->refresh();

        return [$patient, $bed, $bedService, $admission];
    }

    public function test_active_bed_info_appears_in_all_workbench_patient_headers(): void
    {
        $admin = $this->actingAsRole('SUPERADMIN');
        [$patient, $bed, $bedService, $admission] = $this->makeAdmittedPatient($admin);

        // Nursing & Maternity put admission summary at root
        foreach ([
            route('nursing-workbench.patient-details', ['patientId' => $patient->id]),
            route('maternity-workbench.patient.details', ['id' => $patient->id]),
        ] as $url) {
            $res = $this->getJson($url)->assertStatus(200);
            $this->assertTrue((bool) $res->json('is_admitted'));
            $this->assertSame($bed->name, $res->json('admission.bed_name'));
            $this->assertNotEmpty($res->json('admission.bed_label'));
        }

        // Pharmacy, Lab, Imaging, Billing, Reception nest under `patient`
        foreach ([
            route('pharmacy.patient-prescription-data', ['id' => $patient->id]),
            route('lab.patient-requests', ['id' => $patient->id]),
            route('imaging.patient-requests', ['id' => $patient->id]),
            route('billing.patient-billing-data', ['id' => $patient->id]),
            route('reception.patient', ['id' => $patient->id]),
        ] as $url) {
            $res = $this->getJson($url)->assertStatus(200);
            $this->assertTrue((bool) $res->json('patient.is_admitted'));
            $this->assertSame($bed->name, $res->json('patient.admission.bed_name'));
            $this->assertNotEmpty($res->json('patient.admission.bed_label'));
        }
    }

    public function test_nurse_can_admit_and_discharge_hospital_config_switches_and_guards(): void
    {
        try {
            $admin = $this->actingAsRole('SUPERADMIN');

            // Turn both switches OFF via Hospital Config
            $this->put(route('hospital-config.update'), [
                'site_name' => appsettings('site_name') ?: 'CoreHealth Hospital',
            ])->assertStatus(302);

            Cache::flush();
            appsettings(null, null, true);
            $this->assertFalse((bool) appsettings('nurse_can_admit'));
            $this->assertFalse((bool) appsettings('nurse_can_discharge'));
            $settings = ClientSettings::workbench();
            $this->assertFalse($settings['nurse_can_admit']);
            $this->assertFalse($settings['nurse_can_discharge']);

            // Switch acting user to NURSE -> direct admit & direct discharge must return 403
            $this->actingAsRole('NURSE');
            $selfScheme = HmoScheme::where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->first();
            $selfHmo = $selfScheme ? Hmo::where('hmo_scheme_id', $selfScheme->id)->first() : null;
            $patient = Patient::factory()->create(['hmo_id' => $selfHmo?->id]);

            $this->postJson(route('nursing-workbench.admit-patient'), [
                'patient_id' => $patient->id,
                'admission_reason' => 'Observation',
            ])->assertStatus(403);

            $admission = AdmissionRequest::create([
                'patient_id' => $patient->id,
                'doctor_id' => $admin->id,
                'admission_reason' => 'Observation',
                'status' => 1,
                'discharged' => 0,
                'admission_status' => 'admitted',
            ]);

            $this->postJson(route('nursing-workbench.admission.complete-discharge', ['admissionId' => $admission->id]), [
                'discharge_reason' => 'Discharged to home',
            ])->assertStatus(403);

            // Even when nurse_can_discharge is false, a nurse CAN complete a doctor-requested discharge
            $admission->update(['admission_status' => 'discharge_requested']);
            $this->postJson(route('nursing-workbench.admission.complete-discharge', ['admissionId' => $admission->id]), [
                'discharge_reason' => 'Discharged to home',
                'discharge_note' => 'Completed after doctor sign-off',
                'complete_checklist' => true,
            ])->assertStatus(200)->assertJson(['success' => true]);

            $admission->refresh();
            $this->assertSame(1, (int) $admission->discharged);
            $this->assertSame('Completed after doctor sign-off', $admission->discharge_note);
        } finally {
            Cache::flush();
            appsettings(null, null, true);
        }
    }

    public function test_unified_admit_discharge_preview_and_bed_release_flow(): void
    {
        try {
            $admin = $this->actingAsRole('SUPERADMIN');
            DB::table('application_status')->where('id', 1)->update([
                'nurse_can_admit' => 1,
                'nurse_can_discharge' => 1,
            ]);
            Cache::flush();
            appsettings(null, null, true);

            $nurse = $this->actingAsRole('NURSE');
            $selfScheme = HmoScheme::where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->first();
            $selfHmo = $selfScheme ? Hmo::where('hmo_scheme_id', $selfScheme->id)->first() : null;
            $patient = Patient::factory()->create(['hmo_id' => $selfHmo?->id]);

            $bedCatId = (int) (appsettings('bed_service_category_id', 3) ?: 3);
            $bedService = Service::create([
                'user_id' => $admin->id,
                'category_id' => $bedCatId,
                'service_name' => 'Unified Flow Bed ' . uniqid(),
                'service_code' => 'UFBD-' . mt_rand(100, 999),
                'status' => 1,
            ]);
            ServicePrice::create([
                'service_id' => $bedService->id,
                'sale_price' => 6000,
                'cost_price' => 0,
            ]);
            $bed = Bed::create([
                'name' => 'Bed-U' . mt_rand(10, 99),
                'ward' => 'Maternity',
                'price' => 6000,
                'service_id' => $bedService->id,
                'status' => 1,
                'bed_status' => 'available',
            ]);

            // Nurse admits + assigns bed in one unified action
            $admitRes = $this->postJson(route('nursing-workbench.admit-patient'), [
                'patient_id' => $patient->id,
                'admission_reason' => 'Maternal care',
                'priority' => 'urgent',
                'bed_id' => $bed->id,
                'complete_checklist' => true,
            ])->assertStatus(201)->assertJson(['success' => true]);

            $admissionId = (int) $admitRes->json('admission.id');
            $this->assertGreaterThan(0, $admissionId);
            $this->assertSame($bed->name, $admitRes->json('admission.bed_name'));

            // Create an unpaid bed charge -> discharge preview MUST surface the blocker upfront
            $unpaidBill = ProductOrServiceRequest::create([
                'user_id' => $patient->user_id,
                'staff_user_id' => $nurse->id,
                'service_id' => $bedService->id,
                'qty' => 1,
                'amount' => 6000,
                'payable_amount' => 6000,
                'claims_amount' => 0,
                'admission_request_id' => $admissionId,
                'order_date' => now(),
            ]);

            $blockedPreview = $this->getJson(route('nursing-workbench.admission.discharge-preview', ['admissionId' => $admissionId]))
                ->assertStatus(200)
                ->assertJson(['success' => true]);
            $this->assertFalse((bool) $blockedPreview->json('clearance.can_release_bed'));
            $this->assertGreaterThan(0, (int) $blockedPreview->json('clearance.unpaid_bed_bills_count'));

            // Settle bill -> preview now clears and completeDischarge releases bed cleanly
            $payment = Payment::create([
                'user_id' => $nurse->id,
                'patient_id' => $patient->id,
                'reference_no' => 'REF-' . uniqid(),
                'total' => 6000,
                'total_discount' => 0,
                'payment_type' => 'CASH',
            ]);
            $unpaidBill->update(['payment_id' => $payment->id]);

            $clearPreview = $this->getJson(route('nursing-workbench.admission.discharge-preview', ['admissionId' => $admissionId]))
                ->assertStatus(200);
            $this->assertTrue((bool) $clearPreview->json('clearance.can_release_bed'));

            $this->postJson(route('nursing-workbench.admission.complete-discharge', ['admissionId' => $admissionId]), [
                'discharge_reason' => 'Discharged improved',
                'discharge_note' => 'Mother & baby stable',
                'followup_instructions' => 'Review in 1 week',
                'complete_checklist' => true,
            ])->assertStatus(200)->assertJson(['success' => true]);

            $bed->refresh();
            $this->assertNull($bed->occupant_id);
            $this->assertSame('available', $bed->bed_status);
        } finally {
            Cache::flush();
            appsettings(null, null, true);
        }
    }

    public function test_bed_billing_status_returns_stay_summary_days_stayed_and_bills_breakdown(): void
    {
        $admin = $this->actingAsRole('SUPERADMIN');
        [$patient, $bed, $bedService, $admission] = $this->makeAdmittedPatient($admin);

        // Create 1 bed charge and 1 nursing consumable charge on the admission
        ProductOrServiceRequest::create([
            'user_id' => $patient->user_id,
            'staff_user_id' => $admin->id,
            'service_id' => $bedService->id,
            'qty' => 1,
            'amount' => 8000,
            'payable_amount' => 8000,
            'claims_amount' => 0,
            'admission_request_id' => $admission->id,
            'order_date' => now(),
        ]);

        // Test both Web and Mobile Shared endpoints used by the Admission Widget popup
        foreach ([
            route('nursing-workbench.billing.bed-status', ['patientId' => $patient->id]),
            "/api/mobile/shared/patient/{$patient->id}/admission-overview",
        ] as $endpoint) {
            $res = $this->getJson($endpoint)->assertStatus(200)->assertJson(['success' => true]);
            $this->assertSame($bed->name, $res->json('admission.bed_name'));
            $this->assertGreaterThanOrEqual(1, (int) $res->json('stay_summary.days_stayed'));
            $this->assertEquals(8000.0, (float) $res->json('stay_summary.bed_total'));
            $this->assertEquals(8000.0, (float) $res->json('stay_summary.balance_due'));
            $this->assertSame(1, (int) $res->json('stay_summary.total_items_count'));
            $this->assertSame(1, (int) $res->json('stay_summary.unpaid_items_count'));
            $this->assertTrue((bool) $res->json('bed_billing.has_active_admission'));
        }
    }

    public function test_consumables_support_multi_level_packaging_breakdown_in_sheet_and_tabbed_mode(): void
    {
        $admin = $this->actingAsRole('SUPERADMIN');
        $selfScheme = HmoScheme::where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->first();
        $selfHmo = $selfScheme ? Hmo::where('hmo_scheme_id', $selfScheme->id)->first() : null;
        $patient = Patient::factory()->create(['hmo_id' => $selfHmo?->id]);

        $store = Store::first() ?? Store::create([
            'store_name' => 'Test Ward Store ' . uniqid(),
            'store_type' => 'ward',
            'status' => 1,
        ]);

        $product = Product::create([
            'user_id' => $admin->id,
            'category_id' => ProductCategory::first()?->id ?? 1,
            'product_name' => 'Gauze Multi-Pack ' . uniqid(),
            'product_code' => 'GMP-' . mt_rand(1000, 9999),
            'product_type' => 'consumable',
            'base_unit_name' => 'Piece',
            'status' => 1,
        ]);
        Price::create([
            'product_id' => $product->id,
            'initial_sale_price' => 100,
            'current_sale_price' => 100,
        ]);

        $box = ProductPackaging::create([
            'product_id' => $product->id,
            'name' => 'Box',
            'level' => 1,
            'units_in_parent' => 10,
            'base_unit_qty' => 10,
            'is_default_dispense' => true,
        ]);
        $pack = ProductPackaging::create([
            'product_id' => $product->id,
            'name' => 'Pack',
            'level' => 2,
            'units_in_parent' => 5,
            'base_unit_qty' => 5,
            'is_default_dispense' => false,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'batch_name' => 'MPB-' . uniqid(),
            'batch_number' => 'MPN-' . mt_rand(100, 999),
            'initial_qty' => 100,
            'current_qty' => 100,
            'sold_qty' => 0,
            'cost_price' => 50,
            'received_date' => now(),
            'is_active' => true,
        ]);
        StoreStock::updateOrCreate(
            ['product_id' => $product->id, 'store_id' => $store->id],
            ['current_quantity' => 100, 'is_active' => true]
        );

        // 1. Sheet mode: 1 Box (10) + 1 Pack (5) + 2 Pieces = 17 base units
        $this->postJson(route('nursing-workbench.billing.sign-sheet'), [
            'patient_id' => $patient->id,
            'store_id' => $store->id,
            'items' => [
                [
                    'item_type' => 'product',
                    'item_id' => $product->id,
                    'qty' => 1,
                    'packaging_breakdown' => [
                        ['packaging_id' => $box->id, 'count' => 1],
                        ['packaging_id' => $pack->id, 'count' => 1],
                        ['packaging_id' => null, 'count' => 2],
                    ],
                ],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $sheetPosr = ProductOrServiceRequest::where('user_id', $patient->user_id)
            ->where('product_id', $product->id)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame(17, (int) $sheetPosr->qty);
        $this->assertSame($box->id, (int) $sheetPosr->packaging_id);
        $this->assertCount(3, $sheetPosr->packaging_breakdown ?? []);
        $this->assertEquals(83, (int) StoreStock::where('product_id', $product->id)->where('store_id', $store->id)->value('current_quantity'));

        // 2. Tabbed mode: 1 Box (10) + 3 Pieces = 13 base units
        $this->postJson(route('nursing-workbench.billing.add-consumable'), [
            'patient_id' => $patient->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'packaging_breakdown' => [
                ['packaging_id' => $box->id, 'count' => 1],
                ['packaging_id' => null, 'count' => 3],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $tabPosr = ProductOrServiceRequest::where('user_id', $patient->user_id)
            ->where('product_id', $product->id)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame(13, (int) $tabPosr->qty);
        $this->assertCount(2, $tabPosr->packaging_breakdown ?? []);
        $this->assertEquals(70, (int) StoreStock::where('product_id', $product->id)->where('store_id', $store->id)->value('current_quantity'));
    }

    public function test_nurse_medication_chart_supports_packaging_levels_on_schedule_administer_and_ward_stock(): void
    {
        $admin = $this->actingAsRole('SUPERADMIN');
        $patient = Patient::factory()->create();

        $store = Store::first() ?? Store::create([
            'store_name' => 'Test Ward Drug Store ' . uniqid(),
            'store_type' => 'ward',
            'status' => 1,
        ]);

        $drug = Product::create([
            'user_id' => $admin->id,
            'category_id' => ProductCategory::first()?->id ?? 1,
            'product_name' => 'Amoxicillin Caps ' . uniqid(),
            'product_code' => 'AMX-' . mt_rand(1000, 9999),
            'product_type' => 'drug',
            'base_unit_name' => 'Capsule',
            'status' => 1,
        ]);
        Price::create([
            'product_id' => $drug->id,
            'initial_sale_price' => 50,
            'current_sale_price' => 50,
        ]);
        $pack = ProductPackaging::create([
            'product_id' => $drug->id,
            'name' => 'Strip of 10',
            'level' => 1,
            'units_in_parent' => 10,
            'base_unit_qty' => 10,
            'is_default_dispense' => true,
        ]);
        StockBatch::create([
            'product_id' => $drug->id,
            'store_id' => $store->id,
            'batch_name' => 'AMXB-' . uniqid(),
            'batch_number' => 'AMXN-' . mt_rand(100, 999),
            'initial_qty' => 100,
            'current_qty' => 100,
            'sold_qty' => 0,
            'cost_price' => 25,
            'received_date' => now(),
            'is_active' => true,
        ]);
        StoreStock::updateOrCreate(
            ['product_id' => $drug->id, 'store_id' => $store->id],
            ['current_quantity' => 100, 'is_active' => true]
        );

        // Dispensed Rx POSR + ProductRequest (status 3 = dispensed)
        $posr = ProductOrServiceRequest::create([
            'user_id' => $patient->user_id,
            'staff_user_id' => $admin->id,
            'product_id' => $drug->id,
            'qty' => 30,
            'amount' => 50,
            'payable_amount' => 1500,
            'claims_amount' => 0,
            'order_date' => now(),
        ]);
        $pr = ProductRequest::create([
            'patient_id' => $patient->id,
            'product_id' => $drug->id,
            'doctor_id' => $admin->id,
            'product_request_id' => $posr->id,
            'dose' => '1 Strip + 2 Cap BD',
            'qty' => 30,
            'status' => 3,
        ]);

        // 1. Schedule dose with multi-level breakdown (1 Strip of 10 + 2 Capsules = 12)
        $schedRes = $this->postJson(route('nurse.medication.schedule'), [
            'patient_id' => $patient->id,
            'product_or_service_request_id' => $posr->id,
            'times' => ['08:00'],
            'dose' => '1 Strip + 2 Cap',
            'route' => 'Oral',
            'repeat_type' => 'once',
            'duration_days' => 1,
            'start_date' => now()->toDateString(),
            'packaging_breakdown' => [
                ['packaging_id' => $pack->id, 'count' => 1],
                ['packaging_id' => null, 'count' => 2],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $scheduleId = (int) $schedRes->json('schedules.0.id');
        $schedule = MedicationSchedule::findOrFail($scheduleId);
        $this->assertEquals(12, (int) $schedule->qty);
        $this->assertSame($pack->id, (int) $schedule->packaging_id);
        $this->assertStringContainsString('Strip of 10', (string) $schedule->packaging_label);

        // 2. Administer scheduled dose inheriting or specifying breakdown
        $adminRes = $this->postJson(route('nurse.medication.administer'), [
            'schedule_id' => $scheduleId,
            'administered_at' => now()->format('Y-m-d H:i:s'),
            'administered_dose' => '1 Strip + 2 Cap',
            'route' => 'Oral',
            'product_request_id' => $pr->id,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $adminRow = MedicationAdministration::findOrFail((int) $adminRes->json('administration.id'));
        $this->assertEquals(12, (int) $adminRow->qty);
        $this->assertSame($pack->id, (int) $adminRow->packaging_id);
        $this->assertCount(2, $adminRow->packaging_breakdown ?? []);

        // 3. Direct Ward Stock administration with multi-level breakdown (1 Strip + 1 Capsule = 11) + bill_patient
        $this->postJson(route('nurse.medication.administer_direct', ['patient' => $patient->id]), [
            'drug_source' => 'ward_stock',
            'product_id' => $drug->id,
            'store_id' => $store->id,
            'administered_at' => now()->format('Y-m-d H:i:s'),
            'administered_dose' => '1 Strip + 1 Cap STAT',
            'route' => 'Oral',
            'bill_patient' => true,
            'packaging_breakdown' => [
                ['packaging_id' => $pack->id, 'count' => 1],
                ['packaging_id' => null, 'count' => 1],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $wsAdmin = MedicationAdministration::where('patient_id', $patient->id)
            ->where('drug_source', 'ward_stock')
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertEquals(11, (int) $wsAdmin->qty);
        $this->assertSame($pack->id, (int) $wsAdmin->packaging_id);
        $this->assertStringContainsString('Strip of 10', (string) $wsAdmin->packaging_label);
        $this->assertEquals(89, (int) StoreStock::where('product_id', $drug->id)->where('store_id', $store->id)->value('current_quantity'));
    }

    public function test_bed_release_with_pending_bills_requires_signoff_and_syncs_across_header_hmo_and_ops_audit(): void
    {
        $doctor = $this->actingAsRole('DOCTOR');
        [$patient, $bed, $bedService, $admission] = $this->makeAdmittedPatient($doctor);

        // Create 1 unpaid bed charge (6,000) and 1 unpaid nursing service charge (1,500)
        $bedBill = ProductOrServiceRequest::create([
            'user_id' => $patient->user_id,
            'staff_user_id' => $doctor->id,
            'service_id' => $bedService->id,
            'qty' => 1,
            'amount' => 6000,
            'payable_amount' => 6000,
            'claims_amount' => 0,
            'admission_request_id' => $admission->id,
            'order_date' => now(),
        ]);

        $svc = Service::create([
            'user_id' => $doctor->id,
            'category_id' => 4,
            'service_name' => 'Wound Care Sync ' . uniqid(),
            'service_code' => 'WCS-' . mt_rand(100, 999),
            'status' => 1,
        ]);
        ServicePrice::create(['service_id' => $svc->id, 'sale_price' => 1500, 'cost_price' => 0]);

        $svcBill = ProductOrServiceRequest::create([
            'user_id' => $patient->user_id,
            'staff_user_id' => $doctor->id,
            'service_id' => $svc->id,
            'qty' => 1,
            'amount' => 1500,
            'payable_amount' => 1500,
            'claims_amount' => 0,
            'admission_request_id' => $admission->id,
            'order_date' => now(),
        ]);

        // Pre-flight preview reflects unpaid bed bills + sign-off availability
        $preview = $this->getJson("/api/mobile/doctor/admission/{$admission->id}/discharge-preview")
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertFalse((bool) $preview->json('clearance.can_release_bed'));
        $this->assertTrue((bool) $preview->json('clearance.requires_pending_bill_signoff'));
        $this->assertTrue((bool) $preview->json('clearance.can_release_with_signoff'));

        // Without sign-off -> refused with requires_signoff: true
        $this->postJson("/api/mobile/doctor/admission/{$admission->id}/complete-discharge", [
            'discharge_reason' => 'Discharged improved',
            'complete_checklist' => true,
        ])->assertStatus(422)->assertJson(['requires_signoff' => true]);

        // With empty reason -> refused
        $this->postJson("/api/mobile/doctor/admission/{$admission->id}/complete-discharge", [
            'discharge_reason' => 'Discharged improved',
            'complete_checklist' => true,
            'pending_bills_signoff' => true,
            'pending_bills_signoff_reason' => '',
        ])->assertStatus(422);

        // Valid sign-off -> releases bed cleanly, keeps bills unpaid for Cashier, records signoff metadata
        $this->postJson("/api/mobile/doctor/admission/{$admission->id}/complete-discharge", [
            'discharge_reason' => 'Discharged improved',
            'discharge_note' => 'Family settling at Cashier',
            'complete_checklist' => true,
            'pending_bills_signoff' => true,
            'pending_bills_signoff_reason' => 'Family settling bill at Cashier',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $admission->refresh();
        $bed->refresh();
        $this->assertTrue((bool) $admission->discharged);
        $this->assertNull($bed->occupant_id);
        $this->assertSame('available', $bed->bed_status);
        $this->assertTrue((bool) $admission->bed_release_signoff);
        $this->assertSame('Family settling bill at Cashier', $admission->bed_release_signoff_reason);
        $this->assertEquals(7500.0, (float) $admission->bed_release_unpaid_balance);
        $this->assertNull($bedBill->fresh()->payment_id);
        $this->assertNull($svcBill->fresh()->payment_id);

        // Verify synced Admission Breakdown math across Patient Header Overview, HMO/Admission Module, and Ops Audit
        $headerRes = $this->getJson(route('nursing-workbench.billing.bed-status', [
            'patientId' => $patient->id,
            'admission_id' => $admission->id,
        ]))->assertStatus(200);
        $this->assertEquals(7500.0, (float) $headerRes->json('stay_summary.balance_due'));
        $this->assertTrue((bool) $headerRes->json('release_signoff.signed_off'));
        $this->assertSame('Family settling bill at Cashier', $headerRes->json('release_signoff.reason'));

        $detailRes = $this->getJson(route('admission-module.admission-detail', ['id' => $admission->id]))
            ->assertStatus(200);
        $this->assertEquals((float) $headerRes->json('stay_summary.gross_total'), (float) $detailRes->json('totals.gross'));
        $this->assertEquals((float) $headerRes->json('stay_summary.balance_due'), (float) $detailRes->json('totals.balance'));
        $this->assertEquals((float) $headerRes->json('stay_summary.bed_total'), (float) $detailRes->json('folio_breakdown.bed_total'));
        $this->assertTrue((bool) $detailRes->json('release_signoff.signed_off'));
        $this->assertSame('Family settling bill at Cashier', $detailRes->json('release_signoff.reason'));

        $this->actingAsRole('SUPERADMIN');
        $opsRes = $this->getJson(route('ops-audit.details', [
            'type' => 'admission',
            'id' => $admission->id,
        ]))->assertStatus(200);
        $this->assertStringContainsString('Bed Released with Pending Bills', (string) $opsRes->json('html'));
        $this->assertStringContainsString('Family settling bill at Cashier', (string) $opsRes->json('html'));
    }
}
