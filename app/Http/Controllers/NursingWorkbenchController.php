<?php

namespace App\Http\Controllers;

use App\Enums\QueueStatus;
use App\Helpers\BatchHelper;
use App\Helpers\ClinicalSearchHelper;
use App\Helpers\HmoHelper;
use App\Http\Traits\ClinicalOrdersTrait;
use App\Jobs\DispatchCoreHmsSyncJob;
use App\Models\AdmissionRequest;
use App\Models\Bed;
use App\Models\Clinic;
use App\Models\DoctorQueue;
use App\Models\Encounter;
use App\Models\HmoTariff;
use App\Models\ImagingServiceRequest;
use App\Models\ImmunizationRecord;
use App\Models\InjectionAdministration;
use App\Models\IntakeOutputPeriod;
use App\Models\LabServiceRequest;
use App\Models\MedicationAdministration;
use App\Models\MedicationSchedule;
use App\Models\NursingNote;
use App\Models\NursingNoteType;
use App\Models\Patient;
use App\Models\PatientImmunizationSchedule;
use App\Models\Procedure;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StockBatch;
use App\Models\Store;
use App\Models\StoreContextRule;
use App\Models\StoreProductPrice;
use App\Models\StoreStock;
use App\Models\VaccineProductMapping;
use App\Models\VaccineScheduleTemplate;
use App\Models\VitalSign;
use App\Services\ClinicalOrderBillingService;
use App\Services\NurseBillingSheetService;
use App\Services\QueueStatusService;
use App\Services\StockService;
use App\Services\StoreContextResolver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Yajra\DataTables\DataTables;

class NursingWorkbenchController extends Controller
{
    use ClinicalOrdersTrait;

    protected QueueStatusService $queueStatusService;

    public function __construct(QueueStatusService $queueStatusService)
    {
        $this->queueStatusService = $queueStatusService;
    }

    public function getMedicationDueQueue(Request $request)
    {
        // Find all admitted patients
        $admissions = AdmissionRequest::with(['patient.user', 'bed'])
            ->where('discharged', 0)
            ->whereNotNull('bed_id')
            ->get();

        $patientIds = $admissions->pluck('patient_id')->filter()->unique()->values();
        $now = Carbon::now();

        // ── Performance: Batch-load active schedules for ALL patients ──
        $allSchedules = collect();
        if ($patientIds->isNotEmpty()) {
            $allSchedules = MedicationSchedule::whereIn('patient_id', $patientIds)
                ->whereDoesntHave('administrations', function ($q) {
                    $q->whereNull('deleted_at');
                })
                ->get()
                ->groupBy('patient_id');
        }

        $results = $admissions->map(function ($admission) use ($allSchedules, $now) {
            $patient = $admission->patient;

            // Get this patient's active schedules
            $patientSchedules = $allSchedules->get($patient->id, collect());

            // In-memory filters
            $dueMeds = $patientSchedules->filter(function ($med) use ($now) {
                return Carbon::parse($med->scheduled_time)->lte($now);
            });

            $overdueMeds = $patientSchedules->filter(function ($med) use ($now) {
                return Carbon::parse($med->scheduled_time)->lt($now);
            });

            $nextMed = $patientSchedules->filter(function ($med) use ($now) {
                return Carbon::parse($med->scheduled_time)->gt($now);
            })->sortBy('scheduled_time')->first();

            if ($overdueMeds->count() > 0 || $dueMeds->count() > 0) {
                // Get the earliest overdue time
                $earliestOverdue = $overdueMeds->sortBy('scheduled_time')->first();
                $overdueMinutes = $earliestOverdue
                    ? Carbon::parse($earliestOverdue->scheduled_time)->diffInMinutes($now)
                    : 0;

                $wardName = 'N/A';
                if ($admission->bed) {
                    $wardName = $admission->bed->ward ?? 'N/A';
                }

                return [
                    'admission_id' => $admission->id,
                    'patient_id' => $patient->id,
                    'name' => userfullname($patient->user_id),
                    'file_no' => $patient->file_no,
                    'bed' => $admission->bed ? ($admission->bed->ward . ' - ' . $admission->bed->name) : 'N/A',
                    'ward' => $wardName,
                    'bed_name' => $admission->bed ? $admission->bed->name : 'N/A',
                    'medication_count' => $dueMeds->count(),
                    'overdue_count' => $overdueMeds->count(),
                    'overdue' => $overdueMeds->count() > 0,
                    'overdue_minutes' => $overdueMinutes,
                    'overdue_display' => $overdueMinutes < 60
                        ? $overdueMinutes . 'min late'
                        : floor($overdueMinutes / 60) . 'h ' . ($overdueMinutes % 60) . 'm late',
                    'next_med_time' => $nextMed
                        ? Carbon::parse($nextMed->scheduled_time)->format('h:i A')
                        : null,
                    'priority' => $admission->priority ?? 'routine',
                ];
            }

            return null;
        })->filter()->values();

        // Sort: overdue first, then by overdue_minutes desc
        $results = $results->sortByDesc('overdue_minutes')->values();

        return response()->json($results);
    }

    /**
     * Safely parse a date string to Carbon instance.
     * Handles multiple date formats commonly used in the system.
     *
     * @param string|null $dateString
     * @return Carbon|null
     */
    private function safeParseDate($dateString)
    {
        if (empty($dateString)) {
            return null;
        }

        // If already a Carbon instance, return it
        if ($dateString instanceof Carbon) {
            return $dateString;
        }

        // Try common date formats
        $formats = [
            'Y-m-d',           // 1976-06-19
            'd/m/Y',           // 19/6/1976 or 19/06/1976
            'd-m-Y',           // 19-6-1976 or 19-06-1976
            'm/d/Y',           // 6/19/1976
            'Y-m-d H:i:s',     // 1976-06-19 00:00:00
            'd/m/Y H:i:s',     // 19/06/1976 00:00:00
        ];

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat($format, $dateString);
                if ($date && $date->format($format) === $dateString) {
                    return $date;
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        // Fallback: try Carbon::parse with error handling
        try {
            return Carbon::parse($dateString);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Calculate age from date of birth string.
     *
     * @param string|null $dob
     * @return string
     */
    private function calculateAge($dob)
    {
        $date = $this->safeParseDate($dob);

        return $date ? $date->age : 'N/A';
    }

    /**
     * Display the nursing workbench main page.
     *
     * Plan §6.3 (Nurse Workbench), §10 (Context Resolution):
     * Context resolver auto-resolves the ward store from the user's active NursingShift.
     * Passes $resolvedStore + $contextFallbackAction for the store badge and banner (Plan §6.1).
     */
    public function index()
    {
        // Check permission
        if (!Auth::user()->hasAnyRole(['SUPERADMIN', 'ADMIN', 'NURSE'])) {
            abort(403, 'Unauthorized access to Nursing Workbench');
        }

        // ── Store Governance: context resolution (Plan §10, §B4) ─────────────
        $resolver = app(StoreContextResolver::class);
        $resolvedStore = $resolver->resolve(Auth::user());
        $contextFallbackAction = $resolvedStore ? null : StoreContextRule::fallbackAction();

        // Candidate stores: all ward stores + user's dept store + rule-configured stores.
        $stores = $resolver->candidateStores(Auth::user(), 'ward');
        // ─────────────────────────────────────────────────────────────────────

        return view('admin.nursing.workbench', compact('stores', 'resolvedStore', 'contextFallbackAction'));
    }

    // =====================================
    // PATIENT SEARCH & QUEUE METHODS
    // =====================================

    /**
     * Search for patients (AJAX).
     */
    public function searchPatients(Request $request)
    {
        $term = $request->get('term', '');

        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $patients = Patient::with(['user', 'hmo'])
            ->searchByTerm($term)
            ->limit(15)
            ->get();

        $results = $patients->map(function ($patient) {
            // Check if patient is admitted
            $isAdmitted = AdmissionRequest::where('patient_id', $patient->id)
                ->where('discharged', 0)
                ->whereNotNull('bed_id')
                ->exists();

            // Get pending medication count
            $pendingMeds = MedicationSchedule::where('patient_id', $patient->id)
                ->whereDate('scheduled_time', Carbon::today())
                ->whereDoesntHave('administrations', function ($q) {
                    $q->whereNull('deleted_at');
                })
                ->count();

            return [
                'id' => $patient->id,
                'user_id' => $patient->user_id,
                'name' => userfullname($patient->user_id),
                'file_no' => $patient->file_no,
                'age' => $this->calculateAge($patient->dob),
                'gender' => $patient->gender ?? 'N/A',
                'phone' => $patient->phone_no ?? 'N/A',
                'photo' => $patient->user && $patient->user->filename ? asset('storage/image/user/' . $patient->user->filename) : asset('assets/images/default-avatar.png'),
                'hmo' => $patient->hmo ? $patient->hmo->name : null,
                'is_admitted' => $isAdmitted,
                'pending_meds' => $pendingMeds,
            ];
        });

        return response()->json($results);
    }

    /**
     * Get admitted patients list for queue.
     */
    public function getAdmittedPatients(Request $request)
    {
        $query = AdmissionRequest::with([
                'patient.user',
                'patient.hmo',
                'bed.wardRelation',
                'doctor',
            ])
            ->where('discharged', 0)
            ->whereNotNull('bed_id')
            ->orderByRaw("FIELD(IFNULL(priority,'routine'), 'emergency', 'urgent', 'routine') ASC")
            ->orderBy('bed_assign_date', 'desc');

        // Filter by ward if provided
        if ($request->has('ward') && $request->ward !== 'all') {
            $query->whereHas('bed', function ($q) use ($request) {
                if (is_numeric($request->ward)) {
                    $q->where('ward_id', $request->ward);
                } else {
                    $q->where('ward', $request->ward);
                }
            });
        }

        // Filter by admission status
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('admission_status', $request->status);
        }

        // Opt-in paging (the staff app sends `per_page`): count, then read one page. The web gets the whole list.
        $paged = $request->filled('per_page');
        $total = null;
        if ($paged) {
            $total = (clone $query)->count();
            $perPage = min(max((int) $request->get('per_page'), 1), 100);
            $page = max((int) $request->get('page', 1), 1);
            // id breaks ties so a row never repeats or goes missing between pages
            $query->orderByDesc('id')->forPage($page, $perPage);
        }
        $admissions = $query->get();

        // ── Performance: Batch-load medications & vitals for ALL patients ──
        // This replaces the N+1 pattern that ran 3 queries per patient.
        $patientIds = $admissions->pluck('patient.id')->filter()->unique()->values();
        $now = Carbon::now();
        $todayStart = Carbon::today();

        // One query: pending medication counts per patient (today, past due, not administered)
        $pendingMedCounts = collect();
        $overdueMedCounts = collect();
        if ($patientIds->isNotEmpty()) {
            $pendingMedCounts = MedicationSchedule::whereIn('patient_id', $patientIds)
                ->where('scheduled_time', '>=', $todayStart)
                ->where('scheduled_time', '<=', $now)
                ->whereDoesntHave('administrations', function ($q) {
                    $q->whereNull('deleted_at');
                })
                ->selectRaw('patient_id, COUNT(*) as cnt')
                ->groupBy('patient_id')
                ->pluck('cnt', 'patient_id');

            // One query: overdue medication counts per patient
            $overdueMedCounts = MedicationSchedule::whereIn('patient_id', $patientIds)
                ->where('scheduled_time', '<', $now)
                ->whereDoesntHave('administrations', function ($q) {
                    $q->whereNull('deleted_at');
                })
                ->selectRaw('patient_id, COUNT(*) as cnt')
                ->groupBy('patient_id')
                ->pluck('cnt', 'patient_id');
        }

        // One query: latest vital sign per patient (using MAX id subquery)
        $latestVitals = collect();
        if ($patientIds->isNotEmpty()) {
            $latestVitals = VitalSign::whereIn('patient_id', $patientIds)
                ->whereIn('id', function ($q) use ($patientIds) {
                    $q->selectRaw('MAX(id)')
                      ->from('vital_signs')
                      ->whereIn('patient_id', $patientIds)
                      ->groupBy('patient_id');
                })
                ->get()
                ->keyBy('patient_id');
        }

        $results = $admissions->map(function ($admission) use ($pendingMedCounts, $overdueMedCounts, $latestVitals) {
            $patient = $admission->patient;

            // Calculate days admitted
            $daysAdmitted = $admission->bed_assign_date
                ? Carbon::parse($admission->bed_assign_date)->diffInDays(Carbon::now())
                : 0;

            // Batch-loaded: pending & overdue medication counts (hash lookup instead of DB query)
            $pendingMeds = $pendingMedCounts->get($patient->id, 0);
            $overdueMeds = $overdueMedCounts->get($patient->id, 0);

            // Batch-loaded: latest vital sign (hash lookup instead of DB query)
            $lastVital = $latestVitals->get($patient->id);
            $vitalsDue = !$lastVital || Carbon::parse($lastVital->created_at)->diffInHours(Carbon::now()) >= 4;
            $lastVitalTime = $lastVital ? Carbon::parse($lastVital->created_at)->diffForHumans() : 'Never';

            // Ward info
            $wardName = 'N/A';
            $wardType = null;
            $wardId = null;
            if ($admission->bed) {
                if ($admission->bed->wardRelation) {
                    $wardName = $admission->bed->wardRelation->name;
                    $wardType = $admission->bed->wardRelation->type;
                    $wardId = $admission->bed->wardRelation->id;
                } else {
                    $wardName = $admission->bed->ward ?? 'N/A';
                }
            }

            return [
                'admission_id' => $admission->id,
                'patient_id' => $patient->id,
                'user_id' => $patient->user_id,
                'name' => userfullname($patient->user_id),
                'file_no' => $patient->file_no,
                'age' => $this->calculateAge($patient->dob) . ($this->calculateAge($patient->dob) !== 'N/A' ? 'y' : ''),
                'gender' => $patient->gender ?? 'N/A',
                'photo' => $patient->user->photo ?? 'avatar.png',
                'hmo' => $patient->hmo ? $patient->hmo->name : null,
                'bed' => $admission->bed ? $wardName . ' - ' . $admission->bed->name : 'N/A',
                'ward' => $wardName,
                'ward_id' => $wardId,
                'ward_type' => $wardType,
                'bed_name' => $admission->bed ? $admission->bed->name : 'N/A',
                'days_admitted' => $daysAdmitted,
                'admitted_date' => $admission->bed_assign_date ? Carbon::parse($admission->bed_assign_date)->format('d M Y') : 'N/A',
                'doctor' => $admission->doctor ? userfullname($admission->doctor->id) : 'N/A',
                'admission_reason' => $admission->admission_reason ?? 'N/A',
                'admission_status' => $admission->admission_status ?? 'admitted',
                'pending_meds' => $pendingMeds,
                'overdue_meds' => $overdueMeds,
                'vitals_due' => $vitalsDue,
                'last_vitals' => $lastVitalTime,
                'priority' => $admission->priority ?? 'routine',
                'chief_complaint' => $admission->chief_complaint ?? null,
                'esi_level' => $admission->esi_level ?? null,
            ];
        });

        return response()->json($paged ? ['rows' => $results->values(), 'total' => $total, 'page' => $page, 'per_page' => $perPage] : $results);
    }

    /**
     * Get deceased patients list (needs last office).
     */
    public function getDeceasedQueue(Request $request)
    {
        $records = \App\Models\DeathRecord::with(['patient.user', 'encounter.doctor'])
            ->where('last_office_done', false)
            ->orderBy('created_at', 'desc')
            ->get();

        $results = $records->map(function ($record) {
            $patient = $record->patient;

            return [
                'id' => $record->id,
                'patient_id' => $patient->id,
                'name' => userfullname($patient->user_id),
                'file_no' => $patient->file_no,
                'gender' => $patient->gender ?? 'N/A',
                'age' => $this->calculateAge($patient->dob),
                'death_type' => $record->death_type,
                'date_of_death' => Carbon::parse($record->date_of_death)->format('d M Y'),
                'time_of_death' => $record->time_of_death,
                'certified_by' => $record->certified_by_doctor_id ? userfullname($record->certified_by_doctor_id) : 'N/A',
                'cause' => $record->cause_of_death_primary,
                'status' => 'Pending Last Office',
            ];
        });

        return response()->json($results);
    }

    /**
     * Complete Last Office procedure.
     */
    public function completeLastOffice(Request $request, $recordId)
    {
        $request->validate([
            'disposition' => 'required|in:morgue,release',
            'notes' => 'nullable|string',
        ]);

        $record = \App\Models\DeathRecord::findOrFail($recordId);
        $record->last_office_done = true;
        $record->last_office_by_nurse_id = Auth::id();
        $record->last_office_at = now();
        $record->disposition = ($request->disposition === 'release' ? 'family_release' : $request->disposition);
        $record->disposition_note = $request->notes;
        $record->save();

        return response()->json([
            'success' => true,
            'message' => 'Last office procedure completed. Patient set for ' . $request->disposition,
        ]);
    }

    /**
     * Get queue counts for dashboard widgets.
     */
    public function getQueueCounts()
    {
        // ── Performance: Single aggregate query for all AdmissionRequest counts ──
        $admissionCounts = AdmissionRequest::where('discharged', 0)
            ->selectRaw("
                SUM(CASE WHEN bed_id IS NOT NULL THEN 1 ELSE 0 END) as admitted,
                SUM(CASE WHEN bed_id IS NULL THEN 1 ELSE 0 END) as bed_requests,
                SUM(CASE WHEN admission_status = 'discharge_requested' THEN 1 ELSE 0 END) as discharge_requests,
                SUM(CASE WHEN bed_id IS NOT NULL AND priority = 'critical' THEN 1 ELSE 0 END) as critical,
                SUM(CASE WHEN priority = 'emergency' THEN 1 ELSE 0 END) as emergency
            ")->first();

        $admittedCount = (int) ($admissionCounts->admitted ?? 0);
        $bedRequestsCount = (int) ($admissionCounts->bed_requests ?? 0);
        $dischargeRequestsCount = (int) ($admissionCounts->discharge_requests ?? 0);
        $criticalCount = (int) ($admissionCounts->critical ?? 0);
        $emergencyCount = (int) ($admissionCounts->emergency ?? 0);

        // Patients with overdue medications
        $overdueMedsCount = MedicationSchedule::where('scheduled_time', '<', Carbon::now())
            ->whereDoesntHave('administrations', function ($q) {
                $q->whereNull('deleted_at');
            })
            ->distinct('patient_id')
            ->count('patient_id');

        // Vitals queue (patients in doctor queue with vitals not taken)
        // Performance: Use range query instead of whereDate
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $vitalsQueueCount = DoctorQueue::whereIn('status', [\App\Enums\QueueStatus::WAITING, \App\Enums\QueueStatus::VITALS_PENDING])
            ->where('created_at', '>=', $today)
            ->where('created_at', '<', $tomorrow)
            ->count();

        // Deceased queue count (needs last office)
        $deceasedCount = \App\Models\DeathRecord::where('last_office_done', false)
            ->count();

        return response()->json([
            'admitted' => $admittedCount,
            'bed_requests' => $bedRequestsCount,
            'discharge_requests' => $dischargeRequestsCount,
            'overdue_meds' => $overdueMedsCount,
            'vitals_queue' => $vitalsQueueCount,
            'vitals' => $vitalsQueueCount, // alias for frontend
            'medication_due' => $overdueMedsCount, // alias for frontend
            'critical' => $criticalCount,
            'emergency' => $emergencyCount,
            'deceased' => $deceasedCount,
            'total' => $admittedCount,
        ]);
    }

    /**
     * Get list of wards for filtering.
     */
    public function getWards()
    {
        // Try to get from Ward model first
        $wards = \App\Models\Ward::where('is_active', true)
            ->select('id', 'name', 'code', 'type')
            ->orderBy('name')
            ->get();

        // If no wards from Ward model, fallback to distinct wards from Bed
        if ($wards->isEmpty()) {
            $wardNames = Bed::select('ward')
                ->distinct()
                ->whereNotNull('ward')
                ->pluck('ward');

            $wards = $wardNames->map(function ($name, $index) {
                return [
                    'id' => $index + 1,
                    'name' => $name,
                    'code' => null,
                    'type' => null,
                ];
            });
        }

        return response()->json(['wards' => $wards]);
    }

    /**
     * Get list of clinics for vitals queue filtering.
     */
    public function getClinics()
    {
        $clinics = Clinic::orderBy('name')->get(['id', 'name']);

        return response()->json(['clinics' => $clinics]);
    }

    // =====================================
    // PATIENT DETAILS & CONTEXT
    // =====================================

    /**
     * Get patient details for the right panel.
     */
    public function getPatientDetails($patientId)
    {
        // Nurse pickup transition: Waiting -> Vitals Pending
        $activeQueue = DoctorQueue::where('patient_id', $patientId)
            ->whereDate('created_at', Carbon::today())
            ->where('status', QueueStatus::WAITING)
            ->latest('created_at')
            ->first();

        if ($activeQueue) {
            try {
                $this->queueStatusService->transition($activeQueue, QueueStatus::VITALS_PENDING);
            } catch (\Throwable $e) {
                // Fallback for edge cases where transition is already advanced
                if ($activeQueue->status === QueueStatus::WAITING) {
                    $activeQueue->update(['status' => QueueStatus::VITALS_PENDING]);
                }
            }
        }

        $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($patientId);

        // Calculate detailed age
        $ageText = 'N/A';
        $dob = $this->safeParseDate($patient->dob);
        if ($dob) {
            $now = Carbon::now();
            $years = $dob->diffInYears($now);
            $months = $dob->copy()->addYears($years)->diffInMonths($now);
            $days = $dob->copy()->addYears($years)->addMonths($months)->diffInDays($now);

            $ageParts = [];
            if ($years > 0) {
                $ageParts[] = $years . 'y';
            }
            if ($months > 0) {
                $ageParts[] = $months . 'm';
            }
            if ($days > 0) {
                $ageParts[] = $days . 'd';
            }
            $ageText = !empty($ageParts) ? implode(' ', $ageParts) : '0d';
        }

        // Get active clinic queue if any (to load vitals template)
        $currentQueue = DoctorQueue::where('patient_id', $patientId)
            ->whereDate('created_at', Carbon::today())
            ->whereIn('status', [QueueStatus::WAITING, QueueStatus::VITALS_PENDING, QueueStatus::READY, QueueStatus::IN_CONSULTATION])
            ->with('clinic')
            ->latest()
            ->first();

        // Fallback 1: Check for any appointment today if no queue
        $clinic = $currentQueue ? $currentQueue->clinic : null;
        if (!$clinic) {
            $appointment = \App\Models\DoctorAppointment::where('patient_id', $patientId)
                ->whereDate('appointment_date', Carbon::today())
                ->where('status', '!=', QueueStatus::CANCELLED)
                ->with('clinic')
                ->latest()
                ->first();
            if ($appointment && $appointment->clinic) {
                $clinic = $appointment->clinic;
            }
        }

        // Fallback 2: Check for active enrollment clinic (e.g. Maternity)
        if (!$clinic) {
            $enrollment = \App\Models\MaternityEnrollment::where('patient_id', $patientId)
                ->where('status', 'active')
                ->first();
            if ($enrollment) {
                $clinic = Clinic::where('name', 'Gynecology/Obstetrics')->first();
            }
        }

        // Fallback 3: Use the doctor's/nurse's current clinic if applicable
        if (!$clinic && Auth::user()->staff && Auth::user()->staff->clinic_id) {
            $clinic = Clinic::find(Auth::user()->staff->clinic_id);
        }

        // Check active admission & bed summary
        $admissionSummary = $patient->activeAdmissionSummary();

        // Get recent vitals
        $lastVitals = VitalSign::where('patient_id', $patientId)
            ->orderBy('created_at', 'desc')
            ->first();

        // Get last recorded weight (may be from a different vital than the most recent)
        $lastWeight = VitalSign::where('patient_id', $patientId)
            ->whereNotNull('weight')
            ->where('weight', '>', 0)
            ->orderBy('created_at', 'desc')
            ->value('weight');

        // Get latest nursing note
        $lastNursingNote = NursingNote::with(['createdBy', 'type'])
            ->where('patient_id', $patientId)
            ->orderBy('created_at', 'desc')
            ->first();

        // Get latest doctor note (Encounter)
        $lastDoctorNote = Encounter::with('doctor')
            ->where('patient_id', $patientId)
            ->whereNotNull('notes')
            ->where('notes', '!=', '')
            ->orderBy('created_at', 'desc')
            ->first();

        // Dynamic ranges (Plan §B.1)
        $ageDays = $patient->dob ? now()->diffInDays($patient->dob) : null;
        $gender = $patient->gender;
        $dynamicRanges = [];
        if ($ageDays !== null) {
            $rangeKeys = ['temp', 'heart_rate', 'resp_rate', 'spo2', 'bp_sys', 'bp_dia', 'sugar'];
            foreach ($rangeKeys as $rk) {
                $range = \App\Models\VitalRange::resolve($rk, $ageDays, $gender);
                if ($range) {
                    $dynamicRanges[$rk] = $range->toArray();
                }
            }
        }

        return response()->json([
            'id' => $patient->id,
            'user_id' => $patient->user_id,
            'name' => userfullname($patient->user_id),
            'surname' => $patient->user->surname ?? '',
            'firstname' => $patient->user->firstname ?? '',
            'othername' => $patient->user->othername ?? '',
            'file_no' => $patient->file_no,
            'age' => $ageText,
            'dob' => $this->safeParseDate($patient->dob) ? $this->safeParseDate($patient->dob)->format('Y-m-d') : '',
            'dob_display' => $this->safeParseDate($patient->dob) ? $this->safeParseDate($patient->dob)->format('d M Y') : 'N/A',
            'gender' => $patient->gender ?? 'N/A',
            'blood_group' => $patient->blood_group ?? 'N/A',
            'genotype' => $patient->genotype ?? 'N/A',
            'phone' => $patient->phone_no ?? '',
            'phone_no' => $patient->phone_no ?? '',
            'email' => $patient->user->email ?? '',
            'address' => $patient->address ?? '',
            'photo' => $patient->user->filename ? asset('storage/image/user/' . $patient->user->filename) : asset('assets/images/default-avatar.png'),
            'hmo' => $patient->hmo ? $patient->hmo->name : 'N/A',
            'hmo_id' => $patient->hmo_id,
            'hmo_category' => $patient->hmo && $patient->hmo->scheme ? $patient->hmo->scheme->name : 'N/A',
            'hmo_no' => $patient->hmo_no ?? '',
            'nationality' => $patient->nationality ?? 'N/A',
            'ethnicity' => $patient->ethnicity ?? 'N/A',
            'disability' => $patient->disability ?? 'No',
            'insurance_scheme' => $patient->insurance_scheme ?? 'N/A',
            'next_of_kin_name' => $patient->next_of_kin_name ?? '',
            'next_of_kin_phone' => $patient->next_of_kin_phone ?? '',
            'next_of_kin_address' => $patient->next_of_kin_address ?? '',
            'next_of_kin_relationship' => $patient->next_of_kin_relationship ?? '',
            'occupation' => $patient->occupation ?? '',
            'registration_workbench' => $patient->registration_workbench ?? 'reception',
            'registration_workbench_label' => $patient->registration_workbench_label,
            'registered_on' => $patient->registered_on,
            'registered_by' => $patient->registered_by,
            'registered_by_name' => $patient->registered_by_name,
            'can_edit' => $patient->can_edit,
            'allergies' => $patient->allergies ?? [],
            'medical_history' => $patient->medical_history ?? 'N/A',
            'misc' => $patient->misc ?? 'N/A',
            'is_admitted' => (bool) ($admissionSummary && $admissionSummary['bed_id']),
            'admission' => $admissionSummary,
            'last_weight' => $lastWeight ? (float) $lastWeight : null,
            'last_vitals' => $lastVitals ? [
                'bp' => $lastVitals->blood_pressure ?? 'N/A',
                'temp' => $lastVitals->temp ?? 'N/A',
                'heart_rate' => $lastVitals->heart_rate ?? 'N/A',
                'resp_rate' => $lastVitals->resp_rate ?? 'N/A',
                'weight' => $lastVitals->weight ? (float) $lastVitals->weight : null,
                'spo2' => $lastVitals->spo2 ? (float) $lastVitals->spo2 : null,
                'time' => Carbon::parse($lastVitals->created_at)->format('h:i a, d M'),
                'form_data' => $lastVitals->form_data,
            ] : null,
            'latest_nurse_note' => $lastNursingNote ? [
                'note' => \Illuminate\Support\Str::limit(strip_tags($lastNursingNote->note), 150),
                'type' => $lastNursingNote->type ? $lastNursingNote->type->name : 'General',
                'created_by' => $lastNursingNote->createdBy ? userfullname($lastNursingNote->createdBy->id) : 'N/A',
                'created_at' => Carbon::parse($lastNursingNote->created_at)->format('h:i a, d M Y'),
                'time_ago' => Carbon::parse($lastNursingNote->created_at)->diffForHumans(),
            ] : null,
            'latest_doctor_note' => $lastDoctorNote ? [
                'note' => \Illuminate\Support\Str::limit(strip_tags($lastDoctorNote->notes), 150),
                'created_by' => $lastDoctorNote->doctor ? userfullname($lastDoctorNote->doctor_id) : 'N/A',
                'created_at' => Carbon::parse($lastDoctorNote->created_at)->format('h:i a, d M Y'),
                'time_ago' => Carbon::parse($lastDoctorNote->created_at)->diffForHumans(),
            ] : null,
            'clinic_name' => $clinic ? $clinic->name : null,
            'vitals_template' => $clinic ? $clinic->vitals_template : null,
            'dynamic_ranges' => $dynamicRanges,
        ]);
    }

    /**
     * Get patient's recent vitals.
     */
    public function getPatientVitals($patientId, Request $request)
    {
        $limit = $request->get('limit', 10);

        $vitals = VitalSign::where('patient_id', $patientId)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        $results = $vitals->map(function ($v) {
            return [
                'id' => $v->id,
                'blood_pressure' => $v->blood_pressure,
                'temp' => $v->temp,
                'heart_rate' => $v->heart_rate,
                'resp_rate' => $v->resp_rate,
                'other_notes' => $v->other_notes,
                'time_taken' => $v->time_taken ? Carbon::parse($v->time_taken)->format('h:i a, d M Y') : null,
                'taken_by' => $v->taken_by ? userfullname($v->taken_by) : 'N/A',
                'created_at' => Carbon::parse($v->created_at)->format('h:i a, d M Y'),
                'form_data' => $v->form_data,
            ];
        });

        return response()->json($results);
    }

    /**
     * Get patient's active medication orders (for quick view).
     */
    public function getPatientOrders($patientId)
    {
        $patient = Patient::findOrFail($patientId);

        // Get today's medication schedules
        $todaySchedules = MedicationSchedule::with(['productOrServiceRequest.product'])
            ->where('patient_id', $patientId)
            ->whereDate('scheduled_time', Carbon::today())
            ->orderBy('scheduled_time')
            ->get();

        $orders = $todaySchedules->map(function ($schedule) {
            $admin = MedicationAdministration::where('schedule_id', $schedule->id)
                ->whereNull('deleted_at')
                ->first();

            return [
                'id' => $schedule->id,
                'drug_name' => $schedule->productOrServiceRequest->product->product_name ?? 'Unknown',
                'dose' => $schedule->dose,
                'route' => $schedule->route,
                'scheduled_time' => Carbon::parse($schedule->scheduled_time)->format('h:i a'),
                'status' => $admin ? 'administered' : (Carbon::parse($schedule->scheduled_time)->isPast() ? 'overdue' : 'pending'),
                'administered_at' => $admin ? Carbon::parse($admin->administered_at)->format('h:i a') : null,
            ];
        });

        return response()->json($orders);
    }

    // =====================================
    // INJECTION SERVICE
    // =====================================

    /**
     * Search for injectable products.
     */
    public function searchInjectables(Request $request)
    {
        $term = $request->get('term', '');

        if (strlen($term) < 2) {
            return response()->json([]);
        }

        // Search products - filter to drugs only for injectables
        $products = Product::with(['price', 'stock', 'category'])
            ->drugsOnly()
            ->where(function ($q) use ($term) {
                $q->where('product_name', 'like', "%{$term}%")
                  ->orWhere('product_code', 'like', "%{$term}%");
            })
            ->where('status', 1)
            ->limit(20)
            ->get();

        $results = $products->map(function ($product) {
            return [
                'id' => $product->id,
                'name' => $product->product_name,
                'code' => $product->product_code,
                'product_type' => $product->product_type ?? 'drug',
                'base_unit_name' => $product->base_unit_name ?? 'Piece',
                'price' => $product->price ? $product->price->current_sale_price : 0,
                'stock' => $product->stock ? $product->stock->current_quantity : 0,
                'category' => $product->category ? $product->category->category_name : 'N/A',
            ];
        });

        return response()->json($results);
    }

    /**
     * Get patient's injection history.
     */
    public function getInjections($patientId, Request $request)
    {
        $limit = $request->get('limit', 20);

        $injections = InjectionAdministration::with(['product', 'administeredBy'])
            ->where('patient_id', $patientId)
            ->orderBy('administered_at', 'desc')
            ->limit($limit)
            ->get();

        $results = $injections->map(function ($inj) {
            // For patient's own drugs, show external_drug_name; for hospital drugs, show product name
            $drugName = $inj->product
                ? $inj->product->product_name
                : ($inj->external_drug_name ?? 'N/A');

            $drugSource = $inj->drug_source ?? 'pharmacy_dispensed';
            $isPatientOwn = $drugSource === 'patient_own';

            return [
                'id' => $inj->id,
                'product_name' => $drugName,
                'dose' => $inj->dose,
                'route' => $inj->route,
                'site' => $inj->site,
                'administered_at' => Carbon::parse($inj->administered_at)->format('h:i a, d M Y'),
                'administered_by' => userfullname($inj->administered_by),
                'batch_number' => $isPatientOwn ? ($inj->external_batch_number ?? null) : $inj->batch_number,
                'notes' => $inj->notes,
                'drug_source' => $drugSource,
                'is_patient_own' => $isPatientOwn,
                'external_drug_name' => $inj->external_drug_name,
                'external_qty' => $inj->external_qty,
                'external_batch_number' => $inj->external_batch_number,
                'external_expiry_date' => $inj->external_expiry_date ? Carbon::parse($inj->external_expiry_date)->format('d M Y') : null,
                'external_source_note' => $inj->external_source_note,
            ];
        });

        return response()->json($results);
    }

    /**
     * Administer an injection — 3-path drug source model (§5 + §7).
     *
     * Pharmacy Dispensed: uses existing prescription pipeline (POSR already exists)
     * Patient's Own:      no product_id, no POSR, no stock — just record the administration
     * Ward Stock:         deducts stock; creates POSR + ProductRequest ONLY if bill_patient=true
     *                     (applies tariff pipeline via HmoHelper for HMO patients)
     */
    public function administerInjection(Request $request)
    {
        $drugSource = $request->drug_source;

        // ── Store Governance Gate (Plan §6.3, §7.5, §B7) ─────────────────────────
        // Gate only applies for ward_stock source (Plan §R7 — only ward dispenses need Gate).
        // pharmacy_dispensed and patient_own paths bypass the store gate.
        if ($drugSource === 'ward_stock' && $request->store_id) {
            $injectionStore = \App\Models\Store::find($request->store_id);
            if ($injectionStore) {
                $gateCheck = Gate::inspect('administer-from-store', $injectionStore);
                if ($gateCheck->denied()) {
                    return response()->json([
                        'success' => false,
                        'message' => $gateCheck->message(),
                        'gate_error' => true,
                    ], 403);
                }
            }
        }
        // ─────────────────────────────────────────────────────────────────────

        // §7.3: Conditional validation rules per drug source
        $rules = [
            'patient_id' => 'required|exists:patients,id',
            'drug_source' => 'required|in:pharmacy_dispensed,patient_own,ward_stock',
            'store_id' => 'required_if:drug_source,ward_stock|nullable|exists:stores,id',
            'bill_patient' => 'nullable|boolean',
            'products' => 'required|array|min:1',
            'products.*.dose' => 'required|string|max:100',
            'products.*.batch_id' => 'nullable|exists:stock_batches,id',
            'route' => 'required|in:IM,IV,SC,ID',
            'site' => 'nullable|string|max:100',
            'administered_at' => 'required|date',
        ];

        if ($drugSource === 'patient_own') {
            // Patient's own: no product_id needed, external fields required
            $rules['products.*.product_id'] = 'nullable|exists:products,id';
            $rules['products.*.external_drug_name'] = 'required|string|max:255';
            $rules['products.*.external_qty'] = 'required|numeric|min:0.01';
            $rules['products.*.external_batch_number'] = 'nullable|string|max:50';
            $rules['products.*.external_expiry_date'] = 'nullable|date';
            $rules['products.*.external_source_note'] = 'nullable|string|max:500';
        } elseif ($drugSource === 'pharmacy_dispensed') {
            $rules['products.*.product_id'] = 'required|exists:products,id';
            $rules['products.*.product_request_id'] = 'required|exists:product_requests,id';
        } else {
            // ward_stock
            $rules['products.*.product_id'] = 'required|exists:products,id';
            $rules['products.*.product_request_id'] = 'nullable|exists:product_requests,id';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $billPatient = (bool) ($request->bill_patient ?? false);

        try {
            DB::beginTransaction();

            $patient = Patient::findOrFail($request->patient_id);
            $storeId = $request->store_id ?? null;
            $injections = [];
            $stockService = ($drugSource === 'ward_stock') ? app(StockService::class) : null;

            foreach ($request->products as $productData) {
                $product = null;
                $productRequest = null;
                $productOrServiceRequestId = null;
                $dispensedStoreId = null;
                $productRequestId = null;

                // ─── PATH 1: PHARMACY DISPENSED ───
                if ($drugSource === 'pharmacy_dispensed') {
                    $product = Product::with(['price', 'stock'])->findOrFail($productData['product_id']);
                    $productRequest = ProductRequest::find($productData['product_request_id']);

                    if (!$productRequest || $productRequest->patient_id !== $patient->id) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'Prescription not found for this patient',
                        ], 422);
                    }

                    if ($productRequest->status !== 3) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'This prescription has not been dispensed yet',
                        ], 422);
                    }

                    if ($productRequest->product_id !== $product->id) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'Prescription does not match selected product',
                        ], 422);
                    }

                    $productOrServiceRequestId = $productRequest->product_request_id;
                    $productRequestId = $productRequest->id;
                    $dispensedStoreId = $productRequest->dispensed_from_store_id;

                    // ─── PATH 2: PATIENT'S OWN (§5.1 Path 2) ───
                    // No hospital product, no billing, no stock. Just record external drug details.
                } elseif ($drugSource === 'patient_own') {
                    // Product is optional — patient might bring a drug not in our catalogue
                    if (!empty($productData['product_id'])) {
                        $product = Product::find($productData['product_id']);
                    }
                    // No POSR, no ProductRequest, no stock deduction
                    // $productOrServiceRequestId stays null
                    // $dispensedStoreId stays null

                    // ─── PATH 3: WARD STOCK (§5.1 Paths 3 & 4) ───
                } elseif ($drugSource === 'ward_stock') {
                    $product = Product::with(['price', 'stock'])->findOrFail($productData['product_id']);

                    if (!$storeId) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'Ward stock administration requires a store',
                        ], 422);
                    }

                    $qty = intval($productData['qty'] ?? 1) ?: 1;

                    $availableStock = $stockService->getAvailableStock($product->id, $storeId);
                    if ($availableStock < $qty) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => "Insufficient stock for {$product->product_name} (need {$qty}, available: {$availableStock})",
                        ], 422);
                    }

                    // §5.3: Only create billing records if nurse checked "Bill Patient"
                    if ($billPatient) {
                        // ─── PATH 3B: WARD STOCK — BILLED (§5.1 Path 4) ───
                        // Create ProductRequest first (mirrors pharmacy prescription flow)
                        $prodReq = ProductRequest::create([
                            'product_id' => $product->id,
                            'patient_id' => $patient->id,
                            'encounter_id' => $patient->current_encounter_id ?? null,
                            'doctor_id' => null, // nurse-initiated
                            'qty' => $qty,
                            'status' => 2,    // billed (skip "requested" since nurse is billing directly)
                            'billed_by' => Auth::id(),
                            'billed_date' => now(),
                        ]);

                        // Create POSR through the tariff pipeline (same as PharmacyWorkbenchController)
                        $billReq = new ProductOrServiceRequest();
                        $billReq->user_id = $patient->user_id;
                        $billReq->staff_user_id = Auth::id();
                        $billReq->product_id = $product->id;
                        $billReq->dispensed_from_store_id = $storeId;
                        $billReq->qty = $qty;
                        $billReq->hmo_id = $patient->hmo_id ?? null;

                        // Apply tariff pipeline — identical to PharmacyWorkbenchController::applyHmoTariffToRequest()
                        $this->applyTariffToRequest($billReq, $patient, $product->id, $product, $qty);

                        $billReq->save();

                        // Link ProductRequest → POSR
                        $prodReq->update(['product_request_id' => $billReq->id]);

                        $productOrServiceRequestId = $billReq->id;
                        $productRequestId = $prodReq->id;
                    }
                    // else: PATH 3A — UNBILLED — no POSR, no ProductRequest

                    // Deduct stock regardless of billing
                    $batchId = $productData['batch_id'] ?? null;
                    $refType = $billPatient ? ProductOrServiceRequest::class : InjectionAdministration::class;
                    $refId = $billPatient ? $productOrServiceRequestId : null;

                    if ($batchId) {
                        $stockService->dispenseFromBatch(
                            $batchId,
                            $qty,
                            $refType,
                            $refId,
                            'Injection administration — ward stock' . ($billPatient ? ' (billed)' : ' (unbilled)')
                        );
                    } else {
                        $stockService->dispenseStock(
                            $product->id,
                            $storeId,
                            $qty,
                            $refType,
                            $refId,
                            'Injection administration — ward stock FIFO' . ($billPatient ? ' (billed)' : ' (unbilled)')
                        );
                    }

                    $dispensedStoreId = $storeId;
                }

                // Create the injection administration record
                $injection = InjectionAdministration::create([
                    'patient_id' => $patient->id,
                    'product_id' => optional($product)->id,
                    'product_or_service_request_id' => $productOrServiceRequestId,
                    'product_request_id' => $productRequestId,
                    'dose' => $productData['dose'],
                    'route' => $request->route,
                    'site' => $request->site,
                    'administered_at' => $request->administered_at,
                    'administered_by' => Auth::id(),
                    'drug_source' => $drugSource,
                    'dispensed_from_store_id' => $dispensedStoreId,
                    'external_drug_name' => $drugSource === 'patient_own' ? ($productData['external_drug_name'] ?? null) : null,
                    'external_qty' => $drugSource === 'patient_own' ? ($productData['external_qty'] ?? null) : null,
                    'external_batch_number' => $drugSource === 'patient_own' ? ($productData['external_batch_number'] ?? null) : null,
                    'external_expiry_date' => $drugSource === 'patient_own' ? ($productData['external_expiry_date'] ?? null) : null,
                    'external_source_note' => $drugSource === 'patient_own' ? ($productData['external_source_note'] ?? null) : null,
                    'notes' => $request->notes ?? null,
                ]);

                $injections[] = $injection;
            }

            DB::commit();

            $billLabel = ($drugSource === 'ward_stock' && $billPatient) ? ' (billing entry created)' : '';

            return response()->json([
                'success' => true,
                'message' => count($injections) > 1
                    ? count($injections) . ' injections administered successfully' . $billLabel
                    : 'Injection administered successfully' . $billLabel,
                'injections' => $injections,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error administering injection: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Apply HMO tariff pipeline to a POSR — mirrors PharmacyWorkbenchController::applyHmoTariffToRequest()
     * §5.2: This ensures billed ward stock goes through the EXACT same pricing logic as real prescriptions.
     *
     * For HMO patients: looks up tariff → sets payable_amount (patient pays) + claims_amount (HMO pays)
     * For cash patients: falls back to product's current_sale_price
     */
    private function applyTariffToRequest(
        ProductOrServiceRequest $billReq,
        $patient,
        $productId,
        $product = null,
        $qty = 1
    ) {
        try {
            if (!\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                $hmoData = HmoHelper::applyHmoTariff($patient->id, $productId, null);
                if ($hmoData) {
                    $billReq->payable_amount = $hmoData['payable_amount'] * $qty;
                    $billReq->claims_amount = $hmoData['claims_amount'] * $qty;
                    $billReq->coverage_mode = $hmoData['coverage_mode'];
                    $billReq->validation_status = $hmoData['validation_status'] ?? 'pending';

                    return;
                }
            }
        } catch (\Exception $e) {
            \Log::warning('HMO tariff lookup failed for ward stock injection', [
                'patient_id' => $patient->id,
                'product_id' => $productId,
                'error' => $e->getMessage(),
            ]);
        }

        // Fallback: cash patient or tariff not found — use product's sale price
        $price = optional(optional($product)->price)->current_sale_price ?? 0;
        $billReq->payable_amount = $price * $qty;
        $billReq->claims_amount = 0;
        $billReq->coverage_mode = 'none';
    }

    // =====================================
    // IMMUNIZATION MODULE
    // =====================================

    /**
     * Get vaccines list for search.
     */
    public function getVaccines(Request $request)
    {
        $term = $request->get('term', '');

        // Vaccines are drugs
        $query = Product::with(['price', 'stock', 'category'])
            ->drugsOnly()
            ->where('status', 1);

        if ($term) {
            $query->where(function ($q) use ($term) {
                $q->where('product_name', 'like', "%{$term}%")
                  ->orWhere('product_code', 'like', "%{$term}%");
            });
        }

        $products = $query->limit(30)->get();

        $results = $products->map(function ($product) {
            return [
                'id' => $product->id,
                'name' => $product->product_name,
                'code' => $product->product_code,
                'product_type' => $product->product_type ?? 'drug',
                'base_unit_name' => $product->base_unit_name ?? 'Piece',
                'price' => $product->price ? $product->price->current_sale_price : 0,
                'stock' => $product->stock ? $product->stock->current_quantity : 0,
                'category' => $product->category ? $product->category->category_name : 'N/A',
            ];
        });

        return response()->json($results);
    }

    /**
     * Get patient's immunization records.
     */
    public function getImmunizations($patientId, Request $request)
    {
        $limit = $request->get('limit', 50);

        $immunizations = ImmunizationRecord::with(['product', 'administeredBy'])
            ->where('patient_id', $patientId)
            ->orderBy('administered_at', 'desc')
            ->limit($limit)
            ->get();

        $results = $immunizations->map(function ($imm) {
            return [
                'id' => $imm->id,
                'vaccine_name' => $imm->vaccine_name,
                'product_name' => $imm->product ? $imm->product->product_name : 'N/A',
                'dose_number' => $imm->dose_number,
                'dose' => $imm->dose,
                'route' => $imm->route,
                'site' => $imm->site,
                'administered_at' => Carbon::parse($imm->administered_at)->format('d M Y'),
                'administered_by' => userfullname($imm->administered_by),
                'batch_number' => $imm->batch_number,
                'manufacturer' => $imm->manufacturer,
                'next_due_date' => $imm->next_due_date ? Carbon::parse($imm->next_due_date)->format('d M Y') : null,
                'adverse_reaction' => $imm->adverse_reaction,
                'notes' => $imm->notes,
            ];
        });

        return response()->json($results);
    }

    /**
     * Get immunization schedule for a patient.
     * Returns a structured view of which vaccines are given, due, or pending.
     */
    public function getImmunizationSchedule($patientId)
    {
        $patient = Patient::findOrFail($patientId);

        // Standard immunization schedule (can be made configurable)
        $schedule = [
            ['vaccine' => 'BCG', 'ages' => ['At Birth']],
            ['vaccine' => 'OPV', 'ages' => ['At Birth', '6 weeks', '10 weeks', '14 weeks']],
            ['vaccine' => 'Hepatitis B', 'ages' => ['At Birth', '6 weeks', '14 weeks']],
            ['vaccine' => 'Pentavalent (DPT-HepB-Hib)', 'ages' => ['6 weeks', '10 weeks', '14 weeks']],
            ['vaccine' => 'PCV', 'ages' => ['6 weeks', '10 weeks', '14 weeks']],
            ['vaccine' => 'Rotavirus', 'ages' => ['6 weeks', '10 weeks']],
            ['vaccine' => 'IPV', 'ages' => ['14 weeks']],
            ['vaccine' => 'Vitamin A', 'ages' => ['6 months', '12 months', '18 months']],
            ['vaccine' => 'Measles', 'ages' => ['9 months', '15 months']],
            ['vaccine' => 'Yellow Fever', 'ages' => ['9 months']],
            ['vaccine' => 'Meningitis', 'ages' => ['9 months']],
        ];

        // Get all immunizations for this patient
        $given = ImmunizationRecord::where('patient_id', $patientId)
            ->get()
            ->groupBy('vaccine_name');

        $scheduleWithStatus = collect($schedule)->map(function ($item) use ($given) {
            $vaccineRecords = $given->get($item['vaccine'], collect());

            $doses = collect($item['ages'])->map(function ($age, $index) use ($vaccineRecords, $item) {
                $doseNum = $index + 1;
                $record = $vaccineRecords->firstWhere('dose_number', $doseNum);

                return [
                    'age' => $age,
                    'dose_number' => $doseNum,
                    'status' => $record ? 'given' : 'pending',
                    'given_date' => $record ? Carbon::parse($record->administered_at)->format('d M Y') : null,
                ];
            });

            return [
                'vaccine' => $item['vaccine'],
                'doses' => $doses,
                'total_doses' => count($item['ages']),
                'doses_given' => $vaccineRecords->count(),
            ];
        });

        return response()->json([
            'patient_age' => $this->safeParseDate($patient->dob) ? $this->safeParseDate($patient->dob)->age : null,
            'schedule' => $scheduleWithStatus,
        ]);
    }

    /**
     * Administer an immunization.
     * Stock is deducted from selected store at administration time using batch-based FIFO.
     */
    public function administerImmunization(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'store_id' => 'required|exists:stores,id',
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.dose_number' => 'required|string|max:100',
            'products.*.payable_amount' => 'nullable|numeric',
            'products.*.claims_amount' => 'nullable|numeric',
            'products.*.coverage_mode' => 'nullable|string',
            'route' => 'required|in:IM,SC,Oral,ID',
            'site' => 'nullable|string|max:100',
            'administered_at' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        if ($request->store_id) {
            $immunizationStore = \App\Models\Store::find($request->store_id);
            if ($immunizationStore) {
                $gateCheck = Gate::inspect('administer-from-store', $immunizationStore);
                if ($gateCheck->denied()) {
                    return response()->json([
                        'success' => false,
                        'message' => $gateCheck->message(),
                        'gate_error' => true,
                    ], 403);
                }
            }
        }
        // ─────────────────────────────────────────────────────────────────────

        try {
            DB::beginTransaction();

            $patient = Patient::findOrFail($request->patient_id);
            $storeId = $request->store_id;
            $immunizations = [];
            $stockService = app(StockService::class);

            // Process each vaccine product
            foreach ($request->products as $productData) {
                $product = Product::with(['price', 'stock'])->findOrFail($productData['product_id']);
                $qty = 1;

                // Check stock availability using StockService
                $availableStock = $stockService->getAvailableStock($product->id, $storeId);
                if ($availableStock < $qty) {
                    throw new \Exception("Insufficient stock for {$product->product_name} (need {$qty}, available: {$availableStock})");
                }

                // Create ProductOrServiceRequest for billing first
                $billReq = new ProductOrServiceRequest();
                $billReq->user_id = $patient->user_id;
                $billReq->staff_user_id = Auth::id();
                $billReq->product_id = $product->id;
                $billReq->dispensed_from_store_id = $storeId;
                $billReq->qty = 1;

                // Use provided HMO tariff data from frontend
                if (isset($productData['payable_amount'])) {
                    $billReq->payable_amount = $productData['payable_amount'];
                    $billReq->claims_amount = $productData['claims_amount'] ?? 0;
                    $billReq->coverage_mode = $productData['coverage_mode'] ?? 'FULL_PAYMENT';
                } else {
                    // Fallback to applying HMO tariff
                    try {
                        $hmoData = HmoHelper::applyHmoTariff($patient->id, $product->id, null);
                        if ($hmoData) {
                            $billReq->payable_amount = $hmoData['payable_amount'];
                            $billReq->claims_amount = $hmoData['claims_amount'];
                            $billReq->coverage_mode = $hmoData['coverage_mode'];
                            $billReq->validation_status = $hmoData['validation_status'];
                        }
                    } catch (\Exception $e) {
                        // If no HMO tariff, use regular price
                        $billReq->payable_amount = $product->price ? $product->price->current_sale_price : 0;
                    }
                }

                $billReq->save();

                // Deduct stock using batch-based system
                // If specific batch_id provided, use it; otherwise use FIFO
                $batchId = $productData['batch_id'] ?? null;

                if ($batchId) {
                    // Dispense from specific batch selected by user
                    $stockService->dispenseFromBatch(
                        $batchId,
                        $qty,
                        ProductOrServiceRequest::class,
                        $billReq->id,
                        "Immunization administered to patient (manual batch selection)"
                    );
                    $dispensed = [$batchId => $qty];
                } else {
                    // Use FIFO batch-based system
                    $dispensed = $stockService->dispenseStock(
                        $product->id,
                        $storeId,
                        $qty,
                        ProductOrServiceRequest::class,
                        $billReq->id,
                        "Immunization administered to patient (FIFO)"
                    );
                }

                // Get batch number for the immunization record
                $batchNumber = $productData['batch_number'] ?? null;
                if (!$batchNumber && $batchId) {
                    $batch = StockBatch::find($batchId);
                    $batchNumber = $batch ? $batch->batch_number : null;
                }

                // Create immunization record
                $immunization = ImmunizationRecord::create([
                    'patient_id' => $patient->id,
                    'product_id' => $product->id,
                    'product_or_service_request_id' => $billReq->id,
                    'vaccine_name' => $product->product_name,  // Use product name as vaccine name
                    'dose_number' => $productData['dose_number'],
                    'route' => $request->route,
                    'site' => $request->site,
                    'administered_at' => $request->administered_at,
                    'administered_by' => Auth::id(),
                    'dispensed_from_store_id' => $storeId,
                ]);

                $immunizations[] = $immunization;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($immunizations) > 1
                    ? count($immunizations) . ' immunizations administered successfully'
                    : 'Immunization administered successfully',
                'immunizations' => $immunizations,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error administering immunization: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =====================================
    // NURSE BILLING MODULE
    // =====================================

    /**
     * Search for services.
     */
    public function searchServices(Request $request)
    {
        $term = $request->get('term', '');
        $categoryId = $request->get('category_id');
        $patientId = $request->get('patient_id');

        $query = Service::with(['price', 'category', 'procedureDefinition.procedureCategory', 'bundleItems.service', 'bundleItems.product'])
            ->where('status', 1);

        if ($term) {
            ClinicalSearchHelper::applyServiceSearch($query, $term, $categoryId);
        } elseif ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $directServices = $query->limit(15)->get();

        // Also find combos that contain matching items (if term provided and no category filter)
        $relatedCombos = collect();
        if ($term && !isset($categoryId)) {
            $combosQuery = Service::with(['price', 'category', 'bundleItems.service', 'bundleItems.product']);
            ClinicalSearchHelper::applyComboSearch($combosQuery, $term);
            $relatedCombos = $combosQuery->limit(10)->get();
        }

        // Batch-load HMO tariffs for all results
        $hmoMap = [];
        if ($patientId) {
            $patient = Patient::find($patientId);
            if ($patient && !\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                $serviceIds = $directServices->pluck('id')
                    ->merge($relatedCombos->pluck('id'))
                    ->unique()
                    ->toArray();

                $tariffs = HmoTariff::where('hmo_id', $patient->hmo_id)
                    ->whereIn('service_id', $serviceIds)
                    ->whereNull('product_id')
                    ->get()
                    ->keyBy('service_id');

                foreach ($tariffs as $sid => $tariff) {
                    $hmoMap[$sid] = [
                        'payable' => $tariff->payable_amount,
                        'claims' => $tariff->claims_amount,
                        'mode' => $tariff->coverage_mode,
                    ];
                }
            }
        }

        // Format results - direct services first
        $results = [];
        foreach ($directServices as $service) {
            $basePrice = $service->price ? $service->price->sale_price : 0;
            $hmoData = $hmoMap[$service->id] ?? null;

            $result = [
                'id' => $service->id,
                'name' => $service->service_name,
                'code' => $service->service_code,
                'price' => $basePrice,
                'category' => $service->category ? $service->category->category_name : 'N/A',
                'hmo' => $hmoData ? [
                    'payable' => $hmoData['payable'],
                    'claims' => $hmoData['claims'],
                    'mode' => $hmoData['mode'],
                ] : null,
                'is_combo' => false,
                // procedures: the booking form differs for surgical and bedside procedures (ProcedureDefinition)
                'is_surgical' => (bool) ($service->procedureDefinition?->is_surgical ?? false),
                'estimated_duration_minutes' => $service->procedureDefinition?->estimated_duration_minutes,
                'procedure_category' => $service->procedureDefinition?->procedureCategory?->name,
            ];
            $results[] = $result;
        }

        // Add related combos
        foreach ($relatedCombos as $service) {
            $basePrice = $service->price ? $service->price->sale_price : 0;
            $hmoData = $hmoMap[$service->id] ?? null;

            $result = [
                'id' => $service->id,
                'name' => $service->service_name,
                'code' => $service->service_code,
                'price' => $basePrice,
                'category' => $service->category ? $service->category->category_name : 'N/A',
                'hmo' => $hmoData ? [
                    'payable' => $hmoData['payable'],
                    'claims' => $hmoData['claims'],
                    'mode' => $hmoData['mode'],
                ] : null,
                'is_combo' => true,
                'bundle_items' => $service->bundleItems->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'type' => $item->item_type,
                        'name' => $item->item_type === 'service'
                            ? ($item->service->service_name ?? 'Unknown')
                            : ($item->product->product_name ?? 'Unknown'),
                        'qty' => $item->qty,
                    ];
                })->toArray(),
            ];
            $results[] = $result;
        }

        return response()->json($results);
    }

    /**
     * Search for products (consumables) and related consumable nursing services.
     */
    public function searchProducts(Request $request)
    {
        $term = $request->get('term', '');
        $categoryId = $request->get('category_id');
        $productType = trim((string) $request->get('product_type', ''));
        $patientId = $request->get('patient_id');
        $storeId = $request->filled('store_id') ? (int) $request->get('store_id') : null;

        $query = Product::with(['price', 'stock', 'category', 'packagings'])
            ->nurseBillable()
            ->where('status', 1);

        if ($productType !== '' && $productType !== 'all') {
            $query->where('product_type', $productType);
        }

        if ($term) {
            ClinicalSearchHelper::applyProductSearch($query, $term, $categoryId);
        } elseif ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $products = $query->limit(40)->get();

        // Also search consumable services (e.g. wound dressings, ward procedures, nursing care)
        // when term is provided and no specific product category/non-consumable product_type is forced
        $consumableServices = collect();
        if ($term && !$categoryId && ($productType === '' || $productType === 'all' || $productType === 'consumable')) {
            $consumableServices = ClinicalSearchHelper::findConsumableServices($term, 20);
        }

        // Batch-load HMO tariffs in one query instead of N+1
        $hmoProductMap = [];
        $hmoServiceMap = [];
        if ($patientId) {
            $patient = Patient::find($patientId);
            if ($patient && !\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                $productIds = $products->pluck('id')->toArray();
                if (!empty($productIds)) {
                    $tariffs = HmoTariff::where('hmo_id', $patient->hmo_id)
                        ->whereIn('product_id', $productIds)
                        ->whereNull('service_id')
                        ->get()
                        ->keyBy('product_id');

                    foreach ($tariffs as $pid => $tariff) {
                        $hmoProductMap[$pid] = [
                            'payable' => $tariff->payable_amount,
                            'claims' => $tariff->claims_amount,
                            'mode' => $tariff->coverage_mode,
                        ];
                    }
                }

                $serviceIds = $consumableServices->pluck('id')->toArray();
                if (!empty($serviceIds)) {
                    $svcTariffs = HmoTariff::where('hmo_id', $patient->hmo_id)
                        ->whereIn('service_id', $serviceIds)
                        ->whereNull('product_id')
                        ->get()
                        ->keyBy('service_id');

                    foreach ($svcTariffs as $sid => $tariff) {
                        $hmoServiceMap[$sid] = [
                            'payable' => $tariff->payable_amount,
                            'claims' => $tariff->claims_amount,
                            'mode' => $tariff->coverage_mode,
                        ];
                    }
                }
            }
        }

        $productIds = $products->pluck('id')->toArray();
        $storePriceMap = StoreProductPrice::priceMapForStore($storeId, $productIds);

        $productResults = $products->map(function ($product) use ($hmoProductMap, $storePriceMap) {
            $globalPrice = $product->price ? (float) $product->price->current_sale_price : 0.0;
            $hasStorePrice = array_key_exists($product->id, $storePriceMap);
            $storeUnitPrice = $hasStorePrice ? (float) $storePriceMap[$product->id] : $globalPrice;

            return [
                'id' => $product->id,
                'name' => $product->product_name,
                'code' => $product->product_code,
                'product_type' => $product->product_type ?? 'consumable',
                'is_service' => false,
                'base_unit_name' => $product->base_unit_name ?? 'Piece',
                'price' => round($storeUnitPrice, 2),
                'store_unit_price' => round($storeUnitPrice, 2),
                'global_price' => round($globalPrice, 2),
                'has_store_price' => $hasStorePrice,
                'stock' => $product->stock ? $product->stock->current_quantity : 0,
                'category' => $product->category ? $product->category->category_name : 'N/A',
                'hmo' => $hmoProductMap[$product->id] ?? null,
                'packagings' => $product->packagings->sortBy('level')->map(function ($pkg) {
                    return [
                        'id' => $pkg->id,
                        'name' => $pkg->name,
                        'level' => $pkg->level,
                        'units_in_parent' => (float) $pkg->units_in_parent,
                        'base_unit_qty' => (float) $pkg->base_unit_qty,
                        'is_default_purchase' => (bool) $pkg->is_default_purchase,
                        'is_default_dispense' => (bool) $pkg->is_default_dispense,
                    ];
                })->values(),
            ];
        });

        $serviceResults = $consumableServices->map(function ($service) use ($hmoServiceMap) {
            $basePrice = $service->price ? $service->price->sale_price : 0;

            return [
                'id' => $service->id,
                'name' => $service->service_name,
                'code' => $service->service_code,
                'product_type' => 'service',
                'is_service' => true,
                'base_unit_name' => 'Service',
                'price' => $basePrice,
                'stock' => null,
                'category' => $service->category ? $service->category->category_name : 'Nursing Service',
                'hmo' => $hmoServiceMap[$service->id] ?? null,
                'packagings' => [],
            ];
        });

        return response()->json($productResults->concat($serviceResults)->values());
    }

    // ===== BATCH-BASED INVENTORY METHODS FOR NURSING =====

    /**
     * Get available batches for a product in a specific store.
     * Used by nursing forms to show batch selection dropdown with FIFO priority.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getProductBatches(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'store_id' => 'required|exists:stores,id',
        ]);

        try {
            $batches = BatchHelper::getBatchSelectOptions(
                $request->product_id,
                $request->store_id
            );

            $totalAvailable = array_sum(array_column($batches, 'qty'));

            // Transform to more intuitive format
            $formattedBatches = array_map(function ($batch) {
                return [
                    'id' => $batch['id'],
                    'batch_number' => $batch['name'] ?? $batch['batch_number'] ?? "BTH-{$batch['id']}",
                    'current_qty' => $batch['qty'] ?? $batch['current_qty'],
                    'expiry_date' => $batch['expiry_date'] ?? null,
                    'expiry_formatted' => isset($batch['expiry_date'])
                        ? Carbon::parse($batch['expiry_date'])->format('M d, Y')
                        : null,
                    'is_expiring_soon' => $batch['is_expiring_soon'] ?? false,
                    'is_expired' => $batch['is_expired'] ?? false,
                    'fifo_priority' => $batch['fifo_priority'] ?? 1,
                ];
            }, $batches);

            return response()->json([
                'success' => true,
                'total_available' => $totalAvailable,
                'batches' => $formattedBatches,
                'fifo_recommended' => count($formattedBatches) > 0 ? $formattedBatches[0] : null,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error fetching batches: ' . $e->getMessage(),
                'total_available' => 0,
                'batches' => [],
            ], 500);
        }
    }

    /**
     * Get batch fulfillment suggestion for a required quantity.
     * Returns optimal FIFO batch allocation showing which batches to use.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getBatchFulfillmentSuggestion(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'store_id' => 'required|exists:stores,id',
            'qty' => 'required|integer|min:1',
        ]);

        try {
            $suggestion = BatchHelper::suggestFulfillmentStrategy(
                $request->product_id,
                $request->store_id,
                $request->qty
            );

            return response()->json([
                'success' => true,
                'suggestion' => $suggestion,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error generating suggestion: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get product stock info for a specific store.
     * Quick check for available quantity in a store.
     *
     * @param int $productId
     * @param int $storeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getProductStockByStore($productId, $storeId)
    {
        try {
            $product = Product::with(['price', 'storePrices'])->findOrFail($productId);
            $stockService = app(StockService::class);

            $availableQty = $stockService->getAvailableStock($productId, $storeId);

            // Get batch details for more info
            $batches = StockBatch::where('product_id', $productId)
                ->where('store_id', $storeId)
                ->where('current_qty', '>', 0)
                ->orderBy('expiry_date', 'asc')
                ->orderBy('created_at', 'asc')
                ->get(['id', 'batch_number', 'current_qty', 'expiry_date', 'cost_price']);

            return response()->json([
                'success' => true,
                'product_id' => $productId,
                'store_id' => $storeId,
                'available_qty' => $availableQty,
                'batch_count' => $batches->count(),
                'batches' => $batches->map(function ($batch) {
                    $expiryDate = $batch->expiry_date ? Carbon::parse($batch->expiry_date) : null;

                    return [
                        'id' => $batch->id,
                        'batch_number' => $batch->batch_number ?? "BTH-{$batch->id}",
                        'qty' => $batch->current_qty,
                        'expiry_date' => $expiryDate ? $expiryDate->format('Y-m-d') : null,
                        'expiry_formatted' => $expiryDate ? $expiryDate->format('M d, Y') : null,
                        'is_expired' => $expiryDate && $expiryDate->isPast(),
                        'is_expiring_soon' => $expiryDate && $expiryDate->isBetween(now(), now()->addDays(30)),
                    ];
                }),
                'price' => round($product->resolveSalePrice((int) $storeId), 2),
                'global_price' => round((float) (optional($product->price)->current_sale_price ?? 0), 2),
                'has_store_price' => $product->storePriceFor((int) $storeId) !== null,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error fetching stock: ' . $e->getMessage(),
                'available_qty' => 0,
            ], 500);
        }
    }

    /**
     * Get service categories.
     */
    public function getServiceCategories()
    {
        $categories = ServiceCategory::where('status', 1)
            ->orderBy('category_name')
            ->get(['id', 'category_name', 'category_code']);

        return response()->json($categories);
    }

    /**
     * Get product categories.
     */
    public function getProductCategories()
    {
        $categories = ProductCategory::orderBy('category_name')
            ->get(['id', 'category_name', 'category_code']);

        return response()->json($categories);
    }

    /**
     * Get patient's pending bills (not yet paid/processed by biller).
     */
    public function getPendingBills($patientId)
    {
        $patient = Patient::findOrFail($patientId);

        $bills = ProductOrServiceRequest::with(['product', 'service', 'staff', 'sale', 'productRequest'])
            ->where('user_id', $patient->user_id)
            ->whereNull('payment_id') // Not yet paid
            ->where('is_bundle_item', false)
            ->orderBy('created_at', 'desc')
            ->get();

        $results = $bills->map(function ($bill) {
            $itemName = 'N/A';
            $type = 'unknown';

            if ($bill->product_id && $bill->product) {
                $itemName = $bill->product->product_name;
                $type = 'product';
            } elseif ($bill->service_id && $bill->service) {
                $itemName = $bill->service->service_name;
                $type = 'service';
            }

            // Determine if delivery has occurred
            $delivered = false;
            if ($bill->sale) {
                $delivered = true;
            }
            if ($bill->productRequest && $bill->productRequest->status >= 3) {
                $delivered = true;
            }

            return [
                'id' => $bill->id,
                'item_name' => $itemName,
                'type' => $type,
                'qty' => $bill->qty ?? 1,
                'payable_amount' => round($bill->effectivePayable(), 2),
                'claims_amount' => round((float) ($bill->claims_amount ?? 0), 2),
                'coverage_mode' => $bill->coverage_mode,
                'validation_status' => $bill->validation_status,
                'created_at' => Carbon::parse($bill->order_date ?? $bill->created_at)->format('h:i a, d M Y'),
                'added_by' => $bill->staff_user_id ? userfullname($bill->staff_user_id) : 'N/A',
                'staff_user_id' => $bill->staff_user_id,
                'delivered' => $delivered,
                'can_delete' => $bill->staff_user_id === Auth::id() && !$delivered,
            ];
        });

        return response()->json($results);
    }

    /**
     * Get the bedside Services Rendered billing sheet + real-time bill accumulation summary.
     */
    public function getBillingSheet($patientId, Request $request, NurseBillingSheetService $sheetService)
    {
        $storeId = $request->filled('store_id') ? (int) $request->input('store_id') : null;
        $admissionId = $request->filled('admission_id') ? (int) $request->input('admission_id') : null;
        $scope = $request->input('scope', 'all');
        $date = $request->input('date');

        $payload = $sheetService->getSheetPayload(
            (int) $patientId,
            $storeId,
            $date,
            $scope,
            $admissionId,
            Auth::id()
        );

        return response()->json($payload);
    }

    /**
     * Sign and bill one or more services/consumables from the Services Rendered sheet in one transaction.
     */
    public function signBillingSheet(Request $request, NurseBillingSheetService $sheetService)
    {
        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'store_id' => 'nullable|exists:stores,id',
            'service_date' => 'nullable|date|before_or_equal:today',
            'admission_id' => 'nullable|exists:admission_requests,id',
            'scope' => 'nullable|in:all,nursing,maternity',
            'items' => 'required|array|min:1',
            'items.*.item_type' => 'required|in:service,product',
            'items.*.item_id' => 'required|integer|min:1',
            'items.*.qty' => 'required_without:items.*.packaging_breakdown|numeric|min:0.01',
            'items.*.packaging_id' => 'nullable|integer|exists:product_packagings,id',
            'items.*.packaging_breakdown' => 'nullable|array',
            'items.*.batch_id' => 'nullable|integer|exists:stock_batches,id',
            'items.*.is_medication' => 'nullable|boolean',
            'items.*.dose' => 'nullable|string|max:500',
            'items.*.notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $result = $sheetService->signSheetBatch($validator->validated(), (int) Auth::id());

            return response()->json($result);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            $status = !empty($e->gateDenied) ? 403 : 422;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'gate_error' => !empty($e->gateDenied),
            ], $status);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error signing sheet items: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Pin a service or product to the ward Services Rendered sheet.
     */
    public function pinSheetItem(Request $request, NurseBillingSheetService $sheetService)
    {
        $validator = Validator::make($request->all(), [
            'item_type' => 'required|in:service,product',
            'item_id' => 'required|integer|min:1',
            'scope' => 'nullable|in:all,nursing,maternity',
            'group_label' => 'nullable|string|max:80',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $item = $sheetService->pinSheetItem(
            $request->input('item_type'),
            (int) $request->input('item_id'),
            $request->input('scope', 'all'),
            $request->input('group_label'),
            Auth::id()
        );

        return response()->json([
            'success' => true,
            'message' => 'Item pinned to Services Rendered sheet',
            'sheet_item_id' => $item->id,
        ]);
    }

    /**
     * Get live daily bed billing status, progress bar data, next bill drop timing, and bed bill history.
     */
    public function getBedBillingStatus($patientId, Request $request, \App\Services\DailyBedBillingService $bedBillingService, NurseBillingSheetService $sheetService)
    {
        $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($patientId);
        $admissionId = $request->filled('admission_id') ? (int) $request->input('admission_id') : null;
        $admission = $sheetService->resolveAdmission($patient->id, $admissionId);
        $overview = $sheetService->getAdmissionOverview($patient, $admission);

        return response()->json([
            'success' => true,
            'admission' => $overview['admission'],
            'stay_summary' => $overview['stay_summary'],
            'bed_billing' => $overview['bed_billing'],
            'hmo_claims' => $overview['hmo_claims'],
            'release_signoff' => $overview['release_signoff'],
        ]);
    }

    /**
     * Pause or resume daily auto-billing on an admitted patient's bed.
     */
    public function toggleBedBillingPause($admissionId, Request $request, \App\Services\DailyBedBillingService $bedBillingService)
    {
        $validator = Validator::make($request->all(), [
            'paused' => 'required|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $paused = (bool) $request->boolean('paused');
            $admission = $bedBillingService->togglePause(
                (int) $admissionId,
                $paused,
                (int) Auth::id(),
                $request->input('reason')
            );
            $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($admission->patient_id);

            return response()->json([
                'success' => true,
                'message' => $paused ? 'Daily bed auto-billing paused for this admission.' : 'Daily bed auto-billing resumed for this admission.',
                'bed_billing' => $bedBillingService->buildBedBillingStatus($patient, $admission),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not update bed auto-billing: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Drop today's daily bed bill immediately for an occupied bed.
     */
    public function billBedToday($admissionId, \App\Services\DailyBedBillingService $bedBillingService)
    {
        try {
            $res = $bedBillingService->billTodayNow((int) $admissionId, (int) Auth::id());
            $admission = AdmissionRequest::with(['bed.wardRelation', 'bed.service.price', 'bedBillingPausedBy'])->findOrFail($admissionId);
            $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($admission->patient_id);

            return response()->json([
                'success' => true,
                'created' => $res['created'],
                'message' => $res['created']
                    ? 'Today\'s daily bed charge has been posted.'
                    : 'Today\'s daily bed charge was already posted.',
                'bed_billing' => $bedBillingService->buildBedBillingStatus($patient, $admission),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not post bed bill: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Unpin a custom row from the ward Services Rendered sheet.
     */
    public function unpinSheetItem($id, NurseBillingSheetService $sheetService)
    {
        $sheetService->unpinSheetItem((int) $id);

        return response()->json([
            'success' => true,
            'message' => 'Item removed from Services Rendered sheet',
        ]);
    }

    /**
     * Add a service bill for a patient.
     */
    public function addServiceBill(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'service_id' => 'required|exists:services,id',
            'qty' => 'nullable|integer|min:1',
            'service_date' => 'nullable|date|before_or_equal:today',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            DB::beginTransaction();

            $sheetService = app(NurseBillingSheetService::class);
            $patient = Patient::findOrFail($request->patient_id);
            $service = Service::with('price')->findOrFail($request->service_id);
            $qty = max(1, (int) ($request->input('qty', 1)));
            $admission = $sheetService->resolveAdmission($patient->id);
            $serviceDate = $request->filled('service_date') ? Carbon::parse($request->input('service_date')) : Carbon::today();
            $orderTimestamp = $serviceDate->isSameDay(Carbon::today()) ? now() : $serviceDate->setTime(12, 0, 0);

            $billReq = new ProductOrServiceRequest();
            $billReq->user_id = $patient->user_id;
            $billReq->patient_id = $patient->id;
            $billReq->admission_request_id = $admission?->id;
            $billReq->staff_user_id = Auth::id();
            $billReq->created_by = Auth::id();
            $billReq->service_id = $service->id;
            $billReq->qty = $qty;
            $billReq->order_date = $orderTimestamp;

            $sheetService->priceServiceForQty($billReq, $patient->id, $service, $qty);
            $billReq->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Service added to bill successfully',
                'bill' => $billReq,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error adding service: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add a consumable (product) bill for a patient.
     * Stock is deducted from selected store at billing time using batch-based FIFO.
     */
    public function addConsumableBill(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'store_id' => 'required|exists:stores,id',
            'product_id' => 'required|exists:products,id',
            'qty' => 'required_without:packaging_breakdown|numeric|min:0.01',
            'packaging_id' => 'nullable|integer|exists:product_packagings,id',
            'packaging_breakdown' => 'nullable|array',
            'batch_id' => 'nullable|exists:stock_batches,id',
            'is_medication' => 'nullable|boolean',
            'dose' => 'nullable|string|max:500',
            'service_date' => 'nullable|date|before_or_equal:today',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        // ── Store Governance Gate (Plan §6.3, §7.5, §B7) ─────────────────────────
        // bill-consumable-from-store Gate: checks bill-consumable-from-store perm +
        // active shift if requires_shift_context (StoreGovernancePolicy L87).
        $consumableStore = \App\Models\Store::find($request->store_id);
        if ($consumableStore) {
            $gateCheck = Gate::inspect('bill-consumable-from-store', $consumableStore);
            if ($gateCheck->denied()) {
                return response()->json([
                    'success' => false,
                    'message' => $gateCheck->message(),
                    'gate_error' => true,
                ], 403);
            }
        }
        // ─────────────────────────────────────────────────────────────────────

        try {
            DB::beginTransaction();

            $sheetService = app(NurseBillingSheetService::class);
            $orderBilling = app(ClinicalOrderBillingService::class);
            $patient = Patient::findOrFail($request->patient_id);
            $product = Product::with(['price', 'stock', 'storePrices'])->findOrFail($request->product_id);
            $storeId = (int) $request->store_id;
            $isMed = $request->boolean('is_medication');
            $inputQty = (float) ($request->input('qty') ?? 1);
            $breakdownInput = $request->filled('packaging_breakdown') && is_array($request->input('packaging_breakdown'))
                ? $request->input('packaging_breakdown')
                : null;
            $resolved = ClinicalOrderBillingService::resolvePackQuantityOrSingle(
                $product->id,
                $breakdownInput,
                $request->filled('packaging_id') ? (int) $request->input('packaging_id') : null,
                $inputQty
            );
            $baseQty = $resolved['qty'];
            $packaging = $resolved['packaging_id']
                ? ProductPackaging::where('product_id', $product->id)->find($resolved['packaging_id'])
                : null;
            $batchId = $request->batch_id;
            $stockService = app(StockService::class);
            $admission = $sheetService->resolveAdmission($patient->id);
            $serviceDate = $request->filled('service_date') ? Carbon::parse($request->input('service_date')) : Carbon::today();
            $orderTimestamp = $serviceDate->isSameDay(Carbon::today()) ? now() : $serviceDate->setTime(12, 0, 0);

            // Check stock availability using StockService
            $availableStock = $stockService->getAvailableStock($product->id, $storeId);
            if ($availableStock < $baseQty) {
                throw new \Exception("Insufficient stock for {$product->product_name} (need {$baseQty}, available: {$availableStock})");
            }

            $billReq = new ProductOrServiceRequest();
            $billReq->user_id = $patient->user_id;
            $billReq->patient_id = $patient->id;
            $billReq->admission_request_id = $admission?->id;
            $billReq->staff_user_id = Auth::id();
            $billReq->created_by = Auth::id();
            $billReq->product_id = $product->id;
            $billReq->dispensed_from_store_id = $storeId;
            $billReq->qty = $baseQty;
            $billReq->amount = $isMed
                ? (float) ($product->price->current_sale_price ?? 0)
                : $product->resolveSalePrice($storeId);
            $billReq->order_date = $orderTimestamp;
            if ($packaging) {
                $billReq->packaging_id = $packaging->id;
                $billReq->packaging_qty = $resolved['packaging_qty'];
            }
            if (!empty($resolved['breakdown'])) {
                $billReq->packaging_breakdown = $resolved['breakdown'];
            }

            $orderBilling->priceProduct($billReq, $patient, $product->id, $product, $baseQty, null, $storeId, $isMed);
            $billReq->save();

            // Deduct stock using batch-based system
            // If specific batch_id provided, use it; otherwise use FIFO
            if ($batchId) {
                // Dispense from specific batch selected by user
                $stockService->dispenseFromBatch(
                    $batchId,
                    $baseQty,
                    ProductOrServiceRequest::class,
                    $billReq->id,
                    'Consumable billed for patient (manual batch selection)'
                );
                $dispensed = [$batchId => $baseQty];
            } else {
                // Use FIFO batch-based system
                $dispensed = $stockService->dispenseStock(
                    $product->id,
                    $storeId,
                    $baseQty,
                    ProductOrServiceRequest::class,
                    $billReq->id,
                    'Consumable billed for patient (FIFO)'
                );
            }

            // If marked as medication, also create a ProductRequest (prescription) linked to the billing record
            if ($request->boolean('is_medication')) {
                $prodReq = new ProductRequest();
                $prodReq->product_id = $product->id;
                $prodReq->dose = $request->input('dose', '');
                $prodReq->qty = $baseQty;
                if ($packaging) {
                    $prodReq->packaging_id = $packaging->id;
                    $prodReq->packaging_qty = $resolved['packaging_qty'];
                }
                if (!empty($resolved['breakdown'])) {
                    $prodReq->packaging_breakdown = $resolved['breakdown'];
                }
                $prodReq->patient_id = $patient->id;
                $prodReq->doctor_id = Auth::id();
                $prodReq->product_request_id = $billReq->id;
                $prodReq->status = 2; // Billed
                $prodReq->billed_by = Auth::id();
                $prodReq->billed_date = now();
                $prodReq->dispensed_from_store_id = $storeId;
                $prodReq->save();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Consumable added to bill successfully',
                'bill' => $billReq,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error adding consumable: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Direct lab billing — creates both LabServiceRequest AND ProductOrServiceRequest in one step.
     * The lab workbench will see it as already billed (status=2).
     */
    public function addLabBill(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'service_id' => 'required|exists:services,id',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            DB::beginTransaction();

            $sheetService = app(NurseBillingSheetService::class);
            $patient = Patient::findOrFail($request->patient_id);
            $service = Service::with('price')->findOrFail($request->service_id);
            $admission = $sheetService->resolveAdmission($patient->id);

            // Create billing record (POSR)
            $billReq = new ProductOrServiceRequest();
            $billReq->user_id = $patient->user_id;
            $billReq->patient_id = $patient->id;
            $billReq->admission_request_id = $admission?->id;
            $billReq->staff_user_id = Auth::id();
            $billReq->created_by = Auth::id();
            $billReq->service_id = $service->id;
            $billReq->qty = 1;
            $billReq->order_date = now();

            $sheetService->priceServiceForQty($billReq, $patient->id, $service, 1);
            $billReq->save();

            // Create lab request linked to billing record (already billed)
            $lab = new LabServiceRequest();
            $lab->service_id = $service->id;
            $lab->patient_id = $patient->id;
            $lab->doctor_id = Auth::id();
            $lab->note = $request->notes;
            $lab->status = 2; // Billed
            $lab->billed_by = Auth::id();
            $lab->billed_date = now();
            $lab->service_request_id = $billReq->id;
            $lab->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Lab service billed successfully',
                'bill' => $billReq,
                'lab' => $lab,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error billing lab service: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Direct imaging billing — creates both ImagingServiceRequest AND ProductOrServiceRequest in one step.
     * The imaging workbench will see it as already billed (status=2).
     */
    public function addImagingBill(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'service_id' => 'required|exists:services,id',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            DB::beginTransaction();

            $sheetService = app(NurseBillingSheetService::class);
            $patient = Patient::findOrFail($request->patient_id);
            $service = Service::with('price')->findOrFail($request->service_id);
            $admission = $sheetService->resolveAdmission($patient->id);

            // Create billing record (POSR)
            $billReq = new ProductOrServiceRequest();
            $billReq->user_id = $patient->user_id;
            $billReq->patient_id = $patient->id;
            $billReq->admission_request_id = $admission?->id;
            $billReq->staff_user_id = Auth::id();
            $billReq->created_by = Auth::id();
            $billReq->service_id = $service->id;
            $billReq->qty = 1;
            $billReq->order_date = now();

            $sheetService->priceServiceForQty($billReq, $patient->id, $service, 1);
            $billReq->save();

            // Create imaging request linked to billing record (already billed)
            $imaging = new ImagingServiceRequest();
            $imaging->service_id = $service->id;
            $imaging->patient_id = $patient->id;
            $imaging->doctor_id = Auth::id();
            $imaging->note = $request->notes;
            $imaging->status = 2; // Billed
            $imaging->billed_by = Auth::id();
            $imaging->billed_date = now();
            $imaging->service_request_id = $billReq->id;
            $imaging->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Imaging service billed successfully',
                'bill' => $billReq,
                'imaging' => $imaging,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error billing imaging service: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove a bill item (if not yet paid and added by current user).
     */
    public function removeBillItem($id)
    {
        try {
            $bill = ProductOrServiceRequest::findOrFail($id);

            // Check if already paid
            if ($bill->payment_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot remove a paid item',
                ], 400);
            }

            // Check if the current user added this item
            if ($bill->staff_user_id !== Auth::id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You can only remove items that you added',
                ], 403);
            }

            // Check if delivery has been done (product dispensed via sale)
            if ($bill->sale) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot remove — item has already been dispensed',
                ], 400);
            }

            // Check associated request delivery status
            // Product request: status 3 = dispensed
            if ($bill->productRequest && $bill->productRequest->status >= 3) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot remove — product has already been dispensed',
                ], 400);
            }

            // Check associated lab request: status >= 2 means sample taken / in progress
            $labReq = LabServiceRequest::where('service_request_id', $bill->id)->first();
            if ($labReq && $labReq->status >= 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot remove — lab test is already in progress',
                ], 400);
            }

            // Check associated imaging request: status >= 2 means in progress
            $imagingReq = ImagingServiceRequest::where('service_request_id', $bill->id)->first();
            if ($imagingReq && $imagingReq->status >= 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot remove — imaging request is already in progress',
                ], 400);
            }

            DB::transaction(function () use ($bill) {
                app(NurseBillingSheetService::class)->reverseStockForBill($bill);
                $bill->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Bill item removed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error removing item: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =====================================
    // BILLING HISTORY (Service Requests)
    // =====================================

    /**
     * Get all service requests (lab, imaging, product) for a patient — full billing history.
     */
    public function getServiceRequests($patientId, Request $request)
    {
        $patient = Patient::findOrFail($patientId);

        $allRequests = collect();

        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : null;
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : null;
        $typeFilter = $request->type_filter;
        $billingFilter = $request->billing_filter;
        $deliveryFilter = $request->delivery_filter;

        // Lab Requests
        if (!$typeFilter || $typeFilter === 'lab') {
            $labQuery = LabServiceRequest::with(['service.price', 'productOrServiceRequest.payment', 'doctor'])
                ->where('patient_id', $patientId);
            if ($dateFrom) {
                $labQuery->where('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $labQuery->where('created_at', '<=', $dateTo);
            }

            $labRequests = $labQuery->orderBy('created_at', 'desc')->get()
                ->map(function ($req) {
                    $posr = $req->productOrServiceRequest;
                    $basePrice = optional(optional($req->service)->price)->sale_price ?? 0;

                    return [
                        'id' => $req->id,
                        'request_no' => 'LAB-' . str_pad($req->id, 6, '0', STR_PAD_LEFT),
                        'type' => 'lab',
                        'type_label' => 'Lab Test',
                        'name' => optional($req->service)->service_name ?? 'Unknown Service',
                        'treatment_plan_id' => ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) ? $req->treatment_plan_id : null,
                        'treatment_plan_name' => ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) ? $req->treatment_plan_name : null,
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getReqBillingStatus($req->status, $posr),
                        'billing_status_code' => $this->getReqBillingStatusCode($req->status, $posr),
                        'delivery_status' => $this->getReqDeliveryStatus($req->status, 'lab'),
                        'delivery_status_code' => $this->getReqDeliveryStatusCode($req->status, 'lab'),
                        'requested_by' => $req->doctor ? ($req->doctor->surname . ' ' . $req->doctor->firstname) : 'Walk-in',
                        'created_at' => $req->created_at,
                        'posr_id' => $posr->id ?? null,
                        'is_paid' => $posr && $posr->payment_id ? true : false,
                        'created_by_id' => $posr->staff_user_id ?? null,
                    ];
                });
            $allRequests = $allRequests->merge($labRequests);
        }

        // Imaging Requests
        if (!$typeFilter || $typeFilter === 'imaging') {
            $imagingQuery = ImagingServiceRequest::with(['service.price', 'productOrServiceRequest.payment', 'doctor'])
                ->where('patient_id', $patientId);
            if ($dateFrom) {
                $imagingQuery->where('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $imagingQuery->where('created_at', '<=', $dateTo);
            }

            $imagingRequests = $imagingQuery->orderBy('created_at', 'desc')->get()
                ->map(function ($req) {
                    $posr = $req->productOrServiceRequest;
                    $basePrice = optional(optional($req->service)->price)->sale_price ?? 0;

                    return [
                        'id' => $req->id,
                        'request_no' => 'IMG-' . str_pad($req->id, 6, '0', STR_PAD_LEFT),
                        'type' => 'imaging',
                        'type_label' => 'Imaging',
                        'name' => optional($req->service)->service_name ?? 'Unknown Service',
                        'treatment_plan_id' => ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) ? $req->treatment_plan_id : null,
                        'treatment_plan_name' => ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) ? $req->treatment_plan_name : null,
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getReqBillingStatus($req->status, $posr),
                        'billing_status_code' => $this->getReqBillingStatusCode($req->status, $posr),
                        'delivery_status' => $this->getReqDeliveryStatus($req->status, 'imaging'),
                        'delivery_status_code' => $this->getReqDeliveryStatusCode($req->status, 'imaging'),
                        'requested_by' => $req->doctor ? ($req->doctor->surname . ' ' . $req->doctor->firstname) : 'Walk-in',
                        'created_at' => $req->created_at,
                        'posr_id' => $posr->id ?? null,
                        'is_paid' => $posr && $posr->payment_id ? true : false,
                        'created_by_id' => $posr->staff_user_id ?? null,
                    ];
                });
            $allRequests = $allRequests->merge($imagingRequests);
        }

        // Product Requests
        if (!$typeFilter || $typeFilter === 'product') {
            $productQuery = ProductRequest::with(['product.price', 'productOrServiceRequest.payment', 'doctor'])
                ->where('patient_id', $patientId);
            if ($dateFrom) {
                $productQuery->where('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $productQuery->where('created_at', '<=', $dateTo);
            }

            $productRequests = $productQuery->orderBy('created_at', 'desc')->get()
                ->map(function ($req) {
                    $posr = $req->productOrServiceRequest;
                    $qty = $posr->qty ?? 1;
                    $unitPrice = optional(optional($req->product)->price)->current_sale_price ?? 0;
                    $basePrice = $unitPrice * $qty;

                    return [
                        'id' => $req->id,
                        'request_no' => 'PRD-' . str_pad($req->id, 6, '0', STR_PAD_LEFT),
                        'type' => 'product',
                        'type_label' => 'Product',
                        'name' => optional($req->product)->product_name ?? 'Unknown Product',
                        'treatment_plan_id' => ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) ? $req->treatment_plan_id : null,
                        'treatment_plan_name' => ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) ? $req->treatment_plan_name : null,
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getReqProductBillingStatus($req->status, $posr),
                        'billing_status_code' => $this->getReqProductBillingStatusCode($req->status, $posr),
                        'delivery_status' => $this->getReqProductDeliveryStatus($req->status),
                        'delivery_status_code' => $this->getReqProductDeliveryStatusCode($req->status),
                        'requested_by' => $req->doctor ? ($req->doctor->surname . ' ' . $req->doctor->firstname) : 'Walk-in',
                        'created_at' => $req->created_at,
                        'posr_id' => $posr->id ?? null,
                        'is_paid' => $posr && $posr->payment_id ? true : false,
                        'created_by_id' => $posr->staff_user_id ?? null,
                    ];
                });
            $allRequests = $allRequests->merge($productRequests);
        }

        // Pure Services & Products (POSR only)
        if (!$typeFilter || in_array($typeFilter, ['service', 'product'])) {
            $posrQuery = ProductOrServiceRequest::with(['service.price', 'product.price', 'payment', 'staff', 'sale'])
                ->where('user_id', $patient->user_id)
                ->where('is_bundle_item', false)
                ->whereDoesntHave('productRequest')
                ->whereNotIn('id', function ($q) {
                    $q->select('service_request_id')->from('lab_service_requests')->whereNotNull('service_request_id');
                })
                ->whereNotIn('id', function ($q) {
                    $q->select('service_request_id')->from('imaging_service_requests')->whereNotNull('service_request_id');
                });

            if ($dateFrom) {
                $posrQuery->where('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $posrQuery->where('created_at', '<=', $dateTo);
            }

            $posrRequests = $posrQuery->orderBy('created_at', 'desc')->get()
                ->map(function ($posr) use ($typeFilter) {
                    $isProduct = !is_null($posr->product_id);
                    $type = $isProduct ? 'product' : 'service';

                    if ($typeFilter && $typeFilter !== $type) {
                        return null;
                    }

                    $qty = $posr->qty ?? 1;
                    $unitPrice = $isProduct
                        ? (optional(optional($posr->product)->price)->current_sale_price ?? 0)
                        : (optional(optional($posr->service)->price)->sale_price ?? 0);
                    $basePrice = $unitPrice * $qty;

                    $name = $isProduct
                        ? (optional($posr->product)->product_name ?? 'Unknown Product')
                        : (optional($posr->service)->service_name ?? 'Unknown Service');

                    $prefix = $isProduct ? 'PRD-' : 'SVC-';

                    $deliveryStatus = 'Pending Billing';
                    $deliveryStatusCode = 'pending';
                    if ($isProduct) {
                        if ($posr->sale) {
                            $deliveryStatus = 'Dispensed';
                            $deliveryStatusCode = 'completed';
                        } elseif ($posr->payment_id) {
                            $deliveryStatus = 'Awaiting Dispensing';
                            $deliveryStatusCode = 'in_progress';
                        }
                    } else {
                        if ($posr->payment_id) {
                            $deliveryStatus = 'Completed';
                            $deliveryStatusCode = 'completed';
                        }
                    }

                    return [
                        'id' => $posr->id,
                        'request_no' => $prefix . str_pad($posr->id, 6, '0', STR_PAD_LEFT),
                        'type' => $type,
                        'type_label' => $isProduct ? 'Product' : 'Service',
                        'name' => $name,
                        'price' => ($posr->payable_amount ?? $basePrice) + ($posr->claims_amount ?? 0),
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $posr->payment_id ? 'Paid' : 'Billed',
                        'billing_status_code' => $posr->payment_id ? 'paid' : 'pending', // Use pending so it can be discarded if unpaid
                        'delivery_status' => $deliveryStatus,
                        'delivery_status_code' => $deliveryStatusCode,
                        'requested_by' => $posr->staff ? ($posr->staff->surname . ' ' . $posr->staff->firstname) : 'Walk-in',
                        'created_at' => $posr->created_at,
                        'posr_id' => $posr->id,
                        'is_paid' => $posr->payment_id ? true : false,
                        'created_by_id' => $posr->staff_user_id ?? null,
                    ];
                })->filter();

            $allRequests = $allRequests->merge($posrRequests);
        }

        // Apply billing filter
        if ($billingFilter) {
            $allRequests = $allRequests->filter(function ($req) use ($billingFilter) {
                return $req['billing_status_code'] === $billingFilter;
            });
        }

        // Apply delivery filter
        if ($deliveryFilter) {
            $allRequests = $allRequests->filter(function ($req) use ($deliveryFilter) {
                return $req['delivery_status_code'] === $deliveryFilter;
            });
        }

        $allRequests = $allRequests->sortByDesc('created_at')->values();

        return DataTables::of($allRequests)
            ->addColumn('date_formatted', function ($row) {
                return Carbon::parse($row['created_at'])->format('d M Y H:i');
            })
            ->addColumn('price_formatted', function ($row) {
                return '₦' . number_format($row['price'], 2);
            })
            ->addColumn('hmo_covers_formatted', function ($row) {
                return $row['hmo_covers'] > 0 ? '₦' . number_format($row['hmo_covers'], 2) : '-';
            })
            ->addColumn('payable_formatted', function ($row) {
                return '₦' . number_format($row['payable'], 2);
            })
            ->addColumn('billing_badge', function ($row) {
                $statusMap = [
                    'pending' => '<span class="billing-badge billing-pending">Pending</span>',
                    'billed' => '<span class="billing-badge billing-billed">Billed</span>',
                    'paid' => '<span class="billing-badge billing-paid">Paid</span>',
                ];

                return $statusMap[$row['billing_status_code']] ?? '<span class="billing-badge">Unknown</span>';
            })
            ->addColumn('delivery_badge', function ($row) {
                $statusMap = [
                    'pending' => '<span class="delivery-badge delivery-pending">Pending</span>',
                    'in_progress' => '<span class="delivery-badge delivery-progress">In Progress</span>',
                    'completed' => '<span class="delivery-badge delivery-completed">Completed</span>',
                ];

                return $statusMap[$row['delivery_status_code']] ?? '<span class="delivery-badge">Unknown</span>';
            })
            ->addColumn('type_badge', function ($row) {
                $typeColors = [
                    'lab' => 'badge-info',
                    'imaging' => 'badge-warning',
                    'product' => 'badge-success',
                    'consultation' => 'badge-primary',
                    'procedure' => 'badge-secondary',
                ];

                return '<span class="badge ' . ($typeColors[$row['type']] ?? 'badge-secondary') . '">' . $row['type_label'] . '</span>';
            })
            ->addColumn('actions', function ($row) {
                $currentUserId = Auth::id();
                $actions = '<button class="btn btn-xs btn-outline-primary view-request-btn" data-type="' . $row['type'] . '" data-id="' . $row['id'] . '" title="View Details">
                    <i class="mdi mdi-eye"></i>
                </button>';

                $canDiscard = !$row['is_paid'] && ($row['created_by_id'] == $currentUserId || Auth::user()->hasRole(['SUPERADMIN', 'ADMIN']));

                if ($canDiscard) {
                    if (!empty($row['posr_id'])) {
                        $actions .= ' <button class="btn btn-xs btn-outline-danger bk-remove-bill-btn" data-id="' . $row['posr_id'] . '" title="Remove Bill">
                            <i class="mdi mdi-delete"></i>
                        </button>';
                    } else {
                        $actions .= ' <button class="btn btn-xs btn-outline-danger discard-request-btn"
                            data-type="' . $row['type'] . '"
                            data-id="' . $row['id'] . '"
                            data-name="' . htmlspecialchars($row['name']) . '"
                            data-request-no="' . $row['request_no'] . '"
                            title="Discard Request">
                            <i class="mdi mdi-delete"></i>
                        </button>';
                    }
                }

                return $actions;
            })
            ->rawColumns(['name', 'billing_badge', 'delivery_badge', 'type_badge', 'actions'])
            ->make(true);
    }

    /**
     * Get service requests stats summary for the billing history tab.
     */
    public function getServiceRequestsStats($patientId, Request $request)
    {
        $patient = Patient::findOrFail($patientId);

        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : null;
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : null;

        $stats = [
            'total_requests' => 0,
            'hmo_covered' => 0,
            'patient_payable' => 0,
            'completed' => 0,
        ];

        // Lab
        $labQuery = LabServiceRequest::with(['productOrServiceRequest'])->where('patient_id', $patientId);
        if ($dateFrom) {
            $labQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $labQuery->where('created_at', '<=', $dateTo);
        }
        $labRequests = $labQuery->get();
        $stats['total_requests'] += $labRequests->count();
        $stats['completed'] += $labRequests->where('status', 4)->count();
        foreach ($labRequests as $req) {
            if ($req->productOrServiceRequest) {
                $stats['hmo_covered'] += $req->productOrServiceRequest->claims_amount ?? 0;
                $stats['patient_payable'] += $req->productOrServiceRequest->effectivePayable();
            }
        }

        // Imaging
        $imagingQuery = ImagingServiceRequest::with(['productOrServiceRequest'])->where('patient_id', $patientId);
        if ($dateFrom) {
            $imagingQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $imagingQuery->where('created_at', '<=', $dateTo);
        }
        $imagingRequests = $imagingQuery->get();
        $stats['total_requests'] += $imagingRequests->count();
        $stats['completed'] += $imagingRequests->where('status', 3)->count();
        foreach ($imagingRequests as $req) {
            if ($req->productOrServiceRequest) {
                $stats['hmo_covered'] += $req->productOrServiceRequest->claims_amount ?? 0;
                $stats['patient_payable'] += $req->productOrServiceRequest->effectivePayable();
            }
        }

        // Products
        $productQuery = ProductRequest::with(['productOrServiceRequest'])->where('patient_id', $patientId);
        if ($dateFrom) {
            $productQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $productQuery->where('created_at', '<=', $dateTo);
        }
        $productRequests = $productQuery->get();
        $stats['total_requests'] += $productRequests->count();
        $stats['completed'] += $productRequests->where('status', 3)->count();
        foreach ($productRequests as $req) {
            if ($req->productOrServiceRequest) {
                $stats['hmo_covered'] += $req->productOrServiceRequest->claims_amount ?? 0;
                $stats['patient_payable'] += $req->productOrServiceRequest->effectivePayable();
            }
        }

        // Pure Services & Products (POSR only)
        $posrQuery = ProductOrServiceRequest::where('user_id', $patient->user_id)
            ->where('is_bundle_item', false)
            ->whereDoesntHave('productRequest')
            ->whereNotIn('id', function ($q) {
                $q->select('service_request_id')->from('lab_service_requests')->whereNotNull('service_request_id');
            })
            ->whereNotIn('id', function ($q) {
                $q->select('service_request_id')->from('imaging_service_requests')->whereNotNull('service_request_id');
            });

        if ($dateFrom) {
            $posrQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $posrQuery->where('created_at', '<=', $dateTo);
        }

        $posrRequests = $posrQuery->get();
        $stats['total_requests'] += $posrRequests->count();
        $stats['completed'] += $posrRequests->whereNotNull('payment_id')->count();
        foreach ($posrRequests as $req) {
            $stats['hmo_covered'] += $req->claims_amount ?? 0;
            $stats['patient_payable'] += $req->effectivePayable();
        }

        return response()->json([
            'success' => true,
            'stats' => [
                'total_requests' => $stats['total_requests'],
                'hmo_covered' => '₦' . number_format($stats['hmo_covered'], 2),
                'patient_payable' => '₦' . number_format($stats['patient_payable'], 2),
                'completed' => $stats['completed'],
            ],
        ]);
    }

    // Helper methods for billing history statuses
    private function getReqBillingStatus($status, $posr)
    {
        if ($posr) {
            return $posr->payment_id ? 'Paid' : 'Billed';
        }

        return 'Pending Billing';
    }

    private function getReqBillingStatusCode($status, $posr)
    {
        if ($posr) {
            return $posr->payment_id ? 'paid' : 'billed';
        }

        return 'pending';
    }

    private function getReqDeliveryStatus($status, $type)
    {
        if ($type === 'lab') {
            if ($status == 1) {
                return 'Pending Billing';
            }
            if ($status == 2) {
                return 'Awaiting Sample';
            }
            if ($status == 3) {
                return 'Awaiting Results';
            }
            if ($status == 4) {
                return 'Completed';
            }
        } else {
            if ($status == 1) {
                return 'Pending Billing';
            }
            if ($status == 2) {
                return 'Awaiting Results';
            }
            if ($status == 3) {
                return 'Completed';
            }
        }

        return 'Unknown';
    }

    private function getReqDeliveryStatusCode($status, $type)
    {
        if ($type === 'lab') {
            if ($status == 1) {
                return 'pending';
            }
            if ($status == 2) {
                return 'in_progress';
            }
            if ($status == 3) {
                return 'in_progress';
            }
            if ($status == 4) {
                return 'completed';
            }
        } else {
            if ($status == 1) {
                return 'pending';
            }
            if ($status == 2) {
                return 'in_progress';
            }
            if ($status == 3) {
                return 'completed';
            }
        }

        return 'pending';
    }

    private function getReqProductBillingStatus($status, $posr)
    {
        if ($posr) {
            return $posr->payment_id ? 'Paid' : 'Billed';
        }

        return 'Pending Billing';
    }

    private function getReqProductBillingStatusCode($status, $posr)
    {
        if ($posr) {
            return $posr->payment_id ? 'paid' : 'billed';
        }

        return 'pending';
    }

    private function getReqProductDeliveryStatus($status)
    {
        if ($status == 1) {
            return 'Pending Billing';
        }
        if ($status == 2) {
            return 'Awaiting Dispensing';
        }
        if ($status == 3) {
            return 'Dispensed';
        }

        return 'Unknown';
    }

    private function getReqProductDeliveryStatusCode($status)
    {
        if ($status == 1) {
            return 'pending';
        }
        if ($status == 2) {
            return 'in_progress';
        }
        if ($status == 3) {
            return 'completed';
        }

        return 'pending';
    }

    // =====================================
    // NURSING NOTES MODULE
    // =====================================

    /**
     * Get patient's nursing notes.
     */
    public function getNursingNotes($patientId, Request $request)
    {
        $typeId = $request->get('type_id');

        $query = NursingNote::with(['type', 'createdBy'])
            ->where('patient_id', $patientId)
            ->orderBy('created_at', 'desc');

        if ($typeId) {
            $query->where('nursing_note_type_id', $typeId);
        }

        return \Yajra\DataTables\Facades\DataTables::of($query)
            ->addColumn('info', function ($note) {
                // Determine badge color based on note type or status
                $badgeColor = 'bg-primary';

                // Format Date
                $createdAt = \Carbon\Carbon::parse($note->created_at)->format('h:i a, d M Y');
                $creatorName = $note->createdBy ? userfullname($note->createdBy->id) : 'N/A';
                $typeName = $note->type ? $note->type->name : 'N/A';

                $html = '<div class="card-modern mb-3 nursing-note-card shadow-sm">';

                // Header
                $html .= '<div class="card-header bg-light d-flex justify-content-between align-items-center py-2">';
                $html .= '<div>';
                if (!$note->completed) {
                    $html .= '<span class="badge badge-warning me-1">Draft</span>';
                }
                $html .= '<span class="badge ' . $badgeColor . ' me-2">' . htmlspecialchars($typeName) . '</span>';
                $html .= '<small class="text-muted"><i class="mdi mdi-clock-outline"></i> ' . $createdAt . '</small>';

                $html .= '</div>';
                $html .= '<div>';
                $html .= '<small class="text-muted">By: <span class="fw-bold text-dark">' . htmlspecialchars($creatorName) . '</span></small>';
                $html .= '</div>';
                $html .= '</div>'; // End Header

                // Body
                $html .= '<div class="card-body p-3">';
                $html .= '<div class="note-content">' . $note->note . '</div>';
                $html .= '</div>'; // End Body

                // Footer (Actions) - Edit Button Logic
                $canEdit = false;
                if ($note->created_at) {
                    $createdDate = \Carbon\Carbon::parse($note->created_at);
                    $editDuration = (int) (appsettings('note_edit_window') ?? appsettings('note_edit_duration') ?? 60);
                    $editDeadline = $createdDate->copy()->addMinutes($editDuration);
                    $canEdit = \Carbon\Carbon::now()->lessThanOrEqualTo($editDeadline);
                }

                // Check if user is creator
                $isCreator = Auth::id() == $note->created_by;

                if ($canEdit && $isCreator) {
                    // Escape content for data attributes
                    $noteContentEscaped = htmlspecialchars($note->note, ENT_QUOTES);
                    $typeId = $note->nursing_note_type_id;

                    $html .= '<div class="card-footer bg-white border-top-0 d-flex justify-content-end pt-0 pb-3">';
                    $html .= "<button class='btn btn-sm btn-outline-primary edit-note-btn'
                                  onclick='openEditNoteModal(this)'
                                  data-id='{$note->id}'
                                  data-type-id='{$typeId}'
                                  data-content='{$noteContentEscaped}'>";
                    $html .= '<i class="mdi mdi-pencil"></i> Edit Note';
                    $html .= '</button>';
                    $html .= '</div>';
                }

                $html .= '</div>'; // End Card

                return $html;
            })
            ->rawColumns(['info'])
            ->make(true);
    }

    /**
     * Get nursing note types.
     */
    public function getNoteTypes()
    {
        $types = NursingNoteType::all(['id', 'name', 'template']);

        return response()->json($types);
    }

    /**
     * Save a nursing note.
     */
    public function saveNursingNote(Request $request)
    {
        if (!$request->filled('note_type_id')) {
            $defaultType = NursingNoteType::where('id', 5)->first() ?? NursingNoteType::first();
            if ($defaultType) {
                $request->merge(['note_type_id' => $defaultType->id]);
            }
        }

        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'note_type_id' => 'required|exists:nursing_note_types,id',
            'note' => 'required|string',
            'completed' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $patientId = $request->patient_id;
        $completed = (bool) $request->input('completed', 1);

        try {
            // Check if there's an existing open (draft) note of this type
            $existingNote = NursingNote::where('patient_id', $patientId)
                ->where('nursing_note_type_id', $request->note_type_id)
                ->where('completed', false)
                ->first();

            if ($existingNote) {
                $existingNote->update([
                    'note' => $request->note,
                    'updated_by' => Auth::id(),
                    'completed' => $completed,
                ]);
                $note = $existingNote;
                $message = $completed ? 'Nursing note saved successfully' : 'Draft autosaved';
            } else {
                $note = NursingNote::create([
                    'patient_id' => $patientId,
                    'nursing_note_type_id' => $request->note_type_id,
                    'note' => $request->note,
                    'created_by' => Auth::id(),
                    'completed' => $completed,
                ]);
                $message = $completed ? 'Nursing note created successfully' : 'Draft autosaved';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'note' => $note,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error saving note: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update a nursing note.
     */
    public function updateNursingNote($noteId, Request $request)
    {
        $validator = Validator::make($request->all(), [
            'note' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $note = NursingNote::findOrFail($noteId);

            // Check permissions again just to be safe (backend validation)
            if (Auth::id() != $note->created_by) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }

            // Check time window
            $createdDate = \Carbon\Carbon::parse($note->created_at);
            $editDuration = (int) (appsettings('note_edit_window') ?? appsettings('note_edit_duration') ?? 60);
            $editDeadline = $createdDate->copy()->addMinutes($editDuration);

            if (\Carbon\Carbon::now()->greaterThan($editDeadline)) {
                return response()->json(['success' => false, 'message' => 'Edit window has expired'], 403);
            }

            $note->update([
                'note' => $request->note,
                'updated_by' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Nursing note updated successfully',
                'note' => $note,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating note: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =====================================
    // REPORTS
    // =====================================

    /**
     * Get shift summary report.
     * Supports both shift-based and date range queries.
     */
    public function getShiftSummary(Request $request)
    {
        // Support date range from reports module (from/to) or shift times
        $fromDate = $request->get('from');
        $toDate = $request->get('to');

        if ($fromDate && $toDate) {
            $shiftStart = Carbon::parse($fromDate)->startOfDay()->format('Y-m-d H:i:s');
            $shiftEnd = Carbon::parse($toDate)->endOfDay()->format('Y-m-d H:i:s');
        } else {
            $shiftStart = $request->get('shift_start', Carbon::today()->setHour(7)->format('Y-m-d H:i:s'));
            $shiftEnd = $request->get('shift_end', Carbon::today()->setHour(19)->format('Y-m-d H:i:s'));
        }

        // Admitted patients summary
        $admittedCount = AdmissionRequest::where('discharged', 0)
            ->whereNotNull('bed_id')
            ->count();

        $criticalCount = AdmissionRequest::where('discharged', 0)
            ->whereNotNull('bed_id')
            ->where('priority', 'critical')
            ->count();

        // Medications administered during shift
        $medsAdministered = MedicationAdministration::whereBetween('administered_at', [$shiftStart, $shiftEnd])
            ->whereNull('deleted_at')
            ->count();

        $medsMissed = MedicationSchedule::whereBetween('scheduled_time', [$shiftStart, $shiftEnd])
            ->whereDoesntHave('administrations', function ($q) {
                $q->whereNull('deleted_at');
            })
            ->count();

        // Pending medications
        $medsPending = MedicationSchedule::where('scheduled_time', '>=', Carbon::now())
            ->where('scheduled_time', '<=', $shiftEnd)
            ->whereDoesntHave('administrations', function ($q) {
                $q->whereNull('deleted_at');
            })
            ->count();

        // Injections given
        $injectionsGiven = InjectionAdministration::whereBetween('administered_at', [$shiftStart, $shiftEnd])
            ->count();

        // Immunizations given
        $immunizationsGiven = ImmunizationRecord::whereBetween('administered_at', [$shiftStart, $shiftEnd])
            ->count();

        // Vitals taken
        $vitalsTaken = VitalSign::whereBetween('created_at', [$shiftStart, $shiftEnd])
            ->count();

        // Vitals with abnormal values (basic check - could be enhanced with proper ranges)
        $vitalsAbnormal = VitalSign::whereBetween('created_at', [$shiftStart, $shiftEnd])
            ->where(function ($q) {
                // blood_pressure is stored as "120/80"; temp and heart_rate are the real column names
                $sys = "CAST(SUBSTRING_INDEX(blood_pressure, '/', 1) AS UNSIGNED)";
                $dia = "CAST(SUBSTRING_INDEX(blood_pressure, '/', -1) AS UNSIGNED)";
                $q->whereRaw("blood_pressure LIKE '%/%' AND ({$sys} > 140 OR {$sys} < 90 OR {$dia} > 90 OR {$dia} < 60)")
                    ->orWhere('temp', '>', 38)
                    ->orWhere('temp', '<', 36)
                    ->orWhere('heart_rate', '>', 100)
                    ->orWhere('heart_rate', '<', 60)
                    ->orWhere('spo2', '<', 95);
            })
            ->count();

        // Critical vitals
        $vitalsCritical = VitalSign::whereBetween('created_at', [$shiftStart, $shiftEnd])
            ->where(function ($q) {
                $sys = "CAST(SUBSTRING_INDEX(blood_pressure, '/', 1) AS UNSIGNED)";
                $q->whereRaw("blood_pressure LIKE '%/%' AND ({$sys} > 180 OR {$sys} < 70)")
                    ->orWhere('temp', '>', 40)
                    ->orWhere('temp', '<', 35)
                    ->orWhere('heart_rate', '>', 120)
                    ->orWhere('heart_rate', '<', 40)
                    ->orWhere('spo2', '<', 90);
            })
            ->count();

        // Patients seen (unique patients with activity)
        $patientsSeen = VitalSign::whereBetween('created_at', [$shiftStart, $shiftEnd])
            ->distinct('patient_id')
            ->count('patient_id');

        // Admissions during period
        $admissions = AdmissionRequest::whereBetween('created_at', [$shiftStart, $shiftEnd])
            ->count();

        // Discharges during period
        $discharges = AdmissionRequest::whereBetween('updated_at', [$shiftStart, $shiftEnd])
            ->where('discharged', 1)
            ->count();

        // Nursing notes (from nurse_notes if exists)
        $notesCreated = 0;
        $progressNotes = 0;
        $incidentReports = 0;
        if (\Schema::hasTable('nurse_notes')) {
            $notesCreated = \DB::table('nurse_notes')
                ->whereBetween('created_at', [$shiftStart, $shiftEnd])
                ->count();
            $progressNotes = \DB::table('nurse_notes')
                ->whereBetween('created_at', [$shiftStart, $shiftEnd])
                ->where('note_type', 'progress')
                ->count();
            $incidentReports = \DB::table('nurse_notes')
                ->whereBetween('created_at', [$shiftStart, $shiftEnd])
                ->where('note_type', 'incident')
                ->count();
        }

        // Return flat structure for reports UI compatibility
        return response()->json([
            'shift_start' => $shiftStart,
            'shift_end' => $shiftEnd,
            // Summary stats
            'patients_seen' => $patientsSeen,
            'vitals_recorded' => $vitalsTaken,
            'vitals_abnormal' => $vitalsAbnormal,
            'vitals_critical' => $vitalsCritical,
            'medications_administered' => $medsAdministered,
            'medications_pending' => $medsPending,
            'medications_missed' => $medsMissed,
            'admissions' => $admissions,
            'discharges' => $discharges,
            'transfers' => 0, // Would need transfer tracking table
            'notes_created' => $notesCreated,
            'progress_notes' => $progressNotes,
            'incident_reports' => $incidentReports,
            'pending_tasks' => $medsPending,
            'critical_alerts' => $vitalsCritical + $criticalCount,
            // Legacy structure for backward compatibility
            'summary' => [
                'admitted_patients' => $admittedCount,
                'critical_patients' => $criticalCount,
                'medications_administered' => $medsAdministered,
                'medications_missed' => $medsMissed,
                'injections_given' => $injectionsGiven,
                'immunizations_given' => $immunizationsGiven,
                'vitals_taken' => $vitalsTaken,
            ],
        ]);
    }

    /**
     * Generate handover report.
     */
    public function generateHandoverReport(Request $request)
    {
        // Get all admitted patients with their current status
        $admissions = AdmissionRequest::with([
                'patient.user',
                'bed',
                'doctor',
            ])
            ->where('discharged', 0)
            ->whereNotNull('bed_id')
            ->orderBy('priority', 'desc')
            ->get();

        $patientReports = $admissions->map(function ($admission) {
            $patient = $admission->patient;

            // Get recent vitals
            $lastVitals = VitalSign::where('patient_id', $patient->id)
                ->orderBy('created_at', 'desc')
                ->first();

            // Get today's medication status
            $todayMeds = MedicationSchedule::where('patient_id', $patient->id)
                ->whereDate('scheduled_time', Carbon::today())
                ->count();

            $todayMedsGiven = MedicationSchedule::where('patient_id', $patient->id)
                ->whereDate('scheduled_time', Carbon::today())
                ->whereHas('administrations', function ($q) {
                    $q->whereNull('deleted_at');
                })
                ->count();

            // Get recent nursing notes
            $recentNote = NursingNote::where('patient_id', $patient->id)
                ->orderBy('created_at', 'desc')
                ->first();

            return [
                'patient_name' => userfullname($patient->user_id),
                'file_no' => $patient->file_no,
                'bed' => $admission->bed ? $admission->bed->ward . ' - ' . $admission->bed->name : 'N/A',
                'priority' => $admission->priority ?? 'normal',
                'admission_reason' => $admission->admission_reason ?? 'N/A',
                'doctor' => $admission->doctor ? userfullname($admission->doctor->id) : 'N/A',
                'days_admitted' => $admission->bed_assign_date ? Carbon::parse($admission->bed_assign_date)->diffInDays(Carbon::now()) : 0,
                'last_vitals' => $lastVitals ? [
                    'bp' => $lastVitals->blood_pressure,
                    'temp' => $lastVitals->temp,
                    'time' => Carbon::parse($lastVitals->created_at)->format('h:i a'),
                ] : null,
                'medications_today' => "{$todayMedsGiven}/{$todayMeds} given",
                'recent_note' => $recentNote ? \Illuminate\Support\Str::limit(strip_tags($recentNote->note), 100) : null,
            ];
        });

        return response()->json([
            'generated_at' => Carbon::now()->format('h:i a, d M Y'),
            'generated_by' => userfullname(Auth::id()),
            'total_patients' => $patientReports->count(),
            'patients' => $patientReports,

            // ── Plan §6.6 Tab 5 — Ward Stock Snapshot (C1) ───────────────────────
            // Auto-resolved ward store stock included in the handover package so the
            // incoming nurse can see what's available without opening the workbench.
            // Included only when the resolved store has ward-level stock.
            'ward_stock_snapshot' => $this->buildWardStockSnapshot(),
            // ─────────────────────────────────────────────────────────────────────
        ]);
    }

    /**
     * Plan §6.6 Tab 5, §C1 — Ward Stock Snapshot for Handover Report.
     *
     * Resolves the current user's ward store via StoreContextResolver, then
     * returns a lightweight stock summary: all active batches with qty > 0,
     * grouped by product, sorted by expiry (FEFO).
     *
     * Called only by generateHandoverReport(). StockService is NOT modified.
     *
     * @return array|null  null if no ward store resolved
     */
    private function buildWardStockSnapshot(): ?array
    {
        $resolver = app(\App\Services\StoreContextResolver::class);
        $store = $resolver->resolve(Auth::user());

        if (!$store) {
            return null;
        }

        $batches = \App\Models\StockBatch::with('product:id,product_name,product_code,base_unit_name')
            ->where('store_id', $store->id)
            ->where('is_active', true)
            ->where('current_qty', '>', 0)
            ->orderBy('expiry_date', 'asc')
            ->get();

        // Group by product, summarise qty + earliest expiry
        $grouped = $batches->groupBy('product_id')->map(function ($batchGroup) {
            $product = $batchGroup->first()->product;
            $totalQty = $batchGroup->sum('current_qty');
            $earliestExpiry = $batchGroup->whereNotNull('expiry_date')->sortBy('expiry_date')->first();
            $expiryDays = $earliestExpiry?->expiry_date
                ? now()->diffInDays($earliestExpiry->expiry_date, false)
                : null;

            return [
                'product_id' => $product->id,
                'product_name' => $product->product_name,
                'product_code' => $product->product_code,
                'unit' => $product->base_unit_name ?? '',
                'total_qty' => $totalQty,
                'batch_count' => $batchGroup->count(),
                'earliest_expiry' => $earliestExpiry?->expiry_date?->format('d M Y'),
                'expiry_days_left' => $expiryDays,
                'stock_status' => $totalQty <= 0 ? 'out' : ($expiryDays !== null && $expiryDays <= 30 ? 'expiring_soon' : 'ok'),
            ];
        })->values();

        return [
            'store_id' => $store->id,
            'store_name' => $store->store_name,
            'store_role' => $store->distribution_role,
            'items' => $grouped,
            'generated_at' => Carbon::now()->toISOString(),
        ];
    }

    /**
     * Get patient's immunization schedule.
     */
    public function getPatientSchedule($patientId)
    {
        $patient = Patient::findOrFail($patientId);

        // Get patient's schedule
        $schedules = PatientImmunizationSchedule::with(['scheduleItem.template'])
            ->where('patient_id', $patientId)
            ->join('vaccine_schedule_items', 'patient_immunization_schedules.schedule_item_id', '=', 'vaccine_schedule_items.id')
            ->orderBy('vaccine_schedule_items.age_days')
            ->orderBy('vaccine_schedule_items.sort_order')
            ->select('patient_immunization_schedules.*')
            ->get();

        // Update statuses based on current date
        PatientImmunizationSchedule::updateStatusesForPatient($patientId);

        // Reload schedules after status update
        $schedules = PatientImmunizationSchedule::with(['scheduleItem', 'immunizationRecord'])
            ->where('patient_id', $patientId)
            ->join('vaccine_schedule_items', 'patient_immunization_schedules.schedule_item_id', '=', 'vaccine_schedule_items.id')
            ->orderBy('vaccine_schedule_items.age_days')
            ->orderBy('vaccine_schedule_items.sort_order')
            ->select('patient_immunization_schedules.*')
            ->get();

        // Group by age display
        $grouped = [];
        foreach ($schedules as $schedule) {
            $ageDisplay = $schedule->scheduleItem->age_display;
            if (!isset($grouped[$ageDisplay])) {
                $grouped[$ageDisplay] = [
                    'age_display' => $ageDisplay,
                    'age_days' => $schedule->scheduleItem->age_days,
                    'vaccines' => [],
                ];
            }

            // Get product mapping for this vaccine
            $productMapping = VaccineProductMapping::getPrimaryProduct($schedule->scheduleItem->vaccine_name);

            $grouped[$ageDisplay]['vaccines'][] = [
                'id' => $schedule->id,
                'schedule_item_id' => $schedule->schedule_item_id,
                'vaccine_name' => $schedule->scheduleItem->vaccine_name,
                'vaccine_code' => $schedule->scheduleItem->vaccine_code,
                'dose_label' => $schedule->scheduleItem->dose_label ?? $schedule->scheduleItem->vaccine_name,
                'dose_number' => $schedule->scheduleItem->dose_number,
                'route' => $schedule->scheduleItem->route,
                'site' => $schedule->scheduleItem->site,
                'due_date' => $schedule->due_date->format('Y-m-d'),
                'due_date_formatted' => $schedule->due_date->format('d M Y'),
                'administered_date' => $schedule->administered_date ? $schedule->administered_date->format('Y-m-d') : null,
                'status' => $schedule->status,
                'status_label' => $schedule->status_label,
                'status_badge_class' => $schedule->status_badge_class,
                'is_required' => $schedule->scheduleItem->is_required,
                'notes' => $schedule->notes ?? $schedule->scheduleItem->notes,
                'skip_reason' => $schedule->skip_reason,
                'product' => $productMapping ? [
                    'id' => $productMapping->id,
                    'name' => $productMapping->name,
                ] : null,
            ];
        }

        // Calculate summary stats
        $stats = [
            'total' => $schedules->count(),
            'administered' => $schedules->where('status', 'administered')->count(),
            'pending' => $schedules->whereIn('status', ['pending', 'due'])->count(),
            'overdue' => $schedules->where('status', 'overdue')->count(),
            'skipped' => $schedules->where('status', 'skipped')->count(),
        ];

        // Get unique templates for this patient's schedules
        $activeTemplates = [];
        $templateIds = [];
        foreach ($schedules as $schedule) {
            if ($schedule->scheduleItem && $schedule->scheduleItem->template_id && !in_array($schedule->scheduleItem->template_id, $templateIds)) {
                $templateIds[] = $schedule->scheduleItem->template_id;
                $template = VaccineScheduleTemplate::find($schedule->scheduleItem->template_id);
                if ($template) {
                    $activeTemplates[] = [
                        'id' => $template->id,
                        'name' => $template->name,
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'patient' => [
                'id' => $patient->id,
                'name' => userfullname($patient->user_id),
                'dob' => $patient->dob,
                'age' => $this->calculateAge($patient->dob),
            ],
            'schedule' => array_values($grouped),
            'stats' => $stats,
            'has_schedule' => $schedules->count() > 0,
            'active_templates' => $activeTemplates,
        ]);
    }

    /**
     * Generate immunization schedule for a patient.
     */
    public function generatePatientSchedule(Request $request, $patientId)
    {
        $patient = Patient::findOrFail($patientId);

        if (!$patient->dob) {
            return response()->json([
                'success' => false,
                'message' => 'Patient date of birth is required to generate immunization schedule.',
            ], 400);
        }

        $templateId = $request->input('template_id');

        try {
            $schedules = PatientImmunizationSchedule::generateForPatient($patientId, $templateId);

            return response()->json([
                'success' => true,
                'message' => count($schedules) . ' schedule entries created.',
                'count' => count($schedules),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Update a patient's schedule item status (skip/contraindicate).
     */
    public function updateScheduleStatus(Request $request, $scheduleId)
    {
        $validated = $request->validate([
            'status' => 'required|in:skipped,contraindicated',
            'reason' => 'required_if:status,skipped,contraindicated|string|max:500',
        ]);

        $schedule = PatientImmunizationSchedule::findOrFail($scheduleId);

        if ($validated['status'] === 'skipped') {
            $schedule->markAsSkipped($validated['reason']);
        } elseif ($validated['status'] === 'contraindicated') {
            $schedule->markAsContraindicated($validated['reason']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Schedule status updated successfully.',
        ]);
    }

    /**
     * Administer a vaccine from the schedule.
     */
    public function administerFromSchedule(Request $request, $scheduleId)
    {
        $schedule = PatientImmunizationSchedule::with('scheduleItem')->findOrFail($scheduleId);

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'dose' => 'nullable|string|max:100',
            'route' => 'nullable|string|max:50',
            'site' => 'required|string|max:100',
            'batch_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
            'administered_at' => 'required|date',
            'notes' => 'nullable|string',
            'store_id' => 'nullable|exists:stores,id',
        ]);

        // Map full route names to abbreviations for database ENUM
        $routeMap = [
            'Intramuscular' => 'IM',
            'Subcutaneous' => 'SC',
            'Intradermal' => 'ID',
            'Oral' => 'Oral',
            'Intranasal' => 'Oral',
            'IM' => 'IM',
            'SC' => 'SC',
            'ID' => 'ID',
        ];
        $inputRoute = $validated['route'] ?? $schedule->scheduleItem->route ?? 'IM';
        $route = $routeMap[$inputRoute] ?? 'IM';

        $patient = Patient::findOrFail($schedule->patient_id);
        $product = Product::with('price')->findOrFail($validated['product_id']);

        DB::beginTransaction();

        try {
            // Create billing record
            $billing = new ProductOrServiceRequest();
            $billing->user_id = $patient->user_id;
            $billing->staff_user_id = Auth::id();
            $billing->product_id = $product->id;
            $billing->qty = 1;

            // Try to apply HMO tariff, fallback to regular price if not found
            try {
                $hmoData = HmoHelper::applyHmoTariff($patient->id, $product->id, null);
                if ($hmoData) {
                    $billing->payable_amount = $hmoData['payable_amount'];
                    $billing->claims_amount = $hmoData['claims_amount'];
                    $billing->coverage_mode = $hmoData['coverage_mode'];
                    $billing->validation_status = $hmoData['validation_status'];
                }
            } catch (\Exception $e) {
                // If no HMO tariff, use regular price (non-HMO patient or tariff not configured)
                $billing->payable_amount = $product->price ? $product->price->current_sale_price : 0;
            }

            $billing->save();

            // Create immunization record
            $immunizationRecord = ImmunizationRecord::create([
                'patient_id' => $schedule->patient_id,
                'product_id' => $product->id,
                'product_or_service_request_id' => $billing->id,
                'vaccine_name' => $schedule->scheduleItem->vaccine_name,
                'dose_number' => $schedule->scheduleItem->dose_number,
                'dose' => $validated['dose'] ?? $schedule->scheduleItem->dose_label,
                'route' => $route, // Use mapped route abbreviation
                'site' => $validated['site'],
                'administered_at' => $validated['administered_at'],
                'administered_by' => Auth::id(),
                'batch_number' => $validated['batch_number'],
                'expiry_date' => $validated['expiry_date'],
                'notes' => $validated['notes'],
                'dispensed_from_store_id' => $validated['store_id'] ?? null,
            ]);

            // Update schedule entry
            $schedule->markAsAdministered($immunizationRecord->id);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Vaccine administered successfully.',
                'immunization_record' => $immunizationRecord,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to administer vaccine: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get available schedule templates.
     */
    public function getScheduleTemplates()
    {
        $templates = VaccineScheduleTemplate::getActive();

        return response()->json([
            'success' => true,
            'templates' => $templates->map(function ($template) {
                return [
                    'id' => $template->id,
                    'name' => $template->name,
                    'description' => $template->description,
                    'is_default' => $template->is_default,
                    'country' => $template->country,
                ];
            }),
        ]);
    }

    /**
     * Get products mapped to a vaccine name.
     */
    public function getVaccineProducts($vaccineName)
    {
        $products = VaccineProductMapping::getProductsForVaccine($vaccineName);

        return response()->json([
            'success' => true,
            'products' => $products->map(function ($mapping) {
                return [
                    'mapping_id' => $mapping->id,
                    'product_id' => $mapping->product_id,
                    'product_name' => $mapping->product->name,
                    'is_primary' => $mapping->is_primary,
                ];
            }),
        ]);
    }

    /**
     * Administer a vaccine from the schedule (new modal-based method).
     */
    public function administerFromScheduleNew(Request $request)
    {
        $validated = $request->validate([
            'schedule_id' => 'required|exists:patient_immunization_schedules,id',
            'product_id' => 'nullable|exists:products,id',
            'route' => 'required|string|max:50',
            'site' => 'required|string|max:100',
            'batch_id' => 'nullable|exists:stock_batches,id', // NEW: Batch ID from dropdown
            'batch_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
            'administered_at' => 'required|date',
            'manufacturer' => 'nullable|string|max:200',
            'vis_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'store_id' => 'nullable|exists:stores,id',
            'service_id' => 'nullable|exists:services,id', // NEW: Optional service charge for external vaccines
            'session_type' => 'nullable|string|in:fixed,outreach',
            'location_settlement' => 'nullable|string|max:255',
        ]);

        // Map full route names to abbreviations for database ENUM
        $routeMap = [
            'Intramuscular' => 'IM',
            'Subcutaneous' => 'SC',
            'Intradermal' => 'ID',
            'Oral' => 'Oral',
            'Intranasal' => 'Oral', // Map intranasal to closest option
            'IM' => 'IM',
            'SC' => 'SC',
            'ID' => 'ID',
        ];
        $route = $routeMap[$validated['route']] ?? 'IM';

        $schedule = PatientImmunizationSchedule::with('scheduleItem')->findOrFail($validated['schedule_id']);
        $patient = Patient::findOrFail($schedule->patient_id);

        $product = null;
        if (!empty($validated['product_id'])) {
            $product = Product::with('price')->findOrFail($validated['product_id']);
        }

        DB::beginTransaction();

        try {
            $billingId = null;
            $storeId = $validated['store_id'] ?? null;
            $batchId = $validated['batch_id'] ?? null;
            $serviceId = $validated['service_id'] ?? null;

            // Billing Logic:
            // - If from hospital stock ($storeId), bill for the product.
            // - If external/patient's own (no $storeId) but $serviceId is provided, bill for the administration service.
            // - If neither, no billing record is created.
            if ($storeId || (!$storeId && $serviceId)) {
                $billing = new ProductOrServiceRequest();
                $billing->patient_id = $patient->id;
                $billing->user_id = $patient->user_id;
                $billing->staff_user_id = Auth::id();

                if ($storeId && $product) {
                    $billing->product_id = $product->id;
                    $billing->type = 'product';
                } else {
                    $billing->service_id = $serviceId;
                    $billing->type = 'service';
                }

                $billing->qty = 1;

                // Try to apply HMO tariff, fallback to regular price if not found
                try {
                    $tariffItemId = $storeId ? $product->id : $serviceId;
                    $hmoData = HmoHelper::applyHmoTariff($patient->id, $storeId ? $tariffItemId : null, $storeId ? null : $tariffItemId);

                    if ($hmoData) {
                        $billing->payable_amount = $hmoData['payable_amount'];
                        $billing->claims_amount = $hmoData['claims_amount'];
                        $billing->coverage_mode = $hmoData['coverage_mode'];
                        $billing->validation_status = $hmoData['validation_status'];
                    }
                } catch (\Exception $e) {
                    // If no HMO tariff, use regular price (non-HMO patient or tariff not configured)
                    if ($storeId) {
                        $billing->payable_amount = $product->price ? $product->price->current_sale_price : 0;
                    } else {
                        $service = \App\Models\Service::with('price')->find($serviceId);
                        // Fallback to price_assign if price relation is missing
                        $billing->payable_amount = $service ? ($service->price ? $service->price->sale_price : $service->price_assign) : 0;
                    }
                }

                $billing->save();
                $billingId = $billing->id;
            }

            // Deduct stock from selected batch or using FIFO (only if from hospital stock)
            if ($storeId) {
                $stockService = app(StockService::class);
                $qty = 1;

                if ($batchId) {
                    // Dispense from specific batch selected by user
                    $stockService->dispenseFromBatch(
                        $batchId,
                        $qty,
                        ProductOrServiceRequest::class,
                        $billingId,
                        "Immunization administered (manual batch selection)"
                    );

                    // Get batch number from selected batch if not provided
                    if (empty($validated['batch_number'])) {
                        $selectedBatch = StockBatch::find($batchId);
                        $validated['batch_number'] = $selectedBatch ? $selectedBatch->batch_number : null;
                    }
                } else {
                    // Use FIFO batch-based system
                    if ($product) {
                        $stockService->dispenseStock(
                            $product->id,
                            $storeId,
                            $qty,
                            ProductOrServiceRequest::class,
                            $billingId,
                            "Immunization administered (FIFO)"
                        );
                    }
                }
            }

            // Create immunization record
            $immunizationRecord = ImmunizationRecord::create([
                'patient_id' => $schedule->patient_id,
                'product_id' => $product ? $product->id : null,
                'product_or_service_request_id' => $billingId,
                'vaccine_name' => $schedule->scheduleItem->vaccine_name,
                'dose_number' => $schedule->scheduleItem->dose_number,
                'dose' => $schedule->scheduleItem->dose_label,
                'route' => $route, // Use mapped route abbreviation
                'site' => $validated['site'],
                'administered_at' => $validated['administered_at'],
                'administered_by' => Auth::id(),
                'batch_number' => $validated['batch_number'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'manufacturer' => $validated['manufacturer'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'dispensed_from_store_id' => $storeId,
                'session_type' => $validated['session_type'] ?? 'fixed',
                'location_settlement' => $validated['location_settlement'] ?? null,
                'headcount' => 1,
            ]);

            // Update schedule entry
            $schedule->markAsAdministered($immunizationRecord->id);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Vaccine administered successfully.',
                'immunization_record' => $immunizationRecord,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to administer vaccine: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get immunization history for timeline/calendar view.
     */
    public function getImmunizationHistory($patientId)
    {
        $records = ImmunizationRecord::where('patient_id', $patientId)
            ->with(['product', 'administeredBy'])
            ->orderBy('administered_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'records' => $records->map(function ($record) {
                return [
                    'id' => $record->id,
                    'vaccine_name' => $record->vaccine_name ?: ($record->product ? $record->product->name : 'Unknown'),
                    'dose_number' => $record->dose_number,
                    'dose' => $record->dose,
                    'route' => $record->route,
                    'site' => $record->site,
                    'administered_date' => $record->administered_at ? Carbon::parse($record->administered_at)->format('M d, Y') : null,
                    'administered_at' => $record->administered_at,
                    'administered_by' => $record->administeredBy ? userfullname($record->administeredBy->id) : null,
                    'batch_number' => $record->batch_number,
                    'manufacturer' => $record->manufacturer,
                    'notes' => $record->notes,
                ];
            }),
        ]);
    }

    /**
     * Save rapid outreach immunization tally matrix session (WHO EPI / DHIS2 / NHMIS standard).
     * Does not require individual patient files.
     */
    public function saveOutreachTally(Request $request)
    {
        $validated = $request->validate([
            'session_date' => 'required|date',
            'location_settlement' => 'required|string|max:255',
            'strategy' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'store_id' => 'nullable|exists:stores,id',
            'stock_source' => 'nullable|string|in:govt_epi,hospital_store,donor_partner,outbreak_reserve',
            'cold_chain_carrier' => 'nullable|string|max:100',
            'vvm_stage' => 'nullable|string|max:20',
            'doses_wasted' => 'nullable|integer|min:0',
            'auto_deduct_stock' => 'nullable|boolean',
            'tallies' => 'required|array|min:1',
            'tallies.*.vaccine_name' => 'required|string|max:150',
            'tallies.*.dose' => 'nullable|string|max:50',
            'tallies.*.dose_number' => 'nullable|integer|min:0|max:10',
            'tallies.*.age_group' => 'nullable|string|max:50',
            'tallies.*.target_group' => 'nullable|string|max:50',
            'tallies.*.gender' => 'nullable|string|max:20',
            'tallies.*.headcount' => 'required|integer|min:1',
            'tallies.*.doses_wasted' => 'nullable|integer|min:0',
            'tallies.*.batch_number' => 'nullable|string|max:100',
            'tallies.*.batch_id' => 'nullable|integer',
            'tallies.*.expiry_date' => 'nullable|date',
            'tallies.*.manufacturer' => 'nullable|string|max:200',
            'tallies.*.product_id' => 'nullable|exists:products,id',
            'tallies.*.auto_deduct' => 'nullable|boolean',
        ]);

        $sessionUuid = 'OUTREACH-' . strtoupper(Str::random(8)) . '-' . date('Ymd');
        $sessionTime = Carbon::parse($validated['session_date'])->setTime(12, 0, 0);
        $totalDoses = 0;
        $totalWasted = (int) ($validated['doses_wasted'] ?? 0);
        $createdRecords = [];

        $stockSource = $validated['stock_source'] ?? 'govt_epi';
        $autoDeduct = !empty($validated['auto_deduct_stock']) && $stockSource === 'hospital_store' && !empty($validated['store_id']);
        $stockService = $autoDeduct ? app(\App\Services\StockService::class) : null;

        // Option B: Strict ERP Pre-check - Ensure no deficit items are set to auto-deduct without resolution
        if ($autoDeduct && $stockService) {
            $deficits = [];
            foreach ($validated['tallies'] as $item) {
                $headcount = (int) $item['headcount'];
                if ($headcount <= 0) {
                    continue;
                }

                $itemAutoDeduct = (!isset($item['auto_deduct']) || $item['auto_deduct'] === true || $item['auto_deduct'] === 'true' || $item['auto_deduct'] === 1 || $item['auto_deduct'] === '1');
                if ($itemAutoDeduct && !empty($item['product_id'])) {
                    $itemWasted = (int) ($item['doses_wasted'] ?? 0);
                    $reqQty = $headcount + $itemWasted;

                    if (!empty($item['batch_id'])) {
                        $batch = \App\Models\StockBatch::find($item['batch_id']);
                        $avail = $batch ? (int) $batch->current_qty : 0;
                    } else {
                        $avail = (int) $stockService->getAvailableStock((int) $item['product_id'], (int) $validated['store_id']);
                    }

                    if ($reqQty > $avail) {
                        $deficits[] = [
                            'vaccine_name' => $item['vaccine_name'],
                            'requested' => $reqQty,
                            'available' => $avail,
                            'deficit' => $reqQty - $avail,
                        ];
                    }
                }
            }

            if (!empty($deficits)) {
                $first = $deficits[0];

                return response()->json([
                    'success' => false,
                    'requires_resolution' => true,
                    'deficit_items' => $deficits,
                    'message' => "Strict Inventory Gate: Stock deficit detected for '{$first['vaccine_name']}' ({$first['requested']} required vs {$first['available']} in store). Please cap quantity to available stock or toggle deduction to skip.",
                ], 422);
            }
        }

        DB::beginTransaction();

        try {
            $deductedCount = 0;
            $skippedCount = 0;

            foreach ($validated['tallies'] as $item) {
                $headcount = (int) $item['headcount'];
                if ($headcount <= 0) {
                    continue;
                }

                $itemWasted = (int) ($item['doses_wasted'] ?? 0);
                $totalWasted += $itemWasted;

                $itemAutoDeduct = $autoDeduct && (!isset($item['auto_deduct']) || $item['auto_deduct'] === true || $item['auto_deduct'] === 'true' || $item['auto_deduct'] === 1 || $item['auto_deduct'] === '1');

                $record = ImmunizationRecord::create([
                    'patient_id' => null, // Community outreach tally (anonymous / aggregate recipients)
                    'product_id' => $item['product_id'] ?? null,
                    'vaccine_name' => $item['vaccine_name'],
                    'dose_number' => $item['dose_number'] ?? null,
                    'dose' => $item['dose'] ?? null,
                    'route' => 'IM',
                    'site' => 'Deltoid',
                    'session_type' => 'outreach',
                    'stock_source' => $stockSource,
                    'headcount' => $headcount,
                    'doses_wasted' => $itemWasted,
                    'age_group' => $item['age_group'] ?? null,
                    'target_group' => $item['target_group'] ?? null,
                    'gender' => $item['gender'] ?? 'All',
                    'location_settlement' => $validated['location_settlement'],
                    'cold_chain_carrier' => $validated['cold_chain_carrier'] ?? null,
                    'vvm_stage' => $validated['vvm_stage'] ?? null,
                    'outreach_session_id' => $sessionUuid,
                    'administered_at' => $sessionTime,
                    'administered_by' => Auth::id(),
                    'batch_number' => $item['batch_number'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'manufacturer' => $item['manufacturer'] ?? null,
                    'notes' => trim(($validated['notes'] ?? '') . ' ' . (!empty($validated['strategy']) ? '[' . $validated['strategy'] . ']' : '')),
                    'dispensed_from_store_id' => $validated['store_id'] ?? null,
                    'auto_deduct_stock' => $itemAutoDeduct,
                ]);

                // Auto-deduct stock if hospital store stock source is active
                if ($itemAutoDeduct && !empty($item['product_id'])) {
                    $qtyToDispense = $headcount + $itemWasted;

                    try {
                        if (!empty($item['batch_id'])) {
                            $stockService->dispenseFromBatch(
                                $item['batch_id'],
                                $qtyToDispense,
                                ImmunizationRecord::class,
                                $record->id,
                                "Outreach Drive: {$item['vaccine_name']} ({$validated['location_settlement']})"
                            );
                        } else {
                            $stockService->dispenseStock(
                                $item['product_id'],
                                $validated['store_id'],
                                $qtyToDispense,
                                ImmunizationRecord::class,
                                $record->id,
                                "Outreach Drive (FIFO): {$item['vaccine_name']} ({$validated['location_settlement']})"
                            );
                        }
                        $deductedCount++;
                    } catch (\Exception $stockEx) {
                        \Log::warning("Outreach stock deduction skipped for {$item['vaccine_name']}: " . $stockEx->getMessage());
                        $skippedCount++;
                    }
                } else {
                    $skippedCount++;
                }

                $totalDoses += $headcount;
                $createdRecords[] = $record->id;
            }

            DB::commit();

            $statusNotes = '';
            if ($autoDeduct) {
                $statusNotes = " ({$deductedCount} item(s) deducted from inventory, {$skippedCount} public health/free item(s) recorded)";
            }

            return response()->json([
                'success' => true,
                'message' => "Successfully recorded outreach session with {$totalDoses} doses across " . count($createdRecords) . " tallies.{$statusNotes}",
                'outreach_session_id' => $sessionUuid,
                'session_id' => $sessionUuid,
                'total_doses' => $totalDoses,
                'total_wasted' => $totalWasted,
                'tallies_count' => count($createdRecords),
                'stock_source' => $stockSource,
                'deducted_items_count' => $deductedCount,
                'skipped_items_count' => $skippedCount,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to record outreach session: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get store inventory for outreach sessions (available vaccines, stock levels, batches, and mappings).
     */
    public function getOutreachStoreInventory(Request $request)
    {
        $storeId = $request->get('store_id');
        if (!$storeId) {
            return response()->json(['success' => false, 'message' => 'Store ID is required.'], 400);
        }

        $store = Store::find($storeId);
        if (!$store) {
            return response()->json(['success' => false, 'message' => 'Store not found.'], 404);
        }

        $searchTerm = trim($request->get('q') ?: $request->get('search') ?: $request->get('term') ?: '');

        // Fetch explicit vaccine-product mappings
        $mappings = VaccineProductMapping::with('product')
            ->where('is_active', true)
            ->get();

        if (!empty($searchTerm)) {
            // Allow searching ANY active product in the hospital database (by name, code, or category)
            $matchedProducts = Product::with(['price', 'category'])
                ->where('status', 1)
                ->where(function ($q) use ($searchTerm) {
                    $q->where('product_name', 'like', "%{$searchTerm}%")
                      ->orWhere('product_code', 'like', "%{$searchTerm}%")
                      ->orWhereHas('category', function ($cq) use ($searchTerm) {
                          $cq->where('category_name', 'like', "%{$searchTerm}%");
                      });
                })
                ->limit(100)
                ->get();

            $allProductIds = $matchedProducts->pluck('id')->values();
            $catalogProducts = $matchedProducts;
        } else {
            // 1. Find all active products associated with vaccines or immunizations
            $vaccineProducts = Product::with(['price', 'category'])
                ->where('status', 1)
                ->where(function ($q) {
                    $q->where('product_name', 'like', '%vaccine%')
                      ->orWhere('product_name', 'like', '%bcg%')
                      ->orWhere('product_name', 'like', '%opv%')
                      ->orWhere('product_name', 'like', '%ipv%')
                      ->orWhere('product_name', 'like', '%penta%')
                      ->orWhere('product_name', 'like', '%pcv%')
                      ->orWhere('product_name', 'like', '%rota%')
                      ->orWhere('product_name', 'like', '%measles%')
                      ->orWhere('product_name', 'like', '%yellow fever%')
                      ->orWhere('product_name', 'like', '%meningitis%')
                      ->orWhere('product_name', 'like', '%men-a%')
                      ->orWhere('product_name', 'like', '%hpv%')
                      ->orWhere('product_name', 'like', '%td%')
                      ->orWhere('product_name', 'like', '%tetanus%')
                      ->orWhere('product_name', 'like', '%hepatitis%')
                      ->orWhere('product_name', 'like', '%vitamin a%');
                })
                ->get();

            // 3. Include any items with active stock or batches in this store
            $storeStockProductIds = StoreStock::where('store_id', $storeId)
                ->where('current_quantity', '>', 0)
                ->pluck('product_id');

            $storeBatchProductIds = StockBatch::where('store_id', $storeId)
                ->active()
                ->hasStock()
                ->pluck('product_id');

            $mappedProductIds = $mappings->pluck('product_id')->filter()->unique();
            $allProductIds = $vaccineProducts->pluck('id')
                ->merge($mappedProductIds)
                ->merge($storeStockProductIds)
                ->merge($storeBatchProductIds)
                ->unique()
                ->values();

            $catalogProducts = Product::with(['price', 'category'])
                ->whereIn('id', $allProductIds)
                ->where('status', 1)
                ->get();
        }

        // Fetch all active stock batches for these products in this store
        $stockBatches = StockBatch::whereIn('product_id', $allProductIds)
            ->where('store_id', $storeId)
            ->active()
            ->hasStock()
            ->orderByRaw('CASE WHEN expiry_date IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('expiry_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $batchesByProduct = $stockBatches->groupBy('product_id');

        $productsData = [];
        foreach ($allProductIds as $pid) {
            $prod = $catalogProducts->firstWhere('id', $pid) ?? Product::find($pid);
            if (!$prod) {
                continue;
            }

            $pBatches = $batchesByProduct->get($pid, collect());
            $totalStoreStock = (int) $pBatches->sum('current_qty');

            if ($totalStoreStock === 0) {
                $storeStock = StoreStock::where('store_id', $storeId)->where('product_id', $pid)->first();
                if ($storeStock && $storeStock->current_quantity > 0) {
                    $totalStoreStock = (int) $storeStock->current_quantity;
                }
            }

            $formattedBatches = $pBatches->map(function ($b) {
                return [
                    'id' => $b->id,
                    'batch_number' => $b->batch_number ?: "BTH-{$b->id}",
                    'current_qty' => (int) $b->current_qty,
                    'expiry_date' => $b->expiry_date ? $b->expiry_date->format('Y-m-d') : null,
                    'expiry_formatted' => $b->expiry_date ? $b->expiry_date->format('M d, Y') : 'No Expiry',
                ];
            })->values()->all();

            $productsData[] = [
                'id' => $prod->id,
                'name' => $prod->product_name,
                'code' => $prod->product_code,
                'category' => $prod->category->category_name ?? 'Vaccine',
                'current_stock' => $totalStoreStock,
                'batches' => $formattedBatches,
                'fifo_batch' => count($formattedBatches) > 0 ? $formattedBatches[0] : null,
            ];
        }

        // Build antigen mapping
        $antigenMapping = [];
        foreach ($mappings as $m) {
            $key = strtolower(trim($m->vaccine_name));
            if (!isset($antigenMapping[$key]) || $m->is_primary) {
                $antigenMapping[$key] = $m->product_id;
            }
        }

        return response()->json([
            'success' => true,
            'store' => [
                'id' => $store->id,
                'name' => $store->store_name,
            ],
            'products' => $productsData,
            'antigen_mappings' => $antigenMapping,
            'total_vaccines' => count($productsData),
            'total_stock_doses' => array_sum(array_column($productsData, 'current_stock')),
        ]);
    }

    /**
     * Get recent community outreach tallies for review.
     */
    public function getOutreachTallies(Request $request)
    {
        $query = ImmunizationRecord::where('session_type', 'outreach')
            ->whereNull('patient_id')
            ->with('administeredBy')
            ->orderBy('administered_at', 'desc');

        if ($request->filled('session_id')) {
            $query->where('outreach_session_id', $request->session_id);
        }

        if ($request->filled('from') && $request->filled('to')) {
            $query->whereBetween('administered_at', [$request->from . ' 00:00:00', $request->to . ' 23:59:59']);
        }

        $records = $query->limit(100)->get();

        return response()->json([
            'success' => true,
            'records' => $records->map(function ($r) {
                return [
                    'id' => $r->id,
                    'outreach_session_id' => $r->outreach_session_id,
                    'location_settlement' => $r->location_settlement,
                    'vaccine_name' => $r->vaccine_name,
                    'dose' => $r->dose,
                    'dose_number' => $r->dose_number,
                    'headcount' => $r->headcount,
                    'doses_wasted' => $r->doses_wasted ?? 0,
                    'age_group' => $r->age_group,
                    'target_group' => $r->target_group,
                    'gender' => $r->gender,
                    'stock_source' => $r->stock_source ?: 'govt_epi',
                    'cold_chain_carrier' => $r->cold_chain_carrier,
                    'vvm_stage' => $r->vvm_stage,
                    'administered_at' => $r->administered_at ? Carbon::parse($r->administered_at)->format('Y-m-d') : null,
                    'administered_by' => $r->administeredBy ? userfullname($r->administeredBy->id) : 'EPI Team',
                    'notes' => $r->notes,
                ];
            }),
        ]);
    }

    /**
     * Get aggregate KPI metrics, multi-source stock breakdowns, and sessions list for Community Outreach Immunization.
     */
    public function getOutreachSessionsReport(Request $request)
    {
        $query = ImmunizationRecord::where('session_type', 'outreach')
            ->whereNull('patient_id')
            ->with(['administeredBy', 'dispensedFromStore']);

        if ($request->filled('from')) {
            $query->where('administered_at', '>=', $request->from . ' 00:00:00');
        }
        if ($request->filled('to')) {
            $query->where('administered_at', '<=', $request->to . ' 23:59:59');
        }
        if ($request->filled('location')) {
            $query->where('location_settlement', 'like', '%' . $request->location . '%');
        }
        if ($request->filled('stock_source') && $request->stock_source !== 'all') {
            $query->where('stock_source', $request->stock_source);
        }

        $records = $query->orderBy('administered_at', 'desc')->get();

        // Calculate KPI Metrics
        $totalDoses = 0;
        $totalWasted = 0;
        $totalInfants = 0;
        $totalChildren = 0;
        $totalHpv = 0;
        $totalPregnant = 0;
        $totalWra = 0;

        $stockSourcesBreakdown = [
            'govt_epi' => ['label' => 'Government Free EPI Buffer', 'doses' => 0, 'sessions' => []],
            'hospital_store' => ['label' => 'Hospital Cold Store', 'doses' => 0, 'sessions' => []],
            'donor_partner' => ['label' => 'Partner / Donor (UNICEF/WHO)', 'doses' => 0, 'sessions' => []],
            'outbreak_reserve' => ['label' => 'Outbreak / Emergency Stockpile', 'doses' => 0, 'sessions' => []],
        ];

        $vvmBreakdown = [
            'Stage 1' => 0,
            'Stage 2' => 0,
            'Stage 3' => 0,
            'Stage 4' => 0,
        ];

        // Antigen × Demographic Pivot Matrix
        $antigenMatrix = [];

        $sessionGroups = [];

        foreach ($records as $r) {
            $count = max(1, (int) ($r->headcount ?? 1));
            $wasted = (int) ($r->doses_wasted ?? 0);
            $totalDoses += $count;
            $totalWasted += $wasted;

            $sourceKey = $r->stock_source ?: 'govt_epi';
            if (isset($stockSourcesBreakdown[$sourceKey])) {
                $stockSourcesBreakdown[$sourceKey]['doses'] += $count;
            }

            if ($r->vvm_stage && isset($vvmBreakdown[$r->vvm_stage])) {
                $vvmBreakdown[$r->vvm_stage] += $count;
            }

            $ag = strtolower($r->age_group ?? '');
            $tg = strtolower($r->target_group ?? '');
            $vac = strtolower($r->vaccine_name ?? '');
            $vacRaw = $r->vaccine_name ?: 'Other Antigen';

            // Pivot matrix initialization
            if (!isset($antigenMatrix[$vacRaw])) {
                $antigenMatrix[$vacRaw] = [
                    'vaccine' => $vacRaw,
                    'infants' => 0,
                    'children' => 0,
                    'hpv' => 0,
                    'pregnant' => 0,
                    'wra' => 0,
                    'adults' => 0,
                    'total' => 0,
                    'wasted' => 0,
                ];
            }
            $antigenMatrix[$vacRaw]['total'] += $count;
            $antigenMatrix[$vacRaw]['wasted'] += $wasted;

            if ($ag === '<1y' || $ag === '0-11m' || $tg === 'infants') {
                $totalInfants += $count;
                $antigenMatrix[$vacRaw]['infants'] += $count;
            } elseif ($ag === '12-59m' || $ag === 'ge_1y' || $ag === '5-9y' || $tg === 'children_1_4' || $tg === 'school_age_5_9') {
                $totalChildren += $count;
                $antigenMatrix[$vacRaw]['children'] += $count;
            }

            if ($ag === '9-14y' || $tg === 'adolescent_girls' || str_contains($vac, 'hpv')) {
                $totalHpv += $count;
                $antigenMatrix[$vacRaw]['hpv'] += $count;
            }

            if ($tg === 'pregnant_women' || str_contains(strtolower($r->notes ?? ''), 'pregnant')) {
                $totalPregnant += $count;
                $antigenMatrix[$vacRaw]['pregnant'] += $count;
            } elseif ($tg === 'non_pregnant_women' || str_contains(strtolower($r->notes ?? ''), 'non-pregnant')) {
                $totalWra += $count;
                $antigenMatrix[$vacRaw]['wra'] += $count;
            } else {
                $antigenMatrix[$vacRaw]['adults'] += $count;
            }

            $sId = $r->outreach_session_id ?: ('LEGACY-' . ($r->administered_at ? Carbon::parse($r->administered_at)->format('Ymd') : ''));
            if (!isset($sessionGroups[$sId])) {
                $sessionGroups[$sId] = [
                    'session_id' => $sId,
                    'date' => $r->administered_at ? Carbon::parse($r->administered_at)->format('Y-m-d') : Carbon::parse($r->created_at)->format('Y-m-d'),
                    'location' => $r->location_settlement ?: 'Community Site',
                    'vaccinator' => $r->administeredBy ? userfullname($r->administeredBy->id) : 'EPI Team',
                    'stock_source' => $sourceKey,
                    'stock_source_label' => $stockSourcesBreakdown[$sourceKey]['label'] ?? 'Government Free EPI',
                    'store_name' => $r->dispensedFromStore ? $r->dispensedFromStore->store_name : null,
                    'cold_chain_carrier' => $r->cold_chain_carrier ?: 'Cold Carrier',
                    'vvm_stage' => $r->vvm_stage ?: 'Stage 1',
                    'notes' => $r->notes,
                    'total_doses' => 0,
                    'total_wasted' => 0,
                    'antigens' => [],
                ];
                if (isset($stockSourcesBreakdown[$sourceKey])) {
                    $stockSourcesBreakdown[$sourceKey]['sessions'][] = $sId;
                }
            }

            $sessionGroups[$sId]['total_doses'] += $count;
            $sessionGroups[$sId]['total_wasted'] += $wasted;
            if ($r->vaccine_name && !in_array($r->vaccine_name, $sessionGroups[$sId]['antigens'])) {
                $sessionGroups[$sId]['antigens'][] = $r->vaccine_name;
            }
        }

        $sessionsList = array_values($sessionGroups);

        return response()->json([
            'success' => true,
            'kpis' => [
                'total_sessions' => count($sessionsList),
                'total_doses' => $totalDoses,
                'total_wasted' => $totalWasted,
                'wastage_rate' => ($totalDoses + $totalWasted > 0) ? round(($totalWasted / ($totalDoses + $totalWasted)) * 100, 1) : 0,
                'total_infants' => $totalInfants,
                'total_children' => $totalChildren,
                'total_hpv' => $totalHpv,
                'total_pregnant' => $totalPregnant,
                'total_wra' => $totalWra,
                'stock_sources' => [
                    'govt_epi' => $stockSourcesBreakdown['govt_epi']['doses'],
                    'hospital_store' => $stockSourcesBreakdown['hospital_store']['doses'],
                    'donor_partner' => $stockSourcesBreakdown['donor_partner']['doses'],
                    'outbreak_reserve' => $stockSourcesBreakdown['outbreak_reserve']['doses'],
                ],
                'vvm_breakdown' => $vvmBreakdown,
            ],
            'sessions' => $sessionsList,
            'antigen_matrix' => array_values($antigenMatrix),
        ]);
    }

    /**
     * Get line-by-line tally breakdown for a single outreach session.
     */
    public function getOutreachSessionDetails($sessionId)
    {
        $records = ImmunizationRecord::where('session_type', 'outreach')
            ->where('outreach_session_id', $sessionId)
            ->with(['administeredBy', 'product', 'dispensedFromStore'])
            ->get();

        return response()->json([
            'success' => true,
            'session_id' => $sessionId,
            'records' => $records->map(function ($r) {
                return [
                    'id' => $r->id,
                    'vaccine_name' => $r->vaccine_name,
                    'dose' => $r->dose,
                    'dose_number' => $r->dose_number,
                    'target_group' => $r->target_group,
                    'age_group' => $r->age_group,
                    'gender' => $r->gender,
                    'headcount' => $r->headcount,
                    'doses_wasted' => $r->doses_wasted ?? 0,
                    'stock_source' => $r->stock_source ?: 'govt_epi',
                    'store_name' => $r->dispensedFromStore ? $r->dispensedFromStore->store_name : null,
                    'cold_chain_carrier' => $r->cold_chain_carrier,
                    'vvm_stage' => $r->vvm_stage,
                    'batch_number' => $r->batch_number,
                    'expiry_date' => $r->expiry_date,
                    'manufacturer' => $r->manufacturer,
                ];
            }),
        ]);
    }

    /**
     * Print official Outreach Immunization Summary Report.
     */
    public function printOutreachReport(Request $request)
    {
        $query = ImmunizationRecord::where('session_type', 'outreach')
            ->whereNull('patient_id')
            ->with(['administeredBy', 'dispensedFromStore']);

        if ($request->filled('from')) {
            $query->where('administered_at', '>=', $request->from . ' 00:00:00');
        }
        if ($request->filled('to')) {
            $query->where('administered_at', '<=', $request->to . ' 23:59:59');
        }
        if ($request->filled('location')) {
            $query->where('location_settlement', 'like', '%' . $request->location . '%');
        }
        if ($request->filled('stock_source') && $request->stock_source !== 'all') {
            $query->where('stock_source', $request->stock_source);
        }

        $records = $query->orderBy('administered_at', 'asc')->get();

        $from = $request->from ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = $request->to ?: Carbon::now()->format('Y-m-d');

        return view('admin.nursing.print_outreach_report', [
            'records' => $records,
            'from' => $from,
            'to' => $to,
            'location' => $request->location,
            'stock_source' => $request->stock_source,
        ]);
    }

    public function getPatientVitalsDt($patientId)
    {
        $query = VitalSign::with(['takenBy'])
            ->where('patient_id', $patientId)
            ->orderBy('created_at', 'desc');

        return \Yajra\DataTables\Facades\DataTables::of($query)
            ->addColumn('info', function ($vital) {
                // Format Date
                $createdAt = \Carbon\Carbon::parse($vital->created_at)->format('h:i a, d M Y');
                $takenByName = $vital->takenBy ? userfullname($vital->takenBy->id) : 'N/A';

                $html = '<div class="card-modern mb-3 vital-card shadow-sm">';

                // Header
                $html .= '<div class="card-header bg-light d-flex justify-content-between align-items-center py-2">';
                $html .= '<div>';
                $html .= '<span class="badge bg-info me-2">Vitals</span>';
                $html .= '<small class="text-muted"><i class="mdi mdi-clock-outline"></i> ' . $createdAt . '</small>';

                $html .= '</div>';
                $html .= '<div>';
                $html .= '<small class="text-muted">Taken By: <span class="fw-bold text-dark">' . htmlspecialchars($takenByName) . '</span></small>';
                $html .= '</div>';
                $html .= '</div>'; // End Header

                // Body
                $html .= '<div class="card-body p-3">';

                // Row 1: Primary Vitals
                $html .= '<div class="row mb-2">';

                // BP - with status indicator
                $bpStatus = $this->getVitalStatus('bp', $vital->blood_pressure);
                $html .= '<div class="col-6 col-md-4 col-lg-2 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-heart-pulse text-danger fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Blood Pressure</small>';
                $html .= '<strong class="' . $bpStatus['class'] . '">' . ($vital->blood_pressure ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">mmHg</span></div>';
                $html .= '</div></div>';

                // Temp - with status indicator
                $tempStatus = $this->getVitalStatus('temp', $vital->temp);
                $html .= '<div class="col-6 col-md-4 col-lg-2 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-thermometer text-warning fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Temperature</small>';
                $html .= '<strong class="' . $tempStatus['class'] . '">' . ($vital->temp ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">°C</span></div>';
                $html .= '</div></div>';

                // Heart Rate - with status indicator
                $hrStatus = $this->getVitalStatus('hr', $vital->heart_rate);
                $html .= '<div class="col-6 col-md-4 col-lg-2 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-heart text-danger fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Heart Rate</small>';
                $html .= '<strong class="' . $hrStatus['class'] . '">' . ($vital->heart_rate ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">bpm</span></div>';
                $html .= '</div></div>';

                // Resp Rate - with status indicator
                $rrStatus = $this->getVitalStatus('rr', $vital->resp_rate);
                $html .= '<div class="col-6 col-md-4 col-lg-2 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-lungs text-primary fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Resp. Rate</small>';
                $html .= '<strong class="' . $rrStatus['class'] . '">' . ($vital->resp_rate ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">bpm</span></div>';
                $html .= '</div></div>';

                // SpO2 - with status indicator
                $spo2Status = $this->getVitalStatus('spo2', $vital->spo2);
                $html .= '<div class="col-6 col-md-4 col-lg-2 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-percent text-info fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">SpO2</small>';
                $html .= '<strong class="' . $spo2Status['class'] . '">' . ($vital->spo2 ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">%</span></div>';
                $html .= '</div></div>';

                // Pain Score - with status indicator
                $painStatus = $this->getVitalStatus('pain', $vital->pain_score);
                $html .= '<div class="col-6 col-md-4 col-lg-2 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-emoticon-sad text-secondary fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Pain Score</small>';
                $html .= '<strong class="' . $painStatus['class'] . '">' . ($vital->pain_score !== null ? $vital->pain_score . '/10' : 'N/A') . '</strong></div>';
                $html .= '</div></div>';

                $html .= '</div>'; // End Row 1

                // Row 2: Measurements
                $html .= '<div class="row">';

                // Weight
                $html .= '<div class="col-6 col-md-3 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-weight text-success fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Weight</small>';
                $html .= '<strong>' . ($vital->weight ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">kg</span></div>';
                $html .= '</div></div>';

                // Height
                $html .= '<div class="col-6 col-md-3 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-human-male-height text-primary fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Height</small>';
                $html .= '<strong>' . ($vital->height ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">cm</span></div>';
                $html .= '</div></div>';

                // BMI
                $bmiClass = $this->getBmiClass($vital->bmi);
                $html .= '<div class="col-6 col-md-3 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-calculator text-secondary fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">BMI</small>';
                $html .= '<strong class="' . $bmiClass . '">' . ($vital->bmi ?? 'N/A') . '</strong></div>';
                $html .= '</div></div>';

                // Blood Sugar
                $sugarStatus = $this->getVitalStatus('sugar', $vital->blood_sugar);
                $html .= '<div class="col-6 col-md-3 mb-2">';
                $html .= '<div class="d-flex align-items-center">';
                $html .= '<div class="me-2"><i class="mdi mdi-water text-info fs-4"></i></div>';
                $html .= '<div><small class="text-muted d-block">Blood Sugar</small>';
                $html .= '<strong class="' . $sugarStatus['class'] . '">' . ($vital->blood_sugar ?? 'N/A') . '</strong>';
                $html .= ' <span class="text-muted small">mg/dL</span></div>';
                $html .= '</div></div>';

                $html .= '</div>'; // End Row 2

                // Dynamic Vitals (Clinic Specific)
                if (!empty($vital->form_data)) {
                    $html .= '<div class="mt-3 pt-2 border-top">';
                    $html .= '<small class="text-primary fw-bold mb-1 d-block"><i class="mdi mdi-information-outline"></i> Clinic Specific Metrics:</small>';
                    $html .= '<div class="row">';
                    foreach ($vital->form_data as $key => $value) {
                        if (!empty($value)) {
                            $label = ucwords(str_replace(['_', '-'], ' ', $key));
                            $html .= '<div class="col-md-4 mb-2">';
                            $html .= '<small class="text-muted d-block">' . htmlspecialchars($label) . '</small>';
                            $html .= '<strong>' . htmlspecialchars($value) . '</strong>';
                            $html .= '</div>';
                        }
                    }
                    $html .= '</div>';
                    $html .= '</div>';
                }

                if (!empty($vital->other_notes)) {
                    $html .= '<div class="mt-2 pt-2 border-top">';
                    $html .= '<small class="text-muted">Notes:</small>';
                    $html .= '<p class="mb-0 text-dark">' . htmlspecialchars($vital->other_notes) . '</p>';
                    $html .= '</div>';
                }

                $html .= '</div>'; // End Body

                // Footer (Actions) - Edit Button Logic
                $canEdit = false;
                if ($vital->created_at) {
                    $createdDate = \Carbon\Carbon::parse($vital->created_at);
                    $editDuration = (int) (appsettings('note_edit_window') ?? appsettings('note_edit_duration') ?? 60);
                    $editDeadline = $createdDate->copy()->addMinutes($editDuration);
                    $canEdit = \Carbon\Carbon::now()->lessThanOrEqualTo($editDeadline);
                }

                // Check if user is creator
                $isCreator = \Auth::id() == $vital->taken_by;

                if ($canEdit && $isCreator) {
                    // Encode vital data for edit modal
                    $vitalData = json_encode([
                        'id' => $vital->id,
                        'blood_pressure' => $vital->blood_pressure,
                        'temp' => $vital->temp,
                        'weight' => $vital->weight,
                        'heart_rate' => $vital->heart_rate,
                        'resp_rate' => $vital->resp_rate,
                        'height' => $vital->height,
                        'bmi' => $vital->bmi,
                        'spo2' => $vital->spo2,
                        'blood_sugar' => $vital->blood_sugar,
                        'pain_score' => $vital->pain_score,
                        'other_notes' => $vital->other_notes,
                    ]);
                    $vitalDataEscaped = htmlspecialchars($vitalData, ENT_QUOTES);

                    $html .= '<div class="card-footer bg-white border-top d-flex justify-content-end py-2">';
                    $html .= "<button class='btn btn-sm btn-outline-primary edit-vital-btn'
                                 onclick='openEditVitalModal(this)'
                                 data-vital='{$vitalDataEscaped}'>";
                    $html .= '<i class="mdi mdi-pencil"></i> Edit Vitals';
                    $html .= '</button>';
                    $html .= '</div>';
                }

                $html .= '</div>'; // End Card

                return $html;
            })
            ->rawColumns(['info'])
            ->make(true);
    }

    /**
     * Get vital status indicator (normal, warning, critical)
     */
    private function getVitalStatus($type, $value)
    {
        if ($value === null || $value === '') {
            return ['status' => 'unknown', 'class' => ''];
        }

        switch ($type) {
            case 'bp':
                if (!str_contains($value, '/')) {
                    return ['status' => 'unknown', 'class' => ''];
                }
                $parts = explode('/', $value);
                $sys = (int)$parts[0];
                $dia = (int)$parts[1];
                if ($sys > 180 || $sys < 80 || $dia > 110 || $dia < 50) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($sys > 140 || $sys < 90 || $dia > 90 || $dia < 60) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            case 'temp':
                $t = (float)$value;
                if ($t < 34 || $t > 39) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($t < 36.1 || $t > 38) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            case 'hr':
                $hr = (int)$value;
                if ($hr < 50 || $hr > 150) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($hr < 60 || $hr > 100) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            case 'rr':
                $rr = (int)$value;
                if ($rr < 8 || $rr > 30) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($rr < 12 || $rr > 20) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            case 'spo2':
                $spo2 = (float)$value;
                if ($spo2 < 90) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($spo2 < 95) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            case 'sugar':
                $sugar = (float)$value;
                if ($sugar < 70 || $sugar > 200) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($sugar < 80 || $sugar > 140) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            case 'pain':
                $pain = (int)$value;
                if ($pain >= 7) {
                    return ['status' => 'critical', 'class' => 'text-danger'];
                } elseif ($pain >= 4) {
                    return ['status' => 'warning', 'class' => 'text-warning'];
                }

                return ['status' => 'normal', 'class' => 'text-success'];

            default:
                return ['status' => 'unknown', 'class' => ''];
        }
    }

    /**
     * Get BMI classification CSS class
     */
    private function getBmiClass($bmi)
    {
        if ($bmi === null) {
            return '';
        }
        $bmi = (float)$bmi;
        if ($bmi < 18.5) {
            return 'text-warning'; // Underweight
        } elseif ($bmi < 25) {
            return 'text-success'; // Normal
        } elseif ($bmi < 30) {
            return 'text-warning'; // Overweight
        }

        return 'text-danger'; // Obese
    }

    public function getVitalsQueue(Request $request)
    {
        $query = DoctorQueue::with(['patient.user', 'patient.hmo', 'doctor.user', 'clinic'])
            ->whereIn('status', [QueueStatus::WAITING, QueueStatus::VITALS_PENDING, QueueStatus::READY, QueueStatus::IN_CONSULTATION])
            ->whereDate('created_at', Carbon::today())
            ->orderByRaw("FIELD(IFNULL(priority,'routine'), 'emergency', 'urgent', 'routine') ASC")
            ->orderBy('created_at', 'asc');

        // Clinic filter
        if ($request->has('clinic_id') && $request->clinic_id && $request->clinic_id !== 'all') {
            $query->where('clinic_id', $request->clinic_id);
        }

        $items = $query->get();

        $results = $items->map(function ($queue) {
            $patient = $queue->patient;
            $waitMinutes = Carbon::parse($queue->created_at)->diffInMinutes(Carbon::now());

            return [
                'id' => $queue->id,
                'patient_id' => $patient ? $patient->id : 0,
                'patient_name' => $patient ? userfullname($patient->user_id) : 'Unknown',
                'file_no' => $patient ? ($patient->file_no ?? 'N/A') : 'N/A',
                'age' => $patient ? $this->calculateAge($patient->dob) : 'N/A',
                'gender' => $patient ? ($patient->gender ?? 'N/A') : 'N/A',
                'hmo' => $patient && $patient->hmo ? $patient->hmo->name : null,
                'doctor' => $queue->doctor ? userfullname($queue->doctor->user_id) : 'N/A',
                'clinic' => $queue->clinic ? $queue->clinic->name : 'N/A',
                'clinic_id' => $queue->clinic_id,
                'priority' => $queue->priority ?? 'routine',
                'source' => $queue->source ?? 'walk_in',
                'triage_note' => $queue->triage_note,
                'queued_at' => Carbon::parse($queue->created_at)->format('h:i A'),
                'wait_minutes' => $waitMinutes,
                'wait_display' => $waitMinutes < 60 ? $waitMinutes . 'min' : floor($waitMinutes / 60) . 'h ' . ($waitMinutes % 60) . 'm',
                'wait_level' => $waitMinutes > 45 ? 'critical' : ($waitMinutes > 25 ? 'warning' : 'normal'),
            ];
        });

        return response()->json($results);
    }

    /**
     * Get patients currently in consultation — with timer data for mini-timers.
     */
    public function getConsultingQueue(Request $request)
    {
        $query = DoctorQueue::with(['patient.user', 'patient.hmo', 'doctor.user', 'clinic'])
            ->where('status', QueueStatus::IN_CONSULTATION)
            ->whereDate('created_at', Carbon::today())
            ->orderBy('consultation_started_at', 'asc');

        // Clinic filter
        if ($request->has('clinic_id') && $request->clinic_id && $request->clinic_id !== 'all') {
            $query->where('clinic_id', $request->clinic_id);
        }

        $items = $query->get();

        $results = $items->map(function ($queue) {
            $patient = $queue->patient;

            return [
                'id' => $queue->id,
                'patient_id' => $patient ? $patient->id : 0,
                'patient_name' => $patient ? userfullname($patient->user_id) : 'Unknown',
                'file_no' => $patient ? ($patient->file_no ?? 'N/A') : 'N/A',
                'age' => $patient ? $this->calculateAge($patient->dob) : 'N/A',
                'gender' => $patient ? ($patient->gender ?? 'N/A') : 'N/A',
                'hmo' => $patient && $patient->hmo ? $patient->hmo->name : null,
                'doctor' => $queue->doctor ? userfullname($queue->doctor->user_id) : 'N/A',
                'clinic' => $queue->clinic ? $queue->clinic->name : 'N/A',
                'clinic_id' => $queue->clinic_id,
                'priority' => $queue->priority ?? 'routine',
                'source' => $queue->source ?? 'walk_in',
                'consultation_started_at' => $queue->consultation_started_at,
                'is_paused' => (bool) $queue->is_paused,
                'consultation_paused_seconds' => (int) ($queue->consultation_paused_seconds ?? 0),
                'last_paused_at' => $queue->last_paused_at,
            ];
        });

        return response()->json($results);
    }

    public function getBedRequestsQueue(Request $request)
    {
        $query = AdmissionRequest::with(['patient.user', 'doctor', 'encounter'])
            ->whereNull('bed_id')
            ->where('discharged', 0)
            ->orderBy('created_at', 'desc');

        return \Yajra\DataTables\Facades\DataTables::of($query)
            ->addColumn('admission_id', function ($admission) {
                return $admission->id;
            })
            ->addColumn('patient_id', function ($admission) {
                return $admission->patient ? $admission->patient->id : 0;
            })
            ->addColumn('patient_name', function ($admission) {
                if ($admission->patient && $admission->patient->user) {
                    return $admission->patient->user->name ?? 'Unknown';
                }

                return 'Unknown';
            })
            ->addColumn('name', function ($admission) {
                // Alias for patient_name for card display
                if ($admission->patient && $admission->patient->user) {
                    return $admission->patient->user->name ?? 'Unknown';
                }

                return 'Unknown';
            })
            ->addColumn('file_no', function ($admission) {
                return $admission->patient ? $admission->patient->file_no : 'N/A';
            })
            ->addColumn('requested_ward', function ($admission) {
                // Check if there's a preferred ward stored or get from admission reason
                return $admission->admission_reason ?? 'Any ward';
            })
            ->addColumn('priority', function ($admission) {
                return strtoupper($admission->priority ?? 'routine');
            })
            ->addColumn('reason', function ($admission) {
                return $admission->note ?? '';
            })
            ->addColumn('status', function ($admission) {
                return $admission->admission_status ?? 'pending';
            })
            ->addColumn('info', function ($admission) {
                $patient = $admission->patient;
                $patientId = $patient ? $patient->id : 0;
                $patientName = ($patient && $patient->user) ? $patient->user->name : 'Unknown';
                $fileNo = $patient ? $patient->file_no : 'N/A';
                $doctorName = $admission->doctor ? $admission->doctor->name : 'N/A';
                $time = $admission->created_at->format('d M h:i A');
                $priority = strtoupper($admission->priority ?? 'routine');
                $priorityClass = $admission->priority === 'urgent' || $admission->priority === 'emergency' ? 'bg-danger' : 'bg-info';

                $html = '<div class="card-modern mb-2 queue-card shadow-sm">';
                $html .= '<div class="card-body p-3 d-flex justify-content-between align-items-center">';
                $html .= '<div>';
                $html .= '<h6 class="mb-1 text-danger fw-bold">' . htmlspecialchars($patientName) . '</h6>';
                $html .= '<small class="text-muted"><i class="mdi mdi-file-document"></i> ' . htmlspecialchars($fileNo) . '</small> | ';
                $html .= '<small class="text-muted"><i class="mdi mdi-doctor"></i> ' . htmlspecialchars($doctorName) . '</small>';
                $html .= '</div>';
                $html .= '<div>';
                $html .= '<span class="badge ' . $priorityClass . ' me-2">' . $priority . '</span>';
                if ($admission->treatment_plan_id && $admission->treatmentPlan && $admission->treatmentPlan->isAccessibleBy(Auth::user(), 'nursing')) {
                    $html .= "<a href='#' class='tp-view-link badge me-2' style='background-color: #e0f2f1; color: #00796b; border: 1px solid #00897b; text-decoration: none;' data-plan-id='{$admission->treatment_plan_id}' onclick='ClinicalOrdersKit.viewTreatmentPlan({$admission->treatment_plan_id}); return false;'><i class='fa fa-clipboard-list'></i> " . htmlspecialchars($admission->treatment_plan_name) . "</a>";
                }
                $html .= '<small class="text-muted">' . $time . '</small>';
                $html .= '<button class="btn btn-sm btn-outline-danger ms-3" onclick="loadPatient(' . $patientId . ')">Open</button>';
                $html .= '</div>';
                $html .= '</div></div>';

                return $html;
            })
            ->rawColumns(['info'])
            ->make(true);
    }

    /**
     * Update a vital sign record (with time-based edit restriction).
     */
    public function updateVital(Request $request, $vitalId)
    {
        $vital = VitalSign::findOrFail($vitalId);

        // Check if user is the creator
        if (\Auth::id() != $vital->taken_by) {
            return response()->json([
                'success' => false,
                'message' => 'You can only edit vitals that you recorded.',
            ], 403);
        }

        // Check edit time window
        $editDuration = (int) (appsettings('note_edit_window') ?? appsettings('note_edit_duration') ?? 60);
        $editDeadline = \Carbon\Carbon::parse($vital->created_at)->addMinutes($editDuration);

        if (\Carbon\Carbon::now()->greaterThan($editDeadline)) {
            return response()->json([
                'success' => false,
                'message' => 'The edit window has expired. Vitals can only be edited within ' . $editDuration . ' minutes of recording.',
            ], 403);
        }

        // Validate and update
        $validated = $request->validate([
            'blood_pressure' => 'nullable|string|max:50',
            'temp' => 'nullable|numeric',
            'weight' => 'nullable|numeric',
            'heart_rate' => 'nullable|numeric',
            'resp_rate' => 'nullable|numeric',
            'height' => 'nullable|numeric',
            'bmi' => 'nullable|numeric',
            'spo2' => 'nullable|numeric',
            'blood_sugar' => 'nullable|numeric',
            'other_notes' => 'nullable|string',
        ]);

        $vital->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Vitals updated successfully.',
        ]);
    }

    // ==========================================
    // WARD DASHBOARD METHODS
    // ==========================================

    /**
     * Get ward dashboard statistics
     */
    public function getWardDashboardStats()
    {
        $totalBeds = Bed::count();
        $occupiedBeds = Bed::whereHas('currentAdmission', function ($q) {
            $q->where('discharged', 0);
        })->count();
        $availableBeds = Bed::where(function ($q) {
            $q->where('bed_status', 'available')
              ->orWhereNull('bed_status');
        })->whereDoesntHave('currentAdmission', function ($q) {
            $q->where('discharged', 0);
        })->count();

        $pendingAdmissions = AdmissionRequest::whereNull('bed_id')
            ->where('discharged', 0)
            ->count();

        return response()->json([
            'total_beds' => $totalBeds,
            'occupied_beds' => $occupiedBeds,
            'available_beds' => $availableBeds,
            'pending_admissions' => $pendingAdmissions,
        ]);
    }

    /**
     * Get all wards with their beds
     */
    public function getWardDashboardWards()
    {
        // Check if Ward model exists, if not fall back to grouping beds by ward column
        if (class_exists('\\App\\Models\\Ward')) {
            $wards = \App\Models\Ward::with(['beds' => function ($q) {
                $q->select('id', 'name', 'ward_id', 'bed_status')
                  ->with(['currentAdmission.patient.user']);
            }])->get();

            return response()->json($wards->map(function ($ward) {
                return [
                    'id' => $ward->id,
                    'name' => $ward->name,
                    'type' => $ward->type ?? 'general',
                    'capacity' => $ward->capacity ?? $ward->beds->count(),
                    'occupied_beds' => $ward->beds->filter(function ($bed) {
                        return $bed->currentAdmission && !$bed->currentAdmission->discharged;
                    })->count(),
                    'available_beds' => $ward->beds->filter(function ($bed) {
                        return (!$bed->currentAdmission || $bed->currentAdmission->discharged)
                               && ($bed->bed_status === 'available' || $bed->bed_status === null);
                    })->count(),
                    'beds' => $ward->beds->map(function ($bed) {
                        $status = 'available';
                        $currentPatient = null;

                        if ($bed->currentAdmission && !$bed->currentAdmission->discharged) {
                            $status = 'occupied';
                            $currentPatient = $bed->currentAdmission->patient
                                ? userfullname($bed->currentAdmission->patient->user_id)
                                : 'Unknown';
                        } elseif ($bed->bed_status === 'maintenance') {
                            $status = 'maintenance';
                        } elseif ($bed->bed_status === 'reserved') {
                            $status = 'reserved';
                        }

                        return [
                            'id' => $bed->id,
                            'name' => $bed->name,
                            'status' => $status,
                            'current_patient' => $currentPatient,
                        ];
                    }),
                ];
            }));
        }

        // Fallback: Group beds by ward text column
        $beds = Bed::with(['currentAdmission.patient.user'])->get();
        $wardGroups = $beds->groupBy('ward');

        return response()->json($wardGroups->map(function ($beds, $wardName) {
            return [
                'id' => md5($wardName),
                'name' => $wardName ?: 'Unassigned',
                'type' => 'general',
                'capacity' => $beds->count(),
                'occupied_beds' => $beds->filter(function ($bed) {
                    return $bed->currentAdmission && !$bed->currentAdmission->discharged;
                })->count(),
                'available_beds' => $beds->filter(function ($bed) {
                    return !$bed->currentAdmission || $bed->currentAdmission->discharged;
                })->count(),
                'beds' => $beds->map(function ($bed) {
                    $status = 'available';
                    $currentPatient = null;

                    if ($bed->currentAdmission && !$bed->currentAdmission->discharged) {
                        $status = 'occupied';
                        $currentPatient = $bed->currentAdmission->patient
                            ? userfullname($bed->currentAdmission->patient->user_id)
                            : 'Unknown';
                    }

                    return [
                        'id' => $bed->id,
                        'name' => $bed->name,
                        'status' => $status,
                        'current_patient' => $currentPatient,
                    ];
                }),
            ];
        })->values());
    }

    /**
     * Get admission queue (patients awaiting bed assignment)
     */
    public function getAdmissionQueue()
    {
        $queue = AdmissionRequest::with(['patient.user', 'doctor'])
            ->whereNull('bed_id')
            ->where('discharged', 0)
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json($queue->map(function ($admission) {
            return [
                'id' => $admission->id,
                'patient_name' => userfullname($admission->patient->user_id ?? 0),
                'file_no' => $admission->patient->file_no ?? 'N/A',
                'doctor_name' => $admission->doctor ? $admission->doctor->name : 'N/A',
                'requested_at' => $admission->created_at->format('M d, Y H:i'),
                'admission_status' => $admission->admission_status ?? 'pending_checklist',
            ];
        }));
    }

    /**
     * Get discharge queue (patients with discharge requested)
     */
    public function getDischargeQueue()
    {
        $queue = AdmissionRequest::with(['patient.user', 'patient.hmo', 'bed', 'doctor'])
            ->where('discharged', 0)
            ->where(function ($q) {
                $q->where('admission_status', 'discharge_requested')
                  ->orWhere('admission_status', 'discharge_checklist');
            })
            ->orderBy('updated_at', 'asc')
            ->get();

        return response()->json($queue->map(function ($admission) {
            $daysAdmitted = $admission->bed_assign_date
                ? Carbon::parse($admission->bed_assign_date)->diffInDays(Carbon::now())
                : 0;

            // Check for unpaid bills
            $unpaidBills = ProductOrServiceRequest::where('user_id', $admission->patient->user_id ?? 0)
                ->whereNull('payment_id')
            ->where('is_bundle_item', false)
                ->count();

            $waitMinutes = Carbon::parse($admission->updated_at)->diffInMinutes(Carbon::now());

            return [
                'id' => $admission->id,
                'admission_id' => $admission->id,
                'patient_id' => $admission->patient_id,
                'patient_name' => userfullname($admission->patient->user_id ?? 0),
                'file_no' => $admission->patient->file_no ?? 'N/A',
                'bed_name' => $admission->bed ? ($admission->bed->ward . ' - ' . $admission->bed->name) : 'No bed assigned',
                'ward' => $admission->bed ? ($admission->bed->ward ?? 'N/A') : 'N/A',
                'doctor' => $admission->doctor ? userfullname($admission->doctor->id) : 'N/A',
                'days_admitted' => $daysAdmitted,
                'discharge_reason' => $admission->discharge_reason ?? 'Not specified',
                'discharge_note' => $admission->discharge_note ?? '',
                'discharge_requested_at' => $admission->updated_at->format('M d, Y H:i'),
                'wait_display' => $waitMinutes < 60
                    ? $waitMinutes . 'min ago'
                    : floor($waitMinutes / 60) . 'h ' . ($waitMinutes % 60) . 'm ago',
                'admission_status' => $admission->admission_status,
                'unpaid_bills' => $unpaidBills,
                'hmo' => $admission->patient->hmo ? $admission->patient->hmo->name : null,
            ];
        }));
    }

    /**
     * Get available beds for assignment
     */
    public function getAvailableBeds(Request $request)
    {
        $query = Bed::with(['wardRelation', 'service.price'])
            ->whereDoesntHave('currentAdmission', function ($q) {
                $q->where('discharged', 0);
            })->where(function ($q) {
                $q->where('bed_status', 'available')
                    ->orWhereNull('bed_status');
            });

        if ($request->has('ward_id') && $request->ward_id) {
            $query->where('ward_id', $request->ward_id);
        }

        $beds = $query->orderBy('ward')->orderBy('name')->get();

        return response()->json($beds->map(function ($bed) {
            return [
                'id' => $bed->id,
                'name' => $bed->name,
                'ward_id' => $bed->ward_id,
                'ward_name' => $bed->wardRelation?->name ?? ($bed->ward ?? 'Unassigned'),
                'unit' => $bed->unit,
                'price' => round($bed->getBillingPrice(), 2),
            ];
        }));
    }

    /**
     * Admit a patient directly from Nursing/Maternity header with optional checklist auto-completion
     * and immediate ward bed assignment in a single transaction.
     */
    public function admitPatient(Request $request)
    {
        $user = Auth::user();
        if ($user && !$user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'DOCTOR']) && !(bool) (appsettings('nurse_can_admit') ?? true)) {
            return response()->json([
                'success' => false,
                'message' => 'Nurses and midwives are not permitted to initiate admissions in Hospital Configuration.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'patient_id' => 'required|exists:patients,id',
            'admission_reason' => 'required|string|max:255',
            'note' => 'nullable|string|max:2000',
            'priority' => 'nullable|in:routine,urgent,emergency',
            'preferred_ward_id' => 'nullable|exists:wards,id',
            'bed_id' => 'nullable|exists:beds,id',
            'complete_checklist' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $patient = Patient::findOrFail((int) $request->input('patient_id'));
        $existing = AdmissionRequest::where('patient_id', $patient->id)->where('discharged', 0)->first();
        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => 'Patient already has an active admission request.',
                'admission' => $patient->activeAdmissionSummary(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $bed = $request->filled('bed_id') ? Bed::findOrFail((int) $request->input('bed_id')) : null;
            if ($bed) {
                $occupied = AdmissionRequest::where('bed_id', $bed->id)->where('discharged', 0)->exists()
                    || ($bed->occupant_id && (int) $bed->occupant_id !== (int) $patient->id);
                if ($occupied) {
                    DB::rollBack();

                    return response()->json(['success' => false, 'message' => 'Selected bed is already occupied.'], 422);
                }
            }

            $admission = AdmissionRequest::create([
                'patient_id' => $patient->id,
                'doctor_id' => Auth::id(),
                'admission_reason' => $request->input('admission_reason'),
                'note' => $request->input('note') ?: $request->input('admission_reason'),
                'priority' => $request->input('priority', 'routine'),
                'preferred_ward_id' => $bed?->ward_id ?? $request->input('preferred_ward_id'),
                'status' => 1,
                'discharged' => 0,
                'admission_status' => $bed ? 'admitted' : ($request->boolean('complete_checklist') ? 'checklist_complete' : 'pending_checklist'),
            ]);

            if (class_exists('\\App\\Models\\AdmissionChecklist')) {
                $template = \App\Models\ChecklistTemplate::where('type', 'admission')->where('is_active', true)->first();
                $checklist = $template
                    ? \App\Models\AdmissionChecklist::createFromTemplate($admission->id, $template)
                    : \App\Models\AdmissionChecklist::create(['admission_request_id' => $admission->id, 'created_by' => Auth::id()]);

                if ($request->boolean('complete_checklist') && class_exists('\\App\\Models\\AdmissionChecklistItem')) {
                    \App\Models\AdmissionChecklistItem::where('admission_checklist_id', $checklist->id)
                        ->where('is_completed', 0)
                        ->update(['is_completed' => 1, 'completed_by' => Auth::id(), 'completed_at' => now()]);
                }
            }

            if ($bed) {
                $bed->assignPatient($patient->id);
                $bed->refresh();
                $admission->update([
                    'bed_id' => $bed->id,
                    'service_id' => $bed->service_id,
                    'bed_assign_date' => now(),
                    'bed_assigned_by' => Auth::id(),
                    'admission_status' => 'admitted',
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $bed ? 'Patient admitted and assigned to ' . ($bed->name ?? 'bed') . '.' : 'Admission created and queued for bed assignment.',
                'admission' => $patient->activeAdmissionSummary(),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => 'Could not admit patient: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Pre-flight clearance & checklist snapshot before releasing a bed / completing discharge.
     */
    public function getDischargePreview($admissionId)
    {
        $admission = AdmissionRequest::with(['bed.wardRelation', 'patient.user', 'patient.hmo'])
            ->findOrFail($admissionId);

        $serviceId = $admission->service_id ?: $admission->bed?->service_id;
        $sinceDate = $admission->bed_assign_date ?? $admission->created_at;
        $unpaidBedBills = collect();
        $invalidHmoCount = 0;

        if ($admission->bed_id && $serviceId && $sinceDate && $admission->patient?->user) {
            $bedQuery = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
                ->where('is_bundle_item', false)
                ->where(function ($q) use ($admission, $serviceId) {
                    $q->where('admission_request_id', $admission->id)->where('service_id', $serviceId)
                        ->orWhere('service_id', $serviceId);
                })
                ->whereDate(DB::raw('COALESCE(order_date, created_at)'), '>=', Carbon::parse($sinceDate)->toDateString());

            $unpaidBedBills = (clone $bedQuery)->whereNull('payment_id')->get();
            $invalidHmoCount = (clone $bedQuery)
                ->where(fn ($q) => $q->where('validation_status', 'pending')->orWhere('validation_status', 'rejected'))
                ->where('claims_amount', '>', 0)
                ->count();
        }

        $totalUnpaidAll = 0.0;
        $totalUnpaidCount = 0;
        if ($admission->patient?->user && $sinceDate) {
            $unpaidItems = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
                ->where('is_bundle_item', false)
                ->whereNull('payment_id')
                ->where(function ($q) use ($admission, $sinceDate) {
                    $q->where('admission_request_id', $admission->id)
                        ->orWhereRaw('COALESCE(order_date, created_at) >= ?', [Carbon::parse($sinceDate)->startOfDay()]);
                })
                ->get();
            $totalUnpaidCount = $unpaidItems->count();
            $totalUnpaidAll = $unpaidItems->sum(fn ($b) => $b->effectivePayable());
        }

        $unpaidBedAmount = $unpaidBedBills->sum(fn ($b) => $b->effectivePayable());
        $unpaidBedCount = $unpaidBedBills->count();
        $unpaidOtherCount = max(0, $totalUnpaidCount - $unpaidBedCount);
        $blockReasons = [];
        if ($unpaidBedCount > 0) {
            $blockReasons[] = "{$unpaidBedCount} unpaid bed bill(s) totaling " . number_format($unpaidBedAmount, 2) . ' pending — sign off to release bed before settlement.';
        }
        if ($invalidHmoCount > 0) {
            $blockReasons[] = "{$invalidHmoCount} bed HMO claim(s) pending or rejected validation — sign off to release bed anyway.";
        }

        $checklistData = $this->getDischargeChecklist($admissionId)->getData(true);
        $user = Auth::user();
        $canNurseInitiate = ($user && $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'DOCTOR']))
            || (bool) (appsettings('nurse_can_discharge') ?? true)
            || in_array($admission->admission_status, ['discharge_requested', 'discharge_checklist'], true);
        $requiresSignoff = $unpaidBedCount > 0 || $invalidHmoCount > 0 || $totalUnpaidAll > 0 || $totalUnpaidCount > 0;

        return response()->json([
            'success' => true,
            'admission' => [
                'id' => $admission->id,
                'patient_id' => $admission->patient_id,
                'patient_name' => $admission->patient ? userfullname($admission->patient->user_id) : 'Patient',
                'file_no' => $admission->patient?->file_no ?? 'N/A',
                'ward_name' => $admission->bed?->wardRelation?->name ?? ($admission->bed?->ward ?? 'Ward'),
                'bed_name' => $admission->bed?->name ?? 'Unassigned',
                'admitted_at' => $admission->bed_assign_date ? $admission->bed_assign_date->format('d M Y, h:i A') : 'N/A',
                'days_admitted' => $admission->bed_assign_date ? max(1, Carbon::parse($admission->bed_assign_date)->startOfDay()->diffInDays(Carbon::today()) + 1) : 1,
                'daily_rate' => $admission->bed ? round($admission->bed->getBillingPrice(), 2) : 0.0,
                'admission_status' => $admission->admission_status,
                'discharge_reason' => $admission->discharge_reason,
                'discharge_note' => $admission->discharge_note,
                'followup_instructions' => $admission->followup_instructions,
            ],
            'clearance' => [
                'unpaid_bed_bills_count' => $unpaidBedCount,
                'unpaid_bed_bills_amount' => round($unpaidBedAmount, 2),
                'invalid_hmo_bills_count' => $invalidHmoCount,
                'unpaid_other_bills_count' => $unpaidOtherCount,
                'total_unpaid_count' => $totalUnpaidCount,
                'total_unpaid_amount' => round($totalUnpaidAll, 2),
                'can_release_bed' => $unpaidBedCount === 0 && $invalidHmoCount === 0 && $canNurseInitiate,
                'can_release_with_signoff' => $canNurseInitiate,
                'requires_pending_bill_signoff' => $requiresSignoff,
                'can_nurse_discharge' => $canNurseInitiate,
                'block_reasons' => $blockReasons,
            ],
            'checklist' => $checklistData,
        ]);
    }

    /**
     * Get bed details
     */
    public function getBedDetails($bedId)
    {
        $bed = Bed::with(['currentAdmission.patient.user'])->findOrFail($bedId);

        $currentPatient = null;
        $admittedDate = null;

        if ($bed->currentAdmission && !$bed->currentAdmission->discharged) {
            $currentPatient = [
                'name' => userfullname($bed->currentAdmission->patient->user_id ?? 0),
                'file_no' => $bed->currentAdmission->patient->file_no ?? 'N/A',
            ];
            $admittedDate = $bed->currentAdmission->created_at->format('M d, Y H:i');
        }

        return response()->json([
            'id' => $bed->id,
            'name' => $bed->name,
            'ward_name' => $bed->ward ?? 'Unassigned',
            'current_patient' => $currentPatient,
            'admitted_date' => $admittedDate,
        ]);
    }

    /**
     * Set bed to maintenance status
     */
    public function setBedMaintenance($bedId)
    {
        $bed = Bed::findOrFail($bedId);

        // Check if bed is occupied
        if ($bed->currentAdmission && !$bed->currentAdmission->discharged) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot set occupied bed to maintenance',
            ], 400);
        }

        $bed->bed_status = 'maintenance';
        $bed->save();

        return response()->json(['success' => true]);
    }

    /**
     * Set bed to available status
     */
    public function setBedAvailable($bedId)
    {
        $bed = Bed::findOrFail($bedId);
        $bed->bed_status = 'available';
        $bed->save();

        return response()->json(['success' => true]);
    }

    /**
     * Get full admission details for modal display
     */
    public function getAdmissionDetails($admissionId)
    {
        $admission = AdmissionRequest::with(['patient.user', 'bed', 'encounter.doctor'])
            ->findOrFail($admissionId);

        // Get requesting doctor info
        $requestingDoctor = $admission->doctor_id ? userfullname($admission->doctor_id) : 'N/A';

        // Get patient vitals (most recent)
        $latestVitals = VitalSign::where('patient_id', $admission->patient_id)
            ->orderBy('created_at', 'desc')
            ->first();

        // Get patient allergies
        $allergies = [];
        if ($admission->patient) {
            $allergies = [
                'drug' => $admission->patient->drug_allergies ?? 'None documented',
                'food' => $admission->patient->food_allergies ?? 'None documented',
                'other' => $admission->patient->other_allergies ?? 'None documented',
            ];
        }

        // Get active medications (scheduled but not yet fully administered)
        $activeMedications = [];
        if (class_exists('\\App\\Models\\MedicationSchedule')) {
            try {
                $activeMedications = MedicationSchedule::where('patient_id', $admission->patient_id)
                    ->whereNull('deleted_at')
                    ->with('productOrServiceRequest.product')
                    ->get()
                    ->map(function ($med) {
                        $product = $med->productOrServiceRequest->product ?? null;

                        return [
                            'name' => $product->name ?? 'Unknown',
                            'dosage' => $med->dose ?? $med->productOrServiceRequest->dosage ?? '',
                            'frequency' => $med->productOrServiceRequest->frequency ?? '',
                            'route' => $med->route ?? $med->productOrServiceRequest->route ?? '',
                        ];
                    })
                    ->unique('name')
                    ->values();
            } catch (\Exception $e) {
                // If there's any issue, just return empty
                $activeMedications = [];
            }
        }

        // Get diagnosis from encounter
        $diagnosis = [];
        if ($admission->encounter) {
            $diagnosis = [
                'primary' => $admission->encounter->diagnosis ?? null,
                'secondary' => $admission->encounter->secondary_diagnosis ?? null,
                'clinical_notes' => $admission->encounter->clinical_notes ?? null,
            ];
        }

        return response()->json([
            'success' => true,
            'admission' => [
                'id' => $admission->id,
                'patient_id' => $admission->patient_id,
                'patient_name' => userfullname($admission->patient->user_id ?? 0),
                'file_no' => $admission->patient->file_no ?? 'N/A',
                'gender' => $admission->patient->gender ?? 'N/A',
                'age' => $admission->patient->dob ? \Carbon\Carbon::parse($admission->patient->dob)->age . ' years' : 'N/A',
                'phone' => $admission->patient->user->phone ?? $admission->patient->phone ?? 'N/A',
                'blood_group' => $admission->patient->blood_group ?? 'Not recorded',

                // Admission details
                'admission_reason' => $admission->admission_reason ?? 'Not specified',
                'admission_notes' => $admission->note ?? 'No notes provided',
                'priority' => ucfirst($admission->priority ?? 'routine'),
                'admission_status' => $admission->admission_status ?? 'pending_checklist',
                'requested_at' => $admission->created_at ? $admission->created_at->format('M d, Y h:i A') : 'N/A',
                'requesting_doctor' => $requestingDoctor,

                // Bed info
                'bed_id' => $admission->bed_id,
                'bed_name' => $admission->bed ? $admission->bed->name : null,
                'ward_name' => $admission->bed ? $admission->bed->ward : null,
                'bed_assigned_at' => $admission->bed_assign_date ? $admission->bed_assign_date->format('M d, Y h:i A') : null,

                // Discharge info (if applicable)
                'discharge_reason' => $admission->discharge_reason,
                'discharge_note' => $admission->discharge_note,
                'followup_instructions' => $admission->followup_instructions,
                'discharge_requested_at' => $admission->admission_status === 'discharge_requested'
                    ? $admission->updated_at->format('M d, Y h:i A') : null,

                // Clinical info
                'diagnosis' => $diagnosis,
                'allergies' => $allergies,
                'latest_vitals' => $latestVitals ? [
                    'temperature' => $latestVitals->temperature,
                    'pulse' => $latestVitals->pulse,
                    'blood_pressure' => $latestVitals->systolic && $latestVitals->diastolic
                        ? $latestVitals->systolic . '/' . $latestVitals->diastolic : null,
                    'respiratory_rate' => $latestVitals->respiratory_rate,
                    'spo2' => $latestVitals->spo2,
                    'recorded_at' => $latestVitals->created_at->format('M d, Y h:i A'),
                ] : null,
                'active_medications' => $activeMedications,

                // HMO info
                'payment_type' => $admission->patient->payment_type ?? 'Cash',
                'hmo_name' => $admission->patient->hmo->scheme->name ?? null,
                'hmo_id' => $admission->patient->hmo_id ?? null,
            ],
        ]);
    }

    /**
     * Get admission checklist for a patient
     */
    public function getAdmissionChecklist($admissionId)
    {
        $admission = AdmissionRequest::findOrFail($admissionId);

        // Check if checklist exists, create if not
        if (class_exists('\\App\\Models\\AdmissionChecklist')) {
            $checklist = \App\Models\AdmissionChecklist::where('admission_request_id', $admissionId)->first();

            if (!$checklist) {
                // Create from template
                $template = \App\Models\ChecklistTemplate::where('type', 'admission')
                    ->where('is_active', true)
                    ->first();

                if ($template) {
                    $checklist = \App\Models\AdmissionChecklist::createFromTemplate($admissionId, $template);
                } else {
                    // Create default checklist
                    $checklist = \App\Models\AdmissionChecklist::create([
                        'admission_request_id' => $admissionId,
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            $items = \App\Models\AdmissionChecklistItem::where('admission_checklist_id', $checklist->id)->get();
            $completedCount = $items->filter(function ($item) {
                return $item->is_completed;
            })->count();
            $totalCount = $items->count();
            $progress = $totalCount > 0 ? round(($completedCount / $totalCount) * 100) : 100;

            return response()->json([
                'id' => $checklist->id,
                'progress' => $progress,
                'all_complete' => $progress >= 100,
                'items' => $items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->item_text,
                        'description' => $item->comment,
                        'completed' => (bool) $item->is_completed,
                        'waived' => false, // Waiver is at checklist level, not item level
                        'waived_by' => null,
                        'waived_reason' => null,
                        'is_required' => (bool) $item->is_required,
                        'is_waivable' => !$item->is_required, // Only non-required items can be skipped
                    ];
                }),
            ]);
        }

        // Fallback: Return empty checklist structure
        return response()->json([
            'id' => 0,
            'progress' => 100,
            'all_complete' => true,
            'items' => [],
        ]);
    }

    /**
     * Complete an admission checklist item
     */
    public function completeAdmissionChecklistItem(Request $request, $itemId)
    {
        if (!class_exists('\\App\\Models\\AdmissionChecklistItem')) {
            return response()->json(['success' => true, 'progress' => 100]);
        }

        $item = \App\Models\AdmissionChecklistItem::findOrFail($itemId);
        $item->is_completed = ($request->completed ?? true) ? 1 : 0;
        $item->completed_by = Auth::id();
        $item->completed_at = now();
        if ($request->has('comment')) {
            $item->comment = $request->comment;
        }
        $item->save();

        // Calculate progress
        $checklist = $item->checklist;
        $items = \App\Models\AdmissionChecklistItem::where('admission_checklist_id', $checklist->id)->get();
        $completedCount = $items->filter(fn ($i) => $i->is_completed)->count();
        $progress = $items->count() > 0 ? round(($completedCount / $items->count()) * 100) : 100;

        return response()->json([
            'success' => true,
            'progress' => $progress,
        ]);
    }

    /**
     * Waive an admission checklist item (marks as complete with waiver reason as comment)
     */
    public function waiveAdmissionChecklistItem(Request $request, $itemId)
    {
        if (!class_exists('\\App\\Models\\AdmissionChecklistItem')) {
            return response()->json(['success' => true, 'progress' => 100]);
        }

        $item = \App\Models\AdmissionChecklistItem::findOrFail($itemId);

        // Mark as completed with waiver reason in comment
        $item->is_completed = 1;
        $item->completed_by = Auth::id();
        $item->completed_at = now();
        $item->comment = 'WAIVED: ' . ($request->reason ?? 'No reason provided');
        $item->save();

        // Calculate progress
        $checklist = $item->checklist;
        $items = \App\Models\AdmissionChecklistItem::where('admission_checklist_id', $checklist->id)->get();
        $completedCount = $items->filter(fn ($i) => $i->is_completed)->count();
        $progress = $items->count() > 0 ? round(($completedCount / $items->count()) * 100) : 100;

        return response()->json([
            'success' => true,
            'progress' => $progress,
        ]);
    }

    /**
     * Transfer an emergency patient from current bed/ward to a new ward bed
     */
    public function transferWard(Request $request, $admissionId)
    {
        $request->validate([
            'bed_id' => 'required|exists:beds,id',
        ]);

        $admission = AdmissionRequest::findOrFail($admissionId);
        $newBed = Bed::findOrFail($request->bed_id);

        // Verify new bed is available
        $occupiedCheck = AdmissionRequest::where('bed_id', $newBed->id)
            ->where('discharged', 0)
            ->first();

        if ($occupiedCheck) {
            return response()->json([
                'success' => false,
                'message' => 'Target bed is already occupied.',
            ], 400);
        }

        DB::beginTransaction();

        try {
            // Release current bed (if any)
            if ($admission->bed_id) {
                $oldBed = Bed::find($admission->bed_id);
                if ($oldBed) {
                    $oldBed->release();
                }
            }

            // Assign new bed & keep daily bed billing metadata aligned
            $admission->bed_id = $newBed->id;
            $admission->service_id = $newBed->service_id ?: $admission->service_id;
            if (!$admission->bed_assign_date) {
                $admission->bed_assign_date = now();
            }
            if (!$admission->bed_assigned_by) {
                $admission->bed_assigned_by = Auth::id();
            }
            $admission->admission_status = 'admitted';
            // Downgrade from emergency if moving to non-emergency ward
            if ($admission->priority === 'emergency') {
                $ward = \App\Models\Ward::find($newBed->ward_id);
                if ($ward && $ward->type !== 'emergency') {
                    $admission->priority = 'urgent';
                }
            }
            $admission->save();

            $newBed->assignPatient($admission->patient_id);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Patient transferred successfully to ' . ($newBed->name ?? 'new bed') . '.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Transfer failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign a bed to an admission
     */
    public function assignBed(Request $request, $admissionId)
    {
        $request->validate([
            'bed_id' => 'required|exists:beds,id',
        ]);

        $admission = AdmissionRequest::findOrFail($admissionId);
        $bed = Bed::findOrFail($request->bed_id);

        // Check if bed is available
        $existingAdmission = AdmissionRequest::where('bed_id', $bed->id)
            ->where('discharged', 0)
            ->first();

        if ($existingAdmission) {
            return response()->json([
                'success' => false,
                'message' => 'This bed is already occupied',
            ], 400);
        }

        DB::beginTransaction();

        try {
            $bed->assignPatient($admission->patient_id);
            $bed->refresh();

            $admission->bed_id = $bed->id;
            $admission->service_id = $bed->service_id ?: $admission->service_id;
            $admission->bed_assign_date = $admission->bed_assign_date ?? now();
            $admission->bed_assigned_by = $admission->bed_assigned_by ?? Auth::id();
            $admission->admission_status = 'admitted';
            $admission->save();

            DB::commit();

            if (appsettings('goonline', 0) == 1) {
                $ward = \App\Models\Ward::find($bed->ward_id);
                DispatchCoreHmsSyncJob::dispatchSafely(new \App\Services\CoreHms\Events\AdmissionSyncEvent(
                    $admission->id,
                    $admission->patient_id,
                    'admitted',
                    $bed->id,
                    $bed->name,
                    $ward?->id,
                    $ward?->name ?? 'General Ward',
                    null,
                    'cash',
                    0.00,
                    'active',
                    null,
                    now()->toDateTimeString()
                ));
            }

            return response()->json([
                'success' => true,
                'message' => 'Bed assigned successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to assign bed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get discharge checklist for an admission
     */
    public function getDischargeChecklist($admissionId)
    {
        $admission = AdmissionRequest::findOrFail($admissionId);

        if (class_exists('\\App\\Models\\DischargeChecklist')) {
            $checklist = \App\Models\DischargeChecklist::where('admission_request_id', $admissionId)->first();

            if (!$checklist) {
                $template = \App\Models\ChecklistTemplate::where('type', 'discharge')
                    ->where('is_active', true)
                    ->first();

                if ($template) {
                    $checklist = \App\Models\DischargeChecklist::createFromTemplate((int)$admissionId, $template);
                } else {
                    $checklist = \App\Models\DischargeChecklist::create([
                        'admission_request_id' => $admissionId,
                        'status' => 'pending',
                    ]);
                }
            }

            $items = \App\Models\DischargeChecklistItem::where('discharge_checklist_id', $checklist->id)->get();
            $completedCount = $items->filter(fn ($item) => $item->is_completed)->count();
            $progress = $items->count() > 0 ? round(($completedCount / $items->count()) * 100) : 100;

            return response()->json([
                'id' => $checklist->id,
                'progress' => $progress,
                'all_complete' => $progress >= 100,
                'items' => $items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->item_text,
                        'description' => $item->comment,
                        'completed' => (bool) $item->is_completed,
                        'waived' => false,
                        'waived_by' => null,
                        'waived_reason' => null,
                        'is_required' => (bool) $item->is_required,
                        'is_waivable' => !$item->is_required,
                    ];
                }),
            ]);
        }

        return response()->json([
            'id' => 0,
            'progress' => 100,
            'all_complete' => true,
            'items' => [],
        ]);
    }

    /**
     * Complete a discharge checklist item
     */
    public function completeDischargeChecklistItem(Request $request, $itemId)
    {
        if (!class_exists('\\App\\Models\\DischargeChecklistItem')) {
            return response()->json(['success' => true, 'progress' => 100]);
        }

        $item = \App\Models\DischargeChecklistItem::findOrFail($itemId);
        $item->is_completed = ($request->completed ?? true) ? 1 : 0;
        $item->completed_by = Auth::id();
        $item->completed_at = now();
        if ($request->has('comment')) {
            $item->comment = $request->comment;
        }
        $item->save();

        $checklist = $item->checklist;
        $items = \App\Models\DischargeChecklistItem::where('discharge_checklist_id', $checklist->id)->get();
        $completedCount = $items->filter(fn ($i) => $i->is_completed)->count();
        $progress = $items->count() > 0 ? round(($completedCount / $items->count()) * 100) : 100;

        return response()->json([
            'success' => true,
            'progress' => $progress,
        ]);
    }

    /**
     * Waive a discharge checklist item
     */
    public function waiveDischargeChecklistItem(Request $request, $itemId)
    {
        if (!class_exists('\\App\\Models\\DischargeChecklistItem')) {
            return response()->json(['success' => true, 'progress' => 100]);
        }

        $item = \App\Models\DischargeChecklistItem::findOrFail($itemId);

        // Mark as completed with waiver reason in comment
        $item->is_completed = 1;
        $item->completed_by = Auth::id();
        $item->completed_at = now();
        $item->comment = 'WAIVED: ' . ($request->reason ?? 'No reason provided');
        $item->save();

        // Calculate progress
        $checklist = $item->checklist;
        $items = \App\Models\DischargeChecklistItem::where('discharge_checklist_id', $checklist->id)->get();
        $completedCount = $items->filter(fn ($i) => $i->is_completed)->count();
        $progress = $items->count() > 0 ? round(($completedCount / $items->count()) * 100) : 100;

        return response()->json([
            'success' => true,
            'progress' => $progress,
        ]);
    }

    /**
     * Complete discharge and release bed
     */
    public function completeDischarge(Request $request, $admissionId)
    {
        $admission = AdmissionRequest::with(['bed', 'patient.user'])->findOrFail($admissionId);

        $user = Auth::user();
        $doctorRequested = in_array($admission->admission_status, ['discharge_requested', 'discharge_checklist'], true);
        if (!$doctorRequested && $user && !$user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'DOCTOR']) && !(bool) (appsettings('nurse_can_discharge') ?? true)) {
            return response()->json([
                'success' => false,
                'message' => 'Direct discharge by nursing staff is disabled in Hospital Configuration. A doctor must request discharge first.',
            ], 403);
        }

        DB::beginTransaction();

        try {
            $serviceId = $admission->service_id ?: $admission->bed?->service_id;
            $sinceDate = $admission->bed_assign_date ?? $admission->created_at;
            $signoffRequested = $request->boolean('pending_bills_signoff');
            $signoffReason = trim((string) $request->input('pending_bills_signoff_reason', ''));

            $unpaidBedBills = 0;
            $invalidBills = 0;
            $unpaidAllAmount = 0.0;

            if ($sinceDate && $admission->patient?->user) {
                $unpaidAllAmount = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
                    ->where('is_bundle_item', false)
                    ->whereNull('payment_id')
                    ->where(function ($q) use ($admission, $sinceDate) {
                        $q->where('admission_request_id', $admission->id)
                            ->orWhereRaw('COALESCE(order_date, created_at) >= ?', [Carbon::parse($sinceDate)->startOfDay()]);
                    })
                    ->get()
                    ->sum(fn ($b) => $b->effectivePayable());
            }

            // Check for unpaid/unvalidated bed bills before releasing (bypassed when explicitly signed off)
            if ($admission->bed_id && $serviceId && $sinceDate && $admission->patient?->user) {
                $unpaidBedBills = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
                    ->where('service_id', $serviceId)
                    ->whereNull('payment_id')
                    ->where('is_bundle_item', false)
                    ->whereDate(DB::raw('COALESCE(order_date, created_at)'), '>=', Carbon::parse($sinceDate)->toDateString())
                    ->count();

                $invalidBills = ProductOrServiceRequest::where('user_id', $admission->patient->user->id)
                    ->where('service_id', $serviceId)
                    ->whereDate(DB::raw('COALESCE(order_date, created_at)'), '>=', Carbon::parse($sinceDate)->toDateString())
                    ->where(function ($q) {
                        $q->where('validation_status', 'pending')
                            ->orWhere('validation_status', 'rejected');
                    })
                    ->where('claims_amount', '>', 0)
                    ->count();

                if (!$signoffRequested && $unpaidBedBills > 0) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'requires_signoff' => true,
                        'message' => "Cannot discharge patient: {$unpaidBedBills} unpaid bed bill(s) found. Check pending-bill sign-off and provide a reason to release the bed anyway.",
                    ], 422);
                }

                if (!$signoffRequested && $invalidBills > 0) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'requires_signoff' => true,
                        'message' => "Cannot discharge patient: {$invalidBills} bed bill(s) require HMO validation. Sign off with a reason to release the bed anyway.",
                    ], 422);
                }
            }

            if ($signoffRequested && mb_strlen($signoffReason) < 3) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'requires_signoff' => true,
                    'message' => 'Please enter a brief sign-off reason (at least 3 characters) before releasing a bed with pending bills.',
                ], 422);
            }

            if ($request->boolean('complete_checklist') && class_exists('\\App\\Models\\DischargeChecklist')) {
                $checklist = \App\Models\DischargeChecklist::where('admission_request_id', $admission->id)->first();
                if ($checklist && class_exists('\\App\\Models\\DischargeChecklistItem')) {
                    \App\Models\DischargeChecklistItem::where('discharge_checklist_id', $checklist->id)
                        ->where('is_completed', 0)
                        ->update(['is_completed' => 1, 'completed_by' => Auth::id(), 'completed_at' => now()]);
                }
            }

            // Release bed
            if ($admission->bed) {
                $admission->bed->release();
            }

            // Mark as discharged (capture bedside reason/notes when initiated from Nursing/Maternity)
            if ($request->filled('discharge_reason')) {
                $admission->discharge_reason = $request->input('discharge_reason');
            }
            if ($request->filled('discharge_note')) {
                $admission->discharge_note = $request->input('discharge_note');
            }
            if ($request->filled('followup_instructions')) {
                $admission->followup_instructions = $request->input('followup_instructions');
            }
            $admission->discharged = 1;
            $admission->admission_status = 'discharged';
            $admission->discharge_date = now();
            $admission->discharged_by = Auth::id();
            if ($signoffRequested) {
                $admission->bed_release_signoff = true;
                $admission->bed_release_signoff_reason = $signoffReason;
                $admission->bed_release_signoff_by = Auth::id();
                $admission->bed_release_signoff_at = now();
                $admission->bed_release_unpaid_balance = round($unpaidAllAmount, 2);
            }
            $admission->save();

            DB::commit();

            if (appsettings('goonline', 0) == 1) {
                $ward = $admission->bed ? \App\Models\Ward::find($admission->bed->ward_id) : null;
                DispatchCoreHmsSyncJob::dispatchSafely(new \App\Services\CoreHms\Events\AdmissionSyncEvent(
                    $admission->id,
                    $admission->patient_id,
                    'discharged',
                    $admission->bed_id,
                    $admission->bed?->name,
                    $ward?->id,
                    $ward?->name ?? 'General Ward',
                    now()->toDateTimeString(),
                    'cash',
                    0.00,
                    'discharged',
                    null,
                    now()->toDateTimeString()
                ));
            }

            return response()->json([
                'success' => true,
                'message' => 'Patient discharged successfully, bed released',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to complete discharge: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =====================================
    // NURSING REPORTS MODULE
    // =====================================

    /**
     * Get Activity Summary for Nursing Reports
     */
    public function getReportsActivitySummary(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $wardId = $request->get('ward_id');
        $nurseId = $request->get('nurse_id');
        $shiftType = $request->get('shift_type');

        // Build base queries with filters
        $vitalsQuery = VitalSign::whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);
        $medsQuery = MedicationAdministration::whereBetween('administered_at', [$dateRange['from'], $dateRange['to']])->whereNull('deleted_at');
        $injectionsQuery = InjectionAdministration::whereBetween('administered_at', [$dateRange['from'], $dateRange['to']]);
        $immunizationsQuery = ImmunizationRecord::whereBetween('administered_at', [$dateRange['from'], $dateRange['to']]);
        $notesQuery = NursingNote::whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);
        $shiftsQuery = \App\Models\NursingShift::whereBetween('started_at', [$dateRange['from'], $dateRange['to']]);
        $handoversQuery = \App\Models\ShiftHandover::whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);

        // Apply nurse filter
        if ($nurseId) {
            $vitalsQuery->where('taken_by', $nurseId);
            $medsQuery->where('administered_by', $nurseId);
            $injectionsQuery->where('administered_by', $nurseId);
            $immunizationsQuery->where('administered_by', $nurseId);
            $notesQuery->where('created_by', $nurseId);
            $shiftsQuery->where('user_id', $nurseId);
            $handoversQuery->where('outgoing_nurse_id', $nurseId);
        }

        // Apply ward filter through admissions
        if ($wardId) {
            $patientIds = AdmissionRequest::where('discharged', 0)
                ->whereHas('bed', function ($q) use ($wardId) {
                    $q->where('ward_id', $wardId);
                })->pluck('patient_id');

            $vitalsQuery->whereIn('patient_id', $patientIds);
            $medsQuery->whereIn('patient_id', $patientIds);
            $injectionsQuery->whereIn('patient_id', $patientIds);
            $notesQuery->whereIn('patient_id', $patientIds);
            $shiftsQuery->where('ward_id', $wardId);
            $handoversQuery->where('ward_id', $wardId);
        }

        // Apply shift type filter
        if ($shiftType) {
            $shiftsQuery->where('shift_type', $shiftType);
        }

        // Get counts
        $stats = [
            'patients_served' => $vitalsQuery->clone()->distinct('patient_id')->count('patient_id'),
            'vitals_recorded' => $vitalsQuery->count(),
            'medications_given' => $medsQuery->count(),
            'injections' => $injectionsQuery->count(),
            'immunizations' => $immunizationsQuery->count(),
            'notes_written' => $notesQuery->count(),
            'shifts_completed' => $shiftsQuery->where('status', 'completed')->count(),
            'handovers' => $handoversQuery->count(),
        ];

        // Activity trend (daily): one grouped query per table instead of four counts for every day of the range
        $currentDate = Carbon::parse($dateRange['from'])->startOfDay();
        $endDate = Carbon::parse($dateRange['to'])->endOfDay();
        $trendFrom = $currentDate->copy();
        $trendTo = $endDate->copy();
        $perDay = fn ($query, string $column) => $query
            ->whereBetween($column, [$trendFrom, $trendTo])
            ->selectRaw("DATE({$column}) as day, COUNT(*) as total")
            ->groupBy('day')
            ->pluck('total', 'day');
        $vitalsByDay = $perDay(VitalSign::query(), 'created_at');
        $medsByDay = $perDay(MedicationAdministration::query()->whereNull('deleted_at'), 'administered_at');
        $injectionsByDay = $perDay(InjectionAdministration::query(), 'administered_at');
        $notesByDay = $perDay(NursingNote::query(), 'created_at');

        $trend = [];
        while ($currentDate <= $endDate) {
            $day = $currentDate->format('Y-m-d');
            $trend[] = [
                'date' => $currentDate->format('M d'),
                'vitals' => (int) ($vitalsByDay[$day] ?? 0),
                'medications' => (int) ($medsByDay[$day] ?? 0),
                'injections' => (int) ($injectionsByDay[$day] ?? 0),
                'notes' => (int) ($notesByDay[$day] ?? 0),
            ];

            $currentDate->addDay();
        }

        // Activity distribution
        $distribution = [
            ['label' => 'Vitals', 'value' => $stats['vitals_recorded'], 'color' => '#dc3545'],
            ['label' => 'Medications', 'value' => $stats['medications_given'], 'color' => '#ffc107'],
            ['label' => 'Injections', 'value' => $stats['injections'], 'color' => '#17a2b8'],
            ['label' => 'Immunizations', 'value' => $stats['immunizations'], 'color' => '#28a745'],
            ['label' => 'Notes', 'value' => $stats['notes_written'], 'color' => '#6c757d'],
        ];

        // Peak hours: two grouped queries (vitals and medications) instead of 48 counts
        $vitalsByHour = VitalSign::whereBetween('created_at', [$dateRange['from'], $dateRange['to']])
            ->selectRaw('HOUR(created_at) as hr, COUNT(*) as total')->groupBy('hr')->pluck('total', 'hr');
        $medsByHour = MedicationAdministration::whereBetween('administered_at', [$dateRange['from'], $dateRange['to']])
            ->whereNull('deleted_at')
            ->selectRaw('HOUR(administered_at) as hr, COUNT(*) as total')->groupBy('hr')->pluck('total', 'hr');
        $peakHours = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $peakHours[] = [
                'hour' => sprintf('%02d:00', $hour),
                'count' => (int) ($vitalsByHour[$hour] ?? 0) + (int) ($medsByHour[$hour] ?? 0),
            ];
        }

        // Top performers
        $topPerformers = \App\Models\NursingShift::whereBetween('started_at', [$dateRange['from'], $dateRange['to']])
            ->where('status', 'completed')
            ->select('user_id')
            ->selectRaw('COUNT(*) as shifts_count')
            ->selectRaw('SUM(vitals_count + medications_count + injections_count + immunizations_count + notes_count) as total_actions')
            ->selectRaw('SUM(patients_seen) as patients')
            ->groupBy('user_id')
            ->orderByDesc('total_actions')
            ->limit(10)
            ->get()
            ->map(function ($item) {
                return [
                    'nurse' => userfullname($item->user_id),
                    'actions' => $item->total_actions ?? 0,
                    'patients' => $item->patients ?? 0,
                    'shifts' => $item->shifts_count,
                ];
            });

        return response()->json([
            'success' => true,
            'stats' => $stats,
            'trend' => $trend,
            'distribution' => $distribution,
            'peak_hours' => $peakHours,
            'top_performers' => $topPerformers,
        ]);
    }

    /**
     * Get Vitals Report Data
     */
    public function getReportsVitals(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $wardId = $request->get('ward_id');
        $nurseId = $request->get('nurse_id');

        $query = VitalSign::with(['patient.user'])
            ->whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);

        if ($nurseId) {
            $query->where('taken_by', $nurseId);
        }

        // Summary stats
        $total = $query->clone()->count();
        $abnormal = $query->clone()->where(function ($q) {
            $q->whereRaw("CAST(SUBSTRING_INDEX(blood_pressure, '/', 1) AS UNSIGNED) > 140")
              ->orWhereRaw("CAST(SUBSTRING_INDEX(blood_pressure, '/', 1) AS UNSIGNED) < 90")
              ->orWhere('temp', '>', 38)
              ->orWhere('temp', '<', 36)
              ->orWhere('heart_rate', '>', 100)
              ->orWhere('heart_rate', '<', 60)
              ->orWhere('spo2', '<', 95);
        })->count();

        $fever = $query->clone()->where('temp', '>', 38)->count();
        $hypertension = $query->clone()->whereRaw("CAST(SUBSTRING_INDEX(blood_pressure, '/', 1) AS UNSIGNED) > 140")->count();

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('created_at'))
                ->addColumn('datetime', function ($row) {
                    return $row->created_at->format('M d, Y h:i A');
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient ? userfullname($row->patient->user_id) : 'N/A';
                })
                ->addColumn('file_no', function ($row) {
                    return $row->patient->file_no ?? 'N/A';
                })
                ->addColumn('ward_bed', function ($row) {
                    if (!$row->patient) {
                        return 'N/A';
                    }
                    $admission = AdmissionRequest::with('bed')
                        ->where('patient_id', $row->patient->id)
                        ->where('discharged', 0)
                        ->first();

                    return $admission && $admission->bed ? $admission->bed->ward . ' - ' . $admission->bed->name : 'N/A';
                })
                ->addColumn('recorded_by', function ($row) {
                    return $row->taken_by ? userfullname($row->taken_by) : 'N/A';
                })
                ->addColumn('status', function ($row) {
                    $status = 'normal';
                    if ($row->temp > 38 || $row->temp < 36) {
                        $status = 'warning';
                    }
                    if ($row->heart_rate > 100 || $row->heart_rate < 60) {
                        $status = 'warning';
                    }
                    if ($row->spo2 && $row->spo2 < 95) {
                        $status = 'warning';
                    }
                    if ($row->spo2 && $row->spo2 < 90) {
                        $status = 'critical';
                    }
                    if ($row->temp > 40 || $row->temp < 35) {
                        $status = 'critical';
                    }

                    return $status;
                })
                ->rawColumns(['status'])
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'stats' => [
                'total' => $total,
                'abnormal' => $abnormal,
                'fever' => $fever,
                'hypertension' => $hypertension,
            ],
        ]);
    }

    /**
     * Get Medications Report Data
     */
    public function getReportsMedications(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $nurseId = $request->get('nurse_id');

        $query = MedicationAdministration::with(['patient.user', 'schedule', 'productOrServiceRequest.product'])
            ->whereBetween('administered_at', [$dateRange['from'], $dateRange['to']])
            ->whereNull('deleted_at');

        if ($nurseId) {
            $query->where('administered_by', $nurseId);
        }

        // Summary stats
        $total = $query->clone()->count();

        // Calculate on-time rate
        $onTimeCount = $query->clone()->whereHas('schedule', function ($q) {
            $q->whereRaw('administered_at <= DATE_ADD(scheduled_time, INTERVAL 30 MINUTE)');
        })->count();

        $lateCount = $query->clone()->whereHas('schedule', function ($q) {
            $q->whereRaw('administered_at > DATE_ADD(scheduled_time, INTERVAL 30 MINUTE)');
        })->count();

        // Missed doses (scheduled but not administered)
        $missedCount = MedicationSchedule::whereBetween('scheduled_time', [$dateRange['from'], $dateRange['to']])
            ->where('scheduled_time', '<', now())
            ->whereDoesntHave('administrations', function ($q) {
                $q->whereNull('deleted_at');
            })->count();

        $onTimeRate = $total > 0 ? round(($onTimeCount / $total) * 100) : 0;

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('administered_at'))
                ->addColumn('datetime', function ($row) {
                    return Carbon::parse($row->administered_at)->format('M d, Y h:i A');
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient ? userfullname($row->patient->user_id) : 'N/A';
                })
                ->addColumn('medication', function ($row) {
                    return $row->productOrServiceRequest && $row->productOrServiceRequest->product
                        ? $row->productOrServiceRequest->product->product_name
                        : 'N/A';
                })
                ->addColumn('scheduled_time', function ($row) {
                    return $row->schedule ? Carbon::parse($row->schedule->scheduled_time)->format('h:i A') : 'N/A';
                })
                ->addColumn('administered_by_name', function ($row) {
                    return $row->administered_by ? userfullname($row->administered_by) : 'N/A';
                })
                ->addColumn('status', function ($row) {
                    if (!$row->schedule) {
                        return 'ontime';
                    }
                    $scheduled = Carbon::parse($row->schedule->scheduled_time);
                    $administered = Carbon::parse($row->administered_at);

                    return $administered->diffInMinutes($scheduled, false) > 30 ? 'late' : 'ontime';
                })
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'stats' => [
                'total' => $total,
                'ontime_rate' => $onTimeRate . '%',
                'late' => $lateCount,
                'missed' => $missedCount,
            ],
        ]);
    }

    /**
     * Get Injections Report Data
     */
    public function getReportsInjections(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $nurseId = $request->get('nurse_id');

        $query = InjectionAdministration::with(['patient.user', 'product'])
            ->whereBetween('administered_at', [$dateRange['from'], $dateRange['to']]);

        if ($nurseId) {
            $query->where('administered_by', $nurseId);
        }

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('administered_at'))
                ->addColumn('datetime', function ($row) {
                    return $row->administered_at->format('M d, Y h:i A');
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient ? userfullname($row->patient->user_id) : 'N/A';
                })
                ->addColumn('drug_name', function ($row) {
                    if ($row->product) {
                        return $row->product->product_name;
                    }
                    // Patient's own drug — show external name with badge
                    if ($row->external_drug_name) {
                        return $row->external_drug_name . ' <span class="badge badge-warning badge-sm">Patient\'s Own</span>';
                    }

                    return 'N/A';
                })
                ->addColumn('administered_by_name', function ($row) {
                    return $row->administered_by ? userfullname($row->administered_by) : 'N/A';
                })
                ->rawColumns(['drug_name'])
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'total' => $query->count(),
        ]);
    }

    /**
     * Get Immunizations Report Data
     */
    public function getReportsImmunizations(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $nurseId = $request->get('nurse_id');

        $query = ImmunizationRecord::with(['patient.user', 'product'])
            ->whereBetween('administered_at', [$dateRange['from'], $dateRange['to']]);

        if ($nurseId) {
            $query->where('administered_by', $nurseId);
        }

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('administered_at'))
                ->addColumn('datetime', function ($row) {
                    return $row->administered_at ? Carbon::parse($row->administered_at)->format('M d, Y h:i A') : 'N/A';
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient ? userfullname($row->patient->user_id) : 'N/A';
                })
                ->addColumn('patient_age', function ($row) {
                    if (!$row->patient || !$row->patient->dob) {
                        return 'N/A';
                    }

                    return Carbon::parse($row->patient->dob)->age . ' yrs';
                })
                ->addColumn('vaccine', function ($row) {
                    return $row->vaccine_name ?? ($row->product ? $row->product->product_name : 'N/A');
                })
                ->addColumn('dose_number', function ($row) {
                    return $row->dose_number ?? 'N/A';
                })
                ->addColumn('batch_no', function ($row) {
                    return $row->batch_number ?? 'N/A';
                })
                ->addColumn('administered_by_name', function ($row) {
                    return $row->administered_by ? userfullname($row->administered_by) : 'N/A';
                })
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'total' => $query->count(),
        ]);
    }

    /**
     * Get I/O Balance Report Data
     */
    public function getReportsIO(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $nurseId = $request->get('nurse_id');

        $query = IntakeOutputPeriod::with(['patient.user', 'records'])
            ->whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);

        // Summary stats
        $periods = $query->clone()->get();
        $total = $periods->count();
        $positive = 0;
        $negative = 0;
        $critical = 0;

        foreach ($periods as $period) {
            $intake = $period->records->where('type', 'intake')->sum('amount');
            $output = $period->records->where('type', 'output')->sum('amount');
            $balance = $intake - $output;

            if ($balance > 0) {
                $positive++;
            } elseif ($balance < 0) {
                $negative++;
            }
            if (abs($balance) > 500) {
                $critical++;
            }
        }

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('created_at'))
                ->addColumn('date_formatted', function ($row) {
                    return $row->created_at->format('M d, Y');
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient ? userfullname($row->patient->user_id) : 'N/A';
                })
                ->addColumn('ward_bed', function ($row) {
                    if (!$row->patient) {
                        return 'N/A';
                    }
                    $admission = AdmissionRequest::with('bed')
                        ->where('patient_id', $row->patient->id)
                        ->where('discharged', 0)
                        ->first();

                    return $admission && $admission->bed ? $admission->bed->ward . ' - ' . $admission->bed->name : 'N/A';
                })
                ->addColumn('total_intake', function ($row) {
                    return $row->records->where('type', 'intake')->sum('amount') . ' ml';
                })
                ->addColumn('total_output', function ($row) {
                    return $row->records->where('type', 'output')->sum('amount') . ' ml';
                })
                ->addColumn('balance', function ($row) {
                    $intake = $row->records->where('type', 'intake')->sum('amount');
                    $output = $row->records->where('type', 'output')->sum('amount');
                    $balance = $intake - $output;

                    return ($balance >= 0 ? '+' : '') . $balance . ' ml';
                })
                ->addColumn('status', function ($row) {
                    $intake = $row->records->where('type', 'intake')->sum('amount');
                    $output = $row->records->where('type', 'output')->sum('amount');
                    $balance = $intake - $output;
                    if (abs($balance) > 500) {
                        return 'critical';
                    }
                    if ($balance < 0) {
                        return 'warning';
                    }

                    return 'normal';
                })
                ->addColumn('recorded_by', function ($row) {
                    $nurse = $row->records->first();

                    return $nurse && $nurse->nurse_id ? userfullname($nurse->nurse_id) : 'N/A';
                })
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'stats' => [
                'records' => $total,
                'positive' => $positive,
                'negative' => $negative,
                'critical' => $critical,
            ],
        ]);
    }

    /**
     * Get Nursing Notes Report Data
     */
    public function getReportsNotes(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $nurseId = $request->get('nurse_id');

        $query = NursingNote::with(['patient.user', 'type', 'createdBy'])
            ->whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);

        if ($nurseId) {
            $query->where('created_by', $nurseId);
        }

        // Summary stats
        $total = $query->clone()->count();
        $critical = $query->clone()->whereHas('type', function ($q) {
            $q->whereIn('name', ['Incident Report', 'Critical', 'Emergency']);
        })->count();
        $patients = $query->clone()->distinct('patient_id')->count('patient_id');

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('created_at'))
                ->addColumn('datetime', function ($row) {
                    return $row->created_at->format('M d, Y h:i A');
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient ? userfullname($row->patient->user_id) : 'N/A';
                })
                ->addColumn('note_type', function ($row) {
                    return $row->type ? $row->type->name : 'General';
                })
                ->addColumn('summary', function ($row) {
                    return \Str::limit(strip_tags($row->note), 80);
                })
                ->addColumn('written_by', function ($row) {
                    return $row->created_by ? userfullname($row->created_by) : 'N/A';
                })
                ->addColumn('status', function ($row) {
                    return $row->completed ? 'completed' : 'pending';
                })
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'stats' => [
                'total' => $total,
                'critical' => $critical,
                'patients' => $patients,
            ],
        ]);
    }

    /**
     * Get Shift Performance Report Data
     */
    public function getReportsShifts(Request $request)
    {
        $dateRange = $this->getDateRange($request);
        $wardId = $request->get('ward_id');
        $nurseId = $request->get('nurse_id');
        $shiftType = $request->get('shift_type');

        $query = \App\Models\NursingShift::with(['user', 'ward', 'handover'])
            ->whereBetween('started_at', [$dateRange['from'], $dateRange['to']]);

        if ($wardId) {
            $query->where('ward_id', $wardId);
        }
        if ($nurseId) {
            $query->where('user_id', $nurseId);
        }
        if ($shiftType) {
            $query->where('shift_type', $shiftType);
        }

        // Summary stats
        $total = $query->clone()->where('status', 'completed')->count();
        $avgDuration = $query->clone()->where('status', 'completed')
            ->whereNotNull('ended_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, started_at, ended_at)) as avg_hours')
            ->value('avg_hours') ?? 0;

        $withHandover = $query->clone()->where('handover_created', true)->count();
        $handoverRate = $total > 0 ? round(($withHandover / $total) * 100) : 0;
        $overdue = $query->clone()->where('status', 'auto_ended')->count();

        // DataTable response
        if ($request->ajax() && $request->has('draw')) {
            return DataTables::of($query->orderByDesc('started_at'))
                ->addColumn('date', function ($row) {
                    return $row->started_at->format('M d, Y');
                })
                ->addColumn('nurse_name', function ($row) {
                    return $row->user ? userfullname($row->user->id) : 'N/A';
                })
                ->addColumn('shift_type_label', function ($row) {
                    return ucfirst($row->shift_type);
                })
                ->addColumn('ward_name', function ($row) {
                    return $row->ward ? $row->ward->name : 'All Wards';
                })
                ->addColumn('start_time', function ($row) {
                    return $row->started_at->format('h:i A');
                })
                ->addColumn('end_time', function ($row) {
                    return $row->ended_at ? $row->ended_at->format('h:i A') : '-';
                })
                ->addColumn('duration', function ($row) {
                    if (!$row->ended_at) {
                        return '-';
                    }
                    $hours = $row->started_at->diffInHours($row->ended_at);
                    $mins = $row->started_at->diffInMinutes($row->ended_at) % 60;

                    return "{$hours}h {$mins}m";
                })
                ->addColumn('actions_count', function ($row) {
                    return $row->vitals_count + $row->medications_count + $row->injections_count + $row->immunizations_count + $row->notes_count;
                })
                ->addColumn('handover_status', function ($row) {
                    return $row->handover_created ? 'Yes' : 'No';
                })
                ->addColumn('status_label', function ($row) {
                    return ucfirst(str_replace('_', ' ', $row->status));
                })
                ->make(true);
        }

        return response()->json([
            'success' => true,
            'stats' => [
                'total' => $total,
                'avg_duration' => round($avgDuration, 1) . 'h',
                'handover_rate' => $handoverRate . '%',
                'overdue' => $overdue,
            ],
        ]);
    }

    /**
     * Get Ward Occupancy Report Data
     */
    public function getReportsOccupancy(Request $request)
    {
        $wards = \App\Models\Ward::with(['beds'])->get();

        $totalBeds = 0;
        $occupied = 0;
        $available = 0;
        $maintenance = 0;
        $wardData = [];

        foreach ($wards as $ward) {
            $wardTotal = $ward->beds->count();
            $wardOccupied = $ward->beds->where('bed_status', 'occupied')->count();
            $wardAvailable = $ward->beds->where('bed_status', 'available')->count();
            $wardMaintenance = $ward->beds->where('bed_status', 'maintenance')->count();

            $totalBeds += $wardTotal;
            $occupied += $wardOccupied;
            $available += $wardAvailable;
            $maintenance += $wardMaintenance;

            $wardData[] = [
                'ward' => $ward->name,
                'total' => $wardTotal,
                'occupied' => $wardOccupied,
                'available' => $wardAvailable,
                'maintenance' => $wardMaintenance,
                'occupancy_rate' => $wardTotal > 0 ? round(($wardOccupied / $wardTotal) * 100) . '%' : '0%',
            ];
        }

        // Admission/Discharge stats
        $today = Carbon::today();
        $admissionsToday = AdmissionRequest::whereDate('created_at', $today)->count();
        $dischargestoday = AdmissionRequest::whereDate('updated_at', $today)->where('discharged', 1)->count();
        $pendingDischarges = AdmissionRequest::where('admission_status', 'discharge_requested')->count();

        // Calculate period stats from date range
        $dateRange = $this->getDateRange($request);
        $admissionsPeriod = AdmissionRequest::whereBetween('created_at', [$dateRange['from'], $dateRange['to']])->count();
        $dischargesPeriod = AdmissionRequest::whereBetween('updated_at', [$dateRange['from'], $dateRange['to']])->where('discharged', 1)->count();

        // Average length of stay
        $avgLos = AdmissionRequest::where('discharged', 1)
            ->whereNotNull('discharge_date')
            ->selectRaw('AVG(DATEDIFF(discharge_date, created_at)) as avg_days')
            ->value('avg_days') ?? 0;

        return response()->json([
            'success' => true,
            'stats' => [
                'total_beds' => $totalBeds,
                'occupied' => $occupied,
                'available' => $available,
                'maintenance' => $maintenance,
            ],
            'admissions' => [
                'today' => $admissionsToday,
                'period' => $admissionsPeriod,
                'avg_los' => round($avgLos, 1) . 'd',
            ],
            'discharges' => [
                'today' => $dischargestoday,
                'period' => $dischargesPeriod,
                'pending' => $pendingDischarges,
            ],
            'wards' => $wardData,
        ]);
    }

    /**
     * Get available nurses for filter dropdown
     */
    public function getReportsNurses()
    {
        $nurses = \App\Models\User::whereHas('roles', function ($q) {
            $q->whereIn('name', ['Nurse', 'NURSE', 'Head Nurse', 'Nursing Officer', 'Matron']);
        })->where('status', 1)->get()->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => userfullname($user->id),
            ];
        });

        return response()->json([
            'success' => true,
            'nurses' => $nurses,
        ]);
    }

    /**
     * Helper to get date range from request
     */
    private function getDateRange(Request $request)
    {
        $range = $request->get('date_range', '7days');
        $from = $request->get('date_from');
        $to = $request->get('date_to');

        if ($from && $to) {
            return [
                'from' => Carbon::parse($from)->startOfDay(),
                'to' => Carbon::parse($to)->endOfDay(),
            ];
        }

        switch ($range) {
            case 'today':
                return ['from' => Carbon::today(), 'to' => Carbon::today()->endOfDay()];
            case 'yesterday':
                return ['from' => Carbon::yesterday(), 'to' => Carbon::yesterday()->endOfDay()];
            case '7days':
                return ['from' => Carbon::today()->subDays(6)->startOfDay(), 'to' => Carbon::today()->endOfDay()];
            case '30days':
                return ['from' => Carbon::today()->subDays(29)->startOfDay(), 'to' => Carbon::today()->endOfDay()];
            case 'thismonth':
                return ['from' => Carbon::today()->startOfMonth(), 'to' => Carbon::today()->endOfDay()];
            default:
                return ['from' => Carbon::today()->subDays(6)->startOfDay(), 'to' => Carbon::today()->endOfDay()];
        }
    }

    // =======================================================
    // CLINICAL REQUESTS (Nurse-initiated orders, no encounter)
    // =======================================================

    /**
     * Save nurse-initiated lab requests.
     */
    public function saveNurseLabs(Request $request)
    {
        try {
            $request->validate([
                'patient_id' => 'required|integer|exists:patients,id',
                'service_ids' => 'required|array|min:1',
                'service_ids.*' => 'required',
                'notes' => 'required|array',
                'notes.*' => 'nullable|string',
            ]);

            if (count($request->service_ids) !== count($request->notes)) {
                return response()->json(['success' => false, 'message' => 'Mismatch between services and notes'], 422);
            }

            $patientId = $request->patient_id;

            for ($i = 0; $i < count($request->service_ids); $i++) {
                $lab = new LabServiceRequest();
                $lab->service_id = $request->service_ids[$i];
                $lab->note = $request->notes[$i] ?? null;
                $lab->patient_id = $patientId;
                $lab->doctor_id = Auth::id();
                $lab->save();
            }

            return response()->json([
                'success' => true,
                'message' => count($request->service_ids) . ' lab request(s) saved successfully',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(', ', $e->validator->errors()->all())], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error saving lab requests: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Save nurse-initiated imaging requests.
     */
    public function saveNurseImaging(Request $request)
    {
        try {
            $request->validate([
                'patient_id' => 'required|integer|exists:patients,id',
                'service_ids' => 'required|array|min:1',
                'service_ids.*' => 'required',
                'notes' => 'required|array',
                'notes.*' => 'nullable|string',
            ]);

            if (count($request->service_ids) !== count($request->notes)) {
                return response()->json(['success' => false, 'message' => 'Mismatch between services and notes'], 422);
            }

            $patientId = $request->patient_id;

            for ($i = 0; $i < count($request->service_ids); $i++) {
                $img = new ImagingServiceRequest();
                $img->service_id = $request->service_ids[$i];
                $img->note = $request->notes[$i] ?? null;
                $img->patient_id = $patientId;
                $img->doctor_id = Auth::id();
                $img->save();
            }

            return response()->json([
                'success' => true,
                'message' => count($request->service_ids) . ' imaging request(s) saved successfully',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(', ', $e->validator->errors()->all())], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error saving imaging requests: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Save nurse-initiated prescriptions.
     */
    public function saveNursePrescriptions(Request $request)
    {
        try {
            $request->validate([
                'patient_id' => 'required|integer|exists:patients,id',
                'product_ids' => 'required|array|min:1',
                'product_ids.*' => 'required',
                'doses' => 'required|array',
                'doses.*' => 'nullable|string',
                'packs' => 'nullable|array',
                'qty' => 'nullable|array',
            ]);

            if (count($request->product_ids) !== count($request->doses)) {
                return response()->json(['success' => false, 'message' => 'Mismatch between products and doses'], 422);
            }

            $patientId = $request->patient_id;
            $emptyDoses = [];

            for ($i = 0; $i < count($request->product_ids); $i++) {
                if (empty(trim($request->doses[$i] ?? ''))) {
                    $emptyDoses[] = $i + 1;
                }
                $presc = new ProductRequest();
                $presc->product_id = $request->product_ids[$i];
                $presc->dose = $request->doses[$i] ?? '';
                $presc->patient_id = $patientId;
                $presc->doctor_id = Auth::id();
                $presc->qtyFromPrescriber = $this->applyPrescribedQuantity($presc, $this->prescribedQuantityInput([
                    'packaging_breakdown' => $request->input("packs.{$i}"),
                    'qty' => $request->input("qty.{$i}"),
                ]));
                $presc->save();
            }

            $message = count($request->product_ids) . ' prescription(s) saved successfully';
            if (!empty($emptyDoses)) {
                $message .= '. Warning: Item(s) ' . implode(', ', $emptyDoses) . ' have no dosage specified.';
            }

            return response()->json(['success' => true, 'message' => $message]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(', ', $e->validator->errors()->all())], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error saving prescriptions: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Save nurse-initiated procedures.
     */
    public function saveNurseProcedures(Request $request)
    {
        try {
            $request->validate([
                'patient_id' => 'required|integer|exists:patients,id',
                'procedures' => 'required|array|min:1',
                'procedures.*.service_id' => 'required',
                'procedures.*.priority' => 'required|in:routine,urgent,emergency',
                'procedures.*.scheduled_date' => 'nullable|date',
                'procedures.*.pre_notes' => 'nullable|string|max:2000',
            ]);

            $patientId = $request->patient_id;
            $patient = Patient::findOrFail($patientId);
            $savedCount = 0;

            foreach ($request->procedures as $data) {
                $service = Service::with('price')->find($data['service_id']);
                if (!$service) {
                    continue;
                }

                // Create the procedure record
                $procedure = new Procedure();
                $procedure->service_id = $service->id;
                $procedure->patient_id = $patientId;
                $procedure->requested_by = Auth::id();
                $procedure->requested_on = now();
                $procedure->priority = $data['priority'];
                $procedure->procedure_status = Procedure::STATUS_REQUESTED;
                $procedure->pre_notes = $data['pre_notes'] ?? null;
                $procedure->pre_notes_by = !empty($data['pre_notes']) ? Auth::id() : null;

                if (!empty($data['scheduled_date'])) {
                    $procedure->scheduled_date = $data['scheduled_date'];
                    $procedure->procedure_status = Procedure::STATUS_SCHEDULED;
                }

                if ($service->procedureDefinition) {
                    $procedure->procedure_definition_id = $service->procedureDefinition->id;
                }

                $procedure->save();

                // Create billing entry
                $basePrice = optional($service->price)->sale_price ?? 0;
                $coverage = null;

                try {
                    $coverage = HmoHelper::applyHmoTariff($patientId, null, $service->id);
                } catch (\Exception $e) {
                    $coverage = null;
                }

                $billing = new ProductOrServiceRequest();
                $billing->type = 'service';
                $billing->service_id = $service->id;
                $billing->user_id = $patient->user_id;
                $billing->staff_user_id = Auth::id();
                $billing->created_by = Auth::id();
                $billing->order_date = now();

                if ($coverage && ($coverage['coverage_mode'] ?? '') === 'hmo') {
                    $billing->amount = $coverage['payable_amount'];
                    $billing->claims_amount = $coverage['claims_amount'];
                    $billing->coverage_mode = 'hmo';
                    $billing->hmo_id = $coverage['hmo_id'] ?? null;
                } else {
                    $billing->amount = $basePrice;
                    $billing->claims_amount = 0;
                    $billing->coverage_mode = 'cash';
                }

                $billing->save();

                $procedure->product_or_service_request_id = $billing->id;
                $procedure->save();

                $savedCount++;
            }

            return response()->json([
                'success' => true,
                'message' => $savedCount . ' procedure(s) requested successfully',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(', ', $e->validator->errors()->all())], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error saving procedures: ' . $e->getMessage()], 500);
        }
    }

    /* ═══════════════════════════════════════════════════════════════
     * Single-item add/remove endpoints (auto-save — Plan §3.3)
     * Nurse: patient_id from request, encounter_id = null
     * ═══════════════════════════════════════════════════════════════ */

    public function nurseAddSingleLab(Request $request)
    {
        try {
            $request->validate(['service_id' => 'required', 'patient_id' => 'required|integer']);
            $lab = $this->addSingleLab(
                (string) $request->input('service_id'),
                $request->input('note'),
                $request->input('patient_id'),
                null // nurse has no encounter
            );

            return response()->json([
                'success' => true,
                'id' => $lab->id,
                'item' => ['id' => $lab->id, 'service_id' => $lab->service_id, 'note' => $lab->note, 'created_at' => $lab->created_at],
                'message' => 'Lab added',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseRemoveSingleLab(LabServiceRequest $lab)
    {
        try {
            $this->removeSingleLab($lab->id, request()->input('reason'));

            return response()->json(['success' => true, 'message' => 'Lab removed']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseAddSingleImaging(Request $request)
    {
        try {
            $request->validate(['service_id' => 'required', 'patient_id' => 'required|integer']);
            $imaging = $this->addSingleImaging(
                (string) $request->input('service_id'),
                $request->input('note'),
                $request->input('patient_id'),
                null
            );

            return response()->json([
                'success' => true,
                'id' => $imaging->id,
                'item' => ['id' => $imaging->id, 'service_id' => $imaging->service_id, 'note' => $imaging->note, 'created_at' => $imaging->created_at],
                'message' => 'Imaging added',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseRemoveSingleImaging(ImagingServiceRequest $imaging)
    {
        try {
            $this->removeSingleImaging($imaging->id, request()->input('reason'));

            return response()->json(['success' => true, 'message' => 'Imaging removed']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseAddSinglePrescription(Request $request)
    {
        try {
            $request->validate(['product_id' => 'required', 'patient_id' => 'required|integer']);
            if ($missing = $this->missingPrescriberQuantity($request->input('product_id'), $this->prescribedQuantityInput($request))) {
                return response()->json(['success' => false, 'code' => 'qty_required', 'message' => $missing], 422);
            }
            $presc = $this->addSinglePrescription(
                (string) $request->input('product_id'),
                $request->input('dose', ''),
                $request->input('patient_id'),
                null,
                $this->prescribedQuantityInput($request)
            );

            return response()->json([
                'success' => true,
                'id' => $presc->id,
                'item' => ['id' => $presc->id, 'product_id' => $presc->product_id, 'dose' => $presc->dose, 'qty' => $presc->qty, 'packaging_breakdown' => $presc->packaging_breakdown, 'status' => $presc->status, 'created_at' => $presc->created_at],
                'message' => 'Prescription added',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseUpdatePrescriptionDose(ProductRequest $prescription)
    {
        try {
            $dose = request()->input('dose', '');
            $presc = $this->updateSinglePrescriptionDose($prescription->id, $dose, $this->prescribedQuantityInput(request()));

            return response()->json(['success' => true, 'id' => $presc->id, 'qty' => $presc->qty, 'status' => (int) $presc->status, 'packaging_breakdown' => $presc->packaging_breakdown, 'message' => 'Dose updated']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseRemoveSinglePrescription(ProductRequest $prescription)
    {
        try {
            $this->removeSinglePrescription($prescription->id, request()->input('reason'));

            return response()->json(['success' => true, 'message' => 'Prescription removed']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseAddSingleProcedure(Request $request)
    {
        try {
            $request->validate([
                'service_id' => 'required',
                'patient_id' => 'required|integer',
                'priority' => 'required|string',
            ]);
            $procedure = $this->addSingleProcedure(
                $request->only([
                    'service_id',
                    'priority',
                    'scheduled_date',
                    'scheduled_time',
                    'operating_room',
                    'pre_notes',
                    'defer_billing',
                    'prep_details',
                ]),
                $request->input('patient_id'),
                null,  // nurse has no encounter
                null   // nurse has no admission_request_id
            );

            return response()->json([
                'success' => true,
                'id' => $procedure->id,
                'item' => ['id' => $procedure->id, 'service_id' => $procedure->service_id, 'priority' => $procedure->priority, 'created_at' => $procedure->created_at],
                'message' => 'Procedure added',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseRemoveSingleProcedure(Procedure $procedure)
    {
        try {
            $this->removeSingleProcedure($procedure->id, request()->input('reason'));

            return response()->json(['success' => true, 'message' => 'Procedure removed']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseUpdateLabNote(LabServiceRequest $lab)
    {
        try {
            $lab = $this->updateSingleLabNote($lab->id, request()->input('note', ''));

            return response()->json(['success' => true, 'id' => $lab->id, 'message' => 'Note updated']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function nurseUpdateImagingNote(ImagingServiceRequest $imaging)
    {
        try {
            $imaging = $this->updateSingleImagingNote($imaging->id, request()->input('note', ''));

            return response()->json(['success' => true, 'id' => $imaging->id, 'message' => 'Note updated']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Re-prescribe items from history (Plan §5.1) — nurse scope (no encounter).
     * POST /nursing-workbench/clinical-requests/re-prescribe
     * Expects: { patient_id, source_type: 'labs'|'imaging'|'prescriptions', source_ids: [...], adjust_doses?: {...} }
     */
    public function nurseRePrescribe(Request $request)
    {
        $request->validate([
            'patient_id' => 'required|integer',
            'source_type' => 'required|in:labs,imaging,prescriptions,procedures',
            'source_ids' => 'required|array|min:1',
            'source_ids.*' => 'integer',
            'adjust_doses' => 'nullable|array',
        ]);

        try {
            $created = $this->rePrescribeItems(
                $request->input('source_type'),
                $request->input('source_ids'),
                $request->input('patient_id'),
                null, // Nurse: no encounter
                $request->input('adjust_doses', [])
            );

            return response()->json([
                'success' => true,
                'items' => $created->map(fn ($item) => ['id' => $item->id]),
                'count' => $created->count(),
                'message' => $created->count() . ' item(s) re-prescribed',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Fetch recent encounters for a patient with item counts.
     * GET nursing-workbench/clinical-requests/recent-encounters
     * Plan §5.3 — "Re-prescribe from encounter" dropdown data.
     */
    public function nurseRecentEncounters(Request $request)
    {
        $request->validate(['patient_id' => 'required|integer']);
        $encounters = $this->recentEncountersForPatient(
            $request->input('patient_id'),
            5
        );

        return response()->json(['success' => true, 'encounters' => $encounters]);
    }

    /**
     * Get all items from a specific encounter (for re-prescribe preview).
     * GET nursing-workbench/clinical-requests/encounter-items/{encounterId}
     * Plan §5.3
     */
    public function nurseEncounterItems(Request $request, int $encounterId)
    {
        $items = $this->getEncounterItems($encounterId);

        return response()->json(['success' => true, 'items' => $items]);
    }

    /**
     * Apply a service combo (bundle) for nursing workbench.
     * POST nursing-workbench/clinical-requests/apply-combo
     * Creates parent request (billed once) + child requests (bundled, not billed separately)
     *
     * Payload:
     *   - service_id (int, required): The combo/bundle parent service ID
     *   - patient_id (int, required): Patient ID
     *   - note (string, optional): Clinical note for the bundle
    /**
     *
     * Response: { success: true, message: "...", parent_request: {...} }
     */
    public function nursingApplyCombo(Request $request)
    {
        try {
            $request->validate([
                'service_id' => 'required|exists:services,id',
                'patient_id' => 'required|integer|exists:patients,id',
                'note' => 'nullable|string',
            ]);

            $comboService = Service::with('bundleItems')->find($request->service_id);

            if (!$comboService || !$comboService->is_combo) {
                return response()->json(['success' => false, 'message' => 'Invalid combo service'], 400);
            }

            $extra = [];
            if ($request->has('treatment_plan_id') && $request->input('treatment_plan_id')) {
                $extra['treatment_plan_id'] = $request->input('treatment_plan_id');
                $extra['treatment_plan_name'] = $request->input('treatment_plan_name');
            }
            if ($request->filled('note')) {
                $extra['note'] = $request->input('note');
            }
            $encounterId = $request->input('encounter_id') ?: null;

            // Delegate to ClinicalOrdersTrait::applyServiceCombo
            $result = $this->applyServiceCombo($comboService, (int) $request->patient_id, $encounterId ? (int) $encounterId : null, $extra);

            return response()->json([
                'success' => true,
                'message' => $comboService->service_name . ' combo applied successfully',
                'parent_billing_id' => $result['parent']->id,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => $e->validator->errors()->first()], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function removeBundle(Request $request)
    {
        try {
            $request->validate([
                'parent_request_id' => 'required|integer|exists:product_or_service_requests,id',
                'patient_id' => 'nullable|integer|exists:patients,id',
            ]);

            $parentRequest = ProductOrServiceRequest::findOrFail($request->parent_request_id);

            // Verify this bundle belongs to this patient if provided
            if ($request->patient_id) {
                $patient = Patient::find($request->patient_id);
                if ($patient && ($parentRequest->user_id !== $patient->user_id || $parentRequest->parent_id !== null)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid bundle or permission denied',
                    ], 403);
                }
            }

            $result = $this->removeServiceCombo($parentRequest->id);

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'message' => $result['message'],
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], 400);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function removeBundleItem(Request $request)
    {
        try {
            $request->validate([
                'child_request_id' => 'required|integer|exists:product_or_service_requests,id',
                'reason' => 'nullable|string|max:500',
            ]);

            $result = $this->removeServiceComboItem($request->child_request_id, $request->reason);

            return response()->json($result, $result['success'] ? 200 : 400);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
