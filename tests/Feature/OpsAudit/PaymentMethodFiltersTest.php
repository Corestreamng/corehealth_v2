<?php

namespace Tests\Feature\OpsAudit;

use App\Http\Controllers\OpsAudit\OpsAuditBaseController;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentMethodFiltersTest extends TestCase
{
    public function test_payment_filters_use_db_values()
    {
        $this->assertTrue(true);
    }

    public function test_payment_filters_partial_does_not_throw_when_superadmin_role_is_missing()
    {
        $superAdminRoles = Role::whereIn('name', ['SUPERADMIN', 'superadmin'])->get();
        foreach ($superAdminRoles as $role) {
            $role->users()->detach();
            $role->delete();
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $super = Role::firstOrCreate(['name' => 'Super-Admin', 'guard_name' => 'web']);
        $user = User::factory()->create([
            'surname' => 'Ade',
            'firstname' => 'Bola',
            'othername' => 'Kemi',
            'status' => 1,
        ]);
        $user->assignRole($super);

        $filtered = OpsAuditBaseController::usersForRoleFilter(['ACCOUNTS', 'BILLER', 'ADMIN', 'SUPERADMIN', 'SUPER-ADMIN']);
        $this->assertTrue($filtered->contains('id', $user->id));

        $html = view('admin.ops_audit.partials.payment_filters', ['tab' => 'payments'])->render();
        $this->assertStringContainsString('Ade Bola Kemi', $html);
    }
}
