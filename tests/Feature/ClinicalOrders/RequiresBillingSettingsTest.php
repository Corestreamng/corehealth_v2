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

    public function test_prescription_without_quantity_waits_for_the_pharmacist(): void
    {
        $this->setBilling(true, true, false);

        $id = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD',
        ])->assertOk()->json('id');

        $this->assertEquals(1, (int) ProductRequest::find($id)->status);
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

    public function test_settings_are_exposed_to_clients(): void
    {
        $this->setBilling(false, true, false);
        $settings = \App\Support\ClientSettings::workbench();

        $this->assertFalse($settings['lab_requires_billing']);
        $this->assertTrue($settings['imaging_requires_billing']);
        $this->assertFalse($settings['pharmacy_requires_billing']);
    }
}
