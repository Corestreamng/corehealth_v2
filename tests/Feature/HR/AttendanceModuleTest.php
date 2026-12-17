<?php

namespace Tests\Feature\HR;

use App\Models\Attendance\AttendancePolicy;
use App\Models\Attendance\AttendanceTerminal;
use App\Models\Attendance\StaffFingerprintTemplate;
use App\Models\Staff;
use App\Models\User;
use Database\Seeders\AttendancePermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AttendanceModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AttendancePermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function hrAdmin(): User
    {
        $user = User::factory()->create(['status' => 1]);
        $user->assignRole('SUPERADMIN');

        return $user;
    }

    private function attendanceTerminalUser(): User
    {
        Role::firstOrCreate(['name' => 'ATTENDANCE', 'guard_name' => 'web']);
        $user = User::factory()->create(['status' => 1]);
        $user->assignRole('ATTENDANCE');

        return $user;
    }

    public function test_attendance_policy_and_terminal_registration(): void
    {
        $policy = AttendancePolicy::firstOrCreate(['is_default' => true], [
            'name' => 'Default Policy',
            'expected_in_time' => '08:00:00',
            'expected_out_time' => '17:00:00',
            'grace_period_minutes' => 15,
            'min_half_day_minutes' => 240,
        ]);
        $this->assertNotNull($policy);

        $admin = $this->hrAdmin();
        $res = $this->actingAs($admin)->postJson(route('hr.attendance.terminals.store'), [
            'name' => 'Windows Reception Desk',
            'platform' => 'windows',
            'location_note' => 'Lobby',
        ]);
        $res->assertStatus(200)->assertJsonPath('success', true);
        $this->assertNotEmpty($res->json('terminal_code'));
        $this->assertNotEmpty($res->json('token'));

        $terminal = AttendanceTerminal::where('terminal_code', $res->json('terminal_code'))->first();
        $this->assertNotNull($terminal);
        $this->assertSame('windows', $terminal->platform);
    }

    public function test_webusb_extract_merge_and_enroll_biometrics_flow(): void
    {
        $admin = $this->hrAdmin();
        $staff = Staff::query()->whereHas('user')->first();
        $this->assertNotNull($staff);

        $gray = str_repeat("\x55", 300 * 375);
        $extract = $this->actingAs($admin)->postJson(route('hr.attendance.biometrics.extract'), [
            'image_base64' => base64_encode($gray),
            'width' => 300,
            'height' => 375,
        ]);
        $extract->assertStatus(200)->assertJsonPath('success', true);
        $sampleTpl = (string) $extract->json('template');
        $this->assertNotEmpty($sampleTpl);

        $merge = $this->actingAs($admin)->postJson(route('hr.attendance.biometrics.merge'), [
            'templates' => [$sampleTpl, $sampleTpl, $sampleTpl],
        ]);
        $merge->assertStatus(200)->assertJsonPath('success', true);
        $mergedTpl = (string) $merge->json('template');
        $this->assertNotEmpty($mergedTpl);

        $enroll = $this->actingAs($admin)->postJson(route('hr.attendance.biometrics.enroll', $staff), [
            'template' => $mergedTpl,
            'finger_index' => 1,
            'sdk_version' => '10.0',
        ]);
        $enroll->assertStatus(200)->assertJsonPath('success', true);

        $status = $this->actingAs($admin)->getJson(route('hr.attendance.biometrics.status', $staff));
        $status->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('enrolled', true);

        $del = $this->actingAs($admin)->deleteJson(route('hr.attendance.biometrics.remove', $staff));
        $del->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_attendance_role_can_use_web_terminal_for_identify_verify_and_punch(): void
    {
        $kiosk = $this->attendanceTerminalUser();
        $staff = Staff::query()->whereHas('user')->first();
        $this->assertNotNull($staff);

        $tpl = base64_encode('ATTENDANCE_FINGER_SAMPLE_' . $staff->id);
        StaffFingerprintTemplate::updateOrCreate(
            ['staff_id' => $staff->id],
            [
                'template_data' => Crypt::encryptString($tpl),
                'sdk_version' => '10.0',
                'enrolled_by' => $kiosk->id,
                'enrolled_at' => now(),
            ]
        );

        $this->actingAs($kiosk)
            ->getJson(route('hr.attendance.terminal.info'))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['policy' => ['expected_in_time', 'expected_out_time'], 'sdk_info']);

        $this->actingAs($kiosk)
            ->getJson(route('hr.attendance.terminal.staff-lookup', ['q' => $staff->employee_id ?: (string) $staff->id]))
            ->assertStatus(200)
            ->assertJsonPath('found', true);

        $this->actingAs($kiosk)
            ->postJson(route('hr.attendance.terminal.verify'), [
                'staff_id' => $staff->id,
                'sample' => $tpl,
            ])
            ->assertStatus(200)
            ->assertJsonPath('passed', true);

        $this->actingAs($kiosk)
            ->postJson(route('hr.attendance.terminal.identify'), [
                'sample' => $tpl,
            ])
            ->assertStatus(200)
            ->assertJsonPath('matched', true)
            ->assertJsonPath('staff_id', $staff->id);

        $inRes = $this->actingAs($kiosk)->postJson(route('hr.attendance.terminal.clock-in'), [
            'staff_identifier' => (string) $staff->id,
            'verification_method' => 'fingerprint',
            'verification_passed' => true,
        ]);
        $this->assertTrue(in_array($inRes->status(), [200, 422], true), $inRes->getContent());
    }

    public function test_ess_user_can_punch_and_view_own_attendance(): void
    {
        $staff = Staff::query()->whereNotNull('user_id')->first();
        $this->assertNotNull($staff);
        $user = User::find($staff->user_id);
        foreach (['ess.access', 'ess.attendance.view-own', 'ess.attendance.request-correction'] as $perm) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']));
        }

        $this->actingAs($user)
            ->getJson(route('hr.ess.my-attendance.today'))
            ->assertStatus(200)
            ->assertJsonStructure(['date', 'status', 'status_label']);

        $this->actingAs($user)
            ->getJson(route('hr.ess.my-attendance.data'))
            ->assertStatus(200)
            ->assertJsonStructure(['month', 'days_present', 'days_late', 'days_absent', 'records']);

        // When enrolled, ESS clock-in strictly requires a matching fingerprint (no click-only punch)
        $tpl = base64_encode('ESS_FINGER_ENROLLED_' . $staff->id);
        StaffFingerprintTemplate::updateOrCreate(
            ['staff_id' => $staff->id],
            [
                'template_data' => Crypt::encryptString($tpl),
                'sdk_version' => '10.0',
                'enrolled_by' => $user->id,
                'enrolled_at' => now(),
            ]
        );

        $this->actingAs($user)
            ->getJson(route('hr.ess.my-attendance.today'))
            ->assertStatus(200)
            ->assertJsonPath('has_fingerprint', true)
            ->assertJsonPath('fingerprint_required', true);

        $this->actingAs($user)
            ->postJson(route('hr.ess.my-attendance.clock-in'), [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'fingerprint_required');

        $this->actingAs($user)
            ->postJson(route('hr.ess.my-attendance.clock-in'), ['sample' => base64_encode('WRONG_FINGER')])
            ->assertStatus(422)
            ->assertJsonPath('code', 'fingerprint_mismatch');

        $inOk = $this->actingAs($user)
            ->postJson(route('hr.ess.my-attendance.clock-in'), ['sample' => $tpl]);
        $this->assertTrue(in_array($inOk->status(), [200, 422], true), $inOk->getContent());
        if ($inOk->status() === 200) {
            $inOk->assertJsonPath('verification_method', 'fingerprint');
        }
    }

    public function test_hr_can_open_biometrics_hub_and_terminal(): void
    {
        $admin = $this->hrAdmin();

        $this->actingAs($admin)
            ->get(route('hr.attendance.biometrics'))
            ->assertStatus(200);

        $this->actingAs($admin)
            ->getJson(route('hr.attendance.biometrics.staff-data'))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data']);

        $this->actingAs($admin)
            ->get(route('hr.attendance.terminal'))
            ->assertStatus(200);
    }

    public function test_mixed_webusb_v2_and_native_samples_cross_match_using_grayscale(): void
    {
        $kiosk = $this->attendanceTerminalUser();
        $staff = Staff::query()->whereHas('user')->first();
        $this->assertNotNull($staff);

        // Synthetic 300x375 optical ridge grayscale frame -> V2 WebUSB template
        $w = 300;
        $h = 375;
        $rawGray = '';
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $ridge = (($x + $y) % 12) < 5 ? 45 : 225;
                $rawGray .= chr($ridge);
            }
        }
        $matcher = app(\App\Services\Attendance\SimpleFingerprintMatcher::class);
        $v2 = $matcher->extractFromGrayscale($rawGray, $w, $h);
        $this->assertNotNull($v2);

        StaffFingerprintTemplate::updateOrCreate(
            ['staff_id' => $staff->id],
            [
                'template_data' => Crypt::encryptString($v2['template']),
                'sdk_version' => '10.0',
                'enrolled_by' => $kiosk->id,
                'enrolled_at' => now(),
            ]
        );

        // Simulate native Linux/Windows/Android SDK sending binary sample + grayscale
        $nativeSample = base64_encode('NATIVE_ZKFINGER10_BINARY_PAYLOAD');
        $imgB64 = base64_encode($rawGray);

        $this->actingAs($kiosk)
            ->postJson(route('hr.attendance.terminal.verify'), [
                'staff_id' => $staff->id,
                'sample' => $nativeSample,
                'image_base64' => $imgB64,
                'width' => $w,
                'height' => $h,
            ])
            ->assertStatus(200)
            ->assertJsonPath('passed', true);

        $this->actingAs($kiosk)
            ->postJson(route('hr.attendance.terminal.identify'), [
                'sample' => $nativeSample,
                'image_base64' => $imgB64,
                'width' => $w,
                'height' => $h,
            ])
            ->assertStatus(200)
            ->assertJsonPath('matched', true)
            ->assertJsonPath('staff_id', $staff->id);
    }
}
