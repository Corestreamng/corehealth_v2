<?php

namespace Tests\Feature\Pharmacy;

use App\Helpers\HmoHelper;
use App\Models\ApplicationStatu;
use App\Models\Encounter;
use App\Models\Patient;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\ProductRequest;
use App\Models\Store;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Server side of the pharmacy till: quantity changes in packs, the stale-dispense guard,
 * and the day key the shelf groups by.
 */
class PharmacyTillActionsTest extends TestCase
{
    private Encounter $encounter;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $product = Product::query()->where('status', 1)->whereHas('price')->first();
        if (!$product || !ApplicationStatu::first()) {
            $this->markTestSkipped('Needs a priced product and application settings.');
        }
        $this->product = $product;

        $patientUser = User::factory()->create(['status' => 1]);
        $patient = Patient::create(['user_id' => $patientUser->id, 'hmo_id' => null]);
        $this->encounter = Encounter::create(['patient_id' => $patient->id, 'doctor_id' => 1]);

        $role = Role::where('name', 'SUPERADMIN')->exists() ? 'SUPERADMIN' : 'PHARMACIST';
        $user = User::factory()->create(['status' => 1]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        if (isset($this->encounter)) {
            $this->setPharmacyBilling(true);
        }
        parent::tearDown();
    }

    private function setPharmacyBilling(bool $on): void
    {
        ApplicationStatu::first()->update(['pharmacy_requires_billing' => $on]);
        appsettings(null, true);
        HmoHelper::flushPrivateHmoCache();
    }

    /** A billed, unpaid prescription for $qty base units. */
    private function billedPrescription(int $qty): ProductRequest
    {
        $this->setPharmacyBilling(false);
        $id = $this->postJson("/encounters/{$this->encounter->id}/add-prescription", [
            'product_id' => $this->product->id,
            'dose' => '1 tab BD',
            'packaging_breakdown' => [['packaging_id' => '', 'count' => $qty]],
        ])->assertOk()->json('id');

        $presc = ProductRequest::find($id);
        $this->assertEquals(2, (int) $presc->status);

        return $presc;
    }

    public function test_quantity_change_in_packs_reprices_the_unpaid_bill(): void
    {
        $presc = $this->billedPrescription(5);
        $box = ProductPackaging::create([
            'product_id' => $this->product->id, 'name' => 'TillBox', 'level' => 9,
            'units_in_parent' => 10, 'base_unit_qty' => 10,
        ]);

        $resp = $this->postJson(route('pharmacy.adjust-quantity', $presc->id), [
            'packaging_breakdown' => [
                ['packaging_id' => $box->id, 'count' => 2],
                ['packaging_id' => '', 'count' => 3],
            ],
            'adjustment_reason' => 'Quantity changed at the till',
        ]);
        $resp->assertOk()->assertJsonPath('success', true);
        $this->assertEquals(23, (int) $resp->json('new_qty'));

        $presc->refresh();
        $this->assertEquals(23, (int) $presc->qty);
        $this->assertEquals($box->id, (int) $presc->packaging_id);
        $this->assertCount(2, $presc->packaging_breakdown);

        $bill = ProductOrServiceRequest::find($presc->product_request_id);
        $this->assertEquals(23, (int) $bill->qty);
        $price = (float) optional($this->product->price)->current_sale_price;
        $this->assertEqualsWithDelta($price * 23, (float) $bill->payable_amount, 0.01);
    }

    public function test_same_total_in_different_packs_only_records_the_packs(): void
    {
        $presc = $this->billedPrescription(10);
        $box = ProductPackaging::create([
            'product_id' => $this->product->id, 'name' => 'TillBox', 'level' => 9,
            'units_in_parent' => 10, 'base_unit_qty' => 10,
        ]);

        $this->postJson(route('pharmacy.adjust-quantity', $presc->id), [
            'packaging_breakdown' => [['packaging_id' => $box->id, 'count' => 1]],
            'adjustment_reason' => 'Quantity changed at the till',
        ])->assertOk()->assertJsonPath('success', true);

        $presc->refresh();
        $this->assertEquals(10, (int) $presc->qty);
        $this->assertEquals($box->id, (int) $presc->packaging_id);
        $this->assertNull($presc->qty_adjusted_from, 'No quantity change was recorded');
    }

    public function test_a_paid_bill_quantity_cannot_be_changed_at_the_till(): void
    {
        $presc = $this->billedPrescription(5);
        ProductOrServiceRequest::find($presc->product_request_id)->update(['payment_id' => 999999999]);

        $this->postJson(route('pharmacy.adjust-quantity', $presc->id), [
            'packaging_breakdown' => [['packaging_id' => '', 'count' => 8]],
            'adjustment_reason' => 'Quantity changed at the till',
        ])->assertStatus(422);
        $this->assertEquals(5, (int) $presc->fresh()->qty);
    }

    public function test_dispense_refuses_an_item_whose_quantity_changed_since_it_was_bagged(): void
    {
        $presc = $this->billedPrescription(5);
        $store = Store::query()->first() ?? Store::create(['store_name' => 'Till Test Store']);

        $resp = $this->postJson(route('pharmacy.dispense-with-batch'), [
            'patient_id' => $presc->patient_id,
            'product_request_ids' => [$presc->id],
            'store_id' => $store->id,
            'expected_qty' => [$presc->id => 3],
        ]);
        $resp->assertStatus(422);
        $this->assertTrue((bool) $resp->json('validation_errors.0.stale'));
        $this->assertEquals(2, (int) $presc->fresh()->status, 'Nothing was dispensed');
    }

    public function test_shelf_lists_carry_the_request_day(): void
    {
        $presc = $this->billedPrescription(5);

        $row = collect($this->getJson("/prescReadyList/{$presc->patient_id}?draw=1&start=0&length=25")->json('data'))
            ->firstWhere('id', $presc->id)
            ?? collect($this->getJson("/prescPendingList/{$presc->patient_id}?draw=1&start=0&length=25")->json('data'))->firstWhere('id', $presc->id);

        $this->assertNotNull($row, 'The billed item is on the Pending or Ready shelf');
        $this->assertSame($presc->created_at->format('Y-m-d'), $row['day']);

        $data = $this->getJson("/pharmacy-workbench/patient/{$presc->patient_id}/prescription-data")->assertOk()->json('items');
        $item = collect($data)->firstWhere('id', $presc->id);
        $this->assertSame($presc->created_at->format('Y-m-d'), $item['day']);
    }

    public function test_a_zero_bill_is_ready_to_dispense(): void
    {
        $presc = $this->billedPrescription(5);
        ProductOrServiceRequest::find($presc->product_request_id)->update(['payable_amount' => 0, 'claims_amount' => 0]);

        $ready = collect($this->getJson("/prescReadyList/{$presc->patient_id}?draw=1&start=0&length=25")->assertOk()->json('data'));
        $this->assertNotNull($ready->firstWhere('id', $presc->id), 'A ₦0 bill is on the Ready shelf');

        $pending = collect($this->getJson("/prescPendingList/{$presc->patient_id}?draw=1&start=0&length=25")->assertOk()->json('data'));
        $this->assertNull($pending->firstWhere('id', $presc->id), 'and not on hold');

        $data = $this->getJson("/pharmacy-workbench/patient/{$presc->patient_id}/prescription-data")->assertOk();
        $this->assertTrue((bool) collect($data->json('items'))->firstWhere('id', $presc->id)['is_ready']);
    }
}
