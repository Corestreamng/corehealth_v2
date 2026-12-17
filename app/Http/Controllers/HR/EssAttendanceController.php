<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Attendance\AttendanceCorrection;
use App\Models\Attendance\AttendanceEvent;
use App\Models\Attendance\StaffFingerprintTemplate;
use App\Models\Staff;
use App\Services\Attendance\FingerprintMatcher;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;

/**
 * ESS Portal — My Attendance (§7 of docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md).
 */
class EssAttendanceController extends Controller
{
    protected AttendanceService $attendance;

    public function __construct(AttendanceService $attendance)
    {
        $this->attendance = $attendance;
    }

    public function index(Request $request)
    {
        $staff = $this->staffForRequest($request);
        if (!$staff) {
            abort(403, 'No staff profile linked to this account.');
        }

        $tz = $this->attendance->facilityTimezone();
        $month = $this->monthOrDefault($request, now($tz)->format('Y-m'));
        $todayDate = now($tz)->toDateString();
        $summary = $this->attendance->getDaySummary($staff->id, $todayDate);
        $open = $this->attendance->openSession($staff);

        $today = [
            'date' => $todayDate,
            'status' => $open ? 'clocked_in' : $summary->status,
            'status_label' => $open ? 'Clocked In' : $summary->status_label,
            'first_in_at' => $summary->first_in_at?->copy()->timezone($tz)->format('H:i'),
            'last_out_at' => $summary->last_out_at?->copy()->timezone($tz)->format('H:i'),
            'clocked_in_since' => $open ? $open->event_at->copy()->timezone($tz)->format('H:i') : null,
            'has_fingerprint' => StaffFingerprintTemplate::where('staff_id', $staff->id)->exists(),
        ];
        $today['fingerprint_required'] = $today['has_fingerprint'];

        $corrections = AttendanceCorrection::where('staff_id', $staff->id)
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        if ($request->expectsJson()) {
            return response()->json([
                'month' => $month,
                'today' => $today,
                'corrections' => $corrections,
                'summary' => $this->attendance->monthlySummaryForStaff($staff->id, $month),
            ]);
        }

        $summary = $this->attendance->monthlySummaryForStaff($staff->id, $month);
        $types = AttendanceCorrection::types();

        return view('admin.hr.ess.my-attendance', compact('month', 'today', 'corrections', 'summary', 'types'));
    }

    public function data(Request $request)
    {
        $staff = $this->staffForRequest($request);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'No staff profile linked to this account.'], 403);
        }

        $month = $this->monthOrDefault($request, now($this->attendance->facilityTimezone())->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return response()->json(['success' => false, 'message' => 'Month must be in YYYY-MM format.'], 422);
        }

        return response()->json($this->attendance->monthlySummaryForStaff($staff->id, $month));
    }

    public function today(Request $request)
    {
        $staff = $this->staffForRequest($request);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'No staff profile linked to this account.'], 403);
        }

        $tz = $this->attendance->facilityTimezone();
        $date = now($tz)->toDateString();
        $summary = $this->attendance->getDaySummary($staff->id, $date);
        $open = $this->attendance->openSession($staff);

        $hasFingerprint = StaffFingerprintTemplate::where('staff_id', $staff->id)->exists();

        return response()->json([
            'date' => $date,
            'status' => $open ? 'clocked_in' : $summary->status,
            'status_label' => $open ? 'Clocked In' : $summary->status_label,
            'first_in_at' => $summary->first_in_at?->copy()->timezone($tz)->format('H:i'),
            'last_out_at' => $summary->last_out_at?->copy()->timezone($tz)->format('H:i'),
            'total_minutes' => $open ? null : $summary->total_minutes,
            'late_minutes' => $summary->late_minutes,
            'clocked_in_since' => $open ? $open->event_at->copy()->timezone($tz)->format('H:i') : null,
            'has_fingerprint' => $hasFingerprint,
            'fingerprint_required' => $hasFingerprint,
        ]);
    }

    public function requestCorrection(Request $request)
    {
        $staff = $this->staffForRequest($request);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'No staff profile linked to this account.'], 403);
        }

        $tz = $this->attendance->facilityTimezone();
        $today = now($tz)->toDateString();

        $validator = Validator::make($request->all(), [
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:' . $today],
            'correction_type' => 'nullable|in:' . implode(',', array_keys(AttendanceCorrection::types())),
            'proposed_value' => 'nullable|string|max:120',
            'reason' => 'required|string|min:5|max:1000',
        ]);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        $existing = AttendanceCorrection::where('staff_id', $staff->id)
            ->whereDate('work_date', (string) $request->work_date)
            ->pending()
            ->exists();
        if ($existing) {
            $message = 'You already have a pending correction request for that date.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'code' => 'duplicate_pending', 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $correction = $this->attendance->requestCorrection($staff, [
            'work_date' => $request->work_date,
            'correction_type' => $request->input('correction_type', 'other'),
            'proposed_value' => $request->input('proposed_value'),
            'reason' => (string) $request->reason,
        ], $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Correction request submitted to HR.',
                'correction_id' => $correction->id,
            ]);
        }

        return redirect()->route('hr.ess.my-attendance')->with('success', 'Correction request submitted to HR.');
    }

    public function clockIn(Request $request, FingerprintMatcher $matcher)
    {
        return $this->punchSelf($request, AttendanceEvent::TYPE_CLOCK_IN, $matcher);
    }

    public function clockOut(Request $request, FingerprintMatcher $matcher)
    {
        return $this->punchSelf($request, AttendanceEvent::TYPE_CLOCK_OUT, $matcher);
    }

    protected function punchSelf(Request $request, string $eventType, FingerprintMatcher $matcher)
    {
        $staff = $this->staffForRequest($request);
        if (!$staff) {
            return response()->json(['success' => false, 'message' => 'No staff profile linked to this account.'], 403);
        }

        $verificationMethod = AttendanceEvent::METHOD_PASSWORD;
        $notes = null;

        $template = StaffFingerprintTemplate::where('staff_id', $staff->id)->first();
        if ($template) {
            try {
                $stored = Crypt::decryptString($template->template_data);
            } catch (\Throwable $e) {
                $stored = (string) $template->template_data;
            }

            $rawGrayscale = null;
            if ($request->filled('image_base64')) {
                $decoded = base64_decode((string) $request->input('image_base64'), true);
                if ($decoded !== false && $decoded !== '') {
                    $rawGrayscale = $decoded;
                }
            }

            $match = $matcher->matchWithOptionalGrayscale(
                $stored,
                (string) $request->input('sample', ''),
                $rawGrayscale,
                (int) $request->input('width', 300),
                (int) $request->input('height', 375)
            );

            if (!$match['sample_resolved']) {
                $msg = 'Your fingerprint is enrolled. Scan your fingerprint to clock in or out (manual click is disabled).';
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'code' => 'fingerprint_required', 'message' => $msg], 422);
                }

                return back()->with('error', $msg);
            }

            if (!$match['passed']) {
                $msg = 'Fingerprint did not match your enrolled template (' . $match['confidence'] . '%). Clean the scanner prism and try again.';
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'fingerprint_mismatch',
                        'confidence' => $match['confidence'],
                        'message' => $msg,
                    ], 422);
                }

                return back()->with('error', $msg);
            }

            $verificationMethod = AttendanceEvent::METHOD_FINGERPRINT;
            $notes = 'confidence:' . $match['confidence'];
        }

        $data = [
            'event_at' => now(),
            'source' => AttendanceEvent::SOURCE_ESS,
            'verification_method' => $verificationMethod,
            'verification_passed' => true,
            'ip_address' => $request->ip(),
            'idempotency_key' => $request->input('idempotency_key'),
            'notes' => $notes,
        ];

        try {
            $result = $eventType === AttendanceEvent::TYPE_CLOCK_IN
                ? $this->attendance->clockIn($staff, $data)
                : $this->attendance->clockOut($staff, $data);
        } catch (\App\Exceptions\AttendanceException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $summary = $result['summary'];
        $tz = $this->attendance->facilityTimezone();
        $time = $result['event']->event_at->copy()->timezone($tz)->format('H:i');
        $name = $this->attendance->staffName($staff);
        $payload = [
            'success' => true,
            'event_id' => $result['event']->id,
            'idempotent' => $result['idempotent'],
            'verification_method' => $verificationMethod,
            'message' => $eventType === AttendanceEvent::TYPE_CLOCK_IN
                ? "Clocked in at {$time}."
                : "Clocked out at {$time}.",
            'staff_name' => $name,
            'status' => $eventType === AttendanceEvent::TYPE_CLOCK_IN
                ? ($summary->late_minutes > 0 ? 'late' : 'on_time')
                : $summary->status,
            'total_minutes' => $summary->total_minutes,
            'time' => $time,
            'date' => $summary->work_date instanceof \DateTimeInterface ? $summary->work_date->format('Y-m-d') : (string) $summary->work_date,
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return back()->with('success', $payload['message']);
    }

    protected function staffForRequest(Request $request): ?Staff
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }
        $staff = $user->staff_profile ?? null;

        return $staff instanceof Staff ? $staff : null;
    }

    protected function monthOrDefault(Request $request, string $default): string
    {
        $month = (string) $request->query('month', '');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : $default;
    }
}
