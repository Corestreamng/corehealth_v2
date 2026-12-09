<?php

namespace Tests\Feature\HR;

use App\Models\HR\PayrollBatch;
use App\Models\HR\StaffSuspension;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Guards found by the HR end-to-end walk: a stale suspension lift, batch numbers after a delete, an empty custom
 * payroll selection, plain CSV uploads, and refused actions that must answer with an error, not a redirect.
 */
class HrLifecycleGuardsTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'SUPERADMIN', 'guard_name' => 'web']));
        $this->actingAs($this->admin);
    }

    protected function staff(string $status = 'active'): Staff
    {
        $user = User::factory()->create(['status' => 1]);

        return Staff::firstOrCreate(['user_id' => $user->id], ['employment_status' => $status, 'status' => 1]);
    }

    public function test_lifting_a_suspension_twice_is_refused_and_never_reactivates_a_terminated_staff(): void
    {
        $staff = $this->staff();
        $suspension = StaffSuspension::create([
            'staff_id' => $staff->id, 'type' => 'paid', 'start_date' => now()->toDateString(), 'reason' => 'Test', 'suspension_message' => 'Test',
            'status' => StaffSuspension::STATUS_ACTIVE, 'issued_by' => $this->admin->id,
        ]);
        $this->assertSame(Staff::STATUS_SUSPENDED, $staff->fresh()->employment_status);

        $this->postJson("/hr/suspensions/{$suspension->id}/lift", ['notes' => 'ok'])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(Staff::STATUS_ACTIVE, $staff->fresh()->employment_status);

        // terminated since: a second lift must neither succeed nor bring them back
        $staff->update(['employment_status' => Staff::STATUS_TERMINATED, 'status' => 0]);
        $this->postJson("/hr/suspensions/{$suspension->id}/lift", ['notes' => 'again'])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(Staff::STATUS_TERMINATED, $staff->fresh()->employment_status);
    }

    public function test_lifting_does_not_reactivate_a_staff_member_who_left_while_suspended(): void
    {
        $staff = $this->staff();
        $suspension = StaffSuspension::create([
            'staff_id' => $staff->id, 'type' => 'paid', 'start_date' => now()->toDateString(), 'reason' => 'Test', 'suspension_message' => 'Test',
            'status' => StaffSuspension::STATUS_ACTIVE, 'issued_by' => $this->admin->id,
        ]);
        $staff->update(['employment_status' => Staff::STATUS_TERMINATED, 'status' => 0]);

        $suspension->lift($this->admin->id, 'late lift');

        $this->assertSame(Staff::STATUS_TERMINATED, $staff->fresh()->employment_status);
        $this->assertSame(StaffSuspension::STATUS_LIFTED, $suspension->fresh()->status);
    }

    public function test_batch_number_is_not_reused_after_the_last_draft_is_deleted(): void
    {
        $a = PayrollBatch::create(['name' => 'A', 'pay_period_start' => now()->startOfMonth(), 'pay_period_end' => now()->endOfMonth(), 'payment_date' => now()->toDateString(), 'created_by' => $this->admin->id]);
        $b = PayrollBatch::create(['name' => 'B', 'pay_period_start' => now()->startOfMonth(), 'pay_period_end' => now()->endOfMonth(), 'payment_date' => now()->toDateString(), 'created_by' => $this->admin->id]);
        $b->delete();

        $c = PayrollBatch::create(['name' => 'C', 'pay_period_start' => now()->startOfMonth(), 'pay_period_end' => now()->endOfMonth(), 'payment_date' => now()->toDateString(), 'created_by' => $this->admin->id]);

        $this->assertNotSame($b->batch_number, $c->batch_number);
        $this->assertNotSame($a->batch_number, $c->batch_number);
    }

    public function test_custom_or_department_payroll_selection_must_name_who_is_paid(): void
    {
        $before = PayrollBatch::count();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest']; // the batch form posts like this
        $base = ['pay_period' => now()->format('Y-m'), 'work_period_start' => now()->startOfMonth()->toDateString(), 'work_period_end' => now()->endOfMonth()->toDateString()];

        $this->postJson('/hr/payroll', $base + ['selection_mode' => 'custom'], $ajax)->assertStatus(422)->assertJsonValidationErrors('staff_ids');
        $this->postJson('/hr/payroll', $base + ['selection_mode' => 'department'], $ajax)->assertStatus(422)->assertJsonValidationErrors('departments');
        $this->assertSame($before, PayrollBatch::count(), 'no batch is created for an empty selection');
    }

    public function test_a_plain_csv_is_accepted_by_the_imports_and_a_text_file_is_not(): void
    {
        $csv = UploadedFile::fake()->createWithContent('staff.csv', "NAME,EMPLOYEE NUMBER\nGhost Person,EMP-NOPE-1\n");
        $this->postJson('/hr/master-import/import', ['mode' => 'update', 'file' => $csv])
            ->assertOk()->assertJsonPath('stats.skipped', 1);

        $txt = UploadedFile::fake()->createWithContent('staff.txt', 'hello');
        foreach (['/hr/master-import/import', '/hr/qualifications/import', '/hr/trainings/import'] as $url) {
            $this->postJson($url, ['mode' => 'update', 'file' => $txt])->assertStatus(422)->assertJsonValidationErrors('file');
        }
    }

    public function test_a_refused_leave_action_answers_json_error_for_ajax_callers(): void
    {
        // an unknown stage change used to redirect with a flash and the page toasted "success"
        $leaveType = \App\Models\HR\LeaveType::query()->first();
        $this->assertNotNull($leaveType, 'seeded leave types');
        $staff = $this->staff();
        $request = \App\Models\HR\LeaveRequest::create([
            'staff_id' => $staff->id, 'leave_type_id' => $leaveType->id, 'start_date' => now()->addDays(30)->toDateString(),
            'end_date' => now()->addDays(32)->toDateString(), 'total_days' => 3, 'reason' => 'Test', 'status' => \App\Models\HR\LeaveRequest::STATUS_PENDING,
        ]);

        // HR approval before the supervisor stage is refused
        $this->postJson("/hr/leave-requests/{$request->id}/hr-approve", ['comments' => 'x'])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(\App\Models\HR\LeaveRequest::STATUS_PENDING, $request->fresh()->status);
    }

    public function test_dead_create_pages_redirect_to_their_list_instead_of_failing(): void
    {
        foreach (['leave-requests', 'leave-types', 'disciplinary', 'suspensions', 'terminations', 'pay-heads', 'salary-profiles'] as $page) {
            $this->get("/hr/{$page}/create")->assertRedirect(route("hr.{$page}.index"));
        }
    }

    public function test_payroll_banks_lists_the_sources_for_a_transfer(): void
    {
        $this->getJson('/hr/payroll/banks')->assertOk()->assertJsonStructure(['banks']);
    }

    public function test_a_duplicate_grade_level_and_step_is_a_validation_error_not_a_server_error(): void
    {
        $body = ['name' => 'GL Test A', 'level' => 97, 'step' => 3];
        $this->postJson('/hr/grade-levels', $body)->assertOk();
        $this->postJson('/hr/grade-levels', ['name' => 'GL Test B'] + $body)->assertStatus(422)->assertJsonValidationErrors('step');
    }

    public function test_check_duplicates_lists_staff_who_already_have_payroll_for_the_month(): void
    {
        $this->postJson('/hr/payroll/check-duplicates', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422)->assertJsonValidationErrors('pay_period');

        $res = $this->postJson('/hr/payroll/check-duplicates', ['pay_period' => '2026-12'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonStructure(['success', 'duplicates', 'has_duplicates', 'count']);
        $this->assertSame(count($res->json('duplicates')), $res->json('count'));
    }

    public function test_initialising_leave_balances_for_a_year_answers_ok_and_a_missing_year_is_refused(): void
    {
        $this->postJson('/hr/leave-balances/initialize', [])->assertStatus(422)->assertJsonValidationErrors('year');
        $this->postJson('/hr/leave-balances/initialize', ['year' => 2031, 'staff_ids' => []])->assertOk();
    }

    public function test_leave_calendar_views_the_app_shows_answer(): void
    {
        $this->getJson('/hr/leave-calendar/heatmap?year=2026&month=12')->assertOk();
        $this->getJson('/hr/leave-calendar/department-summary?year=2026')->assertOk();
        $this->getJson('/hr/leave-calendar/conflicts?start=2026-12-01&end=2026-12-31')->assertOk()->assertJsonStructure(['threshold', 'conflicts']);
    }
}
