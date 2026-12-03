<?php

namespace Tests\Feature\HMO;

use App\Helpers\HmoHelper;
use App\Models\Hmo;
use App\Models\HmoScheme;
use App\Models\HmoTariff;
use App\Models\Patient;
use App\Models\Product;
use App\Models\User;
use Tests\TestCase;

/**
 * Private patients (no HMO, or an HMO in the Self/Private "SELF" scheme) never get a tariff.
 */
class PrivatePatientNoTariffTest extends TestCase
{
    private function selfHmo(): Hmo
    {
        $scheme = HmoScheme::firstOrCreate(
            ['code' => HmoHelper::SELF_PAY_SCHEME_CODE],
            ['name' => 'Self/Private', 'status' => 1]
        );
        HmoHelper::flushPrivateHmoCache();

        return Hmo::withoutEvents(fn () => Hmo::create([
            'name' => 'Private Test ' . uniqid(),
            'hmo_scheme_id' => $scheme->id,
            'status' => 1,
        ]));
    }

    private function insuredHmo(): Hmo
    {
        $scheme = HmoScheme::create(['name' => 'Insured Test ' . uniqid(), 'code' => 'INS_' . uniqid(), 'status' => 1]);

        return Hmo::withoutEvents(fn () => Hmo::create([
            'name' => 'Insured HMO ' . uniqid(),
            'hmo_scheme_id' => $scheme->id,
            'status' => 1,
        ]));
    }

    private function patientOn(?int $hmoId): Patient
    {
        $user = User::factory()->create(['status' => 1]);

        return Patient::create(['user_id' => $user->id, 'hmo_id' => $hmoId]);
    }

    public function test_private_hmo_detection(): void
    {
        $self = $this->selfHmo();
        $insured = $this->insuredHmo();

        $this->assertTrue(HmoHelper::isPrivateHmo(null));
        $this->assertTrue(HmoHelper::isPrivateHmo($self->id));
        $this->assertFalse(HmoHelper::isPrivateHmo($insured->id));
        $this->assertTrue(HmoHelper::isPrivatePatient($this->patientOn($self->id)));
        $this->assertTrue(HmoHelper::isPrivatePatient($this->patientOn(null)));
        $this->assertFalse(HmoHelper::isPrivatePatient($this->patientOn($insured->id)));
    }

    public function test_insured_scope_excludes_self_pay_hmos(): void
    {
        $self = $this->selfHmo();
        $insured = $this->insuredHmo();
        $ids = Hmo::insured()->pluck('id')->all();

        $this->assertNotContains($self->id, $ids);
        $this->assertContains($insured->id, $ids);
    }

    public function test_apply_hmo_tariff_returns_null_for_self_pay_patient(): void
    {
        $self = $this->selfHmo();
        $product = Product::withoutGlobalScope('active')->first();
        if (!$product) {
            $this->markTestSkipped('No product in the test database.');
        }

        // Even a stray tariff row (inserted directly) is ignored for SELF patients.
        \DB::table('hmo_tariffs')->insert([
            'hmo_id' => $self->id, 'product_id' => $product->id, 'service_id' => null,
            'payable_amount' => 1, 'claims_amount' => 999, 'coverage_mode' => 'primary',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $patient = $this->patientOn($self->id);
        $this->assertNull(HmoHelper::applyHmoTariff($patient->id, $product->id, null));
        $this->assertSame([], HmoHelper::batchPreviewTariffs($self->id, [$product->id])['products']);
    }

    public function test_tariff_rows_are_never_saved_for_self_pay_hmos(): void
    {
        $self = $this->selfHmo();
        $insured = $this->insuredHmo();
        $product = Product::withoutGlobalScope('active')->first();
        if (!$product) {
            $this->markTestSkipped('No product in the test database.');
        }

        $refused = new HmoTariff(['hmo_id' => $self->id, 'product_id' => $product->id, 'payable_amount' => 10, 'claims_amount' => 5, 'coverage_mode' => 'primary']);
        $this->assertFalse($refused->save());
        $this->assertDatabaseMissing('hmo_tariffs', ['hmo_id' => $self->id, 'product_id' => $product->id]);

        $accepted = new HmoTariff(['hmo_id' => $insured->id, 'product_id' => $product->id, 'payable_amount' => 10, 'claims_amount' => 5, 'coverage_mode' => 'primary']);
        $this->assertTrue($accepted->save());
    }
}
