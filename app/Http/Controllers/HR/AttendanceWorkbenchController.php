<?php

namespace App\Http\Controllers\HR;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\Attendance\AttendanceCorrection;
use App\Models\Attendance\AttendanceDailySummary;
use App\Models\Attendance\AttendanceEvent;
use App\Models\Attendance\AttendanceTerminal;
use App\Models\Attendance\StaffFingerprintTemplate;
use App\Models\HR\Cadre;
use App\Models\HR\Unit;
use App\Models\Staff;
use App\Services\Attendance\FingerprintMatcher;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;

/**
 * HR Attendance Workbench (§6 of docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md).
 */
class AttendanceWorkbenchController extends Controller
{
    protected AttendanceService $attendance;

    public function __construct(AttendanceService $attendance)
    {
        $this->attendance = $attendance;
    }

    public function index(Request $request)
    {
        $date = $this->dateOrToday($request);
        $overview = $this->attendance->todayOverview($date);
        $policy = $this->attendance->getPolicy();
        $pendingCorrections = AttendanceCorrection::pending()->count();

        return view('admin.hr.attendance.index', compact('date', 'overview', 'policy', 'pendingCorrections'));
    }

    public function overviewData(Request $request)
    {
        $date = $this->dateOrToday($request);
        $policy = $this->attendance->getPolicy();
        $pending = AttendanceCorrection::pending()->count();

        return response()->json([
            'success' => true,
            'date' => $date,
            'overview' => $this->attendance->todayOverview($date),
            'policy' => $policy,
            'pending_corrections' => $pending,
        ]);
    }

    public function policyData(Request $request)
    {
        return response()->json([
            'success' => true,
            'policy' => $this->attendance->getPolicy(),
        ]);
    }

    public function terminalsData(Request $request)
    {
        $terminals = AttendanceTerminal::with('registeredBy')->orderByDesc('id')->get()->map(function (AttendanceTerminal $t) {
            return [
                'id' => $t->id,
                'name' => $t->name,
                'terminal_code' => $t->terminal_code,
                'platform' => $t->platform,
                'platform_label' => AttendanceTerminal::platforms()[$t->platform] ?? ucfirst((string) $t->platform),
                'location_note' => $t->location_note,
                'is_active' => (bool) $t->is_active,
                'last_seen_at' => $t->last_seen_at?->toDateTimeString(),
                'token_last_used' => $t->token_last_used?->toDateTimeString(),
                'registered_by' => $t->registeredBy ? trim(($t->registeredBy->surname ?? '') . ' ' . ($t->registeredBy->firstname ?? '')) : null,
                'created_at' => $t->created_at?->toDateTimeString(),
            ];
        })->values();

        return response()->json(['success' => true, 'data' => $terminals]);
    }

    public function correctionsData(Request $request)
    {
        $status = (string) $request->query('status', 'pending');
        $query = AttendanceCorrection::with(['staff.user', 'requestedBy', 'reviewedBy'])->orderByDesc('id');
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate(50)->through(function (AttendanceCorrection $c) {
            return [
                'id' => $c->id,
                'staff_id' => $c->staff_id,
                'staff_name' => $this->attendance->staffName($c->staff),
                'employee_id' => $c->staff?->employee_id,
                'work_date' => $c->work_date instanceof \DateTimeInterface ? $c->work_date->format('Y-m-d') : (string) $c->work_date,
                'correction_type' => $c->correction_type,
                'correction_type_label' => AttendanceCorrection::types()[$c->correction_type] ?? ucfirst((string) $c->correction_type),
                'proposed_value' => $c->proposed_value,
                'reason' => $c->reason,
                'status' => $c->status,
                'requested_by' => $c->requestedBy ? trim(($c->requestedBy->surname ?? '') . ' ' . ($c->requestedBy->firstname ?? '')) : null,
                'reviewed_by' => $c->reviewedBy ? trim(($c->reviewedBy->surname ?? '') . ' ' . ($c->reviewedBy->firstname ?? '')) : null,
                'reviewed_at' => $c->reviewed_at?->toDateTimeString(),
                'review_notes' => $c->review_notes,
                'created_at' => $c->created_at?->toDateTimeString(),
            ];
        });

        return response()->json($paginator);
    }

    public function payrollSummary(Request $request)
    {
        $month = $this->monthOrCurrent($request);

        return response()->json($this->attendance->payrollMonthlySummary($month));
    }

    public function terminalKiosk()
    {
        return view('admin.hr.attendance.terminal');
    }

    public function exceptionsData(Request $request)
    {
        $date = $this->dateOrToday($request);
        $tz = $this->attendance->facilityTimezone();

        $rows = $this->attendance->exceptionsForDate($date)->map(function (AttendanceDailySummary $summary) use ($tz) {
            $staff = $summary->staff;

            return [
                'staff_id' => $summary->staff_id,
                'name' => $this->attendance->staffName($staff),
                'employee_id' => $staff?->employee_id,
                'unit' => $staff?->unit?->name,
                'status' => $summary->status,
                'status_label' => $summary->status_label,
                'first_in_at' => $summary->first_in_at?->copy()->timezone($tz)->format('H:i'),
                'last_out_at' => $summary->last_out_at?->copy()->timezone($tz)->format('H:i'),
                'late_minutes' => $summary->late_minutes,
                'total_minutes' => $summary->total_minutes,
            ];
        })->values();

        return response()->json(['date' => $date, 'data' => $rows]);
    }

    public function staffEvents(Request $request, Staff $staff)
    {
        $date = $this->dateOrToday($request);
        $tz = $this->attendance->facilityTimezone();
        [$start, $end] = $this->attendance->dayBounds($date);

        $events = AttendanceEvent::forStaff($staff->id)
            ->where('event_at', '>=', $start)
            ->where('event_at', '<', $end->copy()->addHours(24))
            ->orderBy('event_at')
            ->orderBy('id')
            ->with('terminal')
            ->get()
            ->map(function (AttendanceEvent $event) use ($tz) {
                return [
                    'id' => $event->id,
                    'type' => $event->event_type,
                    'label' => $event->event_type === AttendanceEvent::TYPE_CLOCK_IN ? 'Clock In' : 'Clock Out',
                    'time' => $event->event_at->copy()->timezone($tz)->format('H:i'),
                    'datetime' => $event->event_at->copy()->timezone($tz)->format('Y-m-d H:i'),
                    'source' => $event->source,
                    'verification_method' => $event->verification_method,
                    'verification_passed' => (bool) $event->verification_passed,
                    'terminal' => $event->terminal?->name,
                    'is_voided' => (bool) $event->is_voided,
                    'void_reason' => $event->void_reason,
                    'notes' => $event->notes,
                ];
            })
            ->values();

        $summary = $this->attendance->getDaySummary($staff->id, $date);

        return response()->json([
            'date' => $date,
            'staff' => [
                'id' => $staff->id,
                'name' => $this->attendance->staffName($staff),
                'employee_id' => $staff->employee_id,
            ],
            'summary' => $this->attendance->summaryToApi($summary),
            'events' => $events,
        ]);
    }

    public function adjust(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'required|integer',
            'work_date' => 'required|date_format:Y-m-d',
            'reason' => 'required|string|min:3',
            'replacement_events' => 'nullable|array',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $staff = Staff::find((int) $request->staff_id);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'Staff member not found.'], 404);
        }

        $workDate = (string) $request->work_date;
        $user = $request->user();
        if ($this->attendance->isDateLocked($workDate) && !$user->can('attendance.adjust.locked-period')) {
            return response()->json([
                'success' => false,
                'code' => 'period_locked',
                'message' => 'This period is locked by an approved or paid payroll batch.',
            ], 403);
        }

        $replacements = $request->input('replacement_events', []);
        if (!is_array($replacements)) {
            $replacements = [];
        }

        try {
            $adjustment = $this->attendance->adjust($staff, $workDate, (string) $request->reason, $user, $replacements);
        } catch (AttendanceException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], 422);
        }

        $summary = $this->attendance->getDaySummary($staff->id, $workDate);

        return response()->json([
            'success' => true,
            'adjustment_id' => $adjustment->id,
            'message' => 'Attendance adjusted and audit trail recorded.',
            'summary' => $this->attendance->summaryToApi($summary),
        ]);
    }

    public function staffMonthly(Request $request)
    {
        $month = $this->monthOrCurrent($request);
        $units = Unit::orderBy('name')->get();
        $cadres = Cadre::orderBy('name')->get();
        $statuses = AttendanceDailySummary::statuses();

        return view('admin.hr.attendance.staff-monthly', compact('month', 'units', 'cadres', 'statuses'));
    }

    public function staffMonthlyData(Request $request)
    {
        $month = $this->monthOrCurrent($request);
        $filters = array_filter([
            'status' => $request->query('status'),
        ]);
        $rows = $this->attendance->monthlyStaffTotals($month, $filters);

        if ($request->filled('unit_id')) {
            $unitStaffIds = Staff::where('unit_id', $request->query('unit_id'))->pluck('id')->all();
            $rows = $rows->whereIn('staff_id', $unitStaffIds)->values();
        }
        if ($request->filled('cadre_id')) {
            $cadreStaffIds = Staff::where('cadre_id', $request->query('cadre_id'))->pluck('id')->all();
            $rows = $rows->whereIn('staff_id', $cadreStaffIds)->values();
        }

        return response()->json(['month' => $month, 'data' => $rows->values()]);
    }

    public function staffMonthlyExport(Request $request)
    {
        $month = $this->monthOrCurrent($request);
        $filters = array_filter(['status' => $request->query('status')]);
        $rows = $this->attendance->monthlyStaffTotals($month, $filters);

        $filename = "attendance-{$month}.csv";
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Staff ID', 'Employee ID', 'Name', 'Unit',
                'Days Present', 'Days Late', 'Half Days', 'Incomplete Days',
                'Days Absent', 'Days on Leave', 'Total Minutes', 'Total Hours',
            ]);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['staff_id'],
                    $row['employee_id'],
                    $row['name'],
                    $row['unit'],
                    $row['days_present'],
                    $row['days_late'],
                    $row['days_half'],
                    $row['days_incomplete'],
                    $row['days_absent'],
                    $row['days_on_leave'],
                    $row['total_minutes'],
                    $row['total_attended_hours'],
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function policies()
    {
        $policy = $this->attendance->getPolicy();

        return view('admin.hr.attendance.policies', compact('policy'));
    }

    public function updatePolicy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:120',
            'expected_in_time' => 'required|date_format:H:i',
            'expected_out_time' => 'required|date_format:H:i',
            'grace_period_minutes' => 'required|integer|min:0|max:240',
            'min_half_day_minutes' => 'required|integer|min:30|max:720',
        ]);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        $policy = $this->attendance->getPolicy();
        $policy->update([
            'name' => $request->input('name') ?: $policy->name,
            'expected_in_time' => $this->normalizeTime((string) $request->expected_in_time),
            'expected_out_time' => $this->normalizeTime((string) $request->expected_out_time),
            'grace_period_minutes' => (int) $request->grace_period_minutes,
            'min_half_day_minutes' => (int) $request->min_half_day_minutes,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Attendance policy updated.', 'policy' => $policy]);
        }

        return redirect()->route('hr.attendance.policies')->with('success', 'Attendance policy updated.');
    }

    public function terminals()
    {
        $terminals = AttendanceTerminal::with('registeredBy')->orderByDesc('id')->get();

        return view('admin.hr.attendance.terminals', compact('terminals'));
    }

    public function registerTerminal(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'platform' => 'nullable|in:android,windows,web,unknown',
            'location_note' => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $result = $this->attendance->registerTerminal($request->only(['name', 'platform', 'location_note']), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Terminal registered. Copy the credentials now — the token is shown only once.',
            'terminal' => [
                'id' => $result['terminal']->id,
                'name' => $result['terminal']->name,
                'terminal_code' => $result['terminal']->terminal_code,
                'platform' => $result['terminal']->platform,
            ],
            'terminal_code' => $result['terminal']->terminal_code,
            'token' => $result['token'],
        ]);
    }

    public function reissueTerminal(Request $request, AttendanceTerminal $terminal)
    {
        $result = $this->attendance->reissueTerminalToken($terminal);

        return response()->json([
            'success' => true,
            'message' => 'A new token was issued. The previous token no longer works.',
            'terminal_code' => $result['terminal']->terminal_code,
            'token' => $result['token'],
        ]);
    }

    public function revokeTerminal(Request $request, AttendanceTerminal $terminal)
    {
        $terminal->update(['is_active' => false]);

        return response()->json(['success' => true, 'message' => 'Terminal revoked.']);
    }

    public function corrections(Request $request)
    {
        $status = (string) $request->query('status', 'pending');
        $query = AttendanceCorrection::with(['staff.user', 'requestedBy', 'reviewedBy'])->orderByDesc('id');
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }
        $corrections = $query->paginate(25)->withQueryString();
        $statuses = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

        return view('admin.hr.attendance.corrections', compact('corrections', 'status', 'statuses'));
    }

    public function reviewCorrection(Request $request, AttendanceCorrection $correction)
    {
        $validator = Validator::make($request->all(), [
            'decision' => 'required|in:approved,rejected',
            'review_notes' => 'nullable|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $this->attendance->reviewCorrection($correction, $request->user(), (string) $request->decision, $request->input('review_notes'));
        } catch (AttendanceException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Correction request ' . $request->decision . '.',
        ]);
    }

    public function biometricsIndex(Request $request)
    {
        $enrolledCount = StaffFingerprintTemplate::count();
        $totalStaffCount = Staff::count();

        return view('admin.hr.attendance.biometrics', compact('enrolledCount', 'totalStaffCount'));
    }

    public function biometricsStaffDirectory(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('status', 'all');

        $query = Staff::with(['user', 'unit', 'fingerprintTemplate.enrolledBy'])
            ->whereHas('user', function ($uq) {
                $uq->where('status', 1);
            });

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('employee_id', 'like', "%{$q}%")
                    ->orWhereHas('user', function ($uq) use ($q) {
                        $uq->where('surname', 'like', "%{$q}%")
                            ->orWhere('firstname', 'like', "%{$q}%")
                            ->orWhere('othername', 'like', "%{$q}%")
                            ->orWhere('email', 'like', "%{$q}%");
                    })
                    ->orWhereHas('unit', function ($unitQ) use ($q) {
                        $unitQ->where('name', 'like', "%{$q}%");
                    });
            });
        }

        if ($filter === 'enrolled') {
            $query->whereHas('fingerprintTemplate');
        } elseif ($filter === 'pending') {
            $query->whereDoesntHave('fingerprintTemplate');
        }

        $rows = $query->orderBy('id')->limit(200)->get()->map(function (Staff $member) {
            $tpl = $member->fingerprintTemplate;
            $enrolledBy = $tpl?->enrolledBy;

            return [
                'id' => $member->id,
                'name' => $this->attendance->staffName($member),
                'employee_id' => $member->employee_id ?: '—',
                'unit' => $member->unit?->name ?: 'General',
                'enrolled' => (bool) $tpl,
                'sdk_version' => $tpl?->sdk_version,
                'enrolled_at' => $tpl?->enrolled_at?->format('d M Y H:i'),
                'enrolled_by' => $enrolledBy
                    ? trim(($enrolledBy->surname ?? '') . ' ' . ($enrolledBy->firstname ?? '') . ($enrolledBy->othername ? ' ' . $enrolledBy->othername : ''))
                    : null,
                'profile_url' => route('hr.tracking.profile', $member->id) . '#biometrics',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function enrollFingerprint(Request $request, Staff $staff)
    {
        $validator = Validator::make($request->all(), [
            'template' => 'required|string',
            'sdk_version' => 'nullable|string|max:20',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $template = trim((string) $request->template);
        if ($template === '') {
            return response()->json(['success' => false, 'message' => 'Template data is required.'], 422);
        }

        $record = StaffFingerprintTemplate::updateOrCreate(
            ['staff_id' => $staff->id],
            [
                'template_data' => Crypt::encryptString($template),
                'sdk_version' => $request->input('sdk_version') ?: config('attendance.fingerprint.sdk_version', '9.2'),
                'enrolled_by' => $request->user()?->id,
                'enrolled_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Fingerprint enrolled.',
            'staff_id' => $staff->id,
            'enrolled_at' => $record->enrolled_at?->format('d M Y H:i'),
            'enrolled_by' => $request->user() ? trim(($request->user()->surname ?? '') . ' ' . ($request->user()->firstname ?? '')) : null,
        ]);
    }

    public function removeFingerprint(Request $request, Staff $staff)
    {
        StaffFingerprintTemplate::where('staff_id', $staff->id)->delete();

        return response()->json(['success' => true, 'message' => 'Fingerprint template removed.']);
    }

    public function biometricsStatus(Staff $staff, FingerprintMatcher $matcher)
    {
        $template = StaffFingerprintTemplate::with('enrolledBy')->where('staff_id', $staff->id)->first();

        return response()->json([
            'success' => true,
            'staff_id' => $staff->id,
            'staff_name' => $this->attendance->staffName($staff),
            'employee_id' => $staff->employee_id,
            'enrolled' => (bool) $template,
            'enrolled_at' => $template?->enrolled_at?->format('d M Y H:i'),
            'enrolled_by' => $template?->enrolledBy
                ? trim(($template->enrolledBy->surname ?? '') . ' ' . ($template->enrolledBy->firstname ?? ''))
                : null,
            'sdk_version' => $template?->sdk_version,
            'sdk_info' => $matcher->sdkInfo(),
        ]);
    }

    public function extractFingerprintImage(Request $request, FingerprintMatcher $matcher)
    {
        $validator = Validator::make($request->all(), [
            'image_base64' => 'required|string',
            'width' => 'required|integer|min:64|max:2000',
            'height' => 'required|integer|min:64|max:2000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $raw = base64_decode((string) $request->input('image_base64'), true);
        if ($raw === false || $raw === '') {
            return response()->json(['success' => false, 'message' => 'Invalid fingerprint image payload.'], 422);
        }

        $extracted = $matcher->extractFromGrayscale($raw, (int) $request->input('width'), (int) $request->input('height'));
        if (!$extracted) {
            return response()->json([
                'success' => false,
                'message' => 'Could not extract a clear fingerprint template from the scan. Clean the prism and press firmly.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'template' => $extracted['template'],
            'quality' => $extracted['quality'],
            'sdk_mode' => $extracted['sdk_mode'],
            'sdk_version' => (string) config('attendance.fingerprint.sdk_version', '10.0'),
        ]);
    }

    public function mergeFingerprintTemplates(Request $request, FingerprintMatcher $matcher)
    {
        $validator = Validator::make($request->all(), [
            'templates' => 'required|array|size:3',
            'templates.*' => 'required|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $templates = array_values($request->input('templates', []));
        $merged = $matcher->mergeTemplates((string) $templates[0], (string) $templates[1], (string) $templates[2]);
        if ($merged === null || $merged === '') {
            return response()->json([
                'success' => false,
                'message' => 'The 3 scans did not match closely enough. Please restart and use the same finger for all 3 scans.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'template' => $merged,
            'sdk_info' => $matcher->sdkInfo(),
        ]);
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    protected function normalizeTime(string $time): string
    {
        $parsed = date_create($time);
        if (!$parsed) {
            return $time;
        }

        return $parsed->format('H:i:s');
    }

    protected function dateOrToday(Request $request): string
    {
        $date = (string) ($request->query('date') ?: $request->input('date', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $date)->toDateString();
            } catch (\Throwable $e) {
                // fall through
            }
        }

        return now($this->attendance->facilityTimezone())->toDateString();
    }

    protected function monthOrCurrent(Request $request): string
    {
        $month = (string) ($request->query('month') ?: $request->input('month', ''));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return $month;
        }

        return now($this->attendance->facilityTimezone())->format('Y-m');
    }
}
