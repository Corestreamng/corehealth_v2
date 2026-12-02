<?php

namespace Tests\Feature\Accounting;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountsAndStoreRolePermissionsTest extends TestCase
{
    public function test_accounts_role_has_all_default_accounting_and_expense_permissions(): void
    {
        $role = Role::where('name', 'ACCOUNTS')->where('guard_name', 'web')->first();
        $this->assertNotNull($role, 'ACCOUNTS role must exist.');

        $expectedPermissions = [
            'journal.view',
            'periods.view',
            'periods.create',
            'periods.close',
            'accounting.journal.view',
            'accounting.journal.create',
            'accounting.journal.edit',
            'accounting.journal.delete',
            'accounting.journal.submit',
            'accounting.journal.approve',
            'accounting.journal.reject',
            'accounting.journal.post',
            'accounting.journal.reverse',
            'accounting.journal.request-edit',
            'accounts.view',
            'accounts.create',
            'accounts.edit',
            'accounting.accounts.view',
            'accounting.accounts.create',
            'accounting.accounts.edit',
            'accounting.accounts.deactivate',
            'reports.view',
            'reports.trial-balance',
            'reports.profit-loss',
            'reports.balance-sheet',
            'reports.cash-flow',
            'reports.general-ledger',
            'reports.account-activity',
            'reports.daily-audit',
            'accounting.reports.view',
            'accounting.reports.export',
            'accounting.reports.drill-down',
            'credit-notes.view',
            'credit-notes.create',
            'credit-notes.edit',
            'credit-notes.approve',
            'credit-notes.apply',
            'accounting.opening-balances.view',
            'accounting.opening-balances.create',
            'expenses.view',
            'expenses.create',
            'expenses.edit',
            'expenses.approve',
            'expenses.void',
            'purchase-orders.view',
            'purchase-orders.approve',
            'see-accounts',
        ];

        $user = User::factory()->create(['status' => 1, 'is_admin' => 0]);
        $user->assignRole($role);

        foreach ($expectedPermissions as $permission) {
            $this->assertTrue(
                $user->can($permission),
                "ACCOUNTS user should have permission '{$permission}'."
            );
        }

        foreach ([
            route('accounting.dashboard'),
            route('accounting.journal-entries.index'),
            route('accounting.chart-of-accounts.index'),
            route('accounting.reports.index'),
            route('accounting.credit-notes.index'),
            route('accounting.periods'),
            route('inventory.expenses.index'),
            route('inventory.expenses.create'),
            route('inventory.purchase-orders.index'),
        ] as $url) {
            $response = $this->actingAs($user)->get($url);
            $this->assertNotEquals(403, $response->status(), "ACCOUNTS user received 403 on {$url}");
            $this->assertEquals(200, $response->status(), "Expected 200 for ACCOUNTS user on {$url}");
        }
    }

    public function test_store_role_has_all_default_inventory_governance_and_expense_permissions(): void
    {
        $role = Role::where('name', 'STORE')->where('guard_name', 'web')->first();
        $this->assertNotNull($role, 'STORE role must exist.');

        $expectedPermissions = [
            'store-workbench.view',
            'store-workbench.manage-batches',
            'store-workbench.adjust-stock',
            'store-workbench.write-off',
            'store-workbench.manual-batch',
            'store-workbench.view-reports',
            'stock.view',
            'stock.transfer',
            'store-governance.view',
            'stores.candidate-all',
            'store-context.change-manual',
            'store-context.use-cross-department',
            'store-policy.over-receive',
            'store-policy.override-fifo',
            'store-policy.override-lane',
            'purchase-orders.view',
            'purchase-orders.create',
            'purchase-orders.edit',
            'purchase-orders.submit',
            'purchase-orders.approve',
            'purchase-orders.receive',
            'purchase-orders.cancel',
            'requisitions.view',
            'requisitions.create',
            'requisitions.approve',
            'requisitions.reject',
            'requisitions.fulfill',
            'requisitions.cancel',
            'requisition-lane-allowed',
            'can-approve-requisition-for-store',
            'expenses.view',
            'expenses.create',
            'expenses.edit',
            'expenses.view-reports',
            'can-manage-store',
            'can-manage-products',
            'can-manage-product-categories',
        ];

        $user = User::factory()->create(['status' => 1, 'is_admin' => 0]);
        $user->assignRole($role);

        foreach ($expectedPermissions as $permission) {
            $this->assertTrue(
                $user->can($permission),
                "STORE user should have permission '{$permission}'."
            );
        }

        foreach ([
            route('inventory.store-workbench.index'),
            route('inventory.purchase-orders.index'),
            route('inventory.purchase-orders.create'),
            route('inventory.requisitions.create'),
            route('inventory.expenses.index'),
            route('inventory.expenses.create'),
            route('inventory.config.store-governance.index'),
        ] as $url) {
            $response = $this->actingAs($user)->get($url);
            $this->assertNotEquals(403, $response->status(), "STORE user received 403 on {$url}");
            $this->assertEquals(200, $response->status(), "Expected 200 for STORE user on {$url}");
        }
    }
}
