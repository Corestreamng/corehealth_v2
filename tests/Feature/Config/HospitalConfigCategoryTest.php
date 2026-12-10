<?php

namespace Tests\Feature\Config;

use App\Models\ApplicationStatu;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HospitalConfigCategoryTest extends TestCase
{
    public function test_category_update_does_not_reset_other_categories(): void
    {
        $admin = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['SUPERADMIN', 'ADMIN']))->first();
        if (!$admin) {
            $this->markTestSkipped('No SUPERADMIN or ADMIN user in test DB.');
        }

        $config = ApplicationStatu::first();
        $config->update([
            'chat_enabled' => true,
            'allow_piece_sale' => true,
            'lab_requires_billing' => true,
        ]);

        $response = $this->actingAs($admin)->put(route('hospital-config.update-category', 'billing'), [
            'walkin_biller_enabled' => '1',
            'walkin_reception_enabled' => '1',
            // lab_requires_billing intentionally omitted (= false)
        ]);

        $response->assertRedirect(route('hospital-config.index') . '#cat-billing');

        $fresh = $config->fresh();
        $this->assertFalse((bool) $fresh->lab_requires_billing);
        $this->assertTrue((bool) $fresh->chat_enabled, 'Other category checkbox chat_enabled must remain untouched');
        $this->assertTrue((bool) $fresh->allow_piece_sale, 'Other category checkbox allow_piece_sale must remain untouched');
    }

    public function test_mobile_hospital_config_get_and_category_put(): void
    {
        $admin = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['SUPERADMIN', 'ADMIN']))->first();
        if (!$admin) {
            $this->markTestSkipped('No SUPERADMIN or ADMIN user in test DB.');
        }

        Auth::login($admin);

        $get = $this->actingAs($admin, 'sanctum')->getJson('/api/mobile/admin/hospital-config');
        $get->assertStatus(200)->assertJsonPath('success', true);

        $put = $this->actingAs($admin, 'sanctum')->putJson('/api/mobile/admin/hospital-config/category/billing', [
            'lab_requires_billing' => false,
            'imaging_requires_billing' => true,
            'pharmacy_requires_billing' => true,
            'nursing_billing_mode' => 'sheet',
        ]);
        $put->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.lab_requires_billing', false);
    }

    public function test_system_category_saves_auto_backup_flexibilities(): void
    {
        $admin = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['SUPERADMIN', 'ADMIN']))->first();
        if (!$admin) {
            $this->markTestSkipped('No SUPERADMIN or ADMIN user in test DB.');
        }

        $response = $this->actingAs($admin)->put(route('hospital-config.update-category', 'system'), [
            'active' => '1',
            'debug_mode' => '0',
            'backup_compression' => '1',
            'backup_retention_days' => '14',
            // auto_backup_enabled, backup_auto_prune, backup_replicate_external omitted (= false)
        ]);

        $response->assertRedirect(route('hospital-config.index') . '#cat-system');

        $fresh = ApplicationStatu::first()->fresh();
        $this->assertFalse((bool) $fresh->auto_backup_enabled);
        $this->assertSame(14, (int) $fresh->backup_retention_days);
        $this->assertFalse((bool) $fresh->backup_auto_prune);
        $this->assertFalse((bool) $fresh->backup_replicate_external);
        $this->assertTrue((bool) $fresh->backup_compression);
    }
}
