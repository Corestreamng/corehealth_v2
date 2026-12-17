<?php

namespace Tests\Feature\HR;

use App\Models\Staff;
use App\Models\User;
use App\Models\Attendance\AttendanceTerminal;
use App\Models\Attendance\AttendancePolicy;
use App\Models\Attendance\AttendanceEvent;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AttendanceModuleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_attendance_service_and_policies(): void
    {
        $policy = AttendancePolicy::firstOrCreate(['is_default' => true], [
            'name' => 'Default Policy',
            'start_time' => '08:00',
            'end_time' => '17:00',
            'grace_period_minutes' => 15,
            'min_half_day_minutes' => 240,
        ]);
        $this->assertNotNull($policy);

        $terminal = AttendanceTerminal::firstOrCreate(['terminal_code' => 'TEST-TERM-01'], [
            'name' => 'Test Terminal',
            'ip_address' => '127.0.0.1',
            'token_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        $this->assertNotNull($terminal);
    }
}
