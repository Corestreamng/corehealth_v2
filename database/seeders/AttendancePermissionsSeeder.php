<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Attendance Clocking Module permissions (§11 of docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md).
 */
class AttendancePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'attendance.workbench.access' => 'View HR attendance dashboard',
            'attendance.policy.manage' => 'Create and edit attendance policies',
            'attendance.view-all' => 'View all staff attendance records',
            'attendance.adjust' => 'Correct attendance events for any staff',
            'attendance.adjust.locked-period' => 'Adjust events in a payroll-locked period',
            'attendance.terminal.manage' => 'Register, revoke and manage terminals',
            'attendance.payroll-summary.view' => 'Access the monthly payroll summary feed',
            'ess.attendance.view-own' => 'View own attendance records in ESS',
            'ess.attendance.request-correction' => 'Submit correction request via ESS',
            'attendance.fingerprint.enroll' => 'Enroll staff fingerprint templates',
        ];

        foreach (array_keys($permissions) as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $all = array_keys($permissions);

        // Admin / Super Admin — full access
        foreach (['ADMIN', 'SUPERADMIN'] as $adminRoleName) {
            $role = Role::where('name', $adminRoleName)->first();
            if ($role) {
                $role->givePermissionTo(Permission::whereIn('name', $all)->get());
            }
        }

        // HR Manager — full attendance management
        $hrManager = Role::firstOrCreate(['name' => 'HR MANAGER', 'guard_name' => 'web']);
        $hrManager->givePermissionTo(Permission::whereIn('name', [
            'attendance.workbench.access',
            'attendance.policy.manage',
            'attendance.view-all',
            'attendance.adjust',
            'attendance.adjust.locked-period',
            'attendance.terminal.manage',
            'attendance.payroll-summary.view',
            'attendance.fingerprint.enroll',
            'ess.attendance.view-own',
            'ess.attendance.request-correction',
        ])->get());

        // Payroll approver — informational attendance summary
        $payrollApprover = Role::firstOrCreate(['name' => 'PAYROLL APPROVER', 'guard_name' => 'web']);
        $payrollApprover->givePermissionTo(Permission::whereIn('name', [
            'attendance.payroll-summary.view',
        ])->get());

        // Attendance terminal role (native staff-client kiosk login)
        Role::firstOrCreate(['name' => 'ATTENDANCE', 'guard_name' => 'web']);

        // All staff roles — ESS own attendance + correction request
        $staffRoles = Role::whereIn('name', [
            'SUPERADMIN', 'ADMIN', 'DOCTOR', 'NURSE', 'PHARMACIST', 'LAB SCIENTIST',
            'RADIOLOGIST', 'RECEPTIONIST', 'BILLER', 'ACCOUNTS', 'HR MANAGER',
            'STORE', 'MORGUE', 'MATERNITY', 'SURGERY', 'HMO Executive', 'AUDITOR', 'AUDIT',
        ])->get();
        foreach ($staffRoles as $role) {
            $role->givePermissionTo(Permission::whereIn('name', [
                'ess.attendance.view-own',
                'ess.attendance.request-correction',
            ])->get());
        }
    }
}
