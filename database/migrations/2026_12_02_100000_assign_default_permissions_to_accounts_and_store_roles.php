<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Ensure canonical ACCOUNTS and STORE roles exist and carry all default
 * permissions required by Accounting, Expenses, Purchase Orders, Store Workbench,
 * Store Governance/Context, and Requisitions routes, controllers, and Blade gates.
 */
return new class () extends Migration {
    /**
     * All permission names required across ACCOUNTS and STORE workflows.
     */
    private function allManagedPermissions(): array
    {
        return array_values(array_unique(array_merge(
            $this->accountsPermissions(),
            $this->storePermissions(),
            [
                // Admin-only / cross-module governance & accounting permissions to ensure created
                'accounting.periods.reopen',
                'accounting.settings.manage',
                'store-governance.manage',
            ]
        )));
    }

    private function accountsPermissions(): array
    {
        return [
            // Accounting Dashboard & Periods (AccountingController + AccountingPermissionSeeder)
            'journal.view',
            'periods.view',
            'periods.create',
            'periods.close',
            'accounting.periods.view',
            'accounting.periods.manage',
            'accounting.periods.close',

            // Journal Entries (JournalEntryController + MobileAccountingController)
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

            // Chart of Accounts (ChartOfAccountsController + AccountingPermissionSeeder)
            'accounts.view',
            'accounts.create',
            'accounts.edit',
            'accounting.accounts.view',
            'accounting.accounts.create',
            'accounting.accounts.edit',
            'accounting.accounts.deactivate',

            // Financial Reports (ReportController + MobileAccountingController + AccountingPermissionSeeder)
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

            // Credit Notes (CreditNoteController + AccountingPermissionSeeder)
            'credit-notes.view',
            'credit-notes.create',
            'credit-notes.edit',
            'credit-notes.approve',
            'credit-notes.apply',
            'accounting.credit-notes.view',
            'accounting.credit-notes.create',
            'accounting.credit-notes.approve',
            'accounting.credit-notes.reject',
            'accounting.credit-notes.apply',

            // Opening Balances & Settings
            'accounting.opening-balances.view',
            'accounting.opening-balances.create',
            'accounting.settings.view',

            // Expenses, Accounts Payable, Purchase Orders & Stock View
            'see-accounts',
            'expenses.view',
            'expenses.create',
            'expenses.edit',
            'expenses.delete',
            'expenses.approve',
            'expenses.reject',
            'expenses.void',
            'expenses.view-reports',
            'purchase-orders.view',
            'purchase-orders.approve',
            'purchase-orders.cancel',
            'stock.view',

            // Requisitions & Catalog Masters
            'requisitions.view',
            'requisitions.create',
            'can-manage-store',
            'can-manage-products',
            'can-manage-product-categories',
            'can-manage-services',
            'can-manage-service-categories',

            // Staff Self-Service (ESS)
            'ess.access',
            'ess.view-payslips',
            'leave-request.view-own',
            'leave-request.create-own',
            'leave-request.supervisor-approve',
            'leave-request.reject',
            'disciplinary.respond',
        ];
    }

    private function storePermissions(): array
    {
        return [
            // Store Workbench & Stock
            'store-workbench.view',
            'store-workbench.manage-batches',
            'store-workbench.adjust-stock',
            'store-workbench.write-off',
            'store-workbench.manual-batch',
            'store-workbench.view-reports',
            'stock.view',
            'stock.transfer',

            // Store Governance & Context Policies
            'store-governance.view',
            'stores.candidate-all',
            'store-context.change-manual',
            'store-context.use-cross-department',
            'store-policy.over-receive',
            'store-policy.override-fifo',
            'store-policy.override-lane',

            // Purchase Orders
            'purchase-orders.view',
            'purchase-orders.create',
            'purchase-orders.edit',
            'purchase-orders.submit',
            'purchase-orders.approve',
            'purchase-orders.receive',
            'purchase-orders.cancel',

            // Store Requisitions
            'requisitions.view',
            'requisitions.create',
            'requisitions.approve',
            'requisitions.reject',
            'requisitions.fulfill',
            'requisitions.cancel',
            'requisition-lane-allowed',
            'can-approve-requisition-for-store',

            // Expenses (Store Operations)
            'expenses.view',
            'expenses.create',
            'expenses.edit',
            'expenses.view-reports',

            // Catalog & Store Masters
            'can-manage-store',
            'can-manage-products',
            'can-manage-product-categories',
            'can-manage-services',
            'can-manage-service-categories',

            // Staff Self-Service (ESS)
            'ess.access',
            'ess.view-payslips',
            'leave-request.view-own',
            'leave-request.create-own',
            'disciplinary.respond',
        ];
    }

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $allPermissionNames = $this->allManagedPermissions();

        foreach ($allPermissionNames as $name) {
            Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
        }

        // Canonical ACCOUNTS role + any existing case/alias variant
        $accountsRole = Role::firstOrCreate([
            'name' => 'ACCOUNTS',
            'guard_name' => 'web',
        ]);
        $accountsTargets = Role::whereIn(DB::raw('LOWER(name)'), ['accounts', 'accountant'])
            ->where('guard_name', 'web')
            ->get()
            ->push($accountsRole)
            ->unique('id');

        $accountsPerms = Permission::whereIn('name', $this->accountsPermissions())
            ->where('guard_name', 'web')
            ->get();

        foreach ($accountsTargets as $role) {
            $role->givePermissionTo($accountsPerms);
        }

        // Canonical STORE role + any existing case/alias variant
        $storeRole = Role::firstOrCreate([
            'name' => 'STORE',
            'guard_name' => 'web',
        ]);
        $storeTargets = Role::whereIn(DB::raw('LOWER(name)'), ['store', 'store-manager', 'store keeper'])
            ->where('guard_name', 'web')
            ->get()
            ->push($storeRole)
            ->unique('id');

        $storePerms = Permission::whereIn('name', $this->storePermissions())
            ->where('guard_name', 'web')
            ->get();

        foreach ($storeTargets as $role) {
            $role->givePermissionTo($storePerms);
        }

        // Ensure existing Admin/SuperAdmin tiers retain every newly created permission
        $adminRoles = Role::whereIn(DB::raw('LOWER(name)'), ['admin', 'superadmin', 'super-admin'])
            ->where('guard_name', 'web')
            ->get();

        if ($adminRoles->isNotEmpty()) {
            $allPerms = Permission::whereIn('name', $allPermissionNames)
                ->where('guard_name', 'web')
                ->get();

            foreach ($adminRoles as $adminRole) {
                $adminRole->givePermissionTo($allPerms);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally left non-destructive so custom hospital permission grants
        // are never stripped during a rollback.
    }
};
