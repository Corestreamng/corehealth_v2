<?php

namespace App\Services;

use App\Exceptions\AttendanceException;
use App\Models\Attendance\AttendanceAdjustment;
use App\Models\Attendance\AttendanceCorrection;
use App\Models\Attendance\AttendanceDailySummary;
use App\Models\Attendance\AttendanceEvent;
use App\Models\Attendance\AttendancePolicy;
use App\Models\Attendance\AttendanceTerminal;
use App\Models\HR\LeaveRequest;
use App\Models\HR\PayrollBatch;
use App\Models\Staff;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Attendance Clocking Module — punch, summary and adjustment logic.
 *
 * Raw events are the source of truth; daily summaries are derived and recomputed
 * whenever a day's events change. See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md
 * §4 (business rules) and §5 (API).
 */
class AttendanceService
{
    /**
     * Facility timezone used to decide the work date, late flags and displayed times.
     * Timestamps are always stored in the application timezone (UTC).
     */
    public function facilityTimezone(): string
    {
        $tz = appsettings('timezone');

        return is_string($tz) && $tz !== '' && in_array($tz, timezone_identifiers_list(), true)
            ? $tz
            : config('app.timezone', 'UTC');
    }

    public function getPolicy(): AttendancePolicy
    {
        return AttendancePolicy::current();
    }

    // =========================================================================
    // STAFF IDENTIFICATION
    // =========================================================================

    /**
     * Resolve a terminal identifier: staff id (numeric), employee_id, or user email.
     */
    public function resolveStaff(string $identifier): ?Staff
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (ctype_digit($identifier)) {
            $staff = Staff::with('user')->find((int) $identifier);
            if ($staff) {
                return $staff;
            }
        }

        $staff = Staff::with('user')->where('employee_id', $identifier)->first();
        if ($staff) {
            return $staff;
        }

        return Staff::with('user')
            ->whereHas('user', fn ($q) => $q->where('email', $identifier))
            ->first();
    }

    /**
     * Debounced search by employee id, name or email for the terminal lookup.
     *
     * @return \Illuminate\Support\Collection<int, Staff>
     */
    public function searchStaff(string $query, int $limit = 10)
    {
        $query = trim($query);
        if ($query === '') {
            return collect();
        }

        $like = '%' . $query . '%';

        return Staff::with('user')
            ->where(function ($q) use ($like, $query) {
                $q->where('employee_id', 'like', $like)
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->where('firstname', 'like', $like)
                            ->orWhere('surname', 'like', $like)
                            ->orWhere('othername', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            })
            ->limit($limit)
            ->get();
    }

    public function staffName(?Staff $staff): string
    {
        $user = $staff?->user;
        if (!$user) {
            return 'Unknown Staff';
        }

        return trim(($user->surname ?? '') . ' ' . ($user->firstname ?? '') . ($user->othername ? ' ' . $user->othername : ''));
    }

    // =========================================================================
    // PUNCH STATE MACHINE
    // =========================================================================

    /**
     * The open session for a staff member (their latest non-voided event is a
     * clock-in within the last 24 hours), or null when they are clocked out.
     */
    public function openSession(Staff $staff): ?AttendanceEvent
    {
        $latest = AttendanceEvent::forStaff($staff->id)
            ->active()
            ->orderByDesc('event_at')
            ->orderByDesc('id')
            ->first();

        if (!$latest || !$latest->isClockIn()) {
            return null;
        }

        // An old clock-in left open for days cannot hold today's shift hostage.
        if ($latest->event_at->lt(now()->subHours(24))) {
            return null;
        }

        return $latest;
    }

    /**
     * Clock a staff member in.
     *
     * @return array{event: AttendanceEvent, summary: AttendanceDailySummary, idempotent: bool}
     */
    public function clockIn(Staff $staff, array $data = []): array
    {
        return $this->punch($staff, AttendanceEvent::TYPE_CLOCK_IN, $data);
    }

    /**
     * Clock a staff member out.
     *
     * @return array{event: AttendanceEvent, summary: AttendanceDailySummary, idempotent: bool}
     */
    public function clockOut(Staff $staff, array $data = []): array
    {
        return $this->punch($staff, AttendanceEvent::TYPE_CLOCK_OUT, $data);
    }

    /**
     * Record a punch. Enforces the session state machine and idempotency, then
     * recomputes the affected day's summary in the same transaction.
     *
     * @return array{event: AttendanceEvent, summary: AttendanceDailySummary, idempotent: bool}
     */
    public function punch(Staff $staff, string $eventType, array $data = []): array
    {
        if (!in_array($eventType, [AttendanceEvent::TYPE_CLOCK_IN, AttendanceEvent::TYPE_CLOCK_OUT], true)) {
            throw new AttendanceException('Unknown punch type.', 'invalid_event_type');
        }

        return DB::transaction(function () use ($staff, $eventType, $data) {
            $eventAt = $this->normalizeEventAt($data['event_at'] ?? null);

            // Idempotency: a retried submission with the same key returns the stored event.
            $idempotencyKey = $data['idempotency_key'] ?? null;
            if ($idempotencyKey) {
                $existing = AttendanceEvent::forStaff($staff->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing) {
                    $summary = $this->getDaySummary($staff->id, $this->summaryDateForEvent($existing));

                    return ['event' => $existing, 'summary' => $summary, 'idempotent' => true];
                }
            }

            // Duplicate submission guard on (staff_id, event_at) within ±5 seconds.
            $duplicate = AttendanceEvent::forStaff($staff->id)
                ->active()
                ->where('event_type', $eventType)
                ->where('event_at', '>=', $eventAt->copy()->subSeconds(5))
                ->where('event_at', '<=', $eventAt->copy()->addSeconds(5))
                ->orderByDesc('id')
                ->first();
            if ($duplicate) {
                $summary = $this->getDaySummary($staff->id, $this->summaryDateForEvent($duplicate));

                return ['event' => $duplicate, 'summary' => $summary, 'idempotent' => true];
            }

            $open = $this->openSession($staff);

            if ($eventType === AttendanceEvent::TYPE_CLOCK_IN && $open) {
                $localTime = $open->event_at->copy()->timezone($this->facilityTimezone())->format('H:i');
                throw new AttendanceException(
                    "{$this->staffName($staff)} is already clocked in since {$localTime}.",
                    'already_clocked_in'
                );
            }

            if ($eventType === AttendanceEvent::TYPE_CLOCK_OUT && !$open) {
                throw new AttendanceException(
                    "{$this->staffName($staff)} has no active session to close.",
                    'no_active_session'
                );
            }

            // Clock-out is attributed to the work date the session was opened on
            // so overnight shifts close the correct day's summary.
            $summaryDate = $eventType === AttendanceEvent::TYPE_CLOCK_OUT
                ? $open->event_at->copy()->timezone($this->facilityTimezone())->toDateString()
                : $eventAt->copy()->timezone($this->facilityTimezone())->toDateString();

            $event = AttendanceEvent::create([
                'staff_id' => $staff->id,
                'event_type' => $eventType,
                'event_at' => $eventAt,
                'source' => $data['source'] ?? AttendanceEvent::SOURCE_TERMINAL,
                'terminal_id' => $data['terminal_id'] ?? null,
                'verification_method' => $data['verification_method'] ?? AttendanceEvent::METHOD_PASSWORD,
                'verification_passed' => $data['verification_passed'] ?? true,
                'ip_address' => $data['ip_address'] ?? null,
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $idempotencyKey,
            ]);

            $summary = $this->recomputeDay($staff->id, $summaryDate);

            return ['event' => $event, 'summary' => $summary, 'idempotent' => false];
        });
    }

    /**
     * Convert an incoming time (ISO string with offset, plain string or Carbon)
     * to the application timezone for storage. Plain strings are facility-local.
     */
    public function normalizeEventAt($value): Carbon
    {
        $facilityTz = $this->facilityTimezone();

        if ($value instanceof Carbon) {
            $at = $value->copy();
        } elseif ($value instanceof \DateTimeInterface) {
            $at = Carbon::instance($value);
        } elseif (is_string($value) && trim($value) !== '') {
            $at = Carbon::parse($value, $facilityTz);
        } else {
            $at = now($facilityTz);
        }

        return $at->setTimezone(config('app.timezone', 'UTC'));
    }

    protected function summaryDateForEvent(AttendanceEvent $event): string
    {
        return $event->event_at->copy()->timezone($this->facilityTimezone())->toDateString();
    }

    /**
     * UTC bounds covering one facility-local calendar day.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function dayBounds(string $date): array
    {
        $facilityTz = $this->facilityTimezone();
        $start = Carbon::parse($date, $facilityTz)->startOfDay();
        $end = $start->copy()->addDay();

        return [
            $start->setTimezone(config('app.timezone', 'UTC')),
            $end->setTimezone(config('app.timezone', 'UTC')),
        ];
    }

    /**
     * Non-voided raw events for a staff member on a facility-local work date.
     *
     * @return \Illuminate\Support\Collection<int, AttendanceEvent>
     */
    public function eventsForDay(int $staffId, string $date)
    {
        [$start, $end] = $this->dayBounds($date);

        return AttendanceEvent::forStaff($staffId)
            ->active()
            ->where('event_at', '>=', $start)
            ->where('event_at', '<', $end)
            ->orderBy('event_at')
            ->orderBy('id')
            ->get();
    }

    // =========================================================================
    // DAILY SUMMARY
    // =========================================================================

    /**
     * Existing summary for a work date, computing it if missing.
     */
    public function getDaySummary(int $staffId, string $date): AttendanceDailySummary
    {
        $summary = AttendanceDailySummary::where('staff_id', $staffId)
            ->whereDate('work_date', $date)
            ->first();

        return $summary ?: $this->recomputeDay($staffId, $date);
    }

    /**
     * Events attributable to one facility-local day, including a clock-out that
     * closes a session opened that day (overnight shifts).
     *
     * @return \Illuminate\Support\Collection<int, AttendanceEvent>
     */
    public function sessionEventsForDay(int $staffId, string $date)
    {
        [$start, $end] = $this->dayBounds($date);

        $events = AttendanceEvent::forStaff($staffId)
            ->active()
            ->where('event_at', '>=', $start)
            ->where('event_at', '<', $end->copy()->addHours(24))
            ->orderBy('event_at')
            ->orderBy('id')
            ->get();

        $dayEvents = $events->filter(fn (AttendanceEvent $e) => $e->event_at->lt($end))->values();
        $open = false;
        foreach ($dayEvents as $event) {
            $open = $event->isClockIn();
        }
        if (!$open) {
            return $dayEvents;
        }

        // Find the first clock-out after the day ends as the overnight close.
        $overnightOut = $events->first(fn (AttendanceEvent $e) => !$e->event_at->lt($end) && $e->isClockOut());
        if ($overnightOut) {
            $dayEvents->push($overnightOut);
        }

        return $dayEvents;
    }

    /**
     * Recompute and upsert the daily summary from the day's non-voided events.
     */
    public function recomputeDay(int $staffId, string $date): AttendanceDailySummary
    {
        $policy = $this->getPolicy();
        $facilityTz = $this->facilityTimezone();
        $events = $this->sessionEventsForDay($staffId, $date);

        $firstIn = $events->first(fn (AttendanceEvent $e) => $e->isClockIn());
        $lastOut = $firstIn
            ? $events->filter(fn (AttendanceEvent $e) => $e->isClockOut() && $e->event_at->gte($firstIn->event_at))->last()
            : null;

        $totalMinutes = 0;
        $lateMinutes = 0;
        $status = AttendanceDailySummary::STATUS_ABSENT;

        if ($events->isEmpty()) {
            $status = $this->statusForNoEvents($staffId, $date);
        } elseif (!$firstIn) {
            // Only stray clock-outs: cannot form a session.
            $status = AttendanceDailySummary::STATUS_INCOMPLETE;
        } else {
            $expectedIn = Carbon::parse("{$date} {$policy->expected_in_time}", $facilityTz);
            $expectedOut = Carbon::parse("{$date} {$policy->expected_out_time}", $facilityTz);
            $firstInLocal = $firstIn->event_at->copy()->timezone($facilityTz);
            $graceCutoff = $expectedIn->copy()->addMinutes($policy->grace_period_minutes);

            if ($firstInLocal->gt($graceCutoff)) {
                $lateMinutes = max(0, (int) round(($firstInLocal->timestamp - $expectedIn->timestamp) / 60));
            }

            if (!$lastOut) {
                $status = AttendanceDailySummary::STATUS_INCOMPLETE;
            } else {
                $lastOutLocal = $lastOut->event_at->copy()->timezone($facilityTz);
                $totalMinutes = max(0, (int) round(($lastOutLocal->timestamp - $firstInLocal->timestamp) / 60));
                $fullDayMinutes = max(1, (int) round(($expectedOut->timestamp - $expectedIn->timestamp) / 60));
                $halfDayMinutes = (int) $policy->min_half_day_minutes;

                if ($totalMinutes >= $fullDayMinutes) {
                    $status = $lateMinutes > 0
                        ? AttendanceDailySummary::STATUS_PRESENT_LATE
                        : AttendanceDailySummary::STATUS_PRESENT;
                } elseif ($totalMinutes >= $halfDayMinutes) {
                    $status = AttendanceDailySummary::STATUS_HALF_DAY;
                } else {
                    $status = AttendanceDailySummary::STATUS_ABSENT;
                }
            }
        }

        return AttendanceDailySummary::updateOrCreate(
            ['staff_id' => $staffId, 'work_date' => $date],
            [
                'first_in_at' => $firstIn?->event_at,
                'last_out_at' => $lastOut?->event_at,
                'total_minutes' => $totalMinutes,
                'late_minutes' => $lateMinutes,
                'status' => $status,
                'computed_at' => now(),
            ]
        );
    }

    protected function statusForNoEvents(int $staffId, string $date): string
    {
        $onLeave = LeaveRequest::where('staff_id', $staffId)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->exists();

        if ($onLeave) {
            return AttendanceDailySummary::STATUS_ON_LEAVE;
        }

        if (Carbon::parse($date, $this->facilityTimezone())->isWeekend()) {
            return AttendanceDailySummary::STATUS_WEEKEND;
        }

        return AttendanceDailySummary::STATUS_ABSENT;
    }

    // =========================================================================
    // OVERVIEWS, EXCEPTIONS AND MONTHLY SUMMARIES
    // =========================================================================

    /**
     * Materialise missing summaries for every active staff member on a date and
     * month so absent/weekend/on-leave days appear in dashboards and history.
     */
    public function ensureDaySummaries(string $date): void
    {
        $this->ensureMonthSummaries(substr($date, 0, 7), null, $date, $date);
    }

    public function ensureMonthSummaries(string $month, ?int $onlyStaffId = null, ?string $fromDate = null, ?string $toDate = null): void
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return;
        }

        $tz = $this->facilityTimezone();
        $now = now($tz);
        $start = Carbon::createFromFormat('Y-m', $month, $tz)->startOfMonth()->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $today = $now->copy()->startOfDay();

        $effectiveEnd = $end->gt($today) ? $today : $end;
        if ($fromDate) {
            $start = Carbon::parse($fromDate, $tz)->startOfDay();
        }
        if ($toDate) {
            $effectiveEnd = Carbon::parse($toDate, $tz)->startOfDay();
        }
        if ($start->gt($effectiveEnd)) {
            return;
        }

        $staffQuery = Staff::active();
        if ($onlyStaffId) {
            $staffQuery->where('id', $onlyStaffId);
        }
        $activeIds = $staffQuery->pluck('id')->all();
        if (!$activeIds) {
            return;
        }

        $existingQuery = AttendanceDailySummary::whereIn('staff_id', $activeIds)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $effectiveEnd->toDateString());
        $have = $existingQuery->get(['staff_id', 'work_date'])
            ->mapWithKeys(fn ($s) => [$s->staff_id . '|' . $s->work_date->format('Y-m-d') => true])
            ->all();

        $leaves = LeaveRequest::where('status', LeaveRequest::STATUS_APPROVED)
            ->whereIn('staff_id', $activeIds)
            ->whereDate('start_date', '<=', $effectiveEnd->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get(['staff_id', 'start_date', 'end_date']);

        $rows = [];
        for ($day = $start->copy(); $day->lte($effectiveEnd); $day->addDay()) {
            $date = $day->toDateString();
            $onLeave = $leaves->filter(fn ($l) => $l->staff_id != null
                && $l->start_date->toDateString() <= $date
                && $l->end_date->toDateString() >= $date)
                ->pluck('staff_id')->flip();
            $isWeekend = $day->isWeekend();
            foreach ($activeIds as $sid) {
                if (isset($have[$sid . '|' . $date])) {
                    continue;
                }
                $status = isset($onLeave[$sid])
                    ? AttendanceDailySummary::STATUS_ON_LEAVE
                    : ($isWeekend ? AttendanceDailySummary::STATUS_WEEKEND : AttendanceDailySummary::STATUS_ABSENT);
                $rows[] = [
                    'staff_id' => $sid,
                    'work_date' => $date,
                    'total_minutes' => 0,
                    'late_minutes' => 0,
                    'status' => $status,
                    'computed_at' => $now->copy()->utc(),
                    'created_at' => $now->copy()->utc(),
                    'updated_at' => $now->copy()->utc(),
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            AttendanceDailySummary::insertOrIgnore($chunk);
        }
    }

    /**
     * Today's headline figures for the HR workbench (§5.8 and §6.2).
     */
    public function todayOverview(string $date): array
    {
        $this->ensureDaySummaries($date);
        $activeIds = Staff::active()->pluck('id');
        $summaries = AttendanceDailySummary::forDate($date)
            ->whereIn('staff_id', $activeIds)
            ->get()
            ->keyBy('staff_id');

        $present = 0;
        $late = 0;
        $incomplete = 0;
        $onLeave = 0;
        $weekend = 0;

        foreach ($summaries as $summary) {
            switch ($summary->status) {
                case AttendanceDailySummary::STATUS_PRESENT:
                    $present++;
                    break;
                case AttendanceDailySummary::STATUS_PRESENT_LATE:
                    $present++;
                    $late++;
                    break;
                case AttendanceDailySummary::STATUS_HALF_DAY:
                    $present++;
                    break;
                case AttendanceDailySummary::STATUS_INCOMPLETE:
                    $incomplete++;
                    break;
                case AttendanceDailySummary::STATUS_ON_LEAVE:
                    $onLeave++;
                    break;
                case AttendanceDailySummary::STATUS_WEEKEND:
                    $weekend++;
                    break;
            }
        }

        $total = $activeIds->count();
        $absent = max(0, $total - $present - $incomplete - $onLeave - $weekend);

        return [
            'date' => $date,
            'total_staff' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'incomplete' => $incomplete,
            'on_leave' => $onLeave,
            'weekend' => $weekend,
        ];
    }

    /**
     * Staff with an exceptional status on a date (late, incomplete, absent, on leave).
     */
    public function exceptionsForDate(string $date)
    {
        $this->ensureDaySummaries($date);

        return AttendanceDailySummary::forDate($date)
            ->exceptions()
            ->with(['staff.user', 'staff.unit'])
            ->orderByRaw("FIELD(status, 'present_late', 'incomplete', 'half_day', 'absent', 'on_leave')")
            ->get();
    }

    /**
     * Per-staff month-to-date totals for a month (YYYY-MM) for HR/payroll.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function monthlyStaffTotals(string $month, array $filters = [])
    {
        $this->ensureMonthSummaries($month);
        $summaries = AttendanceDailySummary::forMonth($month)->get()->groupBy('staff_id');

        $staffQuery = Staff::with('user');
        if (!empty($filters['staff_ids'])) {
            $staffQuery->whereIn('id', $filters['staff_ids']);
        }
        $staff = $staffQuery->get();

        $rows = $staff->map(function (Staff $member) use ($summaries) {
            $days = $summaries->get($member->id, collect());
            $totals = $this->aggregateSummaries($days);

            return array_merge([
                'staff_id' => $member->id,
                'employee_id' => $member->employee_id,
                'name' => $this->staffName($member),
                'unit' => $member->unit?->name ?? null,
            ], $totals);
        });

        if (!empty($filters['status'])) {
            $status = $filters['status'];
            $rows = $rows->filter(function (array $row) use ($status) {
                return match ($status) {
                    'late' => $row['days_late'] > 0,
                    'absent' => $row['days_absent'] > 0,
                    'incomplete' => $row['days_incomplete'] > 0,
                    'on_leave' => $row['days_on_leave'] > 0,
                    default => true,
                };
            });
        }

        return $rows->values();
    }

    /**
     * Aggregate a collection of daily summaries into the monthly totals shape.
     */
    public function aggregateSummaries($days): array
    {
        $counts = [
            'days_present' => 0,
            'days_late' => 0,
            'days_half' => 0,
            'days_incomplete' => 0,
            'days_absent' => 0,
            'days_on_leave' => 0,
            'total_minutes' => 0,
        ];

        foreach ($days as $day) {
            $counts['total_minutes'] += (int) $day->total_minutes;
            switch ($day->status) {
                case AttendanceDailySummary::STATUS_PRESENT:
                case AttendanceDailySummary::STATUS_PRESENT_LATE:
                    $counts['days_present']++;
                    if ($day->status === AttendanceDailySummary::STATUS_PRESENT_LATE) {
                        $counts['days_late']++;
                    }
                    break;
                case AttendanceDailySummary::STATUS_HALF_DAY:
                    $counts['days_half']++;
                    break;
                case AttendanceDailySummary::STATUS_INCOMPLETE:
                    $counts['days_incomplete']++;
                    break;
                case AttendanceDailySummary::STATUS_ABSENT:
                    $counts['days_absent']++;
                    break;
                case AttendanceDailySummary::STATUS_ON_LEAVE:
                    $counts['days_on_leave']++;
                    break;
            }
        }

        $counts['total_attended_hours'] = round($counts['total_minutes'] / 60, 1);

        return $counts;
    }

    /**
     * ESS month summary for one staff member (§5.7).
     */
    public function monthlySummaryForStaff(int $staffId, string $month): array
    {
        $this->ensureMonthSummaries($month, $staffId);

        $days = AttendanceDailySummary::where('staff_id', $staffId)
            ->forMonth($month)
            ->orderBy('work_date')
            ->get();

        $totals = $this->aggregateSummaries($days);

        return [
            'month' => $month,
            'days_present' => $totals['days_present'] + $totals['days_half'],
            'days_late' => $totals['days_late'],
            'days_absent' => $totals['days_absent'],
            'incomplete_days' => $totals['days_incomplete'],
            'days_on_leave' => $totals['days_on_leave'],
            'days_half' => $totals['days_half'],
            'total_minutes' => $totals['total_minutes'],
            'records' => $days->map(fn (AttendanceDailySummary $d) => $this->summaryToApi($d))->values(),
        ];
    }

    /**
     * Monthly payroll feed for all staff (§5.9).
     */
    public function payrollMonthlySummary(string $month): array
    {
        $this->ensureMonthSummaries($month);
        $staff = Staff::with('user')->active()->get();
        $summaries = AttendanceDailySummary::forMonth($month)->get()->groupBy('staff_id');

        return [
            'month' => $month,
            'generated_at' => now()->toIso8601String(),
            'staff' => $staff->map(function (Staff $member) use ($summaries) {
                $totals = $this->aggregateSummaries($summaries->get($member->id, collect()));

                return array_merge([
                    'staff_id' => $member->id,
                    'employee_id' => $member->employee_id,
                    'name' => $this->staffName($member),
                ], $totals);
            })->values()->all(),
        ];
    }

    /**
     * Serialize a daily summary for the API / mobile JSON.
     */
    public function summaryToApi(AttendanceDailySummary $summary): array
    {
        $tz = $this->facilityTimezone();

        return [
            'date' => $summary->work_date instanceof \DateTimeInterface
                ? $summary->work_date->format('Y-m-d')
                : (string) $summary->work_date,
            'status' => $summary->status,
            'status_label' => $summary->status_label,
            'first_in_at' => $summary->first_in_at?->copy()->timezone($tz)->format('H:i'),
            'last_out_at' => $summary->last_out_at?->copy()->timezone($tz)->format('H:i'),
            'total_minutes' => $summary->total_minutes,
            'total_formatted' => $summary->formatted_total,
            'late_minutes' => $summary->late_minutes,
        ];
    }

    // =========================================================================
    // HR ADJUSTMENTS (with audit trail)
    // =========================================================================

    /**
     * Correct a day's attendance: void the existing raw events and optionally
     * replace them with admin_manual events, then recompute the summary.
     *
     * @param  array<int, array{type: string, time: string, notes?: string}>  $replacementEvents
     */
    public function adjust(Staff $staff, string $workDate, string $reason, User $by, array $replacementEvents = []): AttendanceAdjustment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AttendanceException('An adjustment reason is required.', 'reason_required');
        }

        return DB::transaction(function () use ($staff, $workDate, $reason, $by, $replacementEvents) {
            $before = $this->getDaySummary($staff->id, $workDate);

            $events = $this->sessionEventsForDay($staff->id, $workDate);
            foreach ($events as $event) {
                $event->update([
                    'is_voided' => true,
                    'voided_by' => $by->id,
                    'voided_at' => now(),
                    'void_reason' => $reason,
                ]);
            }

            $facilityTz = $this->facilityTimezone();
            foreach ($replacementEvents as $spec) {
                $type = $spec['type'] ?? null;
                $time = $spec['time'] ?? null;
                if (!in_array($type, [AttendanceEvent::TYPE_CLOCK_IN, AttendanceEvent::TYPE_CLOCK_OUT], true) || !$time) {
                    continue;
                }
                $local = Carbon::parse("{$workDate} {$time}", $facilityTz);
                AttendanceEvent::create([
                    'staff_id' => $staff->id,
                    'event_type' => $type,
                    'event_at' => $local->setTimezone(config('app.timezone', 'UTC')),
                    'source' => AttendanceEvent::SOURCE_ADMIN,
                    'verification_method' => AttendanceEvent::METHOD_ADMIN,
                    'verification_passed' => true,
                    'notes' => $spec['notes'] ?? $reason,
                ]);
            }

            $after = $this->recomputeDay($staff->id, $workDate);

            return AttendanceAdjustment::create([
                'staff_id' => $staff->id,
                'work_date' => $workDate,
                'adjusted_by' => $by->id,
                'reason' => $reason,
                'before_summary' => $this->summarySnapshot($before),
                'after_summary' => $this->summarySnapshot($after),
            ]);
        });
    }

    public function summarySnapshot(AttendanceDailySummary $summary): array
    {
        return [
            'first_in_at' => $summary->first_in_at?->toDateTimeString(),
            'last_out_at' => $summary->last_out_at?->toDateTimeString(),
            'total_minutes' => (int) $summary->total_minutes,
            'late_minutes' => (int) $summary->late_minutes,
            'status' => $summary->status,
        ];
    }

    /**
     * True when a payroll batch for the work date's pay period is approved or paid.
     * Adjustments to a locked period need attendance.adjust.locked-period (§4.4).
     */
    public function isDateLocked(string $date): bool
    {
        return PayrollBatch::whereIn('status', [PayrollBatch::STATUS_APPROVED, PayrollBatch::STATUS_PAID])
            ->whereDate('pay_period_start', '<=', $date)
            ->whereDate('pay_period_end', '>=', $date)
            ->exists();
    }

    /**
     * Local profile-photo URL for a staff member, or null.
     */
    public function photoUrl(?Staff $staff): ?string
    {
        if (!$staff) {
            return null;
        }
        if (!empty($staff->photo)) {
            return asset('storage/' . ltrim($staff->photo, '/'));
        }
        $filename = $staff->user?->filename;
        if (!empty($filename) && $filename !== 'default.png') {
            return asset('storage/image/user/' . $filename);
        }

        return null;
    }

    // =========================================================================
    // ESS CORRECTION REQUESTS
    // =========================================================================

    public function requestCorrection(Staff $staff, array $data, User $by): AttendanceCorrection
    {
        $correction = AttendanceCorrection::create([
            'staff_id' => $staff->id,
            'work_date' => $data['work_date'],
            'requested_by' => $by->id,
            'correction_type' => $data['correction_type'] ?? 'other',
            'proposed_value' => $data['proposed_value'] ?? null,
            'reason' => $data['reason'],
            'status' => AttendanceCorrection::STATUS_PENDING,
        ]);

        return $correction;
    }

    public function reviewCorrection(AttendanceCorrection $correction, User $reviewer, string $status, ?string $notes = null): AttendanceCorrection
    {
        if (!in_array($status, [AttendanceCorrection::STATUS_APPROVED, AttendanceCorrection::STATUS_REJECTED], true)) {
            throw new AttendanceException('Invalid correction decision.', 'invalid_decision');
        }
        if ($correction->status !== AttendanceCorrection::STATUS_PENDING) {
            throw new AttendanceException('This correction request has already been reviewed.', 'already_reviewed');
        }

        $correction->update([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        return $correction;
    }

    // =========================================================================
    // TERMINALS
    // =========================================================================

    /**
     * Register a terminal and return the one-time bearer token. Only the bcrypt
     * hash of the random token is stored.
     *
     * @return array{terminal: AttendanceTerminal, token: string}
     */
    public function registerTerminal(array $data, ?User $by = null): array
    {
        do {
            $code = 'TRM-' . strtoupper(Str::random(6));
        } while (AttendanceTerminal::where('terminal_code', $code)->exists());

        $rawToken = Str::random(64);

        $terminal = AttendanceTerminal::create([
            'name' => $data['name'],
            'terminal_code' => $code,
            'platform' => $data['platform'] ?? AttendanceTerminal::PLATFORM_UNKNOWN,
            'token_hash' => Hash::make($rawToken),
            'location_note' => $data['location_note'] ?? null,
            'is_active' => true,
            'registered_by' => $by?->id,
        ]);

        return ['terminal' => $terminal, 'token' => $code . ':' . $rawToken];
    }

    /**
     * Issue a fresh token for an existing terminal (the old token stops working).
     *
     * @return array{terminal: AttendanceTerminal, token: string}
     */
    public function reissueTerminalToken(AttendanceTerminal $terminal): array
    {
        $rawToken = Str::random(64);
        $terminal->update(['token_hash' => Hash::make($rawToken), 'is_active' => true]);

        return ['terminal' => $terminal->fresh(), 'token' => $terminal->terminal_code . ':' . $rawToken];
    }

    /**
     * Authenticate a bearer token in the format "<terminal_code>:<raw_token>".
     */
    public function authorizeTerminal(?string $bearer): ?AttendanceTerminal
    {
        $bearer = trim((string) $bearer);
        if ($bearer === '') {
            return null;
        }
        if (stripos($bearer, 'Bearer ') === 0) {
            $bearer = trim(substr($bearer, 7));
        }

        $parts = explode(':', $bearer, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$code, $raw] = $parts;
        $terminal = AttendanceTerminal::where('terminal_code', $code)->first();

        if (!$terminal || !$terminal->is_active || !Hash::check($raw, $terminal->token_hash)) {
            return null;
        }

        $terminal->forceFill([
            'token_last_used' => now(),
            'last_seen_at' => now(),
        ])->saveQuietly();

        return $terminal;
    }

    /**
     * Verify the terminal_code + raw token pair for POST /terminal/verify.
     */
    public function verifyTerminalCredentials(string $code, string $rawToken, ?string $platform = null): ?AttendanceTerminal
    {
        $terminal = AttendanceTerminal::where('terminal_code', $code)->first();
        if (!$terminal || !$terminal->is_active || !Hash::check($rawToken, $terminal->token_hash)) {
            return null;
        }

        $update = ['token_last_used' => now(), 'last_seen_at' => now()];
        if ($platform && in_array($platform, array_keys(AttendanceTerminal::platforms()), true)) {
            $update['platform'] = $platform;
        }
        $terminal->forceFill($update)->saveQuietly();

        return $terminal;
    }
}
