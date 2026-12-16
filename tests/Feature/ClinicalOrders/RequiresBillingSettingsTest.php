<?php

namespace Tests\Feature\ClinicalOrders;

use App\Helpers\HmoHelper;
use App\Models\ApplicationStatu;
use App\Models\Encounter;
use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\ClinicalOrderBillingService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Hospital Config "Lab / Imaging / Prescriptions require billing" switches.
 */
class RequiresBillingSettingsTest extends TestCase
{
    private Encounter $encounter;

    private int $serviceId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $serviceId = Service::query()->where('status', 1)->whereHas('price')->value('id');
        $product = Product::query()->where('status', 1)->whereHas('price')->first();
        if (!$serviceId || !$product || !ApplicationStatu::first()) {
            $this->markTestSkipped('Needs an active priced service, a priced product and application settings.');
        }
        $this->serviceId = (int) $serviceId;
        $this->product = $product;

        // A private (no HMO) patient so pricing is the standard price.
        $patientUser = User::factory()->create(['status' => 1]);
        $patient = Patient::create(['user_id' => $patientUser->id, 'hmo_id' => null]);
        $this->encounter = Encounter::create(['patient_id' => $patient->id, 'doctor_id' => 1]);

        $role = Role::where('name', 'SUPERADMIN')->exists() ? 'SUPERADMIN' : 'DOCTOR';
        $doctor = User::factory()->create(['status' => 1]);
        $doctor->assignRole($role);
        $this->actingAs($doctor);
    }

    protected function tearDown(): void
    {
        // appsettings() caches in a static and in Cache: put the defaults back before the
        // transaction rolls back so later tests never see a switched-off department.
        if (isset($this->encounter)) {
            $this->setBilling(true, true, true);
            $this->setDefaultQtyToOne(true);
        }
        parent::tearDown();
    }

    private function setBilling(bool $lab, bool $imaging, bool $pharmacy): void
    {
        ApplicationStatu::first()->update([
            'lab_requires_billing' => $lab,
            'imaging_requires_billing' => $imaging,
            'pharmacy_requires_billing' => $pharmacy,
        ]);
        appsettings(null, true);
        HmoHelper::flushPrivateHmoCache();
    }

    private function setDefaultQtyToOne(bool $on): void
    {
        ApplicationStatu::first()->update(['pharmacy_default_qty_to_one' => $on]);
        appsettings(null, true);
    }

    public function test_billing_on_keeps_orders_in_the_billing_queue(): void
    {
        $this->setBilling(true, true, true);

        $lab = $this->postJson("/encounters/{$this->encounter->id}/add-lab", ['service_id' => $this->serviceId])->json('id');
        $this->assertEquals(1, (int) LabServiceRequest::find($lab)->status);
        $this->assertNull(LabServiceRequest::find($lab)->service_request_id);
    }

    public function test_lab_and_imaging_are_billed_at_ordering_when_billing_is_off(): void
    {
        $this->setBilling(false, false, true);

        $labId = $this->postJson("/encounters/{$this->encounter->id}/add-lab", ['service_id' => $this->serviceId])
            ->assertOk()->json('id');
        $lab = LabServiceRequest::find($labId);
        $this->assertEquals(2, (int) $lab->status, 'Lab goes straight to Sample Collection');
        $this->assertNotNull($lab->service_request_id);
        $bill = ProductOrServiceRequest::find($lab->service_request_id);
        $this->assertNull($bill->payment_id, 'The bill still has to be paid before the sample is taken');
        if ((float) $bill->payable_amount > 0) {
            $this->assertFalse(HmoHelper::canDeliverService($bill)['can_deliver'], 'Unpaid bill still blocks delivery');
        }

        $imgId = $this->postJson("/encounters/{$this->encounter->id}/add-imaging", ['service_id' => $this->serviceId])
            ->assertOk()->json('id');
        $this->assertEquals(2, (int) ImagingServiceRequest::find($imgId)->status, 'Imaging goes straight to Results');
    }

    public function test_free_form_lab_is_never_auto_billed(): void
    {
        $this->setBilling(false, false, false);

        $labId = $this->postJson("/encounters/{$this->encounter->id}/add-lab", ['service_id' => 'FF_Outside test'])->json('id');
        $lab = LabServiceRequest::find($labId);
        $this->assertEquals(1, (int) $lab->status);
        $this->assertNull($lab->service_request_id);
    }

    public function test_prescription_with_pack_breakdown_is_billed_for_the_base_units(): void
    {
        $this->setBilling(true, true, false);

        $box = ProductPackaging::create([
            'product_id' => $this->product->id, 'name' => 'TestBox', 'level' => 9,
            'units_in_parent' => 10, 'base_unit_qty' => 10,
        ]);

        $resp = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD',
            'qty' => 9999, // ignored: the server recomputes from the breakdown
            'packaging_breakdown' => [
                ['packaging_id' => $box->id, 'count' => 2],
                ['packaging_id' => null, 'count' => 3],
            ],
        ])->assertOk();

        $presc = ProductRequest::find($resp->json('id'));
        $this->assertEquals(23, (int) $presc->qty);
        $this->assertEquals($box->id, (int) $presc->packaging_id);
        $this->assertEquals(2, (int) $presc->status, 'Prescription goes straight to Dispense');
        $bill = ProductOrServiceRequest::find($presc->product_request_id);
        $this->assertEquals(23, (int) $bill->qty);
        $price = (float) optional($this->product->price)->current_sale_price;
        $this->assertEqualsWithDelta($price * 23, (float) $bill->payable_amount, 0.01);
    }

    public function test_quantity_is_required_when_prescriptions_are_billed_at_ordering(): void
    {
        $this->setBilling(true, true, false);
        $this->setDefaultQtyToOne(false);

        $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD',
        ])->assertStatus(422)->assertJsonPath('code', 'qty_required');

        // Free-form items are not billed, so they need no quantity.
        $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => 'FF_Herbal tea',
            'dose' => 'as needed',
        ])->assertOk();

        // With the billing stage on, the quantity stays optional.
        $this->setBilling(true, true, true);
        $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD',
        ])->assertOk();
    }

    public function test_simple_mode_dose_text_with_quantity_is_billed(): void
    {
        $this->setBilling(true, true, false);

        $id = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '400mg TDS x 5 days',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 15]],
        ])->assertOk()->json('id');

        $presc = ProductRequest::find($id);
        $this->assertSame('400mg TDS x 5 days', $presc->dose);
        $this->assertEquals(15, (int) $presc->qty);
        $this->assertEquals(2, (int) $presc->status);
    }

    public function test_quantity_set_later_through_the_dose_save_bills_then_reprices(): void
    {
        $this->setBilling(true, true, false);

        // Billing at ordering: the kit places the order with its first quantity.
        $id = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id, 'dose' => '',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 10]],
        ])->assertOk()->json('id');

        $resp = $this->putJson("/encounters/{$this->encounter->id}/prescriptions/{$id}/dose", [
            'dose' => '1 tab BD x 5 days',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 10]],
        ])->assertOk();
        $this->assertSame(2, $resp->json('status'));
        $presc = ProductRequest::find($id);
        $bill = ProductOrServiceRequest::find($presc->product_request_id);
        $this->assertEquals(10, (int) $bill->qty);

        // Changed while still unpaid: the bill follows.
        $this->putJson("/encounters/{$this->encounter->id}/prescriptions/{$id}/dose", [
            'dose' => '1 tab BD x 7 days',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 14]],
        ])->assertOk();
        $bill->refresh();
        $this->assertEquals(14, (int) $bill->qty);
        $price = (float) optional($this->product->price)->current_sale_price;
        $this->assertEqualsWithDelta($price * 14, (float) $bill->payable_amount, 0.01);

        // Paid: the prescriber can no longer change what was charged.
        $bill->update(['payment_id' => 999999999]);
        $this->putJson("/encounters/{$this->encounter->id}/prescriptions/{$id}/dose", [
            'dose' => '1 tab BD x 9 days',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 18]],
        ])->assertOk();
        $this->assertEquals(14, (int) $bill->fresh()->qty);
        $this->assertEquals(14, (int) ProductRequest::find($id)->qty, "Prescription and bill stay in step");
    }

    public function test_batch_save_takes_a_quantity_per_row_and_requires_it_when_billing_is_off(): void
    {
        $this->setBilling(true, true, false);
        $this->setDefaultQtyToOne(false);
        $url = "/encounters/{$this->encounter->id}/save-prescriptions";
        $drug = Product::query()->where('status', 1)->where('product_type', 'drug')->whereHas('price')->first();
        if (!$drug) {
            $this->markTestSkipped('Needs a priced drug.');
        }

        $this->postJson($url, [
            'consult_presc_id' => [$drug->id],
            'consult_presc_dose' => ['1 tab BD'],
        ])->assertStatus(422)->assertJsonPath('code', 'qty_required');

        $this->postJson($url, [
            'consult_presc_id' => [$drug->id, 'FF_Herbal tea'],
            'consult_presc_dose' => ['1 tab BD', 'as needed'],
            'consult_presc_packs' => [json_encode([['packaging_id' => '', 'count' => 12]]), null],
        ])->assertOk();

        $presc = ProductRequest::where('encounter_id', $this->encounter->id)->where('product_id', $drug->id)->first();
        $this->assertEquals(12, (int) $presc->qty);
        $this->assertEquals(2, (int) $presc->status, 'Billed at ordering');
    }

    public function test_pack_breakdown_ignores_levels_of_other_products(): void
    {
        $other = Product::query()->where('id', '!=', $this->product->id)->first();
        $foreign = ProductPackaging::create([
            'product_id' => $other->id, 'name' => 'Foreign', 'level' => 9, 'units_in_parent' => 50, 'base_unit_qty' => 50,
        ]);

        $resolved = ClinicalOrderBillingService::resolvePackQuantity($this->product->id, [
            ['packaging_id' => $foreign->id, 'count' => 1],
            ['packaging_id' => null, 'count' => 4],
        ]);
        $this->assertEquals(4, $resolved['qty']);
        $this->assertNull($resolved['packaging_id']);
    }

    public function test_default_qty_to_one_keeps_real_quantity_at_one_regardless_of_dose_string(): void
    {
        $this->setBilling(true, true, false);
        $this->setDefaultQtyToOne(true);
        $this->assertTrue((bool) appsettings('pharmacy_default_qty_to_one'));

        // Dose string carries a calculated Qty: 60, but the real quantity defaults to 1 and is billed.
        $id = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD | 30 days | Qty: 60',
        ])->assertOk()->json('id');
        $presc = ProductRequest::find($id);
        $this->assertEquals(1, (int) $presc->qty);
        $this->assertSame('1 tab BD | 30 days | Qty: 60', $presc->dose);
        $this->assertEquals(2, (int) $presc->status, 'Billed at ordering with the default quantity');
        $bill = ProductOrServiceRequest::find($presc->product_request_id);
        $this->assertEquals(1, (int) $bill->qty);

        // Batch save also defaults each billed prescription to 1.
        $drug = Product::query()->where('status', 1)->where('product_type', 'drug')->whereHas('price')->first();
        if ($drug) {
            $this->postJson("/encounters/{$this->encounter->id}/save-prescriptions", [
                'consult_presc_id' => [$drug->id],
                'consult_presc_dose' => ['1 tab BD | Qty: 60'],
            ])->assertOk();
            $saved = ProductRequest::where('encounter_id', $this->encounter->id)
                ->where('product_id', $drug->id)->orderByDesc('id')->first();
            $this->assertEquals(1, (int) $saved->qty);
            $this->assertEquals(2, (int) $saved->status);
        }

        // An explicit pack quantity is still honored.
        $explicitId = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD | Qty: 60',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 12]],
        ])->assertOk()->json('id');
        $this->assertEquals(12, (int) ProductRequest::find($explicitId)->qty);
    }

    public function test_settings_are_exposed_to_clients(): void
    {
        $this->setBilling(false, true, false);
        $this->setDefaultQtyToOne(true);
        $settings = \App\Support\ClientSettings::workbench();

        $this->assertFalse($settings['lab_requires_billing']);
        $this->assertTrue($settings['imaging_requires_billing']);
        $this->assertFalse($settings['pharmacy_requires_billing']);
        $this->assertTrue($settings['pharmacy_default_qty_to_one']);

        $this->setDefaultQtyToOne(false);
        $this->assertFalse(\App\Support\ClientSettings::workbench()['pharmacy_default_qty_to_one']);
    }
}
