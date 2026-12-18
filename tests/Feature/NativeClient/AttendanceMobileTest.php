<?php

namespace Tests\Feature\NativeClient;

use App\Models\Attendance\StaffFingerprintTemplate;
use App\Models\Staff;
use App\Models\User;
use Database\Seeders\AttendancePermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verifies native mobile parity for Attendance Kiosk (`ATTENDANCE`),
 * Personal Attendance (`ess.*`), and HR Attendance Workbench (`hr.attendance*`).
 */
class AttendanceMobileTest extends TestCase
{
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AttendancePermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_dedicated_attendance_role_terminal_endpoints_work_and_forbid_regular_staff(): void
    {
        Role::firstOrCreate(['name' => 'ATTENDANCE', 'guard_name' => 'web']);

        // Regular user without ATTENDANCE role must be refused
        $regular = User::factory()->create(['status' => 1]);
        Sanctum::actingAs($regular);
        $this->getJson('/api/mobile/attendance/terminal-info', self::AJAX)->assertStatus(403);

        // User with ATTENDANCE role has full kiosk access
        $kiosk = User::factory()->create(['status' => 1]);
        $kiosk->assignRole('ATTENDANCE');
        Sanctum::actingAs($kiosk);

        $this->getJson('/api/mobile/attendance/terminal-info', self::AJAX)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['facility_name', 'policy', 'sdk_info', 'recent_events']);

        $staff = Staff::query()->whereHas('user')->first();
        $this->assertNotNull($staff);

        $tpl = base64_encode('MOBILE_ATTENDANCE_TPL_' . $staff->id);
        StaffFingerprintTemplate::updateOrCreate(
            ['staff_id' => $staff->id],
            [
                'template_data' => Crypt::encryptString($tpl),
                'sdk_version' => '10.0',
                'enrolled_by' => $kiosk->id,
                'enrolled_at' => now(),
            ]
        );

        $this->getJson('/api/mobile/attendance/staff/lookup?q=' . urlencode((string) ($staff->employee_id ?: $staff->id)), self::AJAX)
            ->assertStatus(200)
            ->assertJsonPath('found', true);

        $this->postJson('/api/mobile/attendance/fingerprint/identify', ['sample' => $tpl], self::AJAX)
            ->assertStatus(200)
            ->assertJsonPath('matched', true)
            ->assertJsonPath('staff_id', $staff->id);

        $this->postJson('/api/mobile/attendance/fingerprint/verify', [
            'staff_id' => $staff->id,
            'sample' => $tpl,
        ], self::AJAX)->assertStatus(200)->assertJsonPath('passed', true);

        $wrongTpl = base64_encode('DIFFERENT_FINGER_TPL_999');
        $this->postJson('/api/mobile/attendance/fingerprint/identify', ['sample' => $wrongTpl], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('matched', false);

        $this->postJson('/api/mobile/attendance/fingerprint/verify', [
            'staff_id' => $staff->id,
            'sample' => $wrongTpl,
        ], self::AJAX)->assertStatus(422)->assertJsonPath('passed', false);
    }

    public function test_mobile_hr_attendance_and_biometrics_endpoints(): void
    {
        $admin = User::factory()->create(['status' => 1]);
        $admin->assignRole('SUPERADMIN');
        Sanctum::actingAs($admin);

        foreach ([
            '/api/mobile/hr/attendance/overview',
            '/api/mobile/hr/attendance/exceptions',
            '/api/mobile/hr/attendance/staff-monthly/data',
            '/api/mobile/hr/attendance/policy',
            '/api/mobile/hr/attendance/terminals',
            '/api/mobile/hr/attendance/corrections',
            '/api/mobile/hr/attendance/staff-list',
        ] as $uri) {
            $res = $this->getJson($uri, self::AJAX);
            $this->assertSame(200, $res->status(), "{$uri}: " . substr($res->getContent(), 0, 200));
        }

        $staff = Staff::query()->whereHas('user')->first();
        $this->assertNotNull($staff);

        $this->getJson("/api/mobile/hr/attendance/biometrics/{$staff->id}", self::AJAX)
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $tpl = base64_encode('MOBILE_HR_ENROLL_' . $staff->id);
        $this->postJson("/api/mobile/hr/attendance/biometrics/{$staff->id}/enroll", [
            'template' => $tpl,
            'sdk_version' => '10.0',
        ], self::AJAX)->assertStatus(200)->assertJsonPath('success', true);

        $this->deleteJson("/api/mobile/hr/attendance/biometrics/{$staff->id}", [], self::AJAX)
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_mobile_ess_personal_attendance_endpoints(): void
    {
        $staff = Staff::query()->whereNotNull('user_id')->first();
        $this->assertNotNull($staff);
        $owner = User::find($staff->user_id);
        foreach (['ess.access', 'ess.attendance.view-own', 'ess.attendance.request-correction'] as $perm) {
            $owner->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']));
        }
        Sanctum::actingAs($owner);

        $this->getJson('/api/mobile/hr/ess/my-attendance/today', self::AJAX)
            ->assertStatus(200)
            ->assertJsonStructure(['date', 'status', 'status_label']);

        $this->getJson('/api/mobile/hr/ess/my-attendance/data', self::AJAX)
            ->assertStatus(200)
            ->assertJsonStructure(['month', 'days_present', 'records']);

        // When enrolled, mobile ESS clock-in requires a matching fingerprint
        $tpl = base64_encode('MOBILE_ESS_FP_' . $staff->id);
        StaffFingerprintTemplate::updateOrCreate(
            ['staff_id' => $staff->id],
            [
                'template_data' => Crypt::encryptString($tpl),
                'sdk_version' => '10.0',
                'enrolled_by' => $owner->id,
                'enrolled_at' => now(),
            ]
        );

        $this->getJson('/api/mobile/hr/ess/my-attendance/today', self::AJAX)
            ->assertStatus(200)
            ->assertJsonPath('has_fingerprint', true)
            ->assertJsonPath('fingerprint_required', true);

        $this->postJson('/api/mobile/hr/ess/my-attendance/clock-in', [], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('code', 'fingerprint_required');

        $ok = $this->postJson('/api/mobile/hr/ess/my-attendance/clock-in', ['sample' => $tpl], self::AJAX);
        $this->assertTrue(in_array($ok->status(), [200, 422], true), $ok->getContent());
        if ($ok->status() === 200) {
            $ok->assertJsonPath('verification_method', 'fingerprint');
        }
    }
}
