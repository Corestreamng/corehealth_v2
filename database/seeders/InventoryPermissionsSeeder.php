<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Inventory Permissions Seeder
 *
 * Creates all necessary permissions for the new inventory management system:
 * - Purchase Orders
 * - Store Requisitions
 * - Store Workbench
 * - Expenses
 *
 * Run with: php artisan db:seed --class=InventoryPermissionsSeeder
 */
class InventoryPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // ===== PURCHASE ORDERS =====
            'purchase-orders.view' => 'View purchase orders',
            'purchase-orders.create' => 'Create purchase orders',
            'purchase-orders.edit' => 'Edit purchase orders',
            'purchase-orders.delete' => 'Delete purchase orders',
            'purchase-orders.submit' => 'Submit purchase orders for approval',
            'purchase-orders.approve' => 'Approve purchase orders',
            'purchase-orders.receive' => 'Receive items from purchase orders',
            'purchase-orders.cancel' => 'Cancel purchase orders',

            // ===== STORE REQUISITIONS =====
            'requisitions.view' => 'View store requisitions',
            'requisitions.create' => 'Create store requisitions',
            'requisitions.approve' => 'Approve store requisitions',
            'requisitions.reject' => 'Reject store requisitions',
            'requisitions.fulfill' => 'Fulfill store requisitions',
            'requisitions.cancel' => 'Cancel store requisitions',

            // ===== STORE WORKBENCH =====
            'store-workbench.view' => 'View store workbench',
            'store-workbench.manage-batches' => 'Manage stock batches',
            'store-workbench.adjust-stock' => 'Adjust stock quantities',
            'store-workbench.write-off' => 'Write off expired/damaged stock',
            'store-workbench.manual-batch' => 'Create manual stock batches',
            'store-workbench.view-reports' => 'View inventory reports',

            // ===== EXPENSES =====
            'expenses.view' => 'View expenses',
            'expenses.create' => 'Create expenses',
            'expenses.edit' => 'Edit expenses',
            'expenses.delete' => 'Delete expenses',
            'expenses.approve' => 'Approve expenses',
            'expenses.reject' => 'Reject expenses',
            'expenses.void' => 'Void expenses',
            'expenses.view-reports' => 'View expense reports',

            // ===== STOCK MANAGEMENT (GENERAL) =====
            'stock.view' => 'View stock levels',
            'stock.transfer' => 'Transfer stock between stores',
            'stock.dispense-with-batch' => 'Dispense items with batch selection',

            // ===== PHARMACY RETURNS =====
            'pharmacy.returns.view' => 'View pharmacy returns',
            'pharmacy.returns.create' => 'Create pharmacy returns',
            'pharmacy.returns.approve' => 'Approve pharmacy returns',
            'pharmacy.returns.reject' => 'Reject pharmacy returns',
            'pharmacy.returns.process' => 'Process refunds for returns',

            // ===== PHARMACY DAMAGES =====
            'pharmacy.damages.view' => 'View pharmacy damage reports',
            'pharmacy.damages.create' => 'Record pharmacy damage reports',
            'pharmacy.damages.approve' => 'Approve pharmacy damage reports',
            'pharmacy.damages.reject' => 'Reject pharmacy damage reports',

            // ===== PHARMACY REPORTS =====
            'pharmacy.reports.stock' => 'View pharmacy stock reports',
            'pharmacy.reports.valuation' => 'View pharmacy stock valuation',
            'pharmacy.reports.expiring' => 'View expiring stock reports',
            'pharmacy.reports.export' => 'Export pharmacy reports',
        ];

        foreach ($permissions as $name => $description) {
            Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web']
            );
            $this->command?->info("Created permission: {$name}");
        }

        // Assign permissions to roles
        $this->assignPermissionsToRoles();

        $this->command?->info('Inventory permissions seeded successfully!');
    }

    /**
     * Assign permissions to existing roles
     */
    private function assignPermissionsToRoles(): void
    {
        // Admin / SuperAdmin roles - get all permissions
        foreach (Role::whereIn('name', ['admin', 'ADMIN', 'SUPERADMIN', 'super-admin'])->get() as $adminRole) {
            $adminRole->givePermissionTo(Permission::where('name', 'like', 'purchase-orders.%')->pluck('name'));
            $adminRole->givePermissionTo(Permission::where('name', 'like', 'requisitions.%')->pluck('name'));
            $adminRole->givePermissionTo(Permission::where('name', 'like', 'store-workbench.%')->pluck('name'));
            $adminRole->givePermissionTo(Permission::where('name', 'like', 'expenses.%')->pluck('name'));
            $adminRole->givePermissionTo(Permission::where('name', 'like', 'stock.%')->pluck('name'));
            $adminRole->givePermissionTo(Permission::where('name', 'like', 'pharmacy.%')->pluck('name'));
            $this->command?->info("Assigned all inventory permissions to {$adminRole->name} role");
        }

        // Pharmacist role
        $pharmacistRole = Role::whereIn('name', ['PHARMACIST', 'pharmacist'])->first();
        if ($pharmacistRole) {
            $pharmacistRole->givePermissionTo([
                'purchase-orders.view',
                'requisitions.view',
                'requisitions.create',
                'store-workbench.view',
                'stock.view',
                'stock.dispense-with-batch',
                'pharmacy.returns.view',
                'pharmacy.returns.create',
                'pharmacy.damages.view',
                'pharmacy.damages.create',
                'pharmacy.reports.stock',
                'pharmacy.reports.valuation',
                'pharmacy.reports.expiring',
                'pharmacy.reports.export',
            ]);
            $this->command?->info('Assigned pharmacy permissions to pharmacist role');
        }

        // Canonical STORE role (and legacy store-manager alias if present)
        foreach (Role::whereIn('name', ['STORE', 'store-manager'])->get() as $storeRole) {
            $storeRole->givePermissionTo([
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
                'store-workbench.view',
                'store-workbench.manage-batches',
                'store-workbench.adjust-stock',
                'store-workbench.write-off',
                'store-workbench.manual-batch',
                'store-workbench.view-reports',
                'expenses.view',
                'expenses.create',
                'expenses.edit',
                'expenses.view-reports',
                'stock.view',
                'stock.transfer',
            ]);
            $this->command?->info("Assigned store management permissions to {$storeRole->name} role");
        }

        // Canonical ACCOUNTS role (and legacy accountant alias if present)
        foreach (Role::whereIn('name', ['ACCOUNTS', 'accountant'])->get() as $accountantRole) {
            $accountantRole->givePermissionTo([
                'purchase-orders.view',
                'purchase-orders.approve',
                'purchase-orders.cancel',
                'expenses.view',
                'expenses.create',
                'expenses.edit',
                'expenses.delete',
                'expenses.approve',
                'expenses.reject',
                'expenses.void',
                'expenses.view-reports',
                'stock.view',
            ]);
            $this->command?->info("Assigned accounting/expense permissions to {$accountantRole->name} role");
        }

        // Procurement role (if exists)
        $procurementRole = Role::where('name', 'procurement')->first();
        if ($procurementRole) {
            $procurementRole->givePermissionTo([
                'purchase-orders.view',
                'purchase-orders.create',
                'purchase-orders.edit',
                'purchase-orders.submit',
                'purchase-orders.receive',
                'requisitions.view',
                'store-workbench.view',
                'stock.view',
            ]);
            $this->command?->info('Assigned procurement permissions to procurement role');
        }

        // Nurse role
        $nurseRole = Role::whereIn('name', ['NURSE', 'nurse'])->first();
        if ($nurseRole) {
            $nurseRole->givePermissionTo([
                'requisitions.view',
                'requisitions.create',
                'stock.view',
            ]);
            $this->command?->info('Assigned basic inventory permissions to nurse role');
        }
    }
}
