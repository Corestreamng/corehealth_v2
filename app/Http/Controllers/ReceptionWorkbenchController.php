<?php

namespace App\Http\Controllers;

use App\Enums\QueueStatus;
use App\Helpers\HmoHelper;
use App\Jobs\DispatchCoreHmsSyncJob;
use App\Models\AdmissionRequest;
use App\Models\Clinic;
use App\Models\DoctorAppointment;
use App\Models\DoctorQueue;
use App\Models\Encounter;
use App\Models\Hmo;
use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Yajra\DataTables\DataTables;

class ReceptionWorkbenchController extends Controller
{
    /**
     * Parse patient DOB - handles multiple date formats
     */
    private function parsePatientDob($dob)
    {
        if (!$dob) {
            return null;
        }

        try {
            // Try d/m/Y format first (common in legacy data)
            if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $dob)) {
                return Carbon::createFromFormat('d/m/Y', $dob);
            }

            // Try standard Y-m-d format
            return Carbon::parse($dob);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Whether a user may take payments from the reception workbench (web checkout and the
     * native client's payment wrapper both use this rule).
     */
    public static function userCanBill($user): bool
    {
        if (!$user) {
            return false;
        }
        $billingRoles = ['SUPERADMIN', 'SUPER-ADMIN', 'ADMIN', 'ACCOUNTS', 'ACCOUNTANT', 'BILLER', 'BILLING'];
        $userRoles = $user->roles ? $user->roles->pluck('name')->map(fn ($r) => strtoupper(trim($r)))->toArray() : [];

        return !empty(array_intersect($billingRoles, $userRoles))
            || $user->hasAnyRole([
                'SUPERADMIN', 'ADMIN', 'ACCOUNTS', 'BILLER', 'super-admin',
                'superadmin', 'admin', 'accounts', 'biller', 'billing', 'accountant',
                'Biller', 'Billing', 'Accounts', 'Accountant', 'Admin',
            ])
            || $user->can('see-accounts');
    }

    /**
     * Departments offered for free-form walk-in items and the service-request filter.
     */
    public static function activeDepartmentsQuery()
    {
        return \App\Models\Department::where('is_active', true)->orderBy('name')->get();
    }

    /**
     * Services offered as the optional registration fee (Hospital Config: registration category).
     */
    public static function registrationServicesQuery()
    {
        $registrationCategoryId = appsettings('registration_category_id');
        if (!$registrationCategoryId) {
            return collect();
        }

        return Service::with('price')
            ->where('category_id', $registrationCategoryId)
            ->where('status', 1)
            ->orderBy('service_name')
            ->get();
    }

    /**
     * Display the reception workbench
     */
    public function index()
    {
        $clinics = Clinic::all();
        $hmos = Hmo::with('scheme')->where('status', 1)->orderBy('name')->get();

        // Get registration services for optional registration fee
        $registrationServices = self::registrationServicesQuery();

        $canBillUser = self::userCanBill(auth()->user());

        $departments = self::activeDepartmentsQuery();

        return view('admin.reception.workbench', compact('clinics', 'hmos', 'registrationServices', 'canBillUser', 'departments'));
    }

    /**
     * Search patients for reception
     */
    public function searchPatients(Request $request)
    {
        $query = $request->get('q', '');

        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $patients = Patient::with(['user', 'hmo', 'account'])
            ->searchByTerm($query);

        if ($request->boolean('principals_only')) {
            $patients->where('is_family_principal', 1);
        }

        $patients = $patients->limit(20)
            ->get()
            ->map(function ($patient) {
                return [
                    'id' => $patient->id,
                    'user_id' => $patient->user_id,
                    'name' => userfullname($patient->user_id),
                    'file_no' => $patient->file_no ?? 'N/A',
                    'phone' => $patient->phone_no ?? 'N/A',
                    'gender' => $patient->gender,
                    'dob' => $patient->dob,
                    'age' => $patient->dob ? $this->parsePatientDob($patient->dob)?->age : null,
                    'hmo' => $patient->hmo->name ?? 'Private',
                    'hmo_id' => $patient->hmo_id,
                    'hmo_no' => $patient->hmo_no,
                    'photo' => $patient->user->filename ? asset('storage/image/user/' . $patient->user->filename) : asset('assets/images/default-avatar.png'),
                    'balance' => $patient->account->balance ?? 0,
                    'allergies' => $patient->allergies ?? [],
                ];
            });

        return response()->json($patients);
    }

    /**
     * Get full patient data for workspace
     */
    public function getPatient($patientId)
    {
        $patient = Patient::with(['user', 'hmo.scheme', 'account'])
            ->findOrFail($patientId);

        // Get current queue entries for this patient
        $queueEntries = DoctorQueue::with(['clinic', 'doctor.user', 'request_entry.service'])
            ->where('patient_id', $patientId)
            ->whereIn('status', [QueueStatus::WAITING, QueueStatus::VITALS_PENDING, QueueStatus::READY])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($q) {
                return [
                    'id' => $q->id,
                    'clinic' => $q->clinic->name ?? 'N/A',
                    'doctor' => $q->doctor ? userfullname($q->doctor->user_id) : 'Any Available',
                    'service' => $q->request_entry->service->service_name ?? 'Consultation',
                    'status' => $q->status,
                    'status_text' => QueueStatus::label($q->status),
                    'vitals_taken' => $q->vitals_taken,
                    'created_at' => $q->created_at->format('h:i A'),
                ];
            });

        // Get recent visits (last 5 encounters)
        $recentVisits = Encounter::with(['doctor', 'service'])
            ->where('patient_id', $patientId)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($e) {
                return [
                    'id' => $e->id,
                    'date' => $e->created_at->format('M d, Y'),
                    'doctor' => $e->doctor ? userfullname($e->doctor->id) : 'N/A',
                    'service' => $e->service->service_name ?? 'Consultation',
                    'reason' => $e->reasons_for_encounter,
                ];
            });

        // Get upcoming scheduled appointments & follow-ups
        $upcomingAppointments = DoctorAppointment::with(['clinic', 'doctor', 'parentAppointment'])
            ->where('patient_id', $patientId)
            ->where('status', QueueStatus::SCHEDULED)
            ->where('appointment_date', '>=', Carbon::today())
            ->orderBy('appointment_date')
            ->orderBy('start_time')
            ->limit(10)
            ->get()
            ->map(function ($appt) {
                return [
                    'id' => $appt->id,
                    'date' => $appt->appointment_date->format('M d, Y'),
                    'time' => $appt->start_time ? Carbon::parse($appt->start_time)->format('h:i A') : 'N/A',
                    'clinic' => $appt->clinic->name ?? 'N/A',
                    'doctor' => $appt->doctor ? userfullname($appt->doctor->user_id) : 'Any Available',
                    'reason' => $appt->reason ?? $appt->notes ?? '',
                    'is_follow_up' => $appt->parent_appointment_id !== null,
                    'is_prepaid_followup' => (bool) $appt->is_prepaid_followup,
                    'is_today' => $appt->appointment_date->isToday(),
                    'appointment_type' => $appt->appointment_type ?? 'scheduled',
                ];
            });

        // Calculate detailed age
        $ageText = 'N/A';
        if ($patient->dob) {
            $dob = $this->parsePatientDob($patient->dob);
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
        }

        $familyUserIds = $patient->family_user_ids;
        $familyMembers = \App\Models\Patient::with('user')
            ->whereIn('user_id', $familyUserIds)
            ->get()
            ->map(function ($f) {
                return [
                    'id' => $f->id,
                    'user_id' => $f->user_id,
                    'name' => userfullname($f->user_id),
                    'file_no' => $f->file_no,
                    'is_principal' => $f->id == $f->principal_id,
                ];
            });

        return response()->json([
            'patient' => [
                'id' => $patient->id,
                'user_id' => $patient->user_id,
                'name' => userfullname($patient->user_id),
                'is_family_principal' => $patient->id == $patient->principal_id,
                'family_members' => $familyMembers,
                'surname' => $patient->user->surname ?? '',
                'firstname' => $patient->user->firstname ?? '',
                'othername' => $patient->user->othername ?? '',
                'file_no' => $patient->file_no ?? 'N/A',
                'phone' => $patient->phone_no ?? 'N/A',
                'phone_no' => $patient->phone_no ?? '',
                'email' => $patient->user->email ?? 'N/A',
                'gender' => $patient->gender,
                'dob' => $patient->dob ? ($this->parsePatientDob($patient->dob)?->format('Y-m-d') ?? $patient->dob) : '',
                'dob_display' => $patient->dob ? ($this->parsePatientDob($patient->dob)?->format('M d, Y') ?? $patient->dob) : 'N/A',
                'age' => $ageText,
                'blood_group' => $patient->blood_group ?? '',
                'genotype' => $patient->genotype ?? '',
                'nationality' => $patient->nationality ?? 'Nigerian',
                'ethnicity' => $patient->ethnicity ?? '',
                'address' => $patient->address ?? '',
                'disability' => $patient->disability ?? 0,
                'disability_display' => $patient->disability == 1 ? 'Yes' : 'No',
                'next_of_kin_name' => $patient->next_of_kin_name ?? '',
                'next_of_kin_phone' => $patient->next_of_kin_phone ?? '',
                'next_of_kin_address' => $patient->next_of_kin_address ?? '',
                'next_of_kin_relationship' => $patient->next_of_kin_relationship ?? '',
                'occupation' => $patient->occupation ?? '',
                'hmo_name' => $patient->hmo->name ?? null,
                'hmo_id' => $patient->hmo_id,
                'hmo_no' => $patient->hmo_no ?? '',
                'hmo_plan' => $patient->hmo_plan ?? '',
                'hmo_category' => $patient->hmo && $patient->hmo->scheme ? $patient->hmo->scheme->name : 'N/A',
                'insurance_scheme' => $patient->insurance_scheme ?? 'N/A',
                'company' => $patient->company ?? '',
                'photo' => $patient->user->filename ? asset('storage/image/user/' . $patient->user->filename) : asset('assets/images/default-avatar.png'),
                'balance' => $patient->account->balance ?? 0,
                'allergies' => $patient->allergies ?? [],
                'medical_history' => $patient->medical_history ?? '',
                'misc' => $patient->misc ?? '',
                'filename' => $patient->user->filename ?? '',
                'passport_url' => $patient->user->filename ? asset('storage/image/user/' . $patient->user->filename) : null,
                'old_records' => $patient->user->old_records ?? '',
                'old_records_url' => $patient->user->old_records ? asset('storage/image/user/old_records/' . $patient->user->old_records) : null,
                'registration_workbench' => $patient->registration_workbench ?? 'reception',
                'registration_workbench_label' => $patient->registration_workbench_label,
                'registered_on' => $patient->registered_on,
                'registered_by' => $patient->registered_by,
                'registered_by_name' => $patient->registered_by_name,
                'can_edit' => $patient->can_edit,
                'is_admitted' => (bool) (($admSummary = $patient->activeAdmissionSummary()) && $admSummary['bed_id']),
                'admission' => $admSummary,
            ],
            'queue_entries' => $queueEntries,
            'recent_visits' => $recentVisits,
            'upcoming_appointments' => $upcomingAppointments,
        ]);
    }

    // getQueueStatusText() removed — replaced by QueueStatus::label()

    /**
     * Get patient's current queue entries
     */
    /**
     * Print routing slip for a queue entry
     */
    public function getRoutingSlip($queueId)
    {
        $queue = \App\Models\DoctorQueue::with(['patient.user', 'clinic', 'doctor.user', 'request_entry.service', 'appointment'])
            ->findOrFail($queueId);

        $html = '
            <div style="font-family: Arial, sans-serif; text-align: center;">
                <h2>ROUTING SLIP</h2>
                <h3>' . appsettings('hospital_name') . '</h3>
                <hr>
                <div style="text-align: left;">
                    <p><strong>Queue No:</strong> Q-' . str_pad($queue->id % 1000, 3, '0', STR_PAD_LEFT) . '</p>
                    <p><strong>Patient:</strong> ' . userfullname($queue->patient->user_id) . ' (' . ($queue->patient->file_no ?? 'N/A') . ')</p>
                    <p><strong>Date:</strong> ' . $queue->created_at->format('d M Y - h:i A') . '</p>
                    <hr>
                    <p><strong>Clinic:</strong> ' . ($queue->clinic->name ?? 'N/A') . '</p>
                    <p><strong>Service:</strong> ' . ($queue->request_entry && $queue->request_entry->service ? $queue->request_entry->service->service_name : 'Consultation') . '</p>
                    <p><strong>Doctor:</strong> ' . ($queue->doctor ? userfullname($queue->doctor->user_id) : 'Any Available') . '</p>
                    <p><strong>Type:</strong> ' . ($queue->appointment ? ($queue->appointment->appointment_type == 'walk_in' ? 'Walk-In' : 'Scheduled') : 'Walk-In') . '</p>
                </div>
                <hr>
                <p><small>Please proceed to the indicated clinic.</small></p>
            </div>
        ';

        return response()->json([
            'success' => true,
            'html' => $html,
        ]);
    }

    public function getPatientQueueEntries($id)
    {
        $today = Carbon::today();
        $patient = Patient::findOrFail($id);
        $familyPatientIds = $patient->family_patient_ids;

        $entries = DoctorQueue::whereIn('patient_id', $familyPatientIds)
            ->whereDate('created_at', $today)
            ->whereIn('status', [QueueStatus::WAITING, QueueStatus::VITALS_PENDING, QueueStatus::READY, QueueStatus::SCHEDULED]) // Active pre-consultation and scheduled entries
            ->with(['clinic', 'doctor.user', 'patient.user', 'request_entry.service', 'appointment'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($entry) use ($id) {
                // Generate queue number from ID (last 3-4 digits for readability)
                $queueNo = str_pad($entry->id % 1000, 3, '0', STR_PAD_LEFT);

                $isFamily = ($entry->patient_id != $id);
                $req = $entry->request_entry;
                $isPaid = $req && $req->payment_id ? true : false;
                $payableAmount = $req ? (float)$req->payable_amount : 0;

                return [
                    'id' => $entry->id,
                    'queue_no' => $queueNo,
                    'patient_name' => $entry->patient ? userfullname($entry->patient->user_id) : 'N/A',
                    'patient_file_no' => $entry->patient->file_no ?? 'N/A',
                    'patient_age' => $entry->patient && $entry->patient->dob ? Carbon::parse($entry->patient->dob)->age : 'N/A',
                    'patient_gender' => $entry->patient ? $entry->patient->gender : 'N/A',
                    'is_family' => $isFamily,
                    'clinic_name' => $entry->clinic->name ?? 'N/A',
                    'doctor_name' => $entry->doctor ? userfullname($entry->doctor->user_id) : null,
                    'service_name' => $req && $req->service ? $req->service->service_name : 'Consultation',
                    'appointment_type' => $entry->appointment ? ($entry->appointment->appointment_type == 'walk_in' ? 'Walk-In' : 'Scheduled') : 'Walk-In',
                    'status' => $entry->status,
                    'created_at' => $entry->created_at->format('H:i'),
                    'wait_time_mins' => $entry->created_at->diffInMinutes(now()),
                    'is_paid' => $isPaid,
                    'payable_amount' => $payableAmount,
                    'claims_amount' => $req ? (float)$req->claims_amount : 0,
                    'coverage_mode' => $req ? $req->coverage_mode : null,
                    'validation_status' => $req ? $req->validation_status : null, // approval code
                    'service_request_id' => $req ? $req->id : null,
                    'can_pay' => (!$isPaid && $req && $payableAmount > 0),
                ];
            });

        return response()->json($entries);
    }

    /**
     * Get queue counts for widgets
     */
    public function getQueueCounts()
    {
        // ── Performance: Range queries and conditional aggregation ──
        $todayStart = Carbon::today();
        $todayEnd = Carbon::tomorrow();

        $activeStatusesStr = implode(',', QueueStatus::ACTIVE);

        $queueCounts = \Illuminate\Support\Facades\DB::table('doctor_queues')
            ->where('created_at', '>=', $todayStart)
            ->where('created_at', '<', $todayEnd)
            ->selectRaw("
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as waiting,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as vitals_pending,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_consultation,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN priority = 'emergency' AND status IN ({$activeStatusesStr}) THEN 1 ELSE 0 END) as emergency,
                COUNT(*) as total_today
            ", [
                QueueStatus::WAITING,
                QueueStatus::VITALS_PENDING,
                QueueStatus::IN_CONSULTATION,
                QueueStatus::COMPLETED,
            ])->first();

        // HMO pending validation with DB Join (removes expensive whereHas)
        $hmoPendingCount = \Illuminate\Support\Facades\DB::table('product_or_service_requests as posr')
            ->join('users as u', 'posr.user_id', '=', 'u.id')
            ->join('patients as p', 'u.id', '=', 'p.user_id')
            ->whereNotNull('p.hmo_id')
            ->whereNotNull('posr.coverage_mode')
            ->where('posr.validation_status', 'pending')
            ->whereIn('posr.coverage_mode', ['primary', 'secondary'])
            ->where('posr.claims_amount', '>', 0)
            ->where('posr.reception_validated', 0)
            ->count();

        $counts = [
            'waiting' => (int) ($queueCounts->waiting ?? 0),
            'vitals_pending' => (int) ($queueCounts->vitals_pending ?? 0),
            'in_consultation' => (int) ($queueCounts->in_consultation ?? 0),
            'completed' => (int) ($queueCounts->completed ?? 0),
            'total_today' => (int) ($queueCounts->total_today ?? 0),
            'emergency' => (int) ($queueCounts->emergency ?? 0),
            'admitted' => AdmissionRequest::where('discharged', 0)->count(),
            'scheduled' => DoctorAppointment::where('appointment_date', '>=', $todayStart)
                ->where('appointment_date', '<', $todayEnd)
                ->where('status', QueueStatus::SCHEDULED)
                ->count(),
            'hmo_pending_validation' => $hmoPendingCount,
        ];

        return response()->json($counts);
    }

    /**
     * Get queue list for DataTable
     */
    public function getQueueList(Request $request)
    {
        $filter = $request->get('filter', 'all');
        $clinicId = $request->get('clinic_id');
        $today = Carbon::today();

        // Handle admitted patients separately
        if ($filter === 'admitted') {
            return $this->getAdmittedPatientsList($request);
        }

        $query = DoctorQueue::with(['patient.user', 'patient.hmo', 'clinic', 'doctor.user', 'request_entry.service'])
            ->whereDate('created_at', $today)
            ->orderByRaw("FIELD(IFNULL(priority,'routine'), 'emergency', 'urgent', 'routine') ASC")
            ->orderBy('created_at', 'desc');

        // Apply status filter
        if ($filter === 'waiting') {
            $query->where('status', QueueStatus::WAITING);
        } elseif ($filter === 'vitals') {
            $query->where('status', QueueStatus::VITALS_PENDING);
        } elseif ($filter === 'ready') {
            $query->where('status', QueueStatus::READY);
        } elseif ($filter === 'consultation') {
            $query->where('status', QueueStatus::IN_CONSULTATION);
        } elseif ($filter === 'completed') {
            $query->where('status', QueueStatus::COMPLETED);
        } elseif ($filter === 'emergency') {
            $query->where('priority', 'emergency')->whereIn('status', QueueStatus::ACTIVE);
        }

        // Apply clinic filter
        if ($clinicId) {
            $query->where('clinic_id', $clinicId);
        }

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('patient_name', function ($q) {
                return userfullname($q->patient->user_id);
            })
            ->addColumn('patient_file_no', function ($q) {
                return $q->patient->file_no ?? 'N/A';
            })
            ->addColumn('patient_hmo', function ($q) {
                return $q->patient->hmo->name ?? 'Private';
            })
            ->addColumn('clinic_name', function ($q) {
                return $q->clinic->name ?? 'N/A';
            })
            ->addColumn('doctor_name', function ($q) {
                return $q->doctor ? userfullname($q->doctor->user_id) : 'Any';
            })
            ->addColumn('service_name', function ($q) {
                return $q->request_entry->service->service_name ?? 'Consultation';
            })
            ->addColumn('status_badge', function ($q) {
                $badge = QueueStatus::badge($q->status);
                if ($q->priority === 'emergency') {
                    $badge = '<span class="badge bg-danger"><i class="fa fa-bolt"></i> EMERGENCY</span> ' . $badge;
                } elseif ($q->priority === 'urgent') {
                    $badge = '<span class="badge bg-warning text-dark">Urgent</span> ' . $badge;
                }
                // Add source badge if appointment-based
                if ($q->appointment_id) {
                    $badge .= ' <span class="badge bg-purple"><i class="mdi mdi-calendar-clock"></i> Appt</span>';
                }

                return $badge;
            })
            ->addColumn('time', function ($q) {
                return $q->created_at->format('h:i A');
            })
            ->addColumn('actions', function ($q) {
                return '<button class="btn btn-sm btn-primary btn-select-from-queue" data-patient-id="' . $q->patient_id . '">
                    <i class="mdi mdi-account"></i> Select
                </button>';
            })
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Get admitted patients list for DataTable
     */
    protected function getAdmittedPatientsList(Request $request)
    {
        $query = AdmissionRequest::with(['patient.user', 'patient.hmo', 'bed.wardRelation', 'doctor'])
            ->where('discharged', 0)
            ->orderBy('created_at', 'desc');

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('patient_name', function ($q) {
                return $q->patient ? userfullname($q->patient->user_id) : 'N/A';
            })
            ->addColumn('patient_file_no', function ($q) {
                return $q->patient->file_no ?? 'N/A';
            })
            ->addColumn('patient_hmo', function ($q) {
                return $q->patient->hmo->name ?? 'Private';
            })
            ->addColumn('clinic_name', function ($q) {
                return $q->bed && $q->bed->wardRelation ? $q->bed->wardRelation->name : 'Unassigned';
            })
            ->addColumn('doctor_name', function ($q) {
                return $q->doctor_id ? userfullname($q->doctor_id) : 'N/A';
            })
            ->addColumn('service_name', function ($q) {
                return $q->bed ? $q->bed->name : 'No Bed';
            })
            ->addColumn('status_badge', function ($q) {
                if ($q->bed_id) {
                    return '<span class="badge bg-danger">Admitted</span>';
                }

                return '<span class="badge bg-warning">Pending Bed</span>';
            })
            ->addColumn('time', function ($q) {
                return $q->created_at->format('M d, H:i');
            })
            ->addColumn('actions', function ($q) {
                return '<button class="btn btn-sm btn-primary btn-select-from-queue" data-patient-id="' . $q->patient_id . '">
                    <i class="mdi mdi-account"></i> Select
                </button>';
            })
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Get clinics list
     */
    public function getClinics()
    {
        $clinics = Clinic::orderBy('name')->get();

        return response()->json($clinics);
    }

    /**
     * Get doctors by clinic
     */
    public function getDoctorsByClinic($clinicId)
    {
        // Include doctors whose primary clinic matches OR who have this clinic
        // in their can_see_clinic_queues visibility list.
        $doctors = Staff::with(['user', 'user.active_locum_pass'])
            ->where(function ($q) use ($clinicId) {
                $q->where('clinic_id', $clinicId)
                  ->orWhereJsonContains('can_see_clinic_queues', (int) $clinicId);
            })
            ->where(function ($q) {
                $q->whereIn('employment_status', [Staff::STATUS_ACTIVE, Staff::STATUS_PROBATION])
                  ->orWhereNull('employment_status');
            })
            ->where(function ($q) {
                $q->where('status', '!=', 0)->orWhereNull('status');
            })
            ->whereHas('user', function ($uq) {
                $uq->where('status', '!=', 0);
            })
            ->get()
            ->filter(function ($staff) use ($clinicId) {
                // If staff is locum, verify active shift pass and allowed clinic permissions
                if ($staff->isLocum()) {
                    if (!$staff->user || !$staff->user->hasActiveLocumPass()) {
                        return false;
                    }
                    $activePass = $staff->user->active_locum_pass;
                    if ($activePass && !empty($activePass->allowed_clinic_ids)) {
                        if (!in_array((int) $clinicId, array_map('intval', $activePass->allowed_clinic_ids))) {
                            return false;
                        }
                    }
                }

                return true;
            })
            ->map(function ($staff) use ($clinicId) {
                return [
                    'id' => $staff->id,
                    'user_id' => $staff->user_id,
                    'name' => userfullname($staff->user_id),
                    'primary' => (int) $staff->clinic_id === (int) $clinicId,
                    'is_locum' => $staff->isLocum(),
                ];
            })
            ->sortByDesc('primary')
            ->values();

        return response()->json($doctors);
    }

    /**
     * Get consultation services
     */
    public function getConsultationServices()
    {
        // Get services in consultation-related categories
        $services = Service::with('price')
            ->whereHas('category', function ($q) {
                $q->where('category_name', 'like', '%consult%')
                  ->orWhere('category_name', 'like', '%clinic%');
            })
            ->orWhere('service_name', 'like', '%consult%')
            ->where('status', 1)
            ->orderBy('service_name')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->service_name,
                    'code' => $s->service_code,
                    'price' => $s->price->sale_price ?? 0,
                    'category' => $s->category->category_name ?? 'General',
                ];
            });

        return response()->json($services);
    }

    /**
     * Get lab services
     */
    public function getLabServices(Request $request)
    {
        $search = $request->get('q', '');

        $query = Service::with(['price', 'category.department', 'department'])
            ->whereHas('category', function ($q) {
                $q->where('category_name', 'like', '%lab%')
                  ->orWhere('category_name', 'like', '%investigation%')
                  ->orWhere('category_name', 'like', '%test%');
            })
            ->where('status', 1);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('service_name', 'like', "%{$search}%")
                  ->orWhere('service_code', 'like', "%{$search}%");
            });
        }

        $services = $query->orderBy('service_name')
            ->limit(50)
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->service_name,
                    'code' => $s->service_code,
                    'price' => $s->price->sale_price ?? 0,
                    'category' => $s->category->category_name ?? 'Lab',
                    'department_id' => $s->getEffectiveDepartmentId(),
                    'department_name' => $s->getEffectiveDepartmentName('Laboratory'),
                ];
            });

        return response()->json($services);
    }

    /**
     * Get imaging services
     */
    public function getImagingServices(Request $request)
    {
        $search = $request->get('q', '');

        $query = Service::with(['price', 'category.department', 'department'])
            ->whereHas('category', function ($q) {
                $q->where('category_name', 'like', '%imaging%')
                  ->orWhere('category_name', 'like', '%radiology%')
                  ->orWhere('category_name', 'like', '%x-ray%')
                  ->orWhere('category_name', 'like', '%scan%')
                  ->orWhere('category_name', 'like', '%ultrasound%');
            })
            ->where('status', 1);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('service_name', 'like', "%{$search}%")
                  ->orWhere('service_code', 'like', "%{$search}%");
            });
        }

        $services = $query->orderBy('service_name')
            ->limit(50)
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->service_name,
                    'code' => $s->service_code,
                    'price' => $s->price->sale_price ?? 0,
                    'category' => $s->category->category_name ?? 'Imaging',
                    'department_id' => $s->getEffectiveDepartmentId(),
                    'department_name' => $s->getEffectiveDepartmentName('Radiology & Imaging'),
                ];
            });

        return response()->json($services);
    }

    /**
     * Get procedure services for walk-in sales
     */
    public function getProcedureServices(Request $request)
    {
        $search = $request->get('q', '');

        $query = Service::with(['price', 'category.department', 'department'])
            ->whereHas('category', function ($q) {
                $q->where('category_name', 'like', '%procedure%')
                  ->orWhere('category_name', 'like', '%surgery%')
                  ->orWhere('category_name', 'like', '%theatre%')
                  ->orWhere('category_name', 'like', '%operation%')
                  ->orWhere('category_name', 'like', '%dressing%');
            })
            ->where('status', 1);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('service_name', 'like', "%{$search}%")
                  ->orWhere('service_code', 'like', "%{$search}%");
            });
        }

        $services = $query->orderBy('service_name')
            ->limit(50)
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->service_name,
                    'code' => $s->service_code,
                    'price' => $s->price->sale_price ?? 0,
                    'category' => $s->category->category_name ?? 'Procedure',
                    'department_id' => $s->getEffectiveDepartmentId(),
                    'department_name' => $s->getEffectiveDepartmentName('Surgical / Theatre'),
                ];
            });

        return response()->json($services);
    }

    /**
     * Get products for walk-in sales
     */
    public function getProducts(Request $request)
    {
        $search = $request->get('q', '');

        $query = Product::with(['price', 'category.department', 'department'])
            ->walkInSellable()
            ->where('status', 1);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', "%{$search}%")
                  ->orWhere('product_code', 'like', "%{$search}%");
            });
        }

        $products = $query->orderBy('product_name')
            ->limit(50)
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->product_name,
                    'code' => $p->product_code,
                    'product_type' => $p->product_type ?? 'drug',
                    'base_unit_name' => $p->base_unit_name ?? 'Piece',
                    'price' => $p->price->current_sale_price ?? 0,
                    'category' => $p->category->category_name ?? 'Product',
                    'stock' => $p->current_quantity ?? 0,
                    'department_id' => $p->getEffectiveDepartmentId(),
                    'department_name' => $p->getEffectiveDepartmentName('Pharmacy'),
                ];
            });

        return response()->json($products);
    }

    /**
     * Calculate tariff preview with HMO coverage
     */
    public function getTariffPreview(Request $request)
    {
        $patientId = $request->get('patient_id');
        $serviceId = $request->get('service_id');
        $productId = $request->get('product_id');
        $qty = $request->get('qty', 1);

        $patient = Patient::with('hmo')->find($patientId);

        if (!$patient) {
            return response()->json(['error' => 'Patient not found'], 404);
        }

        // Get base price
        $basePrice = 0;
        $itemName = '';
        $departmentId = null;
        $departmentName = null;

        if ($serviceId) {
            $service = Service::with(['price', 'category.department', 'department'])->find($serviceId);
            if ($service) {
                $basePrice = $service->price->sale_price ?? 0;
                $itemName = $service->service_name;
                $departmentId = $service->getEffectiveDepartmentId();
                $departmentName = $service->getEffectiveDepartmentName('General');
            }
        } elseif ($productId) {
            $product = Product::with(['price', 'category.department', 'department'])->find($productId);
            if ($product) {
                $basePrice = $product->price->current_sale_price ?? 0;
                $itemName = $product->product_name;
                $departmentId = $product->getEffectiveDepartmentId();
                $departmentName = $product->getEffectiveDepartmentName('Pharmacy');
            }
        }

        $totalBasePrice = $basePrice * $qty;

        // Check HMO coverage
        $payableAmount = $totalBasePrice;
        $claimsAmount = 0;
        $coverageMode = null;
        $validationStatus = 'not_required';
        $coveragePercent = 0;

        if (!\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) { // Self/Private scheme patients never get a tariff
            try {
                $hmoData = HmoHelper::applyHmoTariff($patientId, $productId, $serviceId);

                if ($hmoData) {
                    $payableAmount = ($hmoData['payable_amount'] ?? 0) * $qty;
                    $claimsAmount = ($hmoData['claims_amount'] ?? 0) * $qty;
                    $coverageMode = $hmoData['coverage_mode'];
                    $validationStatus = $hmoData['validation_status'];

                    if ($totalBasePrice > 0) {
                        $coveragePercent = round(($claimsAmount / $totalBasePrice) * 100);
                    }
                }
            } catch (\Exception $e) {
                // HMO tariff not found - patient pays full price
                $payableAmount = $totalBasePrice;
                $claimsAmount = 0;
                $coverageMode = null;
            }
        }

        return response()->json([
            'item_name' => $itemName,
            'qty' => $qty,
            'base_price' => $basePrice,
            'total_base_price' => $totalBasePrice,
            'payable_amount' => $payableAmount,
            'claims_amount' => $claimsAmount,
            'coverage_mode' => $coverageMode,
            'coverage_percent' => $coveragePercent,
            'validation_status' => $validationStatus,
            'validation_required' => in_array($coverageMode, ['primary', 'secondary']),
            'hmo_name' => $patient->hmo->name ?? 'Private',
            'department_id' => $departmentId,
            'department_name' => $departmentName,
        ]);
    }

    /**
     * Book consultation (send to queue)
     */
    public function bookConsultation(Request $request)
    {
        // Support array of bookings for family batch booking, fallback to scalar for backward compatibility
        if ($request->has('bookings') && is_array($request->bookings)) {
            $bookings = $request->bookings;
        } else {
            $request->validate([
                'patient_id' => 'required|exists:patients,id',
                'service_id' => 'required|exists:services,id',
                'clinic_id' => 'required|exists:clinics,id',
                'doctor_id' => 'nullable|exists:staff,id',
            ]);

            $bookings = [
                [
                    'patient_id' => $request->patient_id,
                    'service_id' => $request->service_id,
                    'clinic_id' => $request->clinic_id,
                    'doctor_id' => $request->doctor_id,
                    'force_rebill' => $request->input('force_rebill', 0),
                    'appointment_date' => $request->appointment_date,
                    'start_time' => $request->start_time,
                    'end_time' => $request->end_time,
                    'appointment_type' => $request->appointment_type,
                    'appointment_notes' => $request->appointment_notes,
                ],
            ];
        }

        try {
            DB::beginTransaction();

            $receptionistStaff = Staff::where('user_id', Auth::id())->first();
            if (!$receptionistStaff) {
                return response()->json(['error' => 'Staff profile not found for current user.'], 422);
            }

            $consultationCategoryId = appsettings('consultation_category_id');
            $responses = [];

            foreach ($bookings as $booking) {
                $patient = Patient::find($booking['patient_id'] ?? null);
                $service = Service::with('price')->find($booking['service_id'] ?? null);

                if (!$patient || !$service) {
                    continue;
                }

                $forceRebill = $booking['force_rebill'] ?? 0;
                $skipBilling = false;
                $serviceRequestId = null;

                if (!$forceRebill && $service->category_id == $consultationCategoryId) {
                    $cycleDuration = (int) ($service->consult_cycle_duration ?? appsettings('consultation_cycle_duration') ?? 24);
                    if ($cycleDuration > 0) {
                        $threshold = Carbon::now()->subHours($cycleDuration);

                        // Find most recent consultation queue for this patient in the SAME clinic and SAME service within the duration threshold
                        $recentConsult = DoctorQueue::where('patient_id', $patient->id)
                            ->where('clinic_id', $booking['clinic_id'])
                            ->where('status', '!=', QueueStatus::CANCELLED)
                            ->whereHas('request_entry', function ($q) use ($booking, $consultationCategoryId) {
                                $q->where('service_id', $booking['service_id'])
                                    ->whereHas('service', function ($q2) use ($consultationCategoryId) {
                                        $q2->where('category_id', $consultationCategoryId);
                                    });
                            })
                            ->where('created_at', '>=', $threshold)
                            ->latest()
                            ->first();

                        if ($recentConsult) {
                            $skipBilling = true;
                            $serviceRequestId = $recentConsult->request_entry_id;
                        }
                    }
                }

                if (!$skipBilling) {
                    // Create ProductOrServiceRequest (Billing)
                    $serviceRequest = new ProductOrServiceRequest();
                    $serviceRequest->service_id = $booking['service_id'];
                    $serviceRequest->user_id = $patient->user_id;
                    $serviceRequest->staff_user_id = Auth::id();

                    // Apply HMO tariff if applicable
                    if (!\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                        try {
                            $hmoData = HmoHelper::applyHmoTariff($patient->id, null, $booking['service_id']);
                            if ($hmoData) {
                                $serviceRequest->payable_amount = $hmoData['payable_amount'];
                                $serviceRequest->claims_amount = $hmoData['claims_amount'];
                                $serviceRequest->coverage_mode = $hmoData['coverage_mode'];
                                $serviceRequest->validation_status = $hmoData['validation_status'];
                            }
                        } catch (\Exception $e) {
                            Log::warning('HMO tariff not found for service', [
                                'patient_id' => $patient->id,
                                'service_id' => $booking['service_id'],
                                'error' => $e->getMessage(),
                            ]);
                        }
                    } else {
                        // Private patient - standard pricing
                        $serviceRequest->payable_amount = $service->price->sale_price ?? 0;
                    }

                    $serviceRequest->save();
                    $serviceRequestId = $serviceRequest->id;
                }

                // Create queue entry
                $queue = new DoctorQueue();
                $queue->patient_id = $patient->id;
                $queue->clinic_id = $booking['clinic_id'];
                $queue->receptionist_id = $receptionistStaff->id;
                $queue->request_entry_id = $serviceRequestId;
                $queue->status = QueueStatus::WAITING;

                if (!empty($booking['doctor_id'])) {
                    $queue->staff_id = $booking['doctor_id'];
                }

                if (!empty($booking['appointment_date'])) {
                    // ── Scheduled appointment ────────────────────────────────
                    $appointment = DoctorAppointment::create([
                        'patient_id' => $patient->id,
                        'clinic_id' => $booking['clinic_id'],
                        'staff_id' => $booking['doctor_id'] ?? null,
                        'appointment_date' => $booking['appointment_date'],
                        'start_time' => $booking['start_time'] ?? '09:00',
                        'end_time' => $booking['end_time'] ?? '09:30',
                        'duration_minutes' => (int) (Carbon::parse($booking['start_time'] ?? '09:00')->diffInMinutes(Carbon::parse($booking['end_time'] ?? '09:30'))),
                        'appointment_type' => $booking['appointment_type'] ?? 'scheduled',
                        'status' => QueueStatus::SCHEDULED,
                        'booked_by' => $receptionistStaff->id,
                        'source' => 'reception',
                        'service_request_id' => $serviceRequestId,
                        'notes' => $booking['appointment_notes'] ?? null,
                    ]);
                    $queue->appointment_id = $appointment->id;
                    $queue->status = QueueStatus::SCHEDULED;
                    $queue->save();
                } else {
                    // ── Walk-in: save queue first, then create its appointment
                    $queue->save();

                    $slotDuration = (int) (appsettings('default_slot_duration') ?? 15);
                    $now = Carbon::now();
                    $startMinute = (int) floor($now->minute / $slotDuration) * $slotDuration;
                    $start = $now->copy()->setTime($now->hour, $startMinute, 0);
                    $end = $start->copy()->addMinutes($slotDuration);

                    $appointment = DoctorAppointment::create([
                        'patient_id' => $patient->id,
                        'clinic_id' => $booking['clinic_id'],
                        'staff_id' => $booking['doctor_id'] ?? null,
                        'appointment_date' => Carbon::today(),
                        'start_time' => $start->format('H:i'),
                        'end_time' => $end->format('H:i'),
                        'duration_minutes' => $slotDuration,
                        'appointment_type' => 'walk_in',
                        'status' => QueueStatus::WAITING,
                        'booked_by' => $receptionistStaff->id,
                        'source' => 'reception',
                        'service_request_id' => $serviceRequestId,
                        'doctor_queue_id' => $queue->id,
                        'checked_in_at' => $now,
                    ]);

                    $queue->appointment_id = $appointment->id;
                    $queue->save();
                }

                $payableAmount = 0;
                if (!$skipBilling && isset($serviceRequest)) {
                    $payableAmount = $serviceRequest->payable_amount;
                }

                $responses[] = [
                    'patient_id' => $patient->id,
                    'queue_id' => $queue->id,
                    'appointment_id' => $queue->appointment_id,
                    'service_request_id' => $serviceRequestId,
                    'is_new_bill' => !$skipBilling,
                    'payable_amount' => $payableAmount,
                ];
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($responses) > 1 ? count($responses) . ' appointments created successfully' : 'Patient added to queue successfully',
                'queue_id' => $responses[0]['queue_id'] ?? null,
                'appointment_id' => $responses[0]['appointment_id'] ?? null,
                'batch_responses' => $responses,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error booking consultation', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to book consultation: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Book walk-in services (lab, imaging, products)
     */
    public function bookWalkinServices(Request $request)
    {
        $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'items' => 'required|array|min:1',
            'items.*.type' => 'required|in:lab,imaging,product,procedure,free_form',
            'items.*.id' => 'nullable',
            'items.*.department_id' => 'nullable|integer',
            'items.*.qty' => 'nullable|integer|min:1',
            'items.*.quantity' => 'nullable|integer|min:1',
            'items.*.name' => 'nullable|string',
            'items.*.price' => 'nullable|numeric|min:0',
            'items.*.base_price' => 'nullable|numeric|min:0',
            'items.*.payable_amount' => 'nullable|numeric|min:0',
            'items.*.is_billable' => 'nullable',
            'items.*.description' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $patient = Patient::find($request->patient_id);
            $createdRequests = [];
            $settings = appsettings();

            foreach ($request->items as $item) {
                $qty = isset($item['qty']) ? (int) $item['qty'] : (isset($item['quantity']) ? (int) $item['quantity'] : 1);
                $type = $item['type'];
                $deptId = !empty($item['department_id']) ? (int) $item['department_id'] : null;

                // Granular walkin permission check
                if ($type === 'lab' && !($settings->walkin_lab_enabled ?? true)) {
                    throw new \Exception('Walk-in lab orders are currently disabled by administration.');
                }
                if ($type === 'imaging' && !($settings->walkin_imaging_enabled ?? true)) {
                    throw new \Exception('Walk-in imaging orders are currently disabled by administration.');
                }
                if ($type === 'product' && !($settings->walkin_products_enabled ?? true)) {
                    throw new \Exception('Walk-in product sales are currently disabled by administration.');
                }
                if ($type === 'procedure' && !($settings->walkin_procedures_enabled ?? true)) {
                    throw new \Exception('Walk-in procedures are currently disabled by administration.');
                }
                if ($type === 'free_form' && !($settings->walkin_free_form_enabled ?? true)) {
                    throw new \Exception('Walk-in custom/free-form billing is currently disabled by administration.');
                }

                if ($type === 'lab') {
                    // Create lab service request
                    $serviceRequest = $this->createServiceRequest($patient, $item['id'], null, 1, $deptId);

                    $isFullyCovered = ($serviceRequest->payable_amount !== null && (float) $serviceRequest->payable_amount <= 0) || !empty($serviceRequest->payment_id);
                    $labRequest = new LabServiceRequest();
                    $labRequest->service_request_id = $serviceRequest->id;
                    $labRequest->service_id = $item['id'];
                    $labRequest->patient_id = $patient->id;
                    $labRequest->doctor_id = null; // Walk-in, no doctor
                    $labRequest->status = $isFullyCovered ? 2 : 1; // Advance to sample collection if already covered
                    if ($isFullyCovered) {
                        $labRequest->billed_by = Auth::id();
                        $labRequest->billed_date = now();
                        $labRequest->self_perform_intent = true;
                    }
                    $labRequest->save();

                    $createdRequests[] = [
                        'type' => 'lab',
                        'id' => $labRequest->id,
                        'service_request_id' => $serviceRequest->id,
                        'payable_amount' => (float)($serviceRequest->payable_amount ?? 0),
                        'claims_amount' => (float)($serviceRequest->claims_amount ?? 0),
                        'department_id' => $serviceRequest->getEffectiveDepartmentId(),
                        'department_name' => $serviceRequest->getEffectiveDepartmentName('Laboratory'),
                    ];

                } elseif ($type === 'imaging') {
                    // Create imaging service request
                    $serviceRequest = $this->createServiceRequest($patient, $item['id'], null, 1, $deptId);

                    $isFullyCovered = ($serviceRequest->payable_amount !== null && (float) $serviceRequest->payable_amount <= 0) || !empty($serviceRequest->payment_id);
                    $imagingRequest = new ImagingServiceRequest();
                    $imagingRequest->service_request_id = $serviceRequest->id;
                    $imagingRequest->service_id = $item['id'];
                    $imagingRequest->patient_id = $patient->id;
                    $imagingRequest->doctor_id = null;
                    $imagingRequest->status = $isFullyCovered ? 2 : 1; // Advance to results/investigations if already covered
                    if ($isFullyCovered) {
                        $imagingRequest->billed_by = Auth::id();
                        $imagingRequest->billed_date = now();
                        $imagingRequest->self_perform_intent = true;
                    }
                    $imagingRequest->save();

                    $createdRequests[] = [
                        'type' => 'imaging',
                        'id' => $imagingRequest->id,
                        'service_request_id' => $serviceRequest->id,
                        'payable_amount' => (float)($serviceRequest->payable_amount ?? 0),
                        'claims_amount' => (float)($serviceRequest->claims_amount ?? 0),
                        'department_id' => $serviceRequest->getEffectiveDepartmentId(),
                        'department_name' => $serviceRequest->getEffectiveDepartmentName('Radiology & Imaging'),
                    ];

                } elseif ($type === 'product') {
                    // Create product request
                    $serviceRequest = $this->createServiceRequest($patient, null, $item['id'], $qty, $deptId);

                    $isFullyCovered = ($serviceRequest->payable_amount !== null && (float) $serviceRequest->payable_amount <= 0) || !empty($serviceRequest->payment_id);
                    $productRequest = new ProductRequest();
                    $productRequest->product_request_id = $serviceRequest->id;
                    $productRequest->product_id = $item['id'];
                    $productRequest->patient_id = $patient->id;
                    $productRequest->doctor_id = null;
                    $productRequest->status = $isFullyCovered ? 2 : 1; // Advance to ready to dispense if already covered
                    if ($isFullyCovered) {
                        $productRequest->billed_by = Auth::id();
                        $productRequest->billed_date = now();
                    }
                    $productRequest->save();

                    $createdRequests[] = [
                        'type' => 'product',
                        'id' => $productRequest->id,
                        'service_request_id' => $serviceRequest->id,
                        'payable_amount' => (float)($serviceRequest->payable_amount ?? 0),
                        'claims_amount' => (float)($serviceRequest->claims_amount ?? 0),
                        'department_id' => $serviceRequest->getEffectiveDepartmentId(),
                        'department_name' => $serviceRequest->getEffectiveDepartmentName('Pharmacy'),
                    ];

                } elseif ($type === 'procedure') {
                    // Create procedure request
                    $serviceRequest = $this->createServiceRequest($patient, $item['id'], null, $qty, $deptId);

                    $proc = new \App\Models\Procedure();
                    $proc->service_id = $item['id'];
                    $proc->patient_id = $patient->id;
                    $proc->requested_by = Auth::id();
                    $proc->requested_on = now();
                    $proc->priority = 'routine';
                    $proc->procedure_status = \App\Models\Procedure::STATUS_REQUESTED;
                    $proc->product_or_service_request_id = $serviceRequest->id;
                    $proc->save();

                    $createdRequests[] = [
                        'type' => 'procedure',
                        'id' => $proc->id,
                        'service_request_id' => $serviceRequest->id,
                        'payable_amount' => (float)($serviceRequest->payable_amount ?? 0),
                        'claims_amount' => (float)($serviceRequest->claims_amount ?? 0),
                        'department_id' => $serviceRequest->getEffectiveDepartmentId(),
                        'department_name' => $serviceRequest->getEffectiveDepartmentName('Surgery / Theatre'),
                    ];

                } elseif ($type === 'free_form') {
                    // Create free-form item
                    $unitPrice = isset($item['price']) ? (float) $item['price'] : (isset($item['base_price']) ? (float) $item['base_price'] : (isset($item['payable_amount']) ? (float) $item['payable_amount'] : 0));
                    $isBillable = isset($item['is_billable']) ? (filter_var($item['is_billable'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true) : true;
                    $name = !empty($item['name']) ? $item['name'] : (!empty($item['id']) ? $item['id'] : 'Custom Item');

                    $serviceRequest = new ProductOrServiceRequest();
                    $serviceRequest->user_id = $patient->user_id;
                    $serviceRequest->patient_id = $patient->id;
                    $serviceRequest->staff_user_id = Auth::id();
                    $serviceRequest->is_free_form = true;
                    $serviceRequest->free_form_name = $name;
                    $serviceRequest->free_form_description = $item['description'] ?? null;
                    if (!empty($deptId)) {
                        $serviceRequest->department_id = $deptId;
                    }
                    $serviceRequest->is_billable = $isBillable;
                    $serviceRequest->qty = $qty;
                    $serviceRequest->amount = $unitPrice * $qty;
                    $serviceRequest->payable_amount = $isBillable ? ($unitPrice * $qty) : 0;
                    $serviceRequest->claims_amount = 0;
                    $serviceRequest->coverage_mode = 'cash';
                    $serviceRequest->save();

                    $createdRequests[] = [
                        'type' => 'free_form',
                        'id' => $serviceRequest->id,
                        'service_request_id' => $serviceRequest->id,
                        'name' => $name,
                        'payable_amount' => (float) $serviceRequest->payable_amount,
                        'claims_amount' => 0,
                        'is_billable' => (bool) $isBillable,
                        'department_id' => $serviceRequest->getEffectiveDepartmentId(),
                        'department_name' => $serviceRequest->getEffectiveDepartmentName('General'),
                    ];
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($createdRequests) . ' item(s) booked successfully. Awaiting billing.',
                'requests' => $this->withLineQuantities($createdRequests),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error booking walk-in services', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to book services: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Helper to create ProductOrServiceRequest with HMO tariff
     */
    /**
     * Adds each line's name, quantity and per-unit payable (from its ProductOrServiceRequest) so a
     * checkout can show the items and quantities booked; payable_amount stays the line total.
     */
    private function withLineQuantities(array $rows): array
    {
        $ids = array_values(array_filter(array_map(fn ($r) => $r['service_request_id'] ?? null, $rows)));
        $lines = ProductOrServiceRequest::with(['service', 'product'])->whereIn('id', $ids)->get()->keyBy('id');

        return array_map(function ($r) use ($lines) {
            $line = $lines[$r['service_request_id'] ?? 0] ?? null;
            if (!$line) {
                return $r;
            }
            $qty = max(1, (float) ($line->qty ?? 1));
            $r['name'] = ($r['name'] ?? null) ?: (optional($line->service)->service_name ?? optional($line->product)->product_name ?? 'Item');
            $r['qty'] = $qty;
            $r['unit_payable'] = round((float) ($line->payable_amount ?? 0) / $qty, 2);

            return $r;
        }, $rows);
    }

    private function createServiceRequest($patient, $serviceId = null, $productId = null, $qty = 1, $departmentId = null)
    {
        $serviceRequest = new ProductOrServiceRequest();
        $serviceRequest->service_id = $serviceId;
        $serviceRequest->product_id = $productId;
        $serviceRequest->user_id = $patient->user_id;
        $serviceRequest->patient_id = $patient->id;
        $serviceRequest->staff_user_id = Auth::id();
        $serviceRequest->qty = $qty;
        if (!empty($departmentId)) {
            $serviceRequest->department_id = (int)$departmentId;
        }

        // Apply HMO tariff if applicable
        if (!\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
            try {
                $hmoData = HmoHelper::applyHmoTariff($patient->id, $productId, $serviceId);
                if ($hmoData) {
                    $serviceRequest->payable_amount = $hmoData['payable_amount'] * $qty;
                    $serviceRequest->claims_amount = $hmoData['claims_amount'] * $qty;
                    $serviceRequest->coverage_mode = $hmoData['coverage_mode'];
                    $serviceRequest->validation_status = $hmoData['validation_status'];
                }
            } catch (\Exception $e) {
                // No HMO tariff - patient pays standard price
                if ($serviceId) {
                    $service = Service::with('price')->find($serviceId);
                    $serviceRequest->payable_amount = ($service->price->sale_price ?? 0) * $qty;
                } elseif ($productId) {
                    $product = Product::with('price')->find($productId);
                    $serviceRequest->payable_amount = ($product->price->current_sale_price ?? 0) * $qty;
                }
            }
        } else {
            // Private patient - standard pricing
            if ($serviceId) {
                $service = Service::with('price')->find($serviceId);
                $serviceRequest->payable_amount = ($service->price->sale_price ?? 0) * $qty;
            } elseif ($productId) {
                $product = Product::with('price')->find($productId);
                $serviceRequest->payable_amount = ($product->price->current_sale_price ?? 0) * $qty;
            }
        }

        $serviceRequest->save();

        return $serviceRequest;
    }

    /**
     * Get patient visit history
     */
    public function getVisitHistory(Request $request, $patientId)
    {
        $query = Encounter::with(['doctor', 'service', 'labRequests.service'])
            ->where('patient_id', $patientId)
            ->orderBy('created_at', 'desc');

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('date', function ($e) {
                return $e->created_at->format('M d, Y h:i A');
            })
            ->addColumn('doctor_name', function ($e) {
                return $e->doctor ? userfullname($e->doctor->id) : 'N/A';
            })
            ->addColumn('service_name', function ($e) {
                return $e->service->service_name ?? 'Consultation';
            })
            ->addColumn('reason', function ($e) {
                return $e->reasons_for_encounter ?? '-';
            })
            ->addColumn('actions', function ($e) {
                return '<a href="' . route('patient.show', $e->patient_id) . '?section=doctorNotesCardBody"
                    class="btn btn-sm btn-info" target="_blank">
                    <i class="mdi mdi-eye"></i> View Details
                </a>';
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    /**
     * Quick patient registration
     */
    public function quickRegister(Request $request)
    {
        if (!$request->filled('dob')) {
            if ($request->filled('age')) {
                $unit = $request->input('age_unit', 'years');
                $val = (int) $request->input('age');
                $d = Carbon::now();
                if ($unit === 'days') {
                    $d->subDays($val);
                } elseif ($unit === 'months') {
                    $d->subMonths($val);
                } else {
                    $d->subYears($val);
                }
                $request->merge(['dob' => $d->format('Y-m-d')]);
            } elseif ($request->filled('age_group')) {
                $groupYears = [
                    'toddler' => 3,
                    'child' => 8,
                    'adolescent' => 15,
                    'young_adult' => 25,
                    'adult' => 45,
                    'older_adult' => 60,
                    'elderly' => 70,
                ];
                $ag = $request->input('age_group');
                $d = Carbon::now();
                if ($ag === 'neonate') {
                    $d->subDays(14);
                } elseif ($ag === 'infant') {
                    $d->subMonths(6);
                } elseif (isset($groupYears[$ag])) {
                    $d->subYears($groupYears[$ag]);
                }
                $request->merge(['dob' => $d->format('Y-m-d')]);
            }
        }

        $request->validate([
            'surname' => 'required|min:2|max:150',
            'firstname' => 'required|min:2|max:150',
            'gender' => 'required|in:Male,Female,Others',
            'dob' => 'required|date|before_or_equal:today|after:1900-01-01',
            'hmo_id' => 'nullable|exists:hmos,id',
            // Same format rules as PatientController (phone, next of kin, occupation)
            'phone_no' => \App\Http\Controllers\PatientController::profileRules()['phone_no'],
            'next_of_kin_phone' => \App\Http\Controllers\PatientController::profileRules()['next_of_kin_phone'],
            'next_of_kin_name' => 'nullable|string|max:150',
            'next_of_kin_relationship' => 'nullable|string|max:60',
            'occupation' => 'nullable|string|max:120',
            'filename' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'old_records' => 'nullable|file|mimes:pdf,doc,docx,jpeg,png,jpg|max:5120',
        ]);

        try {
            DB::beginTransaction();

            // Generate email if not provided
            $email = $request->email ?? strtolower($request->firstname . '.' . $request->surname . '.' . rand(100, 999) . '@hms.com');

            // Create user
            $user = new User();
            $user->surname = ucwords($request->surname);
            $user->firstname = ucwords($request->firstname);
            $user->othername = $request->othername ? ucwords($request->othername) : null;
            $user->email = $email;
            $user->password = bcrypt('123456');
            $user->is_admin = 19; // Patient role
            $user->status = 1;
            $user->save();

            // Create patient
            $patient = new Patient();
            $patient->user_id = $user->id;
            // File number handling:
            // - "clean" mode (or edit): save the entered file number exactly as-is, no prefix logic.
            // - auto/manual mode (create): typed numbers get the department prefix; a blank number
            //   gets the next one in the department's own sequence (walk-in EX- sequence).
            $workbench = $request->registration_workbench ?? 'reception';
            $fileNoMode = $request->file_no_mode ?? '';
            $fileNo = trim($request->file_no ?? '');
            if ($fileNoMode === 'clean') {
                $patient->file_no = $fileNo !== '' ? $fileNo : null;
            } else {
                if ($fileNo === '') {
                    $fileNo = $this->nextFileNumberFor(Patient::getPrefixForWorkbench($workbench) ?? 'EX-');
                }
                $patient->file_no = Patient::applyWorkbenchPrefix($fileNo, $workbench);
            }
            $patient->gender = $request->gender;
            $patient->dob = $request->dob;
            $patient->phone_no = $request->phone_no;
            $patient->address = $request->address;
            $patient->blood_group = $request->blood_group;
            $patient->genotype = $request->genotype;
            $patient->disability = $request->disability ?? 0;
            $patient->nationality = $request->nationality ?? 'Nigerian';
            $patient->ethnicity = $request->ethnicity;
            $patient->occupation = $request->occupation;
            $patient->allergies = $request->allergies;
            $patient->medical_history = $request->medical_history;
            $patient->misc = $request->misc;
            $patient->next_of_kin_name = $request->next_of_kin_name;
            $patient->next_of_kin_phone = $request->next_of_kin_phone;
            $patient->next_of_kin_address = $request->next_of_kin_address;
            $patient->next_of_kin_relationship = $request->next_of_kin_relationship;
            $patient->hmo_id = $request->hmo_id ?? 1; // Default to Private
            $patient->hmo_no = $request->hmo_no;
            $patient->registration_workbench = $request->registration_workbench ?? 'reception';
            $patient->registered_by = Auth::id();
            $patient->referred_from = $request->referred_from ?? null;

            $patient->is_family_principal = $request->has('is_family_principal') && filter_var($request->is_family_principal, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            $patient->principal_id = $request->principal_id ?? null;
            if ($patient->is_family_principal) {
                $patient->principal_id = null;
            }

            // Handle passport photo upload - save to user model
            if ($request->hasFile('filename')) {
                $file = $request->file('filename');
                $filename = 'patient_' . time() . '_' . $user->id . '.' . $file->getClientOriginalExtension();

                // Save main image
                $path = storage_path('/app/public/image/user/');
                if (!file_exists($path)) {
                    mkdir($path, 0755, true);
                }
                Image::make($file)
                    ->resize(215, 215)
                    ->save($path . $filename);

                // Save thumbnail
                $thumbnail_path = storage_path('/app/public/image/user/thumbnail/');
                if (!file_exists($thumbnail_path)) {
                    mkdir($thumbnail_path, 0755, true);
                }
                Image::make($file)
                    ->resize(106, 106)
                    ->save($thumbnail_path . $filename);

                $user->filename = $filename;
                $user->save();
            } elseif ($request->passport_data) {
                // Handle webcam captured photo (base64 data)
                $imageData = $request->passport_data;

                // Remove data URL prefix if present
                if (strpos($imageData, 'data:image') === 0) {
                    $imageData = preg_replace('/^data:image\/\w+;base64,/', '', $imageData);
                }

                $decodedImage = base64_decode($imageData);
                $filename = 'patient_' . time() . '_' . $user->id . '.jpg';

                // Save main image
                $path = storage_path('/app/public/image/user/');
                if (!file_exists($path)) {
                    mkdir($path, 0755, true);
                }
                Image::make($decodedImage)
                    ->resize(215, 215)
                    ->save($path . $filename);

                // Save thumbnail
                $thumbnail_path = storage_path('/app/public/image/user/thumbnail/');
                if (!file_exists($thumbnail_path)) {
                    mkdir($thumbnail_path, 0755, true);
                }
                Image::make($decodedImage)
                    ->resize(106, 106)
                    ->save($thumbnail_path . $filename);

                $user->filename = $filename;
                $user->save();
            }

            // Handle old records upload
            if ($request->hasFile('old_records')) {
                $file = $request->file('old_records');
                $filename = 'records_' . time() . '_' . $user->id . '.' . $file->getClientOriginalExtension();
                Storage::disk('old_records')->put($filename, $file->get());
                $user->old_records = $filename;
                $user->save();
            }

            $patient->save();

            // Create patient account
            $account = new PatientAccount();
            $account->patient_id = $patient->id;
            $account->balance = 0;
            $account->save();

            // Create registration fee billing entry if selected
            if ($request->registration_service_id) {
                $regService = Service::with('price')->find($request->registration_service_id);
                if ($regService && $regService->price) {
                    ProductOrServiceRequest::create([
                        'user_id' => $user->id,
                        'staff_user_id' => Auth::id(),
                        'service_id' => $regService->id,
                        'qty' => 1,
                        'payable_amount' => $regService->price->sale_price ?? 0,
                    ]);
                    Log::info("Registration fee added for patient via quickRegister: {$patient->id}, service: {$regService->id}");
                }
            }

            DB::commit();

            if (appsettings('goonline', 0) == 1) {
                $fullName = trim($user->surname . ' ' . $user->firstname . ' ' . ($user->othername ?? ''));
                DispatchCoreHmsSyncJob::dispatchSafely('patient', [
                    'name' => $fullName,
                    'gender' => $user->gender ?? $patient->gender,
                    'dob' => $patient->dob ?? null,
                    'phone_no' => $patient->phone_no ?? null,
                    'hmo_id' => $patient->hmo_id ?? null,
                    'file_no' => $patient->file_no ?? null,
                    'status' => 'Active',
                ], $patient->id, now()->toDateTimeString());
            }

            return response()->json([
                'success' => true,
                'message' => 'Patient registered successfully',
                'patient' => [
                    'id' => $patient->id,
                    'user_id' => $user->id,
                    'name' => trim($user->surname . ' ' . $user->firstname . ' ' . ($user->othername ?? '')),
                    'file_no' => $patient->file_no,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error registering patient', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to register patient: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get HMOs list
     */
    public function getHmos()
    {
        $hmos = Hmo::with('scheme')
            ->orderBy('name')
            ->get()
            ->map(function ($hmo) {
                return [
                    'id' => $hmo->id,
                    'name' => $hmo->name,
                    'scheme' => $hmo->scheme->name ?? 'General',
                    'scheme_name' => $hmo->scheme->name ?? 'General',
                ];
            });

        return response()->json($hmos);
    }

    /**
     * Get today's statistics for reception dashboard
     */
    public function getTodayStats()
    {
        $today = Carbon::today();

        $stats = [
            'new_registrations' => Patient::whereDate('created_at', $today)->count(),
            'total_queued' => DoctorQueue::whereDate('created_at', $today)->count(),
            'consultations_done' => DoctorQueue::where('status', QueueStatus::COMPLETED)->whereDate('created_at', $today)->count(),
            'pending_services' => ProductOrServiceRequest::whereNull('payment_id')
                ->whereDate('created_at', $today)
                ->count(),
        ];

        return response()->json($stats);
    }

    /**
     * Next file number within a prefix sequence (e.g. LAB-0014 after LAB-0013), or "<prefix>0001".
     */
    protected function nextFileNumberFor(string $prefix): string
    {
        $last = Patient::whereNotNull('file_no')
            ->where('file_no', 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->value('file_no');
        if (!$last) {
            return $prefix . '0001';
        }
        $next = $this->incrementLastNumericSegment($last);

        return str_starts_with(strtoupper($next), strtoupper($prefix)) ? $next : $prefix . ltrim($next, '- ');
    }

    /**
     * Get the next sequential file number
     * Handles various formats: 14-38-78, EMR009, EMR-90, 7809PT, etc.
     * Only increments the last numeric segment while preserving the format
     */
    public function getNextFileNumber()
    {
        $workbench = request()->query('workbench');
        $prefix = request()->query('prefix');

        if (empty($prefix) && !empty($workbench)) {
            $prefix = Patient::getPrefixForWorkbench($workbench);
        }

        // If a prefix is specified, scope query strictly to that prefix.
        // If NO prefix is specified (normal patient registration), exclude all recognized prefixes
        // so that walk-in or departmental registrations NEVER affect the normal sequential counter!
        $query = Patient::whereNotNull('file_no')->where('file_no', '!=', '');
        if ($prefix) {
            $query->where('file_no', 'like', $prefix . '%');
        } else {
            $recognizedPrefixes = Patient::getAllRecognizedPrefixes();
            $query->where(function ($q) use ($recognizedPrefixes) {
                foreach ($recognizedPrefixes as $pfx) {
                    $q->where('file_no', 'not like', $pfx . '%');
                }
            });
        }

        // The series the department may use (e.g. maternity: ANC- and PANC-), so clients offer the same switch.
        $prefixOptions = Patient::getPrefixOptionsForWorkbench($workbench);
        if (!$prefixOptions && $prefix) {
            $prefixOptions = [$prefix];
        }

        $recentPatients = $query->orderBy('id', 'desc')
            ->limit(5)
            ->get(['id', 'file_no']);

        $recentFileNumbers = $recentPatients->pluck('file_no')->toArray();

        if ($recentPatients->isEmpty()) {
            $defaultNo = $prefix ? $prefix . '0001' : '1';

            return response()->json([
                'file_no' => $defaultNo,
                'last_file_no' => null,
                'recent_file_nos' => [],
                'format_pattern' => $prefix ? $prefix . 'NNNN' : null,
                'format_example' => null,
                'prefix' => $prefix,
                'prefix_options' => $prefixOptions,
                'workbench' => $workbench,
            ]);
        }

        $lastFileNo = $recentPatients->first()->file_no;
        $nextFileNo = $this->incrementLastNumericSegment($lastFileNo);

        if ($prefix && !str_starts_with(strtoupper($nextFileNo), strtoupper($prefix))) {
            $nextFileNo = $prefix . ltrim($nextFileNo, '- ');
        }

        // Detect and describe the format pattern
        $formatInfo = $this->detectFileNumberFormat($lastFileNo);

        return response()->json([
            'file_no' => $nextFileNo,
            'last_file_no' => $lastFileNo,
            'recent_file_nos' => $recentFileNumbers,
            'format_pattern' => $formatInfo['pattern'],
            'format_example' => $formatInfo['example'],
            'prefix' => $prefix,
            'prefix_options' => $prefixOptions,
            'workbench' => $workbench,
        ]);
    }

    /**
     * Check if a file number already exists
     */
    public function checkFileNumberExists(Request $request)
    {
        $fileNo = $request->input('file_no');
        $excludePatientId = $request->input('exclude_patient_id'); // For edit mode

        $query = Patient::where('file_no', $fileNo);

        if ($excludePatientId) {
            $query->where('id', '!=', $excludePatientId);
        }

        $existingPatients = $query->with('user')->limit(3)->get();

        $patients = $existingPatients->map(function ($patient) {
            return [
                'id' => $patient->id,
                'name' => $patient->user ? userfullname($patient->user->id) : 'Unknown',
                'file_no' => $patient->file_no,
            ];
        });

        return response()->json([
            'exists' => $existingPatients->isNotEmpty(),
            'count' => $existingPatients->count(),
            'patients' => $patients,
        ]);
    }

    /**
     * Check for potential duplicate patients by name, phone, or DOB
     */
    public function checkDuplicatePatient(Request $request)
    {
        $surname = trim($request->input('surname', ''));
        $firstname = trim($request->input('firstname', ''));
        $phone = trim($request->input('phone', ''));
        $dob = $request->input('dob');
        $excludeId = $request->input('exclude_patient_id');

        if (strlen($surname) < 2 && strlen($firstname) < 2 && strlen($phone) < 4 && !$dob) {
            return response()->json(['matches' => [], 'count' => 0]);
        }

        $query = Patient::with('user')
            ->whereHas('user', function ($q) {
                $q->where('is_admin', 19); // patients only
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        // Build OR conditions for fuzzy matching
        $query->where(function ($q) use ($surname, $firstname, $phone, $dob) {
            // Name match: surname + firstname together
            if (strlen($surname) >= 2 && strlen($firstname) >= 2) {
                $q->orWhere(function ($sub) use ($surname, $firstname) {
                    $sub->whereHas('user', function ($uq) use ($surname, $firstname) {
                        $uq->where('surname', 'like', $surname . '%')
                            ->where('firstname', 'like', $firstname . '%');
                    });
                });
                // Also check swapped name (surname entered as firstname)
                $q->orWhere(function ($sub) use ($surname, $firstname) {
                    $sub->whereHas('user', function ($uq) use ($surname, $firstname) {
                        $uq->where('surname', 'like', $firstname . '%')
                            ->where('firstname', 'like', $surname . '%');
                    });
                });
            }

            // Phone match (if 7+ digits provided)
            if (strlen($phone) >= 7) {
                $q->orWhere('phone_no', 'like', '%' . substr($phone, -7));
            }

            // DOB + surname match
            if ($dob && strlen($surname) >= 2) {
                $q->orWhere(function ($sub) use ($surname, $dob) {
                    $sub->where('dob', $dob)
                        ->whereHas('user', function ($uq) use ($surname) {
                            $uq->where('surname', 'like', $surname . '%');
                        });
                });
            }
        });

        $patients = $query->limit(5)->get();

        // Score each match for relevance
        $matches = $patients->map(function ($patient) use ($surname, $firstname, $phone, $dob) {
            $user = $patient->user;
            if (!$user) {
                return null;
            }

            $reasons = [];
            $score = 0;

            // Name similarity
            if (strlen($surname) >= 2 && strlen($firstname) >= 2) {
                $surnameMatch = stripos($user->surname, $surname) === 0;
                $firstnameMatch = stripos($user->firstname, $firstname) === 0;
                $swappedSurname = stripos($user->surname, $firstname) === 0;
                $swappedFirstname = stripos($user->firstname, $surname) === 0;

                if ($surnameMatch && $firstnameMatch) {
                    $reasons[] = 'Same name';
                    $score += 50;
                } elseif ($swappedSurname && $swappedFirstname) {
                    $reasons[] = 'Name match (swapped)';
                    $score += 40;
                } elseif ($surnameMatch || $firstnameMatch) {
                    $reasons[] = 'Partial name match';
                    $score += 20;
                }
            }

            // Phone similarity
            if (strlen($phone) >= 7 && $patient->phone_no) {
                if (substr($patient->phone_no, -7) === substr($phone, -7)) {
                    $reasons[] = 'Same phone';
                    $score += 30;
                }
            }

            // DOB match
            if ($dob && $patient->dob) {
                $patientDob = $patient->dob instanceof \Carbon\Carbon
                    ? $patient->dob->format('Y-m-d')
                    : date('Y-m-d', strtotime($patient->dob));
                if ($patientDob === $dob) {
                    $reasons[] = 'Same DOB';
                    $score += 20;
                }
            }

            if (empty($reasons)) {
                return null;
            }

            return [
                'id' => $patient->id,
                'file_no' => $patient->file_no,
                'name' => userfullname($user->id),
                'phone' => $patient->phone_no,
                'dob' => $patient->dob ? ($patient->dob instanceof \Carbon\Carbon ? $patient->dob->format('d/m/Y') : date('d/m/Y', strtotime($patient->dob))) : null,
                'gender' => $patient->gender,
                'reasons' => $reasons,
                'score' => $score,
            ];
        })->filter()->sortByDesc('score')->values();

        return response()->json([
            'matches' => $matches,
            'count' => $matches->count(),
        ]);
    }

    /**
     * Detect the format pattern of a file number
     */
    private function detectFileNumberFormat(string $fileNo): array
    {
        // Analyze the file number to describe its format
        $pattern = '';
        $example = '';

        if (preg_match('/^([A-Za-z]+)[-]?(\d+)$/', $fileNo, $matches)) {
            // Format: EMR001 or EMR-001
            $prefix = $matches[1];
            $hasHyphen = strpos($fileNo, '-') !== false;
            $numLength = strlen($matches[2]);
            $pattern = $prefix . ($hasHyphen ? '-' : '') . str_repeat('#', $numLength);
            $example = $prefix . ($hasHyphen ? '-' : '') . str_pad('X', $numLength, '0', STR_PAD_LEFT);
        } elseif (preg_match('/^(\d+)[-](\d+)[-](\d+)$/', $fileNo, $matches)) {
            // Format: 14-38-78
            $pattern = str_repeat('#', strlen($matches[1])) . '-' . str_repeat('#', strlen($matches[2])) . '-' . str_repeat('#', strlen($matches[3]));
            $example = 'XX-XX-XX';
        } elseif (preg_match('/^(\d+)([A-Za-z]+)$/', $fileNo, $matches)) {
            // Format: 7809PT
            $numLength = strlen($matches[1]);
            $suffix = $matches[2];
            $pattern = str_repeat('#', $numLength) . $suffix;
            $example = str_repeat('X', $numLength) . $suffix;
        } elseif (preg_match('/^\d+$/', $fileNo)) {
            // Pure numeric
            $pattern = str_repeat('#', strlen($fileNo));
            $example = 'Sequential number';
        } else {
            // Unknown format
            $pattern = 'Custom';
            $example = $fileNo;
        }

        return [
            'pattern' => $pattern,
            'example' => $example,
        ];
    }

    /**
     * Increment only the last numeric segment of a file number
     * Examples:
     *   14-38-78  → 14-38-79
     *   EMR009    → EMR010
     *   EMR-90    → EMR-91
     *   7809PT    → 7810PT
     *   ABC       → ABC1 (no numbers found, append 1)
     */
    private function incrementLastNumericSegment(string $fileNo): string
    {
        // Find the last numeric segment in the string
        // This regex captures everything before the last number, the last number itself, and everything after
        if (preg_match('/^(.*?)(\d+)(\D*)$/', $fileNo, $matches)) {
            $prefix = $matches[1];      // Everything before the last number
            $number = $matches[2];      // The last numeric segment
            $suffix = $matches[3];      // Everything after the last number (non-digits)

            // Preserve leading zeros by tracking the original length
            $originalLength = strlen($number);
            $incrementedNumber = intval($number) + 1;

            // Pad with leading zeros to maintain format (if new number doesn't exceed original length)
            $newNumber = str_pad($incrementedNumber, $originalLength, '0', STR_PAD_LEFT);

            return $prefix . $newNumber . $suffix;
        }

        // No numeric segment found, append "1"
        return $fileNo . '1';
    }

    /**
     * Update patient information
     */
    public function updatePatient(Request $request, $patientId)
    {
        $request->validate([
            'surname' => 'required|min:2|max:150',
            'firstname' => 'required|min:2|max:150',
            'gender' => 'required|in:Male,Female,Others',
            'dob' => 'required|date|before_or_equal:today|after:1900-01-01',
            // Same format rules as PatientController (phone, next of kin, occupation)
            'phone_no' => \App\Http\Controllers\PatientController::profileRules()['phone_no'],
            'next_of_kin_phone' => \App\Http\Controllers\PatientController::profileRules()['next_of_kin_phone'],
            'next_of_kin_name' => 'nullable|string|max:150',
            'next_of_kin_relationship' => 'nullable|string|max:60',
            'occupation' => 'nullable|string|max:120',
            'filename' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'old_records' => 'nullable|file|mimes:pdf,doc,docx,jpeg,png,jpg|max:5120',
        ]);

        try {
            DB::beginTransaction();

            $patient = Patient::with('user')->findOrFail($patientId);

            if (!Gate::allows('patient-edit', $patient)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: You are only permitted to edit patients registered by your department or from Reception.',
                ], 403);
            }

            $user = $patient->user;

            // Update user info
            $user->surname = ucwords($request->surname);
            $user->firstname = ucwords($request->firstname);
            $user->othername = $request->othername ? ucwords($request->othername) : null;
            if ($request->email) {
                $user->email = $request->email;
            }
            $user->save();

            // Update patient info
            // File number handling: preserve any existing prefix the patient already has.
            // If the patient has a file number (with or without prefix), store it exactly as provided.
            // Only add prefix for NEW patients during registration (handled in quickRegister).
            $existingFileNo = $patient->file_no;
            $requestedFileNo = $request->file_no;

            // Store the requested file number - it already contains prefix if needed
            $patient->file_no = $requestedFileNo ?? $existingFileNo;
            $patient->gender = $request->gender;
            $patient->dob = $request->dob;
            $patient->phone_no = $request->phone_no;
            $patient->address = $request->address;
            $patient->blood_group = $request->blood_group;
            $patient->genotype = $request->genotype;
            $patient->disability = $request->disability ?? 0;
            $patient->nationality = $request->nationality ?? 'Nigerian';
            $patient->ethnicity = $request->ethnicity;
            $patient->occupation = $request->occupation;
            $patient->allergies = $request->allergies;
            $patient->medical_history = $request->medical_history;
            $patient->misc = $request->misc;
            $patient->next_of_kin_name = $request->next_of_kin_name;
            $patient->next_of_kin_phone = $request->next_of_kin_phone;
            $patient->next_of_kin_address = $request->next_of_kin_address;
            $patient->next_of_kin_relationship = $request->next_of_kin_relationship;
            $patient->hmo_id = $request->hmo_id ?? 1;
            $patient->hmo_no = $request->hmo_no;

            $patient->is_family_principal = $request->has('is_family_principal') && filter_var($request->is_family_principal, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            $patient->principal_id = $request->principal_id ?? null;
            if ($patient->is_family_principal) {
                $patient->principal_id = null;
            }

            // Handle passport photo upload - save to user model
            if ($request->hasFile('filename')) {
                // Delete old file if exists
                if ($user->filename && $user->filename !== 'avatar.png' && Storage::exists('public/image/user/' . $user->filename)) {
                    Storage::delete('public/image/user/' . $user->filename);
                }
                $file = $request->file('filename');
                $filename = 'patient_' . time() . '_' . $user->id . '.' . $file->getClientOriginalExtension();

                // Save main image
                $path = storage_path('/app/public/image/user/');
                if (!file_exists($path)) {
                    mkdir($path, 0755, true);
                }
                Image::make($file)
                    ->resize(215, 215)
                    ->save($path . $filename);

                // Save thumbnail
                $thumbnail_path = storage_path('/app/public/image/user/thumbnail/');
                if (!file_exists($thumbnail_path)) {
                    mkdir($thumbnail_path, 0755, true);
                }
                Image::make($file)
                    ->resize(106, 106)
                    ->save($thumbnail_path . $filename);

                $user->filename = $filename;
                $user->save();
            } elseif ($request->passport_data) {
                // Handle webcam captured photo (base64 data)
                // Delete old file if exists
                if ($user->filename && $user->filename !== 'avatar.png' && Storage::exists('public/image/user/' . $user->filename)) {
                    Storage::delete('public/image/user/' . $user->filename);
                }

                $imageData = $request->passport_data;

                // Remove data URL prefix if present
                if (strpos($imageData, 'data:image') === 0) {
                    $imageData = preg_replace('/^data:image\/\w+;base64,/', '', $imageData);
                }

                $decodedImage = base64_decode($imageData);
                $filename = 'patient_' . time() . '_' . $user->id . '.jpg';

                // Save main image
                $path = storage_path('/app/public/image/user/');
                if (!file_exists($path)) {
                    mkdir($path, 0755, true);
                }
                Image::make($decodedImage)
                    ->resize(215, 215)
                    ->save($path . $filename);

                // Save thumbnail
                $thumbnail_path = storage_path('/app/public/image/user/thumbnail/');
                if (!file_exists($thumbnail_path)) {
                    mkdir($thumbnail_path, 0755, true);
                }
                Image::make($decodedImage)
                    ->resize(106, 106)
                    ->save($thumbnail_path . $filename);

                $user->filename = $filename;
                $user->save();
            }

            // Handle old records upload
            if ($request->hasFile('old_records')) {
                // Delete old file if exists
                if ($user->old_records && Storage::exists('public/image/user/old_records/' . $user->old_records)) {
                    Storage::delete('public/image/user/old_records/' . $user->old_records);
                }
                $file = $request->file('old_records');
                $filename = 'records_' . time() . '_' . $user->id . '.' . $file->getClientOriginalExtension();
                Storage::disk('old_records')->put($filename, $file->get());
                $user->old_records = $filename;
                $user->save();
            }

            $patient->save();

            DB::commit();

            if (appsettings('goonline', 0) == 1) {
                $fullName = trim($user->surname . ' ' . $user->firstname . ' ' . ($user->othername ?? ''));
                DispatchCoreHmsSyncJob::dispatchSafely('patient', [
                    'name' => $fullName,
                    'gender' => $user->gender ?? $patient->gender,
                    'dob' => $patient->dob ?? null,
                    'phone_no' => $patient->phone_no ?? null,
                    'hmo_id' => $patient->hmo_id ?? null,
                    'file_no' => $patient->file_no ?? null,
                    'status' => 'Active',
                ], $patient->id, now()->toDateTimeString());
            }

            return response()->json([
                'success' => true,
                'message' => 'Patient updated successfully',
                'patient' => [
                    'id' => $patient->id,
                    'user_id' => $user->id,
                    'name' => trim($user->surname . ' ' . $user->firstname . ' ' . ($user->othername ?? '')),
                    'file_no' => $patient->file_no,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating patient', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update patient: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ==========================================
    // REPORTS METHODS
    // ==========================================

    /**
     * Get reports statistics
     */
    public function getReportsStatistics(Request $request)
    {
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : Carbon::now()->startOfMonth();
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : Carbon::now()->endOfDay();
        $clinicId = $request->clinic_id;
        $hmoId = $request->hmo_id;

        // New registrations
        $registrationsQuery = Patient::whereBetween('created_at', [$dateFrom, $dateTo]);
        if ($hmoId) {
            $registrationsQuery->where('hmo_id', $hmoId);
        }
        $newRegistrations = $registrationsQuery->count();

        // Queue entries
        $queueQuery = DoctorQueue::whereBetween('doctor_queues.created_at', [$dateFrom, $dateTo]);
        if ($clinicId) {
            $queueQuery->where('clinic_id', $clinicId);
        }
        $totalQueued = $queueQuery->count();
        $pendingQueue = (clone $queueQuery)->whereIn('status', [QueueStatus::WAITING, QueueStatus::VITALS_PENDING, QueueStatus::READY])->count();

        // Completed visits (encounters)
        $visitsQuery = Encounter::whereBetween('encounters.created_at', [$dateFrom, $dateTo]);
        $completedVisits = $visitsQuery->count();

        // Average wait time - estimate from queue entries (no start_time column, use 15 min average)
        $avgWaitTime = 15; // Default estimate since start_time doesn't exist

        // Return visit rate (patients with multiple visits)
        $totalPatients = Encounter::whereBetween('created_at', [$dateFrom, $dateTo])
            ->distinct('patient_id')
            ->count('patient_id');

        $returnPatients = Encounter::whereBetween('created_at', [$dateFrom, $dateTo])
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        $returnRate = $totalPatients > 0 ? round(($returnPatients / $totalPatients) * 100, 1) : 0;

        // Top clinics
        $topClinics = DoctorQueue::whereBetween('doctor_queues.created_at', [$dateFrom, $dateTo])
            ->join('clinics', 'doctor_queues.clinic_id', '=', 'clinics.id')
            ->select('clinics.name', DB::raw('COUNT(*) as visits'))
            ->groupBy('clinics.id', 'clinics.name')
            ->orderByDesc('visits')
            ->limit(5)
            ->get();

        $totalClinicVisits = $topClinics->sum('visits');

        return response()->json([
            'new_registrations' => $newRegistrations,
            'total_queued' => $totalQueued,
            'completed_visits' => $completedVisits,
            'pending_queue' => $pendingQueue,
            'avg_wait_time' => round($avgWaitTime ?? 0),
            'return_rate' => $returnRate,
            'top_clinics' => $topClinics->map(function ($clinic) use ($totalClinicVisits) {
                return [
                    'name' => $clinic->name,
                    'visits' => $clinic->visits,
                    'percentage' => $totalClinicVisits > 0 ? round(($clinic->visits / $totalClinicVisits) * 100, 1) : 0,
                ];
            }),
        ]);
    }

    /**
     * Get registrations report data (DataTables server-side)
     */
    public function getRegistrationsReport(Request $request)
    {
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : Carbon::now()->startOfMonth();
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : Carbon::now()->endOfDay();

        $query = Patient::with(['user', 'hmo'])
            ->whereBetween('patients.created_at', [$dateFrom, $dateTo]);

        // Filters
        if ($request->hmo_id) {
            $query->where('hmo_id', $request->hmo_id);
        }

        if ($request->patient_search) {
            $search = $request->patient_search;
            $query->where(function ($q) use ($search) {
                $q->where('file_no', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('surname', 'like', "%{$search}%")
                            ->orWhere('firstname', 'like', "%{$search}%");
                    });
            });
        }

        return DataTables::of($query)
            ->addColumn('date', function ($patient) {
                return $patient->created_at->format('M d, Y H:i');
            })
            ->addColumn('file_no', function ($patient) {
                return $patient->file_no ?? 'N/A';
            })
            ->addColumn('patient_name', function ($patient) {
                return userfullname($patient->user_id);
            })
            ->addColumn('gender', function ($patient) {
                return $patient->gender ?? '-';
            })
            ->addColumn('age', function ($patient) {
                if ($patient->dob) {
                    $dob = $this->parsePatientDob($patient->dob);

                    return $dob ? $dob->age . 'y' : '-';
                }

                return '-';
            })
            ->addColumn('phone', function ($patient) {
                return $patient->phone_no ?? '-';
            })
            ->addColumn('hmo', function ($patient) {
                return $patient->hmo->name ?? 'Private';
            })
            ->addColumn('registered_by', function ($patient) {
                return 'System';
            })
            ->addColumn('actions', function ($patient) {
                return '<button class="btn btn-sm btn-info view-patient-btn" data-id="' . $patient->id . '">
                            <i class="mdi mdi-eye"></i>
                        </button>';
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    /**
     * Get queue report data (DataTables server-side)
     */
    public function getQueueReport(Request $request)
    {
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : Carbon::now()->startOfMonth();
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : Carbon::now()->endOfDay();

        $query = DoctorQueue::with(['patient.user', 'clinic', 'doctor.user', 'request_entry.service'])
            ->whereBetween('doctor_queues.created_at', [$dateFrom, $dateTo]);

        // Filters
        if ($request->clinic_id) {
            $query->where('clinic_id', $request->clinic_id);
        }

        if ($request->patient_search) {
            $search = $request->patient_search;
            $query->whereHas('patient', function ($q) use ($search) {
                $q->where('file_no', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('surname', 'like', "%{$search}%")
                            ->orWhere('firstname', 'like', "%{$search}%");
                    });
            });
        }

        return DataTables::of($query)
            ->addColumn('datetime', function ($q) {
                return $q->created_at->format('M d, Y H:i');
            })
            ->addColumn('file_no', function ($q) {
                return $q->patient->file_no ?? 'N/A';
            })
            ->addColumn('patient_name', function ($q) {
                return userfullname($q->patient->user_id ?? 0);
            })
            ->addColumn('clinic', function ($q) {
                return $q->clinic->name ?? '-';
            })
            ->addColumn('doctor', function ($q) {
                return $q->doctor ? userfullname($q->doctor->user_id) : 'Any Available';
            })
            ->addColumn('service', function ($q) {
                return $q->request_entry->service->service_name ?? 'Consultation';
            })
            ->addColumn('status', function ($q) {
                $statuses = [
                    1 => '<span class="badge bg-warning">Waiting</span>',
                    2 => '<span class="badge bg-info">Vitals Pending</span>',
                    3 => '<span class="badge bg-primary">In Consultation</span>',
                    4 => '<span class="badge bg-success">Completed</span>',
                ];

                return $statuses[$q->status] ?? '<span class="badge bg-secondary">Unknown</span>';
            })
            ->addColumn('wait_time', function ($q) {
                if ($q->start_time) {
                    $wait = Carbon::parse($q->created_at)->diffInMinutes(Carbon::parse($q->start_time));

                    return $wait . 'm';
                } elseif ($q->status < 4) {
                    $wait = Carbon::parse($q->created_at)->diffInMinutes(Carbon::now());

                    return $wait . 'm (ongoing)';
                }

                return '-';
            })
            ->addColumn('actions', function ($q) {
                return '<button class="btn btn-sm btn-info view-patient-btn" data-id="' . $q->patient_id . '">
                            <i class="mdi mdi-eye"></i>
                        </button>';
            })
            ->rawColumns(['status', 'actions'])
            ->make(true);
    }

    /**
     * Get visits report data (DataTables server-side)
     */
    public function getVisitsReport(Request $request)
    {
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : Carbon::now()->startOfMonth();
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : Carbon::now()->endOfDay();

        $query = Encounter::with(['patient.user', 'patient.hmo', 'doctor', 'service'])
            ->whereBetween('encounters.created_at', [$dateFrom, $dateTo]);

        // Filters
        if ($request->hmo_id) {
            $query->whereHas('patient', function ($q) use ($request) {
                $q->where('hmo_id', $request->hmo_id);
            });
        }

        if ($request->patient_search) {
            $search = $request->patient_search;
            $query->whereHas('patient', function ($q) use ($search) {
                $q->where('file_no', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('surname', 'like', "%{$search}%")
                            ->orWhere('firstname', 'like', "%{$search}%");
                    });
            });
        }

        return DataTables::of($query)
            ->addColumn('date', function ($e) {
                return $e->created_at->format('M d, Y');
            })
            ->addColumn('file_no', function ($e) {
                return $e->patient->file_no ?? 'N/A';
            })
            ->addColumn('patient_name', function ($e) {
                return userfullname($e->patient->user_id ?? 0);
            })
            ->addColumn('clinic', function ($e) {
                // Get clinic from doctor queue if exists
                $queue = DoctorQueue::where('patient_id', $e->patient_id)
                    ->whereDate('created_at', $e->created_at->toDateString())
                    ->with('clinic')
                    ->first();

                return $queue && $queue->clinic ? $queue->clinic->name : '-';
            })
            ->addColumn('doctor', function ($e) {
                return $e->doctor ? userfullname($e->doctor->id) : '-';
            })
            ->addColumn('reason', function ($e) {
                $reason = $e->reasons_for_encounter ?? '-';

                return strlen($reason) > 30 ? substr($reason, 0, 30) . '...' : $reason;
            })
            ->addColumn('hmo', function ($e) {
                return $e->patient->hmo->name ?? 'Private';
            })
            ->addColumn('type', function ($e) {
                $previousVisits = Encounter::where('patient_id', $e->patient_id)
                    ->where('created_at', '<', $e->created_at)
                    ->count();

                return $previousVisits > 0
                    ? '<span class="badge bg-info">Return</span>'
                    : '<span class="badge bg-success">New</span>';
            })
            ->addColumn('actions', function ($e) {
                return '<button class="btn btn-sm btn-info view-patient-btn" data-id="' . $e->patient_id . '">
                            <i class="mdi mdi-eye"></i>
                        </button>';
            })
            ->rawColumns(['type', 'actions'])
            ->make(true);
    }

    /**
     * Get chart data for reports
     */
    public function getChartData(Request $request)
    {
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : Carbon::now()->startOfMonth();
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : Carbon::now()->endOfDay();

        // Registration trends
        // Registration trends
        $registrationTrends = Patient::whereBetween('patients.created_at', [$dateFrom, $dateTo])
            ->select(DB::raw('DATE(patients.created_at) as date'), DB::raw('COUNT(*) as count'))
            ->groupBy(DB::raw('DATE(patients.created_at)'))
            ->orderBy('date')
            ->get();

        // HMO distribution
        $hmoDistribution = Patient::whereBetween('patients.created_at', [$dateFrom, $dateTo])
            ->join('hmos', 'patients.hmo_id', '=', 'hmos.id')
            ->select('hmos.name', DB::raw('COUNT(*) as count'))
            ->groupBy('hmos.id', 'hmos.name')
            ->orderByDesc('count')
            ->limit(6)
            ->get();

        // Peak hours
        $peakHours = DoctorQueue::whereBetween('doctor_queues.created_at', [$dateFrom, $dateTo])
            ->select(DB::raw('HOUR(created_at) as hour'), DB::raw('COUNT(*) as count'))
            ->groupBy(DB::raw('HOUR(created_at)'))
            ->orderBy('hour')
            ->get();

        return response()->json([
            'registration_trends' => [
                'labels' => $registrationTrends->pluck('date')->map(function ($d) {
                    return Carbon::parse($d)->format('M d');
                }),
                'data' => $registrationTrends->pluck('count'),
            ],
            'hmo_distribution' => [
                'labels' => $hmoDistribution->pluck('name'),
                'data' => $hmoDistribution->pluck('count'),
            ],
            'peak_hours' => [
                'labels' => $peakHours->pluck('hour')->map(function ($h) {
                    return sprintf('%02d:00', $h);
                }),
                'data' => $peakHours->pluck('count'),
            ],
        ]);
    }

    /**
     * Get recent requests for a patient (last 24 hours)
     */
    public function getRecentRequests($patientId)
    {
        $patient = Patient::findOrFail($patientId);
        $since = Carbon::now()->subHours(24);

        $requests = collect();

        // Lab Requests
        $labRequests = LabServiceRequest::with(['service.department', 'service.category.department', 'service.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment'])
            ->where('patient_id', $patientId)
            ->where('created_at', '>=', $since)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($req) {
                $posr = $req->productOrServiceRequest;
                $isPaid = $posr && $posr->payment_id ? true : false;
                $payable = $posr ? (float)$posr->payable_amount : (float)(optional(optional($req->service)->price)->sale_price ?? 0);
                $price = $posr ? (float)($posr->payable_amount + $posr->claims_amount) : (float)(optional(optional($req->service)->price)->sale_price ?? 0);
                $hmoCovers = (float)($posr->claims_amount ?? 0);

                return [
                    'id' => $req->id,
                    'service_request_id' => $posr ? $posr->id : null,
                    'is_paid' => $isPaid,
                    'can_pay' => (!$isPaid && $posr && $payable > 0),
                    'type' => 'lab',
                    'type_label' => 'Lab Test',
                    'name' => optional($req->service)->service_name ?? 'Unknown Service',
                    'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->service ? $req->service->getEffectiveDepartment()?->id : null),
                    'department_name' => $posr ? $posr->getEffectiveDepartmentName('Laboratory') : ($req->service ? $req->service->getEffectiveDepartmentName('Laboratory') : 'Laboratory'),
                    'price' => $price,
                    'hmo_covers' => $hmoCovers,
                    'payable' => $payable,
                    'coverage_mode' => $posr->coverage_mode ?? null,
                    'billing_status' => $this->getBillingStatus($req->status, $posr),
                    'delivery_status' => $this->getDeliveryStatus($req->status, 'lab'),
                    'created_at' => $req->created_at,
                ];
            });
        $requests = $requests->merge($labRequests);

        // Imaging Requests
        $imagingRequests = ImagingServiceRequest::with(['service.department', 'service.category.department', 'service.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment'])
            ->where('patient_id', $patientId)
            ->where('created_at', '>=', $since)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($req) {
                $posr = $req->productOrServiceRequest;
                $isPaid = $posr && $posr->payment_id ? true : false;
                $payable = $posr ? (float)$posr->payable_amount : (float)(optional(optional($req->service)->price)->sale_price ?? 0);
                $price = $posr ? (float)($posr->payable_amount + $posr->claims_amount) : (float)(optional(optional($req->service)->price)->sale_price ?? 0);
                $hmoCovers = (float)($posr->claims_amount ?? 0);

                return [
                    'id' => $req->id,
                    'service_request_id' => $posr ? $posr->id : null,
                    'is_paid' => $isPaid,
                    'can_pay' => (!$isPaid && $posr && $payable > 0),
                    'type' => 'imaging',
                    'type_label' => 'Imaging',
                    'name' => optional($req->service)->service_name ?? 'Unknown Service',
                    'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->service ? $req->service->getEffectiveDepartment()?->id : null),
                    'department_name' => $posr ? $posr->getEffectiveDepartmentName('Radiology & Imaging') : ($req->service ? $req->service->getEffectiveDepartmentName('Radiology & Imaging') : 'Radiology & Imaging'),
                    'price' => $price,
                    'hmo_covers' => $hmoCovers,
                    'payable' => $payable,
                    'coverage_mode' => $posr->coverage_mode ?? null,
                    'billing_status' => $this->getBillingStatus($req->status, $posr),
                    'delivery_status' => $this->getDeliveryStatus($req->status, 'imaging'),
                    'created_at' => $req->created_at,
                ];
            });
        $requests = $requests->merge($imagingRequests);

        // Product Requests
        $productRequests = ProductRequest::with(['product.department', 'product.category.department', 'product.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment'])
            ->where('patient_id', $patientId)
            ->where('created_at', '>=', $since)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($req) {
                $posr = $req->productOrServiceRequest;
                $isPaid = $posr && $posr->payment_id ? true : false;
                $qty = $posr->qty ?? 1;
                $unitPrice = (float)(optional(optional($req->product)->price)->current_sale_price ?? 0);
                $payable = $posr ? (float)$posr->payable_amount : (float)($unitPrice * $qty);
                $price = $posr ? (float)($posr->payable_amount + $posr->claims_amount) : (float)($unitPrice * $qty);
                $hmoCovers = (float)($posr->claims_amount ?? 0);

                return [
                    'id' => $req->id,
                    'service_request_id' => $posr ? $posr->id : null,
                    'is_paid' => $isPaid,
                    'can_pay' => (!$isPaid && $posr && $payable > 0),
                    'type' => 'product',
                    'type_label' => 'Product',
                    'name' => optional($req->product)->product_name ?? 'Unknown Product',
                    'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->product ? $req->product->getEffectiveDepartment()?->id : null),
                    'department_name' => $posr ? $posr->getEffectiveDepartmentName('Pharmacy') : ($req->product ? $req->product->getEffectiveDepartmentName('Pharmacy') : 'Pharmacy'),
                    'price' => $price,
                    'hmo_covers' => $hmoCovers,
                    'payable' => $payable,
                    'coverage_mode' => $posr->coverage_mode ?? null,
                    'billing_status' => $this->getProductBillingStatus($req->status, $posr),
                    'delivery_status' => $this->getProductDeliveryStatus($req->status),
                    'created_at' => $req->created_at,
                ];
            });
        $requests = $requests->merge($productRequests);

        // Procedure Requests
        $procedureRequests = \App\Models\Procedure::with(['service.department', 'service.category.department', 'service.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment'])
            ->where('patient_id', $patientId)
            ->where('created_at', '>=', $since)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($req) {
                $posr = $req->productOrServiceRequest;
                $isPaid = $posr && $posr->payment_id ? true : false;
                $payable = $posr ? (float)$posr->payable_amount : (float)(optional(optional($req->service)->price)->sale_price ?? 0);
                $price = $posr ? (float)($posr->payable_amount + $posr->claims_amount) : (float)(optional(optional($req->service)->price)->sale_price ?? 0);
                $hmoCovers = (float)($posr->claims_amount ?? 0);

                return [
                    'id' => $req->id,
                    'service_request_id' => $posr ? $posr->id : null,
                    'is_paid' => $isPaid,
                    'can_pay' => (!$isPaid && $posr && $payable > 0),
                    'type' => 'procedure',
                    'type_label' => 'Procedure',
                    'name' => optional($req->service)->service_name ?? 'Unknown Procedure',
                    'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->service ? $req->service->getEffectiveDepartment()?->id : null),
                    'department_name' => $posr ? $posr->getEffectiveDepartmentName('Surgery / Theatre') : ($req->service ? $req->service->getEffectiveDepartmentName('Surgery / Theatre') : 'Surgery / Theatre'),
                    'price' => $price,
                    'hmo_covers' => $hmoCovers,
                    'payable' => $payable,
                    'coverage_mode' => $posr->coverage_mode ?? null,
                    'billing_status' => $isPaid ? 'Paid' : 'Pending',
                    'delivery_status' => $req->procedure_status ?? 'Pending',
                    'created_at' => $req->created_at,
                ];
            });
        $requests = $requests->merge($procedureRequests);

        // Free-Form Requests
        $freeFormRequests = ProductOrServiceRequest::with(['department', 'payment'])
            ->where('patient_id', $patientId)
            ->where('is_free_form', true)
            ->where('created_at', '>=', $since)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($posr) {
                $isPaid = $posr->payment_id ? true : false;
                $payable = (float)($posr->payable_amount ?? 0);
                $price = $posr->amount !== null ? (float)$posr->amount : (float)($posr->payable_amount + ($posr->claims_amount ?? 0));
                $hmoCovers = (float)($posr->claims_amount ?? 0);

                return [
                    'id' => $posr->id,
                    'service_request_id' => $posr->id,
                    'is_paid' => $isPaid,
                    'can_pay' => (!$isPaid && $payable > 0),
                    'is_billable' => (bool)$posr->is_billable,
                    'type' => 'free_form',
                    'type_label' => 'Custom Item',
                    'name' => $posr->free_form_name ?? 'Custom Item',
                    'department_id' => $posr->getEffectiveDepartmentId(),
                    'department_name' => $posr->getEffectiveDepartmentName('General'),
                    'price' => $price,
                    'hmo_covers' => $hmoCovers,
                    'payable' => $payable,
                    'coverage_mode' => $posr->coverage_mode ?? null,
                    'billing_status' => $isPaid ? 'Paid' : ($posr->is_billable ? ($payable > 0 ? 'Pending' : 'Billed') : 'Non-Billable'),
                    'delivery_status' => 'Pending',
                    'created_at' => $posr->created_at,
                ];
            });
        $requests = $requests->merge($freeFormRequests);

        // Sort all requests by created_at desc
        $requests = $requests->sortByDesc('created_at')->values();

        return response()->json([
            'success' => true,
            'requests' => $this->withLineQuantities($requests->all()),
        ]);
    }

    /**
     * Get service requests for DataTable (all history with filters)
     */
    public function getServiceRequests($patientId, Request $request)
    {
        $patient = Patient::findOrFail($patientId);

        // Build combined query results
        $allRequests = collect();

        // Date filters
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : null;
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : null;

        // Type filter
        $typeFilter = $request->type_filter;

        // Billing status filter
        $billingFilter = $request->billing_filter;

        // Delivery status filter
        $deliveryFilter = $request->delivery_filter;

        // Lab Requests
        if (!$typeFilter || $typeFilter === 'lab') {
            $labQuery = LabServiceRequest::with(['service.department', 'service.category.department', 'service.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment', 'doctor'])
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
                        'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->service ? $req->service->getEffectiveDepartment()?->id : null),
                        'department_name' => $posr ? $posr->getEffectiveDepartmentName('Laboratory') : ($req->service ? $req->service->getEffectiveDepartmentName('Laboratory') : 'Laboratory'),
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getBillingStatus($req->status, $posr),
                        'billing_status_code' => $this->getBillingStatusCode($req->status, $posr),
                        'delivery_status' => $this->getDeliveryStatus($req->status, 'lab'),
                        'delivery_status_code' => $this->getDeliveryStatusCode($req->status, 'lab'),
                        'requested_by' => $req->doctor ? ($req->doctor->surname . ' ' . $req->doctor->firstname) : 'Walk-in',
                        'created_at' => $req->created_at,
                        'posr_id' => $posr->id ?? null,
                        'created_by_id' => $posr->staff_user_id ?? null,
                        'is_paid' => $posr && $posr->payment_id ? true : false,
                    ];
                });
            $allRequests = $allRequests->merge($labRequests);
        }

        // Imaging Requests
        if (!$typeFilter || $typeFilter === 'imaging') {
            $imagingQuery = ImagingServiceRequest::with(['service.department', 'service.category.department', 'service.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment', 'doctor'])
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
                        'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->service ? $req->service->getEffectiveDepartment()?->id : null),
                        'department_name' => $posr ? $posr->getEffectiveDepartmentName('Radiology & Imaging') : ($req->service ? $req->service->getEffectiveDepartmentName('Radiology & Imaging') : 'Radiology & Imaging'),
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getBillingStatus($req->status, $posr),
                        'billing_status_code' => $this->getBillingStatusCode($req->status, $posr),
                        'delivery_status' => $this->getDeliveryStatus($req->status, 'imaging'),
                        'delivery_status_code' => $this->getDeliveryStatusCode($req->status, 'imaging'),
                        'requested_by' => $req->doctor ? ($req->doctor->surname . ' ' . $req->doctor->firstname) : 'Walk-in',
                        'created_at' => $req->created_at,
                        'posr_id' => $posr->id ?? null,
                        'created_by_id' => $posr->staff_user_id ?? null,
                        'is_paid' => $posr && $posr->payment_id ? true : false,
                    ];
                });
            $allRequests = $allRequests->merge($imagingRequests);
        }

        // Product Requests
        if (!$typeFilter || $typeFilter === 'product') {
            $productQuery = ProductRequest::with(['product.department', 'product.category.department', 'product.price', 'productOrServiceRequest.department', 'productOrServiceRequest.payment', 'doctor'])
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
                        'department_id' => $posr ? $posr->getEffectiveDepartmentId() : ($req->product ? $req->product->getEffectiveDepartment()?->id : null),
                        'department_name' => $posr ? $posr->getEffectiveDepartmentName('Pharmacy') : ($req->product ? $req->product->getEffectiveDepartmentName('Pharmacy') : 'Pharmacy'),
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getProductBillingStatus($req->status, $posr),
                        'billing_status_code' => $this->getProductBillingStatusCode($req->status, $posr),
                        'delivery_status' => $this->getProductDeliveryStatus($req->status),
                        'delivery_status_code' => $this->getProductDeliveryStatusCode($req->status),
                        'requested_by' => $req->doctor ? ($req->doctor->surname . ' ' . $req->doctor->firstname) : 'Walk-in',
                        'created_at' => $req->created_at,
                        'posr_id' => $posr->id ?? null,
                        'created_by_id' => $posr->staff_user_id ?? null,
                        'is_paid' => $posr && $posr->payment_id ? true : false,
                    ];
                });
            $allRequests = $allRequests->merge($productRequests);
        }

        // Pure Services & Products & Custom Items (POSR only)
        if (!$typeFilter || in_array($typeFilter, ['service', 'product', 'free_form'])) {
            $posrQuery = ProductOrServiceRequest::with(['department', 'service.department', 'service.category.department', 'service.price', 'product.department', 'product.category.department', 'product.price', 'payment', 'staff', 'sale'])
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
                    $isFreeForm = (bool) $posr->is_free_form;
                    $isProduct = !is_null($posr->product_id);

                    if ($isFreeForm) {
                        $type = 'free_form';
                        $typeLabel = 'Custom Item';
                        $name = $posr->free_form_name ?? 'Custom Item';
                        $prefix = 'CST-';
                    } elseif ($isProduct) {
                        $type = 'product';
                        $typeLabel = 'Product';
                        $name = optional($posr->product)->product_name ?? 'Unknown Product';
                        $prefix = 'PRD-';
                    } else {
                        $type = 'service';
                        $typeLabel = 'Service';
                        $name = optional($posr->service)->service_name ?? 'Unknown Service';
                        $prefix = 'SVC-';
                    }

                    if ($typeFilter && $typeFilter !== $type) {
                        return null;
                    }

                    $qty = $posr->qty ?? 1;
                    $unitPrice = $isFreeForm
                        ? (float) ($posr->payable_amount ?? 0)
                        : ($isProduct
                            ? (optional(optional($posr->product)->price)->current_sale_price ?? 0)
                            : (optional(optional($posr->service)->price)->sale_price ?? 0));
                    $basePrice = $unitPrice * $qty;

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
                        'type_label' => $typeLabel,
                        'name' => $name,
                        'department_id' => $posr->getEffectiveDepartmentId(),
                        'department_name' => $posr->getEffectiveDepartmentName('General'),
                        'price' => $posr->payable_amount + $posr->claims_amount,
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

        // Apply department filter
        if ($request->department_filter) {
            $deptFilter = $request->department_filter;
            $allRequests = $allRequests->filter(function ($req) use ($deptFilter) {
                return (string)($req['department_id'] ?? '') === (string)$deptFilter
                    || strcasecmp((string)($req['department_name'] ?? ''), (string)$deptFilter) === 0;
            });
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

        // Sort by created_at desc
        $allRequests = $allRequests->sortByDesc('created_at')->values();

        return DataTables::of($allRequests)
            ->addColumn('date_formatted', function ($row) {
                return Carbon::parse($row['created_at'])->format('d M Y H:i');
            })
            ->addColumn('department_badge', function ($row) {
                $deptName = htmlspecialchars($row['department_name'] ?? 'General');

                return '<span class="badge badge-light border text-dark font-weight-medium" style="font-size: 0.75rem;"><i class="mdi mdi-office-building mr-1 text-muted"></i>' . $deptName . '</span>';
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
                    'procedure' => 'badge-primary',
                    'free_form' => 'badge-secondary',
                ];

                return '<span class="badge ' . ($typeColors[$row['type']] ?? 'badge-secondary') . '">' . $row['type_label'] . '</span>';
            })
            ->addColumn('actions', function ($row) {
                $currentUserId = Auth::id();
                $actions = '<button class="btn btn-xs btn-outline-primary view-request-btn" data-type="' . $row['type'] . '" data-id="' . $row['id'] . '" title="View Details">
                    <i class="mdi mdi-eye"></i>
                </button>';

                $canDiscard = !$row['is_paid'] && ($row['created_by_id'] == $currentUserId || Auth::user()->hasRole(['SUPERADMIN', 'ADMIN']));

                if ($canDiscard && $row['delivery_status_code'] === 'pending') {
                    $actions .= ' <button class="btn btn-xs btn-outline-danger discard-request-btn"
                        data-type="' . $row['type'] . '"
                        data-id="' . $row['id'] . '"
                        data-name="' . htmlspecialchars($row['name']) . '"
                        data-request-no="' . $row['request_no'] . '"
                        title="Discard Request">
                        <i class="mdi mdi-delete"></i>
                    </button>';
                }

                return $actions;
            })
            ->rawColumns(['department_badge', 'billing_badge', 'delivery_badge', 'type_badge', 'actions'])
            ->make(true);
    }

    /**
     * Get service requests stats summary
     */
    public function getServiceRequestsStats($patientId, Request $request)
    {
        $patient = Patient::findOrFail($patientId);

        // Date filters
        $dateFrom = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : null;
        $dateTo = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : null;
        $deptFilter = $request->department_filter;

        $stats = [
            'total_requests' => 0,
            'hmo_covered' => 0,
            'patient_payable' => 0,
            'completed' => 0,
        ];

        // Lab Requests
        $labQuery = LabServiceRequest::with(['productOrServiceRequest'])
            ->where('patient_id', $patientId);
        if ($dateFrom) {
            $labQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $labQuery->where('created_at', '<=', $dateTo);
        }
        if ($deptFilter) {
            $labQuery->where(function ($q) use ($deptFilter) {
                $q->whereHas('productOrServiceRequest', function ($pq) use ($deptFilter) {
                    $pq->where('department_id', $deptFilter);
                })->orWhereHas('service', function ($sq) use ($deptFilter) {
                    $sq->where('department_id', $deptFilter)
                       ->orWhereHas('category', function ($cq) use ($deptFilter) {
                           $cq->where('department_id', $deptFilter);
                       });
                });
            });
        }
        $labRequests = $labQuery->get();

        $stats['total_requests'] += $labRequests->count();
        $stats['completed'] += $labRequests->where('status', 4)->count(); // status 4 = completed with result
        foreach ($labRequests as $req) {
            if ($req->productOrServiceRequest) {
                $stats['hmo_covered'] += $req->productOrServiceRequest->claims_amount ?? 0;
                $stats['patient_payable'] += $req->productOrServiceRequest->payable_amount ?? 0;
            }
        }

        // Imaging Requests
        $imagingQuery = ImagingServiceRequest::with(['productOrServiceRequest'])
            ->where('patient_id', $patientId);
        if ($dateFrom) {
            $imagingQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $imagingQuery->where('created_at', '<=', $dateTo);
        }
        if ($deptFilter) {
            $imagingQuery->where(function ($q) use ($deptFilter) {
                $q->whereHas('productOrServiceRequest', function ($pq) use ($deptFilter) {
                    $pq->where('department_id', $deptFilter);
                })->orWhereHas('service', function ($sq) use ($deptFilter) {
                    $sq->where('department_id', $deptFilter)
                       ->orWhereHas('category', function ($cq) use ($deptFilter) {
                           $cq->where('department_id', $deptFilter);
                       });
                });
            });
        }
        $imagingRequests = $imagingQuery->get();

        $stats['total_requests'] += $imagingRequests->count();
        $stats['completed'] += $imagingRequests->where('status', 3)->count(); // status 3 = completed with result
        foreach ($imagingRequests as $req) {
            if ($req->productOrServiceRequest) {
                $stats['hmo_covered'] += $req->productOrServiceRequest->claims_amount ?? 0;
                $stats['patient_payable'] += $req->productOrServiceRequest->payable_amount ?? 0;
            }
        }

        // Product Requests
        $productQuery = ProductRequest::with(['productOrServiceRequest'])
            ->where('patient_id', $patientId);
        if ($dateFrom) {
            $productQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $productQuery->where('created_at', '<=', $dateTo);
        }
        if ($deptFilter) {
            $productQuery->where(function ($q) use ($deptFilter) {
                $q->whereHas('productOrServiceRequest', function ($pq) use ($deptFilter) {
                    $pq->where('department_id', $deptFilter);
                })->orWhereHas('product', function ($pq) use ($deptFilter) {
                    $pq->where('department_id', $deptFilter)
                       ->orWhereHas('category', function ($cq) use ($deptFilter) {
                           $cq->where('department_id', $deptFilter);
                       });
                });
            });
        }
        $productRequests = $productQuery->get();

        $stats['total_requests'] += $productRequests->count();
        $stats['completed'] += $productRequests->where('status', 3)->count(); // status 3 = dispensed
        foreach ($productRequests as $req) {
            if ($req->productOrServiceRequest) {
                $stats['hmo_covered'] += $req->productOrServiceRequest->claims_amount ?? 0;
                $stats['patient_payable'] += $req->productOrServiceRequest->payable_amount ?? 0;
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
        if ($deptFilter) {
            $posrQuery->where(function ($q) use ($deptFilter) {
                $q->where('department_id', $deptFilter)
                    ->orWhereHas('service', function ($sq) use ($deptFilter) {
                        $sq->where('department_id', $deptFilter)
                           ->orWhereHas('category', function ($cq) use ($deptFilter) {
                               $cq->where('department_id', $deptFilter);
                           });
                    })
                    ->orWhereHas('product', function ($pq) use ($deptFilter) {
                        $pq->where('department_id', $deptFilter)
                           ->orWhereHas('category', function ($cq) use ($deptFilter) {
                               $cq->where('department_id', $deptFilter);
                           });
                    });
            });
        }

        $posrRequests = $posrQuery->get();
        $stats['total_requests'] += $posrRequests->count();
        $stats['completed'] += $posrRequests->whereNotNull('payment_id')->count();
        foreach ($posrRequests as $req) {
            $stats['hmo_covered'] += $req->claims_amount ?? 0;
            $stats['patient_payable'] += $req->payable_amount ?? 0;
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

    /**
     * Helper: Get billing status for lab/imaging requests
     * Lab: status 1=pending billing, 2+=billed (has POSR)
     * Imaging: status 1=pending billing, 2+=billed (has POSR)
     */
    private function getBillingStatus($status, $posr)
    {
        // If ProductOrServiceRequest exists, check payment
        if ($posr) {
            if ($posr->payment_id) {
                return 'Paid';
            }

            return 'Billed';
        }

        // No POSR means pending billing
        return 'Pending Billing';
    }

    /**
     * Helper: Get billing status code for lab/imaging requests
     */
    private function getBillingStatusCode($status, $posr)
    {
        if ($posr) {
            if ($posr->payment_id) {
                return 'paid';
            }

            return 'billed';
        }

        return 'pending';
    }

    /**
     * Helper: Get delivery status for lab/imaging requests
     */
    private function getDeliveryStatus($status, $type)
    {
        // Lab: 1=billing, 2=awaiting sample, 3=awaiting results, 4=completed
        // Imaging: 1=billing, 2=awaiting results, 3=completed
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

    /**
     * Helper: Get delivery status code for lab/imaging requests
     */
    private function getDeliveryStatusCode($status, $type)
    {
        // Lab: 1=pending, 2=awaiting sample, 3=awaiting results, 4=completed
        // Imaging: 1=pending, 2=awaiting results, 3=completed
        if ($type === 'lab') {
            if ($status == 1) {
                return 'pending';
            }
            if ($status == 2) {
                return 'in_progress';
            } // Awaiting sample
            if ($status == 3) {
                return 'in_progress';
            } // Awaiting results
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

    /**
     * Helper: Get billing status for product requests
     * Product: status 1=pending billing, 2+=billed (has POSR)
     */
    private function getProductBillingStatus($status, $posr)
    {
        // If ProductOrServiceRequest exists, check payment
        if ($posr) {
            if ($posr->payment_id) {
                return 'Paid';
            }

            return 'Billed';
        }

        // No POSR means pending billing
        return 'Pending Billing';
    }

    /**
     * Helper: Get billing status code for product requests
     */
    private function getProductBillingStatusCode($status, $posr)
    {
        if ($posr) {
            if ($posr->payment_id) {
                return 'paid';
            }

            return 'billed';
        }

        return 'pending';
    }

    /**
     * Helper: Get delivery status for product requests
     * Product: 1=pending billing, 2=billed (awaiting dispensing), 3=dispensed
     */
    private function getProductDeliveryStatus($status)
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

    /**
     * Helper: Get delivery status code for product requests
     */
    private function getProductDeliveryStatusCode($status)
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

    /**
     * Get detailed information about a specific request
     */
    public function getRequestDetails($type, $id)
    {
        try {
            $details = [];

            switch ($type) {
                case 'lab':
                    $request = LabServiceRequest::with([
                        'service.price',
                        'productOrServiceRequest.payment',
                        'patient.user',
                        'patient.hmo',
                        'doctor',
                        'biller',
                        'resultBy',
                        'encounter',
                    ])->findOrFail($id);

                    $posr = $request->productOrServiceRequest;
                    $basePrice = optional(optional($request->service)->price)->sale_price ?? 0;

                    $details = [
                        'type' => 'lab',
                        'type_label' => 'Lab Test',
                        'request_no' => 'LAB-' . str_pad($request->id, 6, '0', STR_PAD_LEFT),
                        'service_name' => optional($request->service)->service_name ?? 'Unknown Service',
                        'service_category' => optional(optional($request->service)->category)->name ?? 'Uncategorized',
                        'patient_name' => userfullname($request->patient->user_id ?? 0),
                        'patient_file_no' => $request->patient->file_no ?? 'N/A',
                        'hmo_name' => optional($request->patient->hmo)->name ?? 'Private',
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getBillingStatus($request->status, $posr),
                        'billing_status_code' => $this->getBillingStatusCode($request->status, $posr),
                        'delivery_status' => $this->getDeliveryStatus($request->status, 'lab'),
                        'delivery_status_code' => $this->getDeliveryStatusCode($request->status, 'lab'),
                        'requested_by' => $request->doctor ? ($request->doctor->surname . ' ' . $request->doctor->firstname) : 'Walk-in Request',
                        'requested_at' => $request->created_at->format('d M Y, H:i'),
                        'billed_by' => $request->biller ? ($request->biller->surname . ' ' . $request->biller->firstname) : null,
                        'billed_at' => $request->billed_date ? Carbon::parse($request->billed_date)->format('d M Y, H:i') : null,
                        'sample_taken' => $request->sample_taken ? true : false,
                        'sample_date' => $request->sample_date ? Carbon::parse($request->sample_date)->format('d M Y, H:i') : null,
                        'sample_taken_by' => $request->sample_taken_by ? userfullname($request->sample_taken_by) : null,
                        'result_by' => $request->resultBy ? ($request->resultBy->surname . ' ' . $request->resultBy->firstname) : null,
                        'result_date' => $request->result_date ? Carbon::parse($request->result_date)->format('d M Y, H:i') : null,
                        'has_result' => !empty($request->result) || !empty($request->result_data),
                        'result_summary' => $request->result ? substr(strip_tags($request->result), 0, 200) . '...' : null,
                        'clinical_note' => $request->note,
                        'encounter_id' => $request->encounter_id,
                        'payment_reference' => $posr && $posr->payment ? $posr->payment->payment_ref : null,
                        'payment_date' => $posr && $posr->payment ? Carbon::parse($posr->payment->created_at)->format('d M Y, H:i') : null,
                    ];

                    break;

                case 'imaging':
                    $request = ImagingServiceRequest::with([
                        'service.price',
                        'productOrServiceRequest.payment',
                        'patient.user',
                        'patient.hmo',
                        'doctor',
                        'biller',
                        'resultBy',
                        'encounter',
                    ])->findOrFail($id);

                    $posr = $request->productOrServiceRequest;
                    $basePrice = optional(optional($request->service)->price)->sale_price ?? 0;

                    $details = [
                        'type' => 'imaging',
                        'type_label' => 'Imaging',
                        'request_no' => 'IMG-' . str_pad($request->id, 6, '0', STR_PAD_LEFT),
                        'service_name' => optional($request->service)->service_name ?? 'Unknown Service',
                        'service_category' => optional(optional($request->service)->category)->name ?? 'Uncategorized',
                        'patient_name' => userfullname($request->patient->user_id ?? 0),
                        'patient_file_no' => $request->patient->file_no ?? 'N/A',
                        'hmo_name' => optional($request->patient->hmo)->name ?? 'Private',
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getBillingStatus($request->status, $posr),
                        'billing_status_code' => $this->getBillingStatusCode($request->status, $posr),
                        'delivery_status' => $this->getDeliveryStatus($request->status, 'imaging'),
                        'delivery_status_code' => $this->getDeliveryStatusCode($request->status, 'imaging'),
                        'requested_by' => $request->doctor ? ($request->doctor->surname . ' ' . $request->doctor->firstname) : 'Walk-in Request',
                        'requested_at' => $request->created_at->format('d M Y, H:i'),
                        'billed_by' => $request->biller ? ($request->biller->surname . ' ' . $request->biller->firstname) : null,
                        'billed_at' => $request->billed_date ? Carbon::parse($request->billed_date)->format('d M Y, H:i') : null,
                        'result_by' => $request->resultBy ? ($request->resultBy->surname . ' ' . $request->resultBy->firstname) : null,
                        'result_date' => $request->result_date ? Carbon::parse($request->result_date)->format('d M Y, H:i') : null,
                        'has_result' => !empty($request->result) || !empty($request->result_data),
                        'result_summary' => $request->result ? substr(strip_tags($request->result), 0, 200) . '...' : null,
                        'has_attachments' => !empty($request->attachments),
                        'attachment_count' => is_array($request->attachments) ? count($request->attachments) : 0,
                        'clinical_note' => $request->note,
                        'encounter_id' => $request->encounter_id,
                        'payment_reference' => $posr && $posr->payment ? $posr->payment->payment_ref : null,
                        'payment_date' => $posr && $posr->payment ? Carbon::parse($posr->payment->created_at)->format('d M Y, H:i') : null,
                    ];

                    break;

                case 'product':
                    // Try ProductRequest first, then fall back to ProductOrServiceRequest directly
                    $request = ProductRequest::find($id);
                    $posr = null;

                    if (!$request) {
                        $posr = ProductOrServiceRequest::find($id);
                        if ($posr) {
                            // Use POSR directly; derive product info from it
                            $product = $posr->product;
                            $allowDecimal = $product ? $product->allow_decimal_qty : false;
                            $posrQty = $posr->qty;
                            $qty = $allowDecimal ? (float) $posrQty : ((int) ($posrQty ?? 1));
                            $unitPrice = optional(optional($posr->product)->price)->current_sale_price ?? 0;
                            $basePrice = $unitPrice * $qty;

                            $details = [
                                'type' => 'product',
                                'type_label' => 'Product/Drug',
                                'request_no' => 'PRD-' . str_pad($posr->id, 6, '0', STR_PAD_LEFT),
                                'product_name' => optional($posr->product)->product_name ?? 'Unknown Product',
                                'product_category' => optional(optional($posr->product)->category)->name ?? 'Uncategorized',
                                'quantity' => $qty,
                                'unit_price' => $unitPrice,
                                'dose' => $posr->dose ?? null,
                                'patient_name' => userfullname($posr->patient->user_id ?? 0),
                                'patient_file_no' => $posr->patient->file_no ?? 'N/A',
                                'hmo_name' => optional($posr->patient->hmo)->name ?? 'Private',
                                'price' => $posr->payable_amount + $posr->claims_amount,
                                'hmo_covers' => $posr->claims_amount ?? 0,
                                'payable' => $posr->payable_amount,
                                'coverage_mode' => $posr->coverage_mode ?? null,
                                'billing_status' => $posr->payment_id ? 'Paid' : 'Billed',
                                'billing_status_code' => $posr->payment_id ? 'paid' : 'billed',
                                'delivery_status' => $posr->sale ? 'Dispensed' : ($posr->payment_id ? 'Awaiting Dispensing' : 'Pending Billing'),
                                'delivery_status_code' => $posr->sale ? 'completed' : ($posr->payment_id ? 'in_progress' : 'pending'),
                                'requested_by' => $posr->staff ? ($posr->staff->surname . ' ' . $posr->staff->firstname) : 'Walk-in Request',
                                'requested_at' => $posr->created_at->format('d M Y, H:i'),
                                'billed_by' => null,
                                'billed_at' => null,
                                'dispensed_by' => $posr->dispenser ? ($posr->dispenser->surname . ' ' . $posr->dispenser->firstname) : null,
                                'dispense_date' => $posr->dispense_date ? Carbon::parse($posr->dispense_date)->format('d M Y, H:i') : null,
                                'encounter_id' => $posr->encounter_id,
                                'payment_reference' => $posr->payment ? $posr->payment->payment_ref : null,
                                'payment_date' => $posr->payment ? \Carbon\Carbon::parse($posr->payment->created_at)->format('d M Y, H:i') : null,
                            ];

                            return response()->json([
                                'success' => true,
                                'details' => $details,
                            ]);
                        }
                    } else {
                        $posr = $request->productOrServiceRequest;
                    }

                    if (!$request && !$posr) {
                        return response()->json(['success' => false, 'message' => 'Request not found'], 404);
                    }

                    // Compute quantity respecting allow_decimal_qty
                    $product = $request->product;
                    $allowDecimal = $product ? $product->allow_decimal_qty : false;
                    $posrQty = $posr ? $posr->qty : 1;
                    $qty = $allowDecimal ? (float) $posrQty : ((int) ($posrQty ?? 1));
                    $unitPrice = optional(optional($request->product)->price)->current_sale_price ?? 0;
                    $basePrice = $unitPrice * $qty;

                    $details = [
                        'type' => 'product',
                        'type_label' => 'Product/Drug',
                        'request_no' => 'PRD-' . str_pad($request->id, 6, '0', STR_PAD_LEFT),
                        'product_name' => optional($request->product)->product_name ?? 'Unknown Product',
                        'product_category' => optional(optional($request->product)->category)->name ?? 'Uncategorized',
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'dose' => $request->dose,
                        'patient_name' => userfullname($request->patient->user_id ?? 0),
                        'patient_file_no' => $request->patient->file_no ?? 'N/A',
                        'hmo_name' => optional($request->patient->hmo)->name ?? 'Private',
                        'price' => $posr ? ($posr->payable_amount + $posr->claims_amount) : $basePrice,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $this->getProductBillingStatus($request->status, $posr),
                        'billing_status_code' => $this->getProductBillingStatusCode($request->status, $posr),
                        'delivery_status' => $this->getProductDeliveryStatus($request->status),
                        'delivery_status_code' => $this->getProductDeliveryStatusCode($request->status),
                        'requested_by' => $request->doctor ? ($request->doctor->surname . ' ' . $request->doctor->firstname) : 'Walk-in Request',
                        'requested_at' => $request->created_at->format('d M Y, H:i'),
                        'billed_by' => $request->biller ? ($request->biller->surname . ' ' . $request->biller->firstname) : null,
                        'billed_at' => $request->billed_date ? Carbon::parse($request->billed_date)->format('d M Y, H:i') : null,
                        'dispensed_by' => $request->dispenser ? ($request->dispenser->surname . ' ' . $request->dispenser->firstname) : null,
                        'dispense_date' => $request->dispense_date ? Carbon::parse($request->dispense_date)->format('d M Y, H:i') : null,
                        'encounter_id' => $request->encounter_id,
                        'payment_reference' => $posr && $posr->payment ? $posr->payment->payment_ref : null,
                        'payment_date' => $posr && $posr->payment ? Carbon::parse($posr->payment->created_at)->format('d M Y, H:i') : null,
                    ];

                    break;

                case 'service':
                    $posr = ProductOrServiceRequest::with([
                        'service.price',
                        'service.category',
                        'payment',
                        'patient.user',
                        'patient.hmo',
                        'staff',
                    ])->findOrFail($id);

                    $qty = $posr->qty ?? 1;
                    $unitPrice = optional(optional($posr->service)->price)->sale_price ?? 0;
                    $basePrice = $unitPrice * $qty;

                    $details = [
                        'type' => 'service',
                        'type_label' => 'Service',
                        'request_no' => 'SVC-' . str_pad($posr->id, 6, '0', STR_PAD_LEFT),
                        'service_name' => optional($posr->service)->service_name ?? 'Unknown Service',
                        'service_category' => optional(optional($posr->service)->category)->name ?? 'Uncategorized',
                        'patient_name' => userfullname($posr->patient->user_id ?? 0),
                        'patient_file_no' => $posr->patient->file_no ?? 'N/A',
                        'hmo_name' => optional($posr->patient->hmo)->name ?? 'Private',
                        'price' => $posr->payable_amount + $posr->claims_amount,
                        'hmo_covers' => $posr->claims_amount ?? 0,
                        'payable' => $posr->payable_amount ?? $basePrice,
                        'coverage_mode' => $posr->coverage_mode ?? null,
                        'billing_status' => $posr->payment_id ? 'Paid' : 'Billed',
                        'billing_status_code' => $posr->payment_id ? 'paid' : 'billed',
                        'delivery_status' => $posr->payment_id ? 'Completed' : 'Pending',
                        'delivery_status_code' => $posr->payment_id ? 'completed' : 'pending',
                        'requested_by' => $posr->staff ? ($posr->staff->surname . ' ' . $posr->staff->firstname) : 'Walk-in Request',
                        'requested_at' => $posr->created_at->format('d M Y, H:i'),
                        'billed_by' => null,
                        'billed_at' => $posr->created_at->format('d M Y, H:i'),
                        'payment_reference' => $posr->payment ? $posr->payment->payment_ref : null,
                        'payment_date' => $posr->payment ? \Carbon\Carbon::parse($posr->payment->created_at)->format('d M Y, H:i') : null,
                    ];

                    break;

                default:
                    return response()->json(['success' => false, 'message' => 'Invalid request type'], 400);
            }

            return response()->json([
                'success' => true,
                'details' => $details,
            ]);

        } catch (\Exception $e) {
            Log::error('Error fetching request details: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Request not found'], 404);
        }
    }

    /**
     * Discard a service request
     */
    public function discardServiceRequest(Request $request, $type, $id)
    {
        $request->validate([
            'reason' => 'required|string|min:10',
        ]);

        try {
            DB::beginTransaction();

            $currentUserId = Auth::id();
            $serviceRequest = null;
            $posr = null;
            $queue = null;

            switch ($type) {
                case 'lab':
                    $serviceRequest = LabServiceRequest::with('productOrServiceRequest')->findOrFail($id);
                    $posr = $serviceRequest->productOrServiceRequest;

                    break;
                case 'imaging':
                    $serviceRequest = ImagingServiceRequest::with('productOrServiceRequest')->findOrFail($id);
                    $posr = $serviceRequest->productOrServiceRequest;

                    break;
                case 'product':
                    $serviceRequest = ProductRequest::with('productOrServiceRequest')->findOrFail($id);
                    $posr = $serviceRequest->productOrServiceRequest;

                    break;
                case 'service':
                    $posr = ProductOrServiceRequest::findOrFail($id);
                    // For consultation services, check if queue has been progressed
                    $queue = \App\Models\DoctorQueue::where('request_entry_id', $posr->id)->first();
                    if ($queue && !in_array($queue->status, [\App\Enums\QueueStatus::WAITING, \App\Enums\QueueStatus::SCHEDULED])) {
                        return response()->json(['success' => false, 'message' => 'Cannot discard — consultation is already in progress or completed'], 400);
                    }

                    break;
                case 'queue':
                    $queue = \App\Models\DoctorQueue::with('receptionist')->findOrFail($id);
                    if (!in_array($queue->status, [\App\Enums\QueueStatus::WAITING, \App\Enums\QueueStatus::SCHEDULED])) {
                        return response()->json(['success' => false, 'message' => 'Cannot discard — consultation is already in progress or completed'], 400);
                    }
                    if ($queue->request_entry_id) {
                        $posr = ProductOrServiceRequest::find($queue->request_entry_id);

                        // If it's a queue entry but the POSR is already paid or shared with other queues,
                        // we should ONLY delete the queue, NOT the POSR.
                        $otherQueuesCount = \App\Models\DoctorQueue::where('request_entry_id', $queue->request_entry_id)
                            ->where('id', '!=', $queue->id)
                            ->count();
                        if (($posr && $posr->payment_id) || $otherQueuesCount > 0) {
                            $posr = null; // Unlink POSR so we don't try to delete or check payment on it
                        }
                    }

                    break;
                case 'procedure':
                    $serviceRequest = \App\Models\Procedure::with('productOrServiceRequest')->findOrFail($id);
                    $posr = $serviceRequest->productOrServiceRequest;

                    break;
                case 'free_form':
                    $posr = ProductOrServiceRequest::where('is_free_form', true)->findOrFail($id);

                    break;
                default:
                    return response()->json(['success' => false, 'message' => 'Invalid request type'], 400);
            }
            // Check if already paid
            if ($posr && $posr->payment_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot discard a paid request. Please process a refund instead.',
                ], 400);
            }

            // Check if user can discard (creator of request, receptionist who queued, or staff with admin/biller/receptionist roles)
            $authUser = Auth::user();
            $userRoleNames = $authUser && $authUser->roles ? $authUser->roles->pluck('name')->map(fn ($r) => strtoupper(trim($r)))->toArray() : [];
            $allowedDiscardRoles = ['SUPERADMIN', 'SUPER-ADMIN', 'ADMIN', 'RECEPTIONIST', 'BILLER', 'BILLING', 'ACCOUNTS', 'ACCOUNTANT'];

            $canDiscard = !empty(array_intersect($allowedDiscardRoles, $userRoleNames))
                || ($posr && $posr->staff_user_id == $currentUserId)
                || ($queue && $queue->receptionist && $queue->receptionist->user_id == $currentUserId)
                || ($authUser && $authUser->hasAnyRole([
                    'SUPERADMIN', 'ADMIN', 'ACCOUNTS', 'BILLER', 'RECEPTIONIST', 'super-admin',
                    'superadmin', 'admin', 'accounts', 'biller', 'billing', 'accountant', 'receptionist',
                ]))
                || ($authUser && $authUser->is_admin && in_array($authUser->is_admin, [1, 2, 3, 20]));

            if (!$canDiscard) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have permission to discard this request.',
                ], 403);
            }

            // Soft delete the service request with reason if applicable
            if ($serviceRequest) {
                $serviceRequest->deleted_by = $currentUserId;
                $serviceRequest->deletion_reason = $request->reason;
                $serviceRequest->save();
                $serviceRequest->delete();
            }

            // Delete the Queue if we found one
            if (isset($queue) && $queue) {
                if ($queue->appointment_id) {
                    \App\Models\DoctorAppointment::where('id', $queue->appointment_id)->delete();
                }
                $queue->delete();
            }

            // Also delete the ProductOrServiceRequest if exists
            if ($posr) {
                $posr->delete();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Request discarded successfully',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error discarding request: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to discard request: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================================
    // HMO VALIDATION BY RECEPTION
    // =========================================================================

    /**
     * Get pending HMO requests that reception can validate.
     */
    public function getHmoPendingValidation(Request $request)
    {
        $query = ProductOrServiceRequest::with([
            'user.patient_profile.hmo',
            'service',
            'product',
            'staff',
        ])
        ->whereHas('user.patient_profile', function ($q) {
            $q->whereNotNull('hmo_id');
        })
        ->whereNotNull('coverage_mode')
        ->where('validation_status', 'pending')
        ->whereIn('coverage_mode', ['primary', 'secondary'])
        ->where('claims_amount', '>', 0)
        ->where('reception_validated', 0)
        ->orderBy('created_at', 'desc');

        if ($request->searchText() !== '') {
            $search = $request->searchText();
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($q2) use ($search) {
                    $q2->where('firstname', 'LIKE', "%{$search}%")
                       ->orWhere('surname', 'LIKE', "%{$search}%");
                })
                ->orWhereHas('user.patient_profile', function ($q2) use ($search) {
                    $q2->where('file_no', 'LIKE', "%{$search}%");
                });
            });
        }

        $requests = $query->limit(100)->get();

        $data = $requests->map(function ($req) {
            $pp = $req->user ? $req->user->patient_profile : null;
            $hmo = $pp ? $pp->hmo : null;
            $itemName = 'N/A';
            $itemType = 'N/A';

            if ($req->product_id && $req->product) {
                $itemName = $req->product->product_name ?? 'Unknown';
                $itemType = 'Product';
            } elseif ($req->service_id && $req->service) {
                $itemName = $req->service->service_name ?? 'Unknown';
                $itemType = 'Service';
            }

            return [
                'id' => $req->id,
                'patient_name' => $req->user ? userfullname($req->user_id) : 'N/A',
                'file_no' => $pp->file_no ?? 'N/A',
                'hmo_name' => $hmo->name ?? 'N/A',
                'hmo_no' => $pp->hmo_no ?? '',
                'item_name' => $itemName,
                'item_type' => $itemType,
                'coverage_mode' => $req->coverage_mode,
                'claims_amount' => $req->claims_amount,
                'payable_amount' => $req->payable_amount,
                'requested_by' => $req->staff_user_id ? userfullname($req->staff_user_id) : 'System',
                'created_at' => $req->created_at ? $req->created_at->format('M d, H:i') : null,
                'hours_pending' => $req->created_at ? $req->created_at->diffInHours(now()) : 0,
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Get count of pending HMO requests for reception badge.
     */
    public function getHmoPendingCount()
    {
        $count = ProductOrServiceRequest::whereHas('user.patient_profile', function ($q) {
            $q->whereNotNull('hmo_id');
        })
            ->whereNotNull('coverage_mode')
            ->where('validation_status', 'pending')
            ->whereIn('coverage_mode', ['primary', 'secondary'])
            ->where('claims_amount', '>', 0)
            ->where('reception_validated', 0)
            ->count();

        return response()->json(['count' => $count]);
    }

    /**
     * Validate a single HMO request.
     * Primary → approved. Secondary → awaiting_code.
     */
    public function validateHmoRequest(Request $request, $id)
    {
        $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();

        try {
            $hmoRequest = ProductOrServiceRequest::findOrFail($id);

            if ($hmoRequest->reception_validated) {
                return response()->json(['success' => false, 'message' => 'Already validated by reception.'], 422);
            }

            if ($hmoRequest->validation_status !== 'pending') {
                return response()->json(['success' => false, 'message' => 'Request is no longer pending.'], 422);
            }

            // Determine new validation_status based on coverage mode
            $newStatus = $hmoRequest->coverage_mode === 'secondary' ? 'awaiting_code' : 'approved';

            $hmoRequest->update([
                'validation_status' => $newStatus,
                'validated_by' => Auth::id(),
                'validated_at' => now(),
                'validation_notes' => $request->notes,
                'reception_validated' => 1,
                'reception_validated_by' => Auth::id(),
                'reception_validated_at' => now(),
                'reception_validation_notes' => $request->notes,
            ]);

            DB::commit();

            $statusLabel = $newStatus === 'awaiting_code' ? 'Approved — awaiting auth code' : 'Approved';

            return response()->json([
                'success' => true,
                'message' => "Request #{$id} validated: {$statusLabel}",
                'new_status' => $newStatus,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Reception HMO validation error: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Validation failed: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Batch validate HMO requests.
     */
    public function batchValidateHmo(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:product_or_service_requests,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $ids = $request->ids;
        $notes = $request->notes;
        $approved = 0;
        $awaitingCode = 0;
        $skipped = 0;

        DB::beginTransaction();

        try {
            $requests = ProductOrServiceRequest::whereIn('id', $ids)
                ->where('validation_status', 'pending')
                ->where('reception_validated', 0)
                ->get();

            foreach ($requests as $req) {
                $newStatus = $req->coverage_mode === 'secondary' ? 'awaiting_code' : 'approved';

                $req->update([
                    'validation_status' => $newStatus,
                    'validated_by' => Auth::id(),
                    'validated_at' => now(),
                    'validation_notes' => $notes,
                    'reception_validated' => 1,
                    'reception_validated_by' => Auth::id(),
                    'reception_validated_at' => now(),
                    'reception_validation_notes' => $notes,
                ]);

                if ($newStatus === 'awaiting_code') {
                    $awaitingCode++;
                } else {
                    $approved++;
                }
            }

            $skipped = count($ids) - $requests->count();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Validated: {$approved} approved, {$awaitingCode} awaiting code" . ($skipped ? ", {$skipped} skipped" : ''),
                'approved' => $approved,
                'awaiting_code' => $awaitingCode,
                'skipped' => $skipped,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Batch HMO validation error: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Batch validation failed: ' . $e->getMessage()], 500);
        }
    }
}
