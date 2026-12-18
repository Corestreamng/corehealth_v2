<?php

namespace App\Http\Controllers\API;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\Attendance\AttendanceCorrection;
use App\Models\Attendance\AttendanceEvent;
use App\Models\Attendance\AttendanceTerminal;
use App\Models\Attendance\StaffFingerprintTemplate;
use App\Models\Staff;
use App\Services\Attendance\FingerprintMatcher;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Attendance Clocking Module API (§5 of docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md).
 *
 * - Public: instance-info, terminal/verify
 * - Terminal bearer token: clock-in, clock-out, staff/lookup, fingerprint/verify
 * - Sanctum: ESS me/*, HR workbench endpoints, adjustments, payroll summary, fingerprint/enroll
 */
class AttendanceApiController extends Controller
{
    protected AttendanceService $attendance;

    public function __construct(AttendanceService $attendance)
    {
        $this->attendance = $attendance;
    }

    // =========================================================================
    // PUBLIC BOOTSTRAP
    // =========================================================================

    public function instanceInfo()
    {
        $settings = \App\Models\ApplicationStatu::first();
        $logo = $settings->logo ?? null;
        $logoUrl = null;
        if ($logo) {
            $logoUrl = (str_starts_with($logo, 'http') || str_starts_with($logo, 'data:'))
                ? $logo
                : asset('images/' . ltrim($logo, '/'));
        }

        $timezone = $this->attendance->facilityTimezone();

        return response()->json([
            'facility_name' => $settings->site_name ?? 'CoreHealth',
            'facility_logo_url' => $logoUrl,
            'timezone' => $timezone,
            'attendance_enabled' => (bool) appsettings('attendance_enabled', true),
            'fingerprint_supported' => true,
            'server_time' => now($timezone)->toIso8601String(),
        ]);
    }

    public function verifyTerminal(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'terminal_code' => 'required|string',
            'token' => 'required|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['accepted' => false, 'message' => $validator->errors()->first()], 422);
        }

        $terminal = $this->attendance->verifyTerminalCredentials(
            (string) $request->terminal_code,
            (string) $request->token,
            $request->input('platform')
        );

        if (!$terminal) {
            return response()->json([
                'accepted' => false,
                'message' => 'Invalid terminal credentials or terminal revoked.',
            ], 401);
        }

        return response()->json([
            'accepted' => true,
            'terminal_name' => $terminal->name,
            'platform_confirmed' => $terminal->platform,
        ]);
    }

    // =========================================================================
    // TERMINAL PUNCHES
    // =========================================================================

    public function clockIn(Request $request)
    {
        return $this->punch($request, AttendanceEvent::TYPE_CLOCK_IN);
    }

    public function clockOut(Request $request)
    {
        return $this->punch($request, AttendanceEvent::TYPE_CLOCK_OUT);
    }

    protected function punch(Request $request, string $eventType)
    {
        $identifier = $request->input('staff_identifier', $request->input('staff_id', $request->input('identifier')));
        if ($identifier === null || trim((string) $identifier) === '') {
            return response()->json(['success' => false, 'code' => 'staff_required', 'message' => 'Staff identifier is required.'], 422);
        }

        $staff = $this->attendance->resolveStaff((string) $identifier);
        if (!$staff) {
            return response()->json(['success' => false, 'code' => 'staff_not_found', 'message' => 'Staff member not found.'], 404);
        }

        $verificationPassed = $request->has('verification_passed') ? $request->boolean('verification_passed') : true;
        if (!$verificationPassed) {
            Log::info('Attendance verification failed', [
                'staff_id' => $staff->id,
                'event_type' => $eventType,
                'verification_method' => $request->input('verification_method', 'fingerprint'),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'verification_failed',
                'message' => 'Verification failed. Please use the PIN/password fallback.',
            ], 422);
        }

        $terminal = $request->attributes->get('attendance_terminal');
        if (!$terminal && $request->filled('terminal_id')) {
            $terminal = AttendanceTerminal::where('id', (int) $request->input('terminal_id'))
                ->where('is_active', true)
                ->first();
        }
        $method = $request->input('verification_method', AttendanceEvent::METHOD_PASSWORD);
        if (!in_array($method, [AttendanceEvent::METHOD_FINGERPRINT, AttendanceEvent::METHOD_PASSWORD, AttendanceEvent::METHOD_ADMIN], true)) {
            $method = AttendanceEvent::METHOD_PASSWORD;
        }

        $data = [
            'event_at' => $request->input('event_at'),
            'source' => AttendanceEvent::SOURCE_TERMINAL,
            'terminal_id' => $terminal?->id,
            'verification_method' => $method,
            'verification_passed' => true,
            'ip_address' => $request->ip(),
            'idempotency_key' => $request->input('idempotency_key'),
            'notes' => $request->input('notes'),
        ];

        try {
            $result = $eventType === AttendanceEvent::TYPE_CLOCK_IN
                ? $this->attendance->clockIn($staff, $data)
                : $this->attendance->clockOut($staff, $data);
        } catch (AttendanceException $e) {
            return response()->json([
                'success' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 422);
        }

        $event = $result['event'];
        $summary = $result['summary'];
        $name = $this->attendance->staffName($staff);
        $tz = $this->attendance->facilityTimezone();
        $localTime = $event->event_at->copy()->timezone($tz)->format('H:i');
        $photoUrl = $this->attendance->photoUrl($staff);

        if ($eventType === AttendanceEvent::TYPE_CLOCK_IN) {
            $status = $summary->late_minutes > 0 ? 'late' : 'on_time';

            return response()->json([
                'success' => true,
                'event_id' => $event->id,
                'message' => "Welcome, {$name}. Clocked in at {$localTime}.",
                'staff_name' => $name,
                'staff_photo_url' => $photoUrl,
                'status' => $status,
                'idempotent' => $result['idempotent'],
            ]);
        }

        return response()->json([
            'success' => true,
            'event_id' => $event->id,
            'message' => "Goodbye, {$name}. Clocked out at {$localTime}. Total: {$summary->formatted_total}.",
            'staff_name' => $name,
            'staff_photo_url' => $photoUrl,
            'total_minutes' => $summary->total_minutes,
            'status' => $summary->status,
            'idempotent' => $result['idempotent'],
        ]);
    }

    public function staffLookup(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['found' => false, 'results' => []]);
        }

        $matches = $this->attendance->searchStaff($q, 10);
        if ($matches->isEmpty()) {
            return response()->json(['found' => false, 'results' => []]);
        }

        $tz = $this->attendance->facilityTimezone();
        $enrolledIds = StaffFingerprintTemplate::whereIn('staff_id', $matches->pluck('id'))
            ->pluck('staff_id')
            ->all();
        $results = $matches->map(function (Staff $member) use ($tz, $enrolledIds) {
            $open = $this->attendance->openSession($member);

            return [
                'staff_id' => $member->id,
                'name' => $this->attendance->staffName($member),
                'employee_id' => $member->employee_id,
                'unit' => $member->unit?->name,
                'photo_url' => $this->attendance->photoUrl($member),
                'has_fingerprint' => in_array($member->id, $enrolledIds, true),
                'current_status' => $open ? 'clocked_in' : 'clocked_out',
                'clocked_in_since' => $open ? $open->event_at->copy()->timezone($tz)->format('H:i') : null,
            ];
        })->values();

        return response()->json(array_merge(['found' => true], $results->first(), ['results' => $results]));
    }

    public function terminalOverview(Request $request, FingerprintMatcher $matcher)
    {
        $tz = $this->attendance->facilityTimezone();
        $policy = $this->attendance->getPolicy();
        $terminals = AttendanceTerminal::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'terminal_code', 'platform', 'location_note', 'last_seen_at']);

        $recent = AttendanceEvent::active()
            ->with(['staff.user', 'staff.unit', 'terminal'])
            ->whereDate('event_at', now()->toDateString())
            ->orderByDesc('event_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(function (AttendanceEvent $ev) use ($tz) {
                return [
                    'id' => $ev->id,
                    'staff_id' => $ev->staff_id,
                    'staff_name' => $this->attendance->staffName($ev->staff),
                    'employee_id' => $ev->staff?->employee_id,
                    'event_type' => $ev->event_type,
                    'label' => $ev->isClockIn() ? 'Clock In' : 'Clock Out',
                    'time' => $ev->event_at->copy()->timezone($tz)->format('H:i'),
                    'verification_method' => $ev->verification_method,
                    'terminal' => $ev->terminal?->name ?? 'Terminal',
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'facility_name' => appsettings('site_name', 'CoreHealth'),
            'timezone' => $tz,
            'server_time' => now($tz)->toIso8601String(),
            'policy' => [
                'name' => $policy->name,
                'expected_in_time' => substr((string) $policy->expected_in_time, 0, 5),
                'expected_out_time' => substr((string) $policy->expected_out_time, 0, 5),
                'work_start_time' => substr((string) $policy->expected_in_time, 0, 5),
                'work_end_time' => substr((string) $policy->expected_out_time, 0, 5),
                'grace_period_minutes' => $policy->grace_period_minutes,
            ],
            'enrolled_count' => StaffFingerprintTemplate::count(),
            'sdk_info' => $matcher->sdkInfo(),
            'terminals' => $terminals,
            'recent_events' => $recent,
        ]);
    }

    // =========================================================================
    // FINGERPRINT
    // =========================================================================

    public function verifyFingerprint(Request $request, FingerprintMatcher $matcher)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'required|integer',
            'sample' => 'nullable|string',
            'image_base64' => 'nullable|string',
            'width' => 'nullable|integer|min:64|max:2000',
            'height' => 'nullable|integer|min:64|max:2000',
        ]);
        if ($validator->fails()) {
            return response()->json(['passed' => false, 'confidence' => 0, 'message' => $validator->errors()->first()], 422);
        }

        $staff = Staff::with('user')->find((int) $request->staff_id);
        $template = $staff ? StaffFingerprintTemplate::where('staff_id', $staff->id)->first() : null;
        if (!$staff) {
            return response()->json(['passed' => false, 'confidence' => 0, 'message' => 'Staff member not found.'], 404);
        }
        if (!$template) {
            return response()->json([
                'passed' => false,
                'confidence' => 0,
                'code' => 'not_enrolled',
                'message' => 'Staff fingerprint is not enrolled.',
            ], 404);
        }

        $stored = $this->decryptTemplate($template->template_data);
        [$sampleInput, $rawGray, $width, $height] = $this->extractBioInputs($request);
        if ($stored === null) {
            return response()->json(['passed' => false, 'confidence' => 0, 'message' => 'Stored template could not be read. Re-enroll fingerprint.'], 422);
        }

        $result = $matcher->matchWithOptionalGrayscale($stored, $sampleInput, $rawGray, $width, $height);
        if (!$result['sample_resolved']) {
            return response()->json(['passed' => false, 'confidence' => 0, 'message' => 'Fingerprint capture could not be read. Please place finger firmly and retry.'], 422);
        }

        $staffName = $this->attendance->staffName($staff);

        if (!$result['passed']) {
            return response()->json([
                'passed' => false,
                'confidence' => $result['confidence'],
                'message' => 'Fingerprint did not match',
                'staff_name' => $staffName,
            ], 422);
        }

        return response()->json([
            'passed' => true,
            'confidence' => $result['confidence'],
            'staff_name' => $staffName,
        ]);
    }

    public function identifyFingerprint(Request $request, FingerprintMatcher $matcher)
    {
        $validator = Validator::make($request->all(), [
            'sample' => 'nullable|string',
            'image_base64' => 'nullable|string',
            'width' => 'nullable|integer|min:64|max:2000',
            'height' => 'nullable|integer|min:64|max:2000',
        ]);
        if ($validator->fails()) {
            return response()->json(['passed' => false, 'matched' => false, 'confidence' => 0, 'message' => $validator->errors()->first()], 422);
        }

        [$sampleInput, $rawGray, $width, $height] = $this->extractBioInputs($request);
        if ($sampleInput === '' && $rawGray === null) {
            return response()->json([
                'passed' => false,
                'matched' => false,
                'confidence' => 0,
                'message' => 'Fingerprint scan could not be extracted. Clean the sensor and press firmly.',
            ], 422);
        }

        $records = StaffFingerprintTemplate::with(['staff.user', 'staff.unit'])->get();
        $map = [];
        $staffById = [];
        foreach ($records as $record) {
            if (!$record->staff) {
                continue;
            }
            $plain = $this->decryptTemplate($record->template_data);
            if ($plain !== null && $plain !== '') {
                $map[$record->staff_id] = $plain;
                $staffById[$record->staff_id] = $record->staff;
            }
        }

        if (empty($map)) {
            return response()->json([
                'passed' => false,
                'matched' => false,
                'confidence' => 0,
                'code' => 'no_enrolled_templates',
                'message' => 'No staff fingerprints are enrolled yet.',
            ], 404);
        }

        $match = $matcher->identifyWithOptionalGrayscale($map, $sampleInput, $rawGray, $width, $height);
        if (!$match['sample_resolved']) {
            return response()->json([
                'passed' => false,
                'matched' => false,
                'confidence' => 0,
                'message' => 'Fingerprint scan could not be extracted. Clean the sensor and press firmly.',
            ], 422);
        }

        if (!$match['matched'] || !isset($staffById[$match['staff_id']])) {
            return response()->json([
                'passed' => false,
                'matched' => false,
                'confidence' => $match['confidence'],
                'message' => 'No matching enrolled fingerprint found. Try again or search by Employee ID.',
            ], 422);
        }

        $staff = $staffById[$match['staff_id']];
        $tz = $this->attendance->facilityTimezone();
        $open = $this->attendance->openSession($staff);

        return response()->json([
            'passed' => true,
            'matched' => true,
            'confidence' => $match['confidence'],
            'staff_id' => $staff->id,
            'staff_name' => $this->attendance->staffName($staff),
            'employee_id' => $staff->employee_id,
            'unit' => $staff->unit?->name,
            'photo_url' => $this->attendance->photoUrl($staff),
            'current_status' => $open ? 'clocked_in' : 'clocked_out',
            'clocked_in_since' => $open ? $open->event_at->copy()->timezone($tz)->format('H:i') : null,
            'sample' => $match['used_sample'],
        ]);
    }

    /**
     * @return array{0: string, 1: ?string, 2: int, 3: int}
     */
    protected function extractBioInputs(Request $request): array
    {
        $sample = trim((string) $request->input('sample', ''));
        $imageB64 = trim((string) $request->input('image_base64', ''));
        $width = (int) $request->input('width', 300);
        $height = (int) $request->input('height', 375);

        $raw = null;
        if ($imageB64 !== '' && $width > 0 && $height > 0) {
            $decoded = base64_decode($imageB64, true);
            if ($decoded !== false && $decoded !== '') {
                $raw = $decoded;
            }
        }

        return [$sample, $raw, $width, $height];
    }

    public function enrollFingerprint(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'required|integer',
            'template' => 'required|string',
            'sdk_version' => 'nullable|string|max:20',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $staff = Staff::with('user')->find((int) $request->staff_id);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'Staff member not found.'], 404);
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
            'staff_id' => $staff->id,
            'staff_name' => $this->attendance->staffName($staff),
            'enrolled_at' => $record->enrolled_at?->toIso8601String(),
            'message' => 'Fingerprint enrolled.',
        ]);
    }

    protected function decryptTemplate(?string $encrypted): ?string
    {
        if (!$encrypted) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // =========================================================================
    // ESS — MY ATTENDANCE
    // =========================================================================

    public function meToday(Request $request)
    {
        $staff = $this->staffForUser($request);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'No staff profile linked to this account.'], 403);
        }

        $tz = $this->attendance->facilityTimezone();
        $date = now($tz)->toDateString();
        $summary = $this->attendance->getDaySummary($staff->id, $date);
        $open = $this->attendance->openSession($staff);

        return response()->json([
            'date' => $date,
            'status' => $open ? 'clocked_in' : $summary->status,
            'status_label' => $open ? 'Clocked In' : $summary->status_label,
            'first_in_at' => $summary->first_in_at?->copy()->timezone($tz)->format('H:i'),
            'last_out_at' => $summary->last_out_at?->copy()->timezone($tz)->format('H:i'),
            'total_minutes' => $open ? null : $summary->total_minutes,
            'late_minutes' => $summary->late_minutes,
            'clocked_in_since' => $open ? $open->event_at->copy()->timezone($tz)->format('H:i') : null,
        ]);
    }

    public function meHistory(Request $request)
    {
        $staff = $this->staffForUser($request);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'No staff profile linked to this account.'], 403);
        }

        $month = (string) $request->query('month', now($this->attendance->facilityTimezone())->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return response()->json(['success' => false, 'message' => 'Month must be in YYYY-MM format.'], 422);
        }

        return response()->json($this->attendance->monthlySummaryForStaff($staff->id, $month));
    }

    // =========================================================================
    // HR WORKBENCH
    // =========================================================================

    public function workbenchTodayOverview(Request $request)
    {
        $date = $this->dateOrToday($request);

        return response()->json($this->attendance->todayOverview($date));
    }

    public function workbenchExceptions(Request $request)
    {
        $date = $this->dateOrToday($request);
        $rows = $this->attendance->exceptionsForDate($date)->map(function ($summary) {
            return array_merge([
                'staff_id' => $summary->staff_id,
                'employee_id' => $summary->staff?->employee_id,
                'name' => $this->attendance->staffName($summary->staff),
                'unit' => $summary->staff?->unit?->name,
            ], $this->attendance->summaryToApi($summary));
        })->values();

        return response()->json(['date' => $date, 'exceptions' => $rows]);
    }

    public function workbenchStaffList(Request $request)
    {
        $month = (string) $request->query('month', now($this->attendance->facilityTimezone())->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return response()->json(['success' => false, 'message' => 'Month must be in YYYY-MM format.'], 422);
        }

        $filters = array_filter([
            'status' => $request->query('status'),
        ]);

        $rows = $this->attendance->monthlyStaffTotals($month, $filters)->values();

        return response()->json(['month' => $month, 'staff' => $rows]);
    }

    public function payrollMonthlySummary(Request $request)
    {
        $month = (string) $request->query('month', now($this->attendance->facilityTimezone())->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return response()->json(['success' => false, 'message' => 'Month must be in YYYY-MM format.'], 422);
        }

        return response()->json($this->attendance->payrollMonthlySummary($month));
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
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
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

        $replacements = $request->input('replacement_events', $request->input('events', []));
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

    public function correctionReview(Request $request, AttendanceCorrection $correction)
    {
        $validator = Validator::make($request->all(), [
            'decision' => 'required|in:approved,rejected',
            'notes' => 'nullable|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $this->attendance->reviewCorrection($correction, $request->user(), (string) $request->decision, $request->input('notes'));
        } catch (AttendanceException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Correction request ' . $request->decision . '.',
            'correction' => $correction->fresh(),
        ]);
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    protected function staffForUser(Request $request): ?Staff
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        $staff = $user->staff_profile ?? null;

        return $staff instanceof Staff ? $staff : null;
    }

    protected function dateOrToday(Request $request): string
    {
        $date = (string) $request->query('date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $date)->toDateString();
            } catch (\Throwable $e) {
                // fall through to today
            }
        }

        return now($this->attendance->facilityTimezone())->toDateString();
    }
}
