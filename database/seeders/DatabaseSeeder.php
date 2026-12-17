<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call([
            // Core Setup
            DepartmentSeeder::class,
            WardSeeder::class,
            StoreSeeder::class,

            // Permissions & Roles
            HrPermissionsSeeder::class,
            AttendancePermissionsSeeder::class,
            AccountingPermissionSeeder::class,
            InventoryPermissionsSeeder::class,
            HmoExecutiveRoleSeeder::class,
            MaternityRoleSeeder::class,
            SurgeryRoleSeeder::class,
            // Store Governance — must run after stores + roles exist
            StoreGovernanceSeeder::class,
            StoreGovernancePermissionsSeeder::class,
            CanonicalStoresSeeder::class,

            // HR Reference Data (must run after permissions)
            HrReferenceDataSeeder::class,

            // Accounting
            ChartOfAccountsSeeder::class,
            SalariesPayableAccountSeeder::class,
            FixedAssetCategorySeeder::class,

            // HMO
            HmoSchemeSeeder::class,
            PrivateHmoSeeder::class,

            // Services & Products
            ServiceCategorySeeder::class,
            ProcedureCategorySeeder::class,
            ProcedureServiceCategorySeeder::class,
            ProductCategorySeeder::class,
            ProductSeeder::class,
            ServiceSeeder::class,

            // Other
            VaccineScheduleSeeder::class,
            MaternalVaccineScheduleSeeder::class,

            // Clinical Templates
            ClinicNoteTemplateSeeder::class,
            ProcedureConsentTemplateSeeder::class,

            // Navigation Route Metadata (Global Search)
            RouteMetadataSeeder::class,
        ]);
    }
}
