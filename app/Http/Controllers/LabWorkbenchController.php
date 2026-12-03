<?php

namespace App\Http\Controllers;

use App\Helpers\HmoHelper;
use App\Http\Traits\ClinicalOrdersTrait;
use App\Jobs\DispatchCoreHmsSyncJob;
use App\Models\Encounter;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\VitalSign;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Yajra\DataTables\DataTables;

class LabWorkbenchController extends Controller
{
    use ClinicalOrdersTrait;

    /**
     * Get dynamic list of active departments associated with laboratory / benches
     */
    public static function getLabDepartments()
    {
        $labCatId = appsettings('investigation_category_id', 2);
        $deptIdsFromServices = \App\Models\Service::where('category_id', $labCatId)
            ->whereNotNull('department_id')
            ->pluck('department_id');

        $deptIdFromCategory = \App\Models\ServiceCategory::find($labCatId)?->department_id;

        return \App\Models\Department::where('is_active', true)
            ->where(function ($q) use ($deptIdsFromServices, $deptIdFromCategory) {
                if ($deptIdFromCategory) {
                    $q->orWhere('id', $deptIdFromCategory);
                }
                if ($deptIdsFromServices->isNotEmpty()) {
                    $q->orWhereIn('id', $deptIdsFromServices);
                }
                $q->orWhere('name', 'like', '%laborat%')
                  ->orWhere('name', 'like', '%haematolog%')
                  ->orWhere('name', 'like', '%patholog%')
                  ->orWhere('name', 'like', '%microbiolog%')
                  ->orWhere('name', 'like', '%parasitolog%')
                  ->orWhere('name', 'like', '%blood bank%')
                  ->orWhere('name', 'like', '%chemistry%')
                  ->orWhere('code', 'LAB')
                  ->orWhere('code', 'BB');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
    }

    /**
     * Display the lab workbench main page
     */
    public function index()
    {
        // Check permission
        if (!Auth::user()->can('see-investigations')) {
            abort(403, 'Unauthorized access to Lab Workbench');
        }

        $user = Auth::user();
        $staff = $user->staff_profile;
        $isApprover = ($staff && ($staff->is_unit_head || $staff->is_dept_head)) || $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin']);
        $requiresApproval = (bool) appsettings('lab_results_require_approval');
        $labDepartments = self::getLabDepartments();

        return view('admin.lab.workbench', compact('isApprover', 'requiresApproval', 'labDepartments'));
    }

    /**
     * Search for patients (same logic as receptionist lookup)
     */
    public function searchPatients(Request $request)
    {
        $term = trim($request->get('term', ''));

        if (strlen($term) < 2) {
            return response()->json([]);
        }

        // 1. Search patients by standard name / file_no / phone
        $patients = Patient::with('user')
            ->searchByTerm($term)
            ->limit(10)
            ->get();

        // 2. Also search by lab_number across LabServiceRequests
        $normalizedTerm = str_replace(' ', '', $term);
        $strippedTerm = str_replace([' ', '-'], '', $term);
        $labMatchingRequests = LabServiceRequest::whereNotNull('lab_number')
            ->where('lab_number', '!=', '')
            ->where(function ($q) use ($term, $normalizedTerm, $strippedTerm) {
                $q->where('lab_number', 'like', "%{$term}%")
                  ->orWhereRaw("REPLACE(lab_number, ' ', '') LIKE ?", ["%{$normalizedTerm}%"])
                  ->orWhereRaw("REPLACE(REPLACE(lab_number, ' ', ''), '-', '') LIKE ?", ["%{$strippedTerm}%"]);
            })
            ->orderBy('id', 'desc')
            ->limit(15)
            ->get(['id', 'patient_id', 'lab_number']);

        $labPatientIds = $labMatchingRequests->pluck('patient_id')->unique()->filter()->values()->toArray();

        // Merge patients found via lab number if not already present
        if (!empty($labPatientIds)) {
            $existingIds = $patients->pluck('id')->toArray();
            $additionalIds = array_diff($labPatientIds, $existingIds);

            if (!empty($additionalIds)) {
                $additionalPatients = Patient::with('user')
                    ->whereIn('id', array_slice($additionalIds, 0, 10))
                    ->get();
                $patients = $patients->merge($additionalPatients);
            }
        }

        $results = $patients->map(function ($patient) use ($labMatchingRequests) {
            $pendingCount = LabServiceRequest::where('patient_id', $patient->id)
                ->whereIn('status', [1, 2, 3])
                ->count();

            // Find matching or latest lab number for this patient
            $matchedReq = $labMatchingRequests->firstWhere('patient_id', $patient->id);
            $latestLabNumber = $matchedReq ? $matchedReq->lab_number : null;

            if (!$latestLabNumber) {
                $latestLabNumber = LabServiceRequest::where('patient_id', $patient->id)
                    ->whereNotNull('lab_number')
                    ->where('lab_number', '!=', '')
                    ->orderBy('id', 'desc')
                    ->value('lab_number');
            }

            $user = $patient->user;
            $fullName = $user ? ($user->surname . ' ' . $user->firstname . ($user->othername ? ' ' . $user->othername : '')) : 'Unknown';

            return [
                'id' => $patient->id,
                'name' => $fullName,
                'file_no' => $patient->file_no,
                'age' => $patient->dob ? \Carbon\Carbon::parse($patient->dob)->age : 'N/A',
                'gender' => $patient->gender ?? 'N/A',
                'phone' => $patient->phone_no ?? 'N/A',
                'photo' => $user && $user->filename ? asset('storage/image/user/' . $user->filename) : asset('assets/images/default-avatar.png'),
                'pending_count' => $pendingCount,
                'latest_lab_number' => $latestLabNumber,
                'matched_by_lab' => $matchedReq !== null,
            ];
        });

        return response()->json($results);
    }

    /**
     * Get queue counts (billing, sample, results)
     */
    public function getQueueCounts()
    {
        // Auto-advance paid requests past billing stage directly to sample collection (status 2)
        LabServiceRequest::where('status', 1)
            ->whereHas('productOrServiceRequest', function ($q) {
                $q->whereNotNull('payment_id');
            })
            ->update([
                'status' => 2,
                'billed_date' => now(),
                'self_perform_intent' => true,
            ]);

        // ── Performance: Single aggregate query for all queue counts ──
        $counts = LabServiceRequest::selectRaw("
            SUM(CASE WHEN status = 1 AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as billing,
            SUM(CASE WHEN status = 2 AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as sample,
            SUM(CASE WHEN status = 3 AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as results,
            SUM(CASE WHEN status = 4 THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status IN (5, 6) THEN 1 ELSE 0 END) as approval,
            SUM(CASE WHEN priority = 'emergency' AND status IN (1, 2, 3) AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as emergency,
            SUM(CASE WHEN is_free_form = 1 AND status IN (1, 2, 3) THEN 1 ELSE 0 END) as freeform
        ")->first();

        $billingCount = (int) ($counts->billing ?? 0);
        $sampleCount = (int) ($counts->sample ?? 0);
        $resultCount = (int) ($counts->results ?? 0);
        $completedCount = (int) ($counts->completed ?? 0);
        $emergencyCount = (int) ($counts->emergency ?? 0);
        $approvalCount = (int) ($counts->approval ?? 0);
        $freeformCount = (int) ($counts->freeform ?? 0);

        return response()->json([
            'billing' => $billingCount,
            'sample' => $sampleCount,
            'results' => $resultCount,
            'completed' => $completedCount,
            'freeform' => $freeformCount,
            'total' => $billingCount + $sampleCount + $resultCount + $freeformCount,
            'emergency' => $emergencyCount,
            'approval' => $approvalCount,
        ]);
    }

    /**
     * Get patient's pending requests
     */
    public function getPatientRequests($patientId)
    {
        $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($patientId);

        // Auto-advance paid requests for this patient past billing stage directly to sample collection
        LabServiceRequest::where('patient_id', $patientId)
            ->where('status', 1)
            ->whereHas('productOrServiceRequest', function ($q) {
                $q->whereNotNull('payment_id');
            })
            ->update([
                'status' => 2,
                'billed_date' => now(),
                'self_perform_intent' => true,
            ]);

        // Get all pending investigation requests (including approval/rejection statuses)
        $statuses = [1, 2, 3, 5, 6];

        $requests = LabServiceRequest::with(['service', 'doctor', 'biller', 'patient', 'productOrServiceRequest', 'resultBy'])
            ->where('patient_id', $patientId)
            ->whereIn('status', $statuses)
            ->orderBy('created_at', 'desc')
            ->get();

        // Batch-load tariff previews for unbilled items
        $tariffMap = [];
        if (!\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
            $serviceIds = $requests->where('status', 1)->pluck('service_id')->unique()->filter()->values()->toArray();
            $previews = HmoHelper::batchPreviewTariffs($patient->hmo_id, [], $serviceIds);
            $tariffMap = $previews['services'];
        }

        // Enrich each request with delivery check, bundled info, payment/HMO fields
        $requests = $requests->map(function ($req) use ($patient, $tariffMap) {
            $deliveryCheck = null;
            $bundledInfo = null;

            // Check bundled procedure first
            $bundledCheck = HmoHelper::isBundledItem('lab', $req->id);
            if ($bundledCheck && $bundledCheck['is_bundled']) {
                $deliveryCheck = HmoHelper::canDeliverBundledItem($bundledCheck['procedure_item']);
                $bundledInfo = [
                    'is_bundled' => true,
                    'procedure_id' => $bundledCheck['procedure_id'],
                    'procedure_name' => $bundledCheck['procedure_name'],
                ];
            } elseif ($req->productOrServiceRequest) {
                $deliveryCheck = HmoHelper::canDeliverService($req->productOrServiceRequest);
            }

            $req->delivery_check = $deliveryCheck;
            $req->bundled_info = $bundledInfo;

            // Flatten payment/HMO fields from the billing record
            $psr = $req->productOrServiceRequest;
            $req->payable_amount = $psr ? (float) $psr->payable_amount : 0;
            $req->claims_amount = $psr ? (float) $psr->claims_amount : 0;
            $req->coverage_mode = $psr ? $psr->coverage_mode : null;
            $req->is_paid = $psr && $psr->payment_id ? true : false;
            $req->is_validated = $psr && in_array($psr->validation_status, ['approved', 'validated', 'awaiting_code']) ? true : false;
            $req->validation_status = $psr ? $psr->validation_status : null;

            // Tariff preview for unbilled items
            if ($req->status == 1 && !\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                $t = $tariffMap[$req->service_id] ?? null;
                $req->tariff_preview = $t ?: ['no_tariff' => true];
            }

            // Formatted meta for display
            $req->billed_by_name = $req->biller ? $req->biller->surname . ' ' . $req->biller->firstname : null;
            $req->billed_at_formatted = $req->billed_date ? \Carbon\Carbon::parse($req->billed_date)->format('M j, h:i A') : null;
            $req->sample_by_name = $req->sample_taken_by ? userfullname($req->sample_taken_by) : null;
            $req->sample_at_formatted = $req->sample_date ? \Carbon\Carbon::parse($req->sample_date)->format('M j, h:i A') : null;
            $req->result_by_name = $req->resultBy ? $req->resultBy->surname . ' ' . $req->resultBy->firstname : null;
            $req->result_at_formatted = $req->result_date ? \Carbon\Carbon::parse($req->result_date)->format('M j, h:i A') : null;

            return $req;
        });

        // Group by status
        $freeform = $requests->filter(fn ($r) => (int) $r->is_free_form === 1 && !in_array($r->status, [5, 6]))->values();
        $standardRequests = $requests->filter(fn ($r) => (int) $r->is_free_form !== 1);

        $billing = $standardRequests->where('status', 1)->values();
        $sample = $standardRequests->where('status', 2)->values();
        $results = $standardRequests->where('status', 3)->values();
        $pendingApproval = $requests->where('status', 5)->values();
        $rejected = $requests->where('status', 6)->values();

        // Calculate detailed age
        $ageText = 'N/A';
        if ($patient->dob) {
            $dob = \Carbon\Carbon::parse($patient->dob);
            $now = \Carbon\Carbon::now();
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

        $latestLabNumber = $requests->whereNotNull('lab_number')->where('lab_number', '!=', '')->first()?->lab_number
            ?? LabServiceRequest::where('patient_id', $patientId)->whereNotNull('lab_number')->where('lab_number', '!=', '')->orderBy('id', 'desc')->value('lab_number');

        return response()->json([
            'patient' => [
                'id' => $patient->id,
                'name' => trim($patient->user->surname . ' ' . $patient->user->firstname . ' ' . ($patient->user->othername ?? '')),
                'file_no' => $patient->file_no,
                'age' => $ageText,
                'gender' => $patient->gender ?? 'N/A',
                'blood_group' => $patient->blood_group ?? 'N/A',
                'genotype' => $patient->genotype ?? 'N/A',
                'phone' => $patient->phone_no ?? 'N/A',
                'address' => $patient->address ?? 'N/A',
                'nationality' => $patient->nationality ?? 'N/A',
                'ethnicity' => $patient->ethnicity ?? 'N/A',
                'disability' => $patient->disability == 1 ? 'Yes' : 'No',
                'hmo' => $patient->hmo ? $patient->hmo->name : 'N/A',
                'hmo_category' => $patient->hmo && $patient->hmo->scheme ? $patient->hmo->scheme->name : 'N/A',
                'hmo_no' => $patient->hmo_no ?? 'N/A',
                'insurance_scheme' => $patient->insurance_scheme ?? 'N/A',
                'next_of_kin_name' => $patient->next_of_kin_name ?? '',
                'next_of_kin_phone' => $patient->next_of_kin_phone ?? '',
                'next_of_kin_address' => $patient->next_of_kin_address ?? '',
                'next_of_kin_relationship' => $patient->next_of_kin_relationship ?? '',
                'occupation' => $patient->occupation ?? '',
                'allergies' => $patient->allergies ?? [],
                'medical_history' => $patient->medical_history ?? 'N/A',
                'misc' => $patient->misc ?? 'N/A',
                'registration_workbench' => $patient->registration_workbench ?? 'reception',
                'registration_workbench_label' => $patient->registration_workbench_label,
                'registered_on' => $patient->registered_on,
                'registered_by' => $patient->registered_by,
                'registered_by_name' => $patient->registered_by_name,
                'can_edit' => $patient->can_edit,
                'latest_lab_number' => $latestLabNumber,
            ],
            'requests' => [
                'billing' => $billing,
                'sample' => $sample,
                'results' => $results,
                'pending_approval' => $pendingApproval,
                'rejected' => $rejected,
                'freeform' => $freeform,
            ],
        ]);
    }

    /**
     * Get patient's recent vitals
     */
    public function getPatientVitals($patientId, Request $request)
    {
        $limit = $request->get('limit', 10);

        $vitals = VitalSign::where('patient_id', $patientId)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        return response()->json($vitals);
    }

    /**
     * Get patient's recent doctor notes
     */
    public function getPatientNotes($patientId, Request $request)
    {
        $limit = $request->get('limit', 10);

        $encounters = Encounter::with(['doctor.staff_profile.specialization'])
            ->where('patient_id', $patientId)
            ->whereNotNull('notes')
            ->where('completed', true)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        $notes = $encounters->map(function ($encounter) {
            $specialty = 'N/A';
            if ($encounter->doctor && $encounter->doctor->staff_profile && $encounter->doctor->staff_profile->specialization) {
                $specialty = $encounter->doctor->staff_profile->specialization->name;
            }

            return [
                'id' => $encounter->id,
                'date' => $encounter->created_at->toISOString(),
                'date_formatted' => $encounter->created_at->format('h:i a D M j, Y'),
                'doctor' => $encounter->doctor ? $encounter->doctor->firstname . ' ' . $encounter->doctor->surname : 'N/A',
                'doctor_id' => $encounter->doctor_id,
                'specialty' => $specialty,
                'reasons_for_encounter' => $encounter->reasons_for_encounter,
                'reasons_for_encounter_comment_1' => $encounter->reasons_for_encounter_comment_1,
                'reasons_for_encounter_comment_2' => $encounter->reasons_for_encounter_comment_2,
                'notes' => $encounter->notes,
                'notes_preview' => \Illuminate\Support\Str::limit(strip_tags($encounter->notes), 150),
            ];
        });

        return response()->json($notes);
    }

    /**
     * Get lab queue data for DataTable
     */
    public function getLabQueue(Request $request)
    {
        try {
            // Auto-advance paid requests past billing stage directly to sample collection
            LabServiceRequest::where('status', 1)
                ->whereHas('productOrServiceRequest', function ($q) {
                    $q->whereNotNull('payment_id');
                })
                ->update([
                    'status' => 2,
                    'billed_date' => now(),
                    'self_perform_intent' => true,
                ]);

            // Base query with all necessary relationships
            $query = LabServiceRequest::with([
                'service',
                'patient.user',
                'patient.hmo.scheme',
                'doctor',
                'biller',
                'resultBy',
                'productOrServiceRequest', // Add product/service request for delivery check
            ]);

            // Filter by status if provided
            if ($request->has('status') && $request->status === 'approval') {
                // Special approval queue: pending (5), rejected (6)
                $query->whereIn('status', [5, 6]);
            } elseif ($request->has('status') && $request->status === 'freeform') {
                $query->whereIn('status', [1, 2, 3])->where('is_free_form', 1);
            } elseif ($request->has('status') && $request->status !== 'all') {
                $statuses = explode(',', $request->status);
                $query->whereIn('status', $statuses)->where(function ($q) {
                    $q->whereNull('is_free_form')->orWhere('is_free_form', 0);
                });
            } else {
                // Default to pending statuses (1, 2, 3)
                $query->whereIn('status', [1, 2, 3])->where(function ($q) {
                    $q->whereNull('is_free_form')->orWhere('is_free_form', 0);
                });
            }

            // Apply date range filter if provided
            if ($request->has('start_date') && $request->has('end_date')) {
                $startDate = \Carbon\Carbon::parse($request->start_date)->startOfDay();
                $endDate = \Carbon\Carbon::parse($request->end_date)->endOfDay();
                $query->whereBetween('created_at', [$startDate, $endDate]);
            }

            // Filter by department if provided (Dynamic Bench filter)
            if ($request->filled('department_id')) {
                $deptId = $request->department_id;
                $query->where(function ($q) use ($deptId) {
                    $q->whereHas('productOrServiceRequest', function ($sub) use ($deptId) {
                        $sub->where('department_id', $deptId)
                            ->orWhereHas('service', fn ($sq) => $sq->where('department_id', $deptId)->orWhereHas('category', fn ($c) => $c->where('department_id', $deptId)));
                    })->orWhereHas('service', function ($sub) use ($deptId) {
                        $sub->where('department_id', $deptId)
                            ->orWhereHas('category', fn ($c) => $c->where('department_id', $deptId));
                    });
                });
            }

            $query->orderByRaw("FIELD(IFNULL(priority,'routine'), 'emergency', 'urgent', 'routine') ASC")
                  ->orderBy('created_at', 'desc');

            return Datatables::of($query)
                ->addIndexColumn()
                ->addColumn('card_data', function ($request) {
                    if (!$request->patient || !$request->patient->user) {
                        return [
                            'error' => true,
                            'message' => 'Invalid patient data',
                        ];
                    }

                    // Calculate age
                    $age = 'N/A';
                    if ($request->patient->dob) {
                        $dob = \Carbon\Carbon::parse($request->patient->dob);
                        $age = $dob->age . 'y';
                    }

                    // Check delivery status (payment + HMO validation)
                    // Also check if this is a bundled procedure item
                    $deliveryCheck = null;
                    $bundledInfo = null;

                    // First check if this lab is part of a bundled procedure
                    $bundledCheck = \App\Helpers\HmoHelper::isBundledItem('lab', $request->id);
                    if ($bundledCheck && $bundledCheck['is_bundled']) {
                        // Use bundled item delivery check
                        $deliveryCheck = \App\Helpers\HmoHelper::canDeliverBundledItem($bundledCheck['procedure_item']);
                        $bundledInfo = [
                            'is_bundled' => true,
                            'procedure_id' => $bundledCheck['procedure_id'],
                            'procedure_name' => $bundledCheck['procedure_name'],
                        ];
                    } elseif ($request->productOrServiceRequest) {
                        // Standard delivery check for non-bundled items
                        $deliveryCheck = \App\Helpers\HmoHelper::canDeliverService($request->productOrServiceRequest);
                    }

                    return [
                        'id' => $request->id,
                        'patient_id' => $request->patient->id,
                        'patient_name' => $request->patient->user->surname . ' ' . $request->patient->user->firstname,
                        'file_no' => $request->patient->file_no ?? 'N/A',
                        'age' => $age,
                        'gender' => $request->patient->gender ?? 'N/A',
                        'hmo' => $request->patient->hmo ? $request->patient->hmo->name : 'N/A',
                        'hmo_category' => $request->patient->hmo && $request->patient->hmo->scheme ? $request->patient->hmo->scheme->name : 'N/A',
                        'hmo_no' => $request->patient->hmo_no ?? 'N/A',
                        'service_name' => $request->service_name,
                        'treatment_plan_id' => ($request->treatment_plan_id && $request->treatmentPlan && $request->treatmentPlan->isAccessibleBy(Auth::user(), 'lab')) ? $request->treatment_plan_id : null,
                        'treatment_plan_name' => ($request->treatment_plan_id && $request->treatmentPlan && $request->treatmentPlan->isAccessibleBy(Auth::user(), 'lab')) ? $request->treatment_plan_name : null,
                        'status' => $request->status,
                        'note' => $request->note ?? null,
                        'result' => $request->result ?? null,
                        'attachments' => $request->attachments ?? [],
                        'requested_by' => $request->doctor ? $request->doctor->surname . ' ' . $request->doctor->firstname : 'N/A',
                        'requested_at' => $this->formatDateTime($request->created_at),
                        'billed_by' => $request->biller ? $request->biller->surname . ' ' . $request->biller->firstname : null,
                        'billed_at' => $this->formatDateTime($request->billed_date),
                        'sample_taken_by' => $request->sample_taken_by ? userfullname($request->sample_taken_by) : null,
                        'sample_taken_at' => $this->formatDateTime($request->sample_date),
                        'result_by' => $request->resultBy ? $request->resultBy->surname . ' ' . $request->resultBy->firstname : null,
                        'result_at' => $this->formatDateTime($request->result_date),
                        'updated_at' => $this->formatDateTime($request->updated_at),
                        'delivery_check' => $deliveryCheck, // Add delivery status
                        'bundled_info' => $bundledInfo, // Add bundled procedure info
                        'priority' => $request->priority ?? 'routine',
                        'approved_by' => $request->approved_by,
                        'approved_at' => $this->formatDateTime($request->approved_at),
                        'lab_number' => $request->lab_number ?? null,
                        'is_free_form' => $request->is_free_form,
                    ];
                })
                ->filterColumn('card_data', function ($query, $keyword) {
                    $cleanKeyword = str_replace(' ', '', $keyword);
                    $query->where(function ($q) use ($keyword, $cleanKeyword) {
                        $q->whereHas('patient.user', function ($qu) use ($keyword) {
                            $qu->where('surname', 'like', "%{$keyword}%")
                               ->orWhere('firstname', 'like', "%{$keyword}%");
                        })->orWhereHas('patient', function ($qp) use ($keyword) {
                            $qp->where('file_no', 'like', "%{$keyword}%");
                        })->orWhereHas('service', function ($qs) use ($keyword) {
                            $qs->where('service_name', 'like', "%{$keyword}%");
                        })->orWhere('lab_number', 'like', "%{$keyword}%")
                          ->orWhereRaw("REPLACE(lab_number, ' ', '') LIKE ?", ["%{$cleanKeyword}%"]);
                    });
                })
                ->rawColumns(['card_data', 'service_name'])
                ->make(true);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'An error occurred while fetching queue data.',
                'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error',
            ], 500);
        }
    }

    /**
     * Get queue counts by status
     */
    // public function getQueueCounts(Request $request)
    // {
    //     try {
    //         $billing = LabServiceRequest::where('status', 1)->count();
    //         $sample = LabServiceRequest::where('status', 2)->count();
    //         $results = LabServiceRequest::where('status', 3)->count();
    //         $total = $billing + $sample + $results;

    //         return response()->json([
    //             'billing' => $billing,
    //             'sample' => $sample,
    //             'results' => $results,
    //             'total' => $total
    //         ]);
    //     } catch (\Exception $e) {
    //         return response()->json(['error' => $e->getMessage()], 500);
    //     }
    // }

    /**
     * Format datetime to readable format
     */
    private function formatDateTime($datetime)
    {
        if (!$datetime) {
            return null;
        }

        return \Carbon\Carbon::parse($datetime)->format('h:i a D M j, Y');
    }

    /**
     * Get patient's recent medications
     */
    public function getPatientMedications($patientId, Request $request)
    {
        $limit = $request->get('limit', 20);
        $status = $request->get('status', 'all'); // all, pending, billed, dispensed

        $query = ProductRequest::with(['product', 'doctor', 'biller', 'dispenser'])
            ->where('patient_id', $patientId)
            ->whereNotNull('product_id')
            ->orderBy('created_at', 'desc');

        if ($status === 'pending') {
            $query->whereNull('billed_by');
        } elseif ($status === 'billed') {
            $query->whereNotNull('billed_by')->whereNull('dispensed_by');
        } elseif ($status === 'dispensed') {
            $query->whereNotNull('dispensed_by');
        }

        $medications = $query->limit($limit)->get();

        $result = $medications->map(function ($med) {
            // Determine status
            $status = 'pending';
            if ($med->dispensed_by) {
                $status = 'dispensed';
            } elseif ($med->billed_by) {
                $status = 'billed';
            }

            return [
                'id' => $med->id,
                'drug_name' => $med->product ? $med->product->product_name : 'N/A',
                'product_code' => $med->product ? $med->product->product_code : null,
                'dose' => $med->dose ?? 'N/A',
                'status' => $status,
                'requested_date' => $med->created_at->format('h:i a D M j, Y'),
                'billed_by' => $med->biller ? $med->biller->firstname . ' ' . $med->biller->surname : null,
                'billed_date' => $med->billed_date ? \Carbon\Carbon::parse($med->billed_date)->format('h:i a D M j, Y') : null,
                'dispensed_by' => $med->dispenser ? $med->dispenser->firstname . ' ' . $med->dispenser->surname : null,
                'dispensed_date' => $med->dispense_date ? \Carbon\Carbon::parse($med->dispense_date)->format('h:i a D M j, Y') : null,
                'doctor' => $med->doctor ? $med->doctor->firstname . ' ' . $med->doctor->surname : 'N/A',
            ];
        });

        return response()->json($result);
    }

    /**
     * Get patient's clinical context (all 3 panels)
     */
    public function getClinicalContext($patientId)
    {
        return response()->json([
            'vitals' => $this->getPatientVitals($patientId, new Request(['limit' => 10]))->getData(),
            'notes' => $this->getPatientNotes($patientId, new Request(['limit' => 10]))->getData(),
            'medications' => $this->getPatientMedications($patientId, new Request(['limit' => 20]))->getData(),
        ]);
    }

    /**
     * Record billing for selected lab requests
     */
    public function recordBilling(Request $request)
    {
        try {
            $request->validate([
                'request_ids' => 'required|array',
                'request_ids.*' => 'exists:lab_service_requests,id',
                'patient_id' => 'required|exists:patients,id',
            ]);

            DB::beginTransaction();

            foreach ($request->request_ids as $requestId) {
                $labRequest = LabServiceRequest::findOrFail($requestId);

                if ($labRequest->is_free_form) {
                    continue;
                }

                // Reuse existing ProductOrServiceRequest created at reception when available.
                // Only create a new billing record if none exists.
                $billReq = null;
                if (!empty($labRequest->service_request_id)) {
                    $billReq = ProductOrServiceRequest::find($labRequest->service_request_id);
                }

                if (!$billReq) {
                    $billReq = new ProductOrServiceRequest();
                    $billReq->user_id = $labRequest->patient->user_id;
                    $billReq->staff_user_id = Auth::id();
                    $billReq->service_id = $labRequest->service_id;

                    // Apply HMO tariff if patient has HMO
                    try {
                        $hmoData = HmoHelper::applyHmoTariff(
                            $labRequest->patient_id,
                            null,
                            $labRequest->service_id
                        );
                        if ($hmoData) {
                            $billReq->payable_amount = $hmoData['payable_amount'];
                            $billReq->claims_amount = $hmoData['claims_amount'];
                            $billReq->coverage_mode = $hmoData['coverage_mode'];
                            $billReq->validation_status = $hmoData['validation_status'];
                        } else {
                            // Private patient - standard pricing
                            $service = \App\Models\Service::with('price')->find($labRequest->service_id);
                            $billReq->payable_amount = $service->price->sale_price ?? 0;
                        }
                    } catch (\Exception $e) {
                        // Fall back to standard price if HMO tariff is missing
                        $service = \App\Models\Service::with('price')->find($labRequest->service_id);
                        $billReq->payable_amount = $service->price->sale_price ?? 0;
                        $billReq->claims_amount = 0;
                        $billReq->coverage_mode = null;

                        \Illuminate\Support\Facades\Log::warning('HMO tariff not found for service in lab auto-billing, falling back to standard price', [
                            'patient_id' => $labRequest->patient_id,
                            'service_id' => $labRequest->service_id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    $billReq->save();
                }

                // Update lab request status to billed (2)
                $labRequest->update([
                    'status' => 2,
                    'billed_by' => Auth::id(),
                    'billed_date' => now(),
                    'self_perform_intent' => true,
                    'service_request_id' => $billReq->id,
                ]);

                // Log audit
                $this->logAudit($labRequest->id, 'billing', 'Lab request billed');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($request->request_ids) . ' request(s) billed successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error recording billing: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Apply a service combo from the lab workbench (without an encounter context).
     */
    public function labApplyCombo(Request $request)
    {
        try {
            $request->validate([
                'service_id' => 'required|integer|exists:services,id',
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

            $result = $this->applyServiceCombo($comboService, (int) $request->patient_id, $encounterId ? (int) $encounterId : null, $extra);

            return response()->json([
                'success' => true,
                'message' => $comboService->service_name . ' combo applied successfully',
                'parent_billing_id' => $result['parent']->id,
            ]);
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

    /**
     * Claim self-perform intent for a combo-billed lab request.
     * Called when a doctor/nurse explicitly chooses to perform a lab test
     * that was auto-billed as part of a service combo.
     */
    public function claimSelfPerform(Request $request)
    {
        $request->validate([
            'request_id' => 'required|exists:lab_service_requests,id',
        ]);

        $labRequest = LabServiceRequest::findOrFail($request->request_id);

        if ($labRequest->doctor_id !== Auth::id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        if ($labRequest->self_perform_intent) {
            return response()->json(['success' => true, 'message' => 'Already claimed']);
        }

        $labRequest->update(['self_perform_intent' => true]);

        $this->logAudit($labRequest->id, 'self_perform_claim', 'Doctor claimed self-perform intent for combo lab request');

        return response()->json(['success' => true, 'message' => 'Self-perform intent recorded']);
    }

    /**
     * Record sample collection for selected lab requests
     */
    public function collectSample(Request $request)
    {
        try {
            $request->validate([
                'request_ids' => 'required|array',
                'request_ids.*' => 'exists:lab_service_requests,id',
                'patient_id' => 'required|exists:patients,id',
                'lab_number' => 'required|string|max:50',
            ]);

            $labNumber = trim($request->lab_number);
            $normalizedLabNo = str_replace(' ', '', $labNumber);

            // Cross-patient duplicate collision guard
            $conflict = LabServiceRequest::whereRaw("REPLACE(lab_number, ' ', '') = ?", [$normalizedLabNo])
                ->where('patient_id', '!=', $request->patient_id)
                ->with(['patient.user'])
                ->first();

            if ($conflict) {
                $otherName = $conflict->patient && $conflict->patient->user
                    ? $conflict->patient->user->surname . ' ' . $conflict->patient->user->firstname
                    : 'another patient';
                $otherFileNo = $conflict->patient ? $conflict->patient->file_no : 'N/A';

                return response()->json([
                    'success' => false,
                    'message' => "Lab number '{$labNumber}' is already assigned to {$otherName} (File No: {$otherFileNo}). Lab numbers cannot be reused across different patients.",
                ], 422);
            }

            DB::beginTransaction();

            foreach ($request->request_ids as $requestId) {
                $labRequest = LabServiceRequest::findOrFail($requestId);

                // Check HMO access control
                if ($labRequest->productOrServiceRequest) {
                    if (!HmoHelper::canPatientAccessService($labRequest->productOrServiceRequest)) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'Service requires HMO approval. Request ID: ' . $labRequest->id . '. Please contact HMO executive for validation.',
                        ], 403);
                    }
                }

                // Update lab request status to sample taken (3) with shared lab number
                $labRequest->update([
                    'status' => 3,
                    'sample_taken_by' => Auth::id(),
                    'sample_date' => now(),
                    'sample_taken' => true,
                    'lab_number' => $labNumber,
                ]);

                // Log audit
                $this->logAudit($labRequest->id, 'sample_collection', 'Sample collected with Lab# ' . $labNumber);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($request->request_ids) . ' sample(s) collected successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error recording sample collection: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Dismiss/cancel selected lab requests
     */
    public function dismissRequests(Request $request)
    {
        try {
            $request->validate([
                'request_ids' => 'required|array',
                'request_ids.*' => 'exists:lab_service_requests,id',
                'patient_id' => 'required|exists:patients,id',
                'reason' => 'nullable|string|max:1000',
            ]);

            DB::beginTransaction();

            foreach ($request->request_ids as $requestId) {
                $labRequest = LabServiceRequest::findOrFail($requestId);

                // Dismissed (0), remembering who, when and why so it shows in the Dismissed list and can be restored
                $labRequest->update([
                    'status' => 0,
                    'dismissed_at' => now(),
                    'dismissed_by' => Auth::id(),
                    'dismiss_reason' => $request->input('reason'),
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($request->request_ids) . ' request(s) dismissed successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error dismissing requests: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get single lab request with service details
     */
    public function getLabRequest($id)
    {
        try {
            $request = LabServiceRequest::with(['service', 'patient.user', 'productOrServiceRequest'])
                ->findOrFail($id);

            $serviceId = $request->service_id ?? ($request->productOrServiceRequest?->service_id ?? ($request->service->id ?? null));

            return response()->json([
                'id' => $request->id,
                'patient_id' => $request->patient_id,
                'service_id' => $serviceId,
                'lab_number' => $request->lab_number,
                'service' => [
                    'id' => $serviceId,
                    'name' => $request->service_name,
                    'template_version' => !empty($request->service->result_template_v2) ? 2 : 1,
                    'template_body' => $request->service->template ?? '',
                    'template_structure' => $request->service->result_template_v2 ?? null,
                ],
                'status' => $request->status,
                'result' => $request->result,
                'result_data' => $request->result_data,
                'result_document' => $request->result_document ?? null,
                'nhmis_outcome' => $request->nhmis_outcome ?? null,
                'nhmis_outcome_raw' => $request->nhmis_outcome_raw ?? null,
                'request_type' => 'lab',
                'requires_approval' => (bool) appsettings('lab_results_require_approval'),
                'entered_by_name' => $request->entered_by_name,
                'entered_by_designation' => $request->entered_by_designation,
                'approved_by_name' => $request->approved_by_name,
                'approved_by_designation' => $request->approved_by_designation,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading lab request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get attachments for a lab request
     */
    public function getRequestAttachments($id)
    {
        try {
            $request = LabServiceRequest::findOrFail($id);

            // Assuming attachments are stored in a JSON field or related table
            // Adjust based on your actual attachment storage mechanism
            $attachments = [];

            if ($request->attachments) {
                $attachmentsData = is_string($request->attachments)
                    ? json_decode($request->attachments, true)
                    : $request->attachments;

                if (is_array($attachmentsData)) {
                    foreach ($attachmentsData as $index => $att) {
                        $attachments[] = [
                            // The position in the stored list: that is what a removal (deleted_attachments) is keyed by
                            'id' => $index,
                            'filename' => $att['filename'] ?? ($att['name'] ?? 'Unknown'),
                            'url' => $att['url'] ?? (isset($att['path']) ? asset('storage/' . $att['path']) : ''),
                        ];
                    }
                }
            }

            return response()->json($attachments);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading attachments: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Save result of lab request (Copied from LabServiceRequestController but returns JSON)
     */
    public function saveResult(Request $request)
    {
        try {
            $requiresApproval = (bool) appsettings('lab_results_require_approval');

            $validationRules = [
                'invest_res_template_submited' => 'nullable|string',
                'invest_res_entry_id' => 'required',
                'invest_res_template_version' => 'required|in:1,2',
                'invest_res_template_data' => 'nullable|string',
                'result_attachments.*' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx',
                'entered_by_name' => 'nullable|string|max:255',
                'entered_by_designation' => 'nullable|string|max:255',
            ];

            if (!$requiresApproval) {
                $validationRules['approved_by_name'] = 'required|string|max:255';
                $validationRules['approved_by_designation'] = 'required|string|max:255';
            }

            $request->validate($validationRules);

            $labRequest = LabServiceRequest::findOrFail($request->invest_res_entry_id);

            // Authorization: lab staff can always save, but doctors/nurses need appsetting permission
            $user = Auth::user();
            $isLabStaff = $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'LAB SCIENTIST']);
            if (!$isLabStaff) {
                $isRequestingDoctor = $user->hasRole('DOCTOR') && $user->id == $labRequest->doctor_id;
                $isRequestingNurse = $user->hasRole('NURSE') && $user->id == $labRequest->doctor_id;
                if (
                    !($isRequestingDoctor && appsettings('doctor_can_enter_lab_result'))
                    && !($isRequestingNurse && appsettings('nurse_can_enter_lab_result'))
                ) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You do not have permission to enter lab results.',
                    ], 403);
                }
            }

            // Check if service can be delivered (payment + HMO validation)
            if (!$labRequest->is_free_form && $labRequest->productOrServiceRequest) {
                $deliveryCheck = \App\Helpers\HmoHelper::canDeliverService($labRequest->productOrServiceRequest);
                if (!$deliveryCheck['can_deliver'] && $labRequest->billed_by != Auth::id()) {
                    return response()->json([
                        'success' => false,
                        'message' => $deliveryCheck['reason'],
                        'hint' => $deliveryCheck['hint'],
                    ], 403);
                }
            }

            $isEdit = $request->invest_res_is_edit == '1';
            $templateVersion = $request->invest_res_template_version;

            // If this is an edit, check if we're within the edit time window
            if ($isEdit && $labRequest->result_date) {
                $resultDate = Carbon::parse($labRequest->result_date);
                $editDuration = appsettings('result_edit_duration') ?? 60; // Default 60 minutes
                $editDeadline = $resultDate->addMinutes($editDuration);

                if (Carbon::now()->greaterThan($editDeadline)) {
                    return response()->json([
                        'success' => false,
                        'message' => "Edit window has expired. Results can only be edited within {$editDuration} minutes of submission.",
                    ], 403);
                }
            }

            // Process result based on template version
            $resultHtml = $request->invest_res_template_submited;
            $resultData = null;

            if ($templateVersion == '2' && $request->invest_res_template_data) {
                // V2 Template: Store structured data and generate HTML for display
                $structuredData = json_decode($request->invest_res_template_data, true);

                if ($structuredData) {
                    // Get the service template for generating HTML
                    $service = Service::find($labRequest->service_id);
                    $template = $service->result_template_v2;

                    if ($template && isset($template['parameters'])) {
                        // Calculate status for each parameter and generate HTML
                        $enhancedData = [];
                        $htmlResult = '<div class="lab-result-v2">';
                        $htmlResult .= '<table class="table table-bordered">';
                        $htmlResult .= '<thead><tr><th>Parameter</th><th>Value</th><th>Reference Range</th><th>Status</th></tr></thead>';
                        $htmlResult .= '<tbody>';

                        foreach ($template['parameters'] as $param) {
                            if (isset($structuredData[$param['id']])) {
                                $value = $structuredData[$param['id']];
                                $status = $this->determineParameterStatus($param, $value);

                                $enhancedData[$param['id']] = [
                                    'value' => $value,
                                    'status' => $status,
                                ];

                                // Generate HTML row
                                $htmlResult .= '<tr>';
                                $htmlResult .= '<td><strong>' . htmlspecialchars($param['name']) . '</strong>';
                                if (isset($param['unit']) && $param['unit']) {
                                    $htmlResult .= ' <small>(' . htmlspecialchars($param['unit']) . ')</small>';
                                }
                                $htmlResult .= '</td>';
                                $htmlResult .= '<td>' . htmlspecialchars($this->formatValue($param['type'], $value)) . '</td>';
                                $htmlResult .= '<td>' . $this->formatReferenceRange($param) . '</td>';
                                $htmlResult .= '<td>' . $this->formatStatus($status) . '</td>';
                                $htmlResult .= '</tr>';
                            }
                        }

                        $htmlResult .= '</tbody></table></div>';
                        $resultHtml = $htmlResult;
                        $resultData = $enhancedData;
                    }
                }
            } else {
                // V1 Template: Process as before
                //make all contenteditable section uneditable
                $resultHtml = str_replace('contenteditable="true"', 'contenteditable="false"', $resultHtml);
                $resultHtml = str_replace("contenteditable='true'", "contenteditable='false'", $resultHtml);
                $resultHtml = str_replace('contenteditable = "true"', 'contenteditable="false"', $resultHtml);
                $resultHtml = str_replace("contenteditable ='true'", "contenteditable='false'", $resultHtml);
                $resultHtml = str_replace('contenteditable= "true"', 'contenteditable="false"', $resultHtml);

                //remove all black borders and replace with gray
                $resultHtml = str_replace(' black', ' gray', $resultHtml);
            }

            // Handle file uploads
            $attachments = [];
            $existingAttachments = $labRequest->attachments;
            if (is_string($existingAttachments)) {
                $existingAttachments = json_decode($existingAttachments, true) ?? [];
            } elseif (!is_array($existingAttachments)) {
                $existingAttachments = [];
            }

            // Handle attachment deletions
            if ($request->has('deleted_attachments')) {
                $deletedIndexes = json_decode($request->deleted_attachments, true) ?? [];
                foreach ($deletedIndexes as $index) {
                    if (isset($existingAttachments[$index])) {
                        // Delete physical file
                        $filePath = storage_path('app/public/' . $existingAttachments[$index]['path']);
                        if (file_exists($filePath)) {
                            @unlink($filePath);
                        }
                        unset($existingAttachments[$index]);
                    }
                }
                $existingAttachments = array_values($existingAttachments); // Re-index array
            }

            if ($request->hasFile('result_attachments')) {
                foreach ($request->file('result_attachments') as $file) {
                    $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $file->storeAs('public/lab_results', $fileName);
                    $attachments[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => 'lab_results/' . $fileName,
                        'size' => $file->getSize(),
                        'type' => $file->getClientOriginalExtension(),
                    ];
                }
            }

            // Merge existing and new attachments
            $allAttachments = array_merge($existingAttachments, $attachments);

            DB::beginTransaction();

            $entrySource = $request->input('entry_source', 'lab_workbench');
            $isLabWorkbench = in_array($entrySource, ['lab_workbench', 'lab']);
            $isClinicalWorkbench = in_array($entrySource, [
                'doctor_encounter', 'doctor', 'nursing', 'nursing_workbench', 'maternity', 'procedure', 'self_perform',
            ]);

            // Resolve staff specialization / cadre for Entered By
            $staffProfile = $user->staff_profile ?? $user->staff;
            $userCadre = $staffProfile?->specialization?->name
                ?: ($staffProfile?->cadre?->name
                ?: ($staffProfile?->job_title ?: 'Medical Laboratory Scientist'));
            $enteredByName = $request->input('entered_by_name') ?: userfullname($user->id);
            $enteredByDesignation = $request->input('entered_by_designation') ?: $userCadre;

            // Self-approval bypass check:
            // ONLY applies if performed by clinician in their own clinical workbench (doctor encounter, nursing, maternity, procedure)
            // or explicitly claimed as self-performed, NEVER when processed in the Lab Workbench.
            $canSelfApprove = false;
            if (!$isLabWorkbench && $isClinicalWorkbench && !$isEdit) {
                $isDoctor = $user->hasRole('DOCTOR') && (bool) appsettings('doctor_self_approve_lab_result');
                $isNurse = $user->hasRole('NURSE') && (bool) appsettings('nurse_self_approve_lab_result');

                if ($isDoctor || $isNurse) {
                    $isRequester = (int) $labRequest->doctor_id === (int) $user->id;
                    $hasClaimedIntent = (bool) $labRequest->self_perform_intent;
                    $isBiller = (int) $labRequest->billed_by === (int) $user->id;

                    if ($isRequester || $hasClaimedIntent || $isBiller) {
                        $canSelfApprove = true;
                    }
                }
            }

            if ($canSelfApprove) {
                // Clinician self-performed at point-of-care with role self-approval enabled:
                // Auto-approve directly to live columns (status = 4)
                $updateData = [
                    'result' => $resultHtml,
                    'result_data' => $resultData,
                    'attachments' => !empty($allAttachments) ? json_encode($allAttachments) : null,
                    'status' => 4, // Completed & Approved
                    'approved_by' => Auth::id(),
                    'approved_at' => now(),
                    'approved_by_name' => userfullname(Auth::id()),
                    'approved_by_designation' => $userCadre,
                    'entered_by_name' => $enteredByName,
                    'entered_by_designation' => $enteredByDesignation,
                    'result_date' => date('Y-m-d H:i:s'),
                    'result_by' => Auth::id(),
                    'self_perform_intent' => true,
                    'pending_result' => null,
                    'pending_result_data' => null,
                    'pending_attachments' => null,
                    'rejected_by' => null,
                    'rejected_at' => null,
                    'rejection_reason' => null,
                ];
            } elseif ($requiresApproval && !$isEdit) {
                // Save to pending columns — result not visible until approved in Lab Workbench
                $updateData = [
                    'pending_result' => $resultHtml,
                    'pending_result_data' => $resultData,
                    'pending_attachments' => !empty($allAttachments) ? json_encode($allAttachments) : null,
                    'status' => 5, // Pending Approval
                    'result_date' => date('Y-m-d H:i:s'),
                    'result_by' => Auth::id(),
                    'entered_by_name' => $enteredByName,
                    'entered_by_designation' => $enteredByDesignation,
                    // Clear any previous rejection
                    'rejected_by' => null,
                    'rejected_at' => null,
                    'rejection_reason' => null,
                ];
            } else {
                // Original behavior — save directly to live columns
                $updateData = [
                    'result' => $resultHtml,
                    'result_data' => $resultData,
                    'attachments' => !empty($allAttachments) ? json_encode($allAttachments) : null,
                    'status' => 4,
                    'entered_by_name' => $enteredByName,
                    'entered_by_designation' => $enteredByDesignation,
                ];

                // If approval workflow is disabled, record the typed approver
                if (!$requiresApproval) {
                    $updateData['approved_by_name'] = $request->input('approved_by_name');
                    $updateData['approved_by_designation'] = $request->input('approved_by_designation');
                }

                // Only update result_date and result_by if this is not an edit
                if (!$isEdit) {
                    $updateData['result_date'] = date('Y-m-d H:i:s');
                    $updateData['result_by'] = Auth::id();
                }

                // If re-submitting after rejection, also update pending → live and clear pending
                if ($labRequest->status == 6) {
                    $updateData['pending_result'] = null;
                    $updateData['pending_result_data'] = null;
                    $updateData['pending_attachments'] = null;
                    $updateData['rejected_by'] = null;
                    $updateData['rejected_at'] = null;
                    $updateData['rejection_reason'] = null;
                }
            }

            // Only classify for NHMIS if tracking is enabled and the service is mapped to an NHMIS indicator
            $nhmisTrackingEnabled = (bool) (appsettings('enable_nhmis_results_tracking') ?? true);
            $sId = $labRequest->service_id ?? ($labRequest->productOrServiceRequest?->service_id ?? null);
            $mapping = ($nhmisTrackingEnabled && $sId) ? \App\Models\NhmisServiceMapping::where('service_id', $sId)->first() : null;
            if ($nhmisTrackingEnabled && !$mapping && $labRequest->service_name) {
                $sName = $labRequest->service_name;
                $mapping = \App\Models\NhmisServiceMapping::whereHas('service', function ($q) use ($sName) {
                    $q->where('service_name', $sName);
                })->first();
            }

            if ($mapping) {
                if (!$request->filled('nhmis_outcome')) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'Selecting an NHMIS clinical outcome is required for this mapped service. Please select an outcome.',
                    ], 422);
                }

                $updateData['nhmis_outcome'] = $request->nhmis_outcome;
                $updateData['nhmis_outcome_raw'] = $request->get('nhmis_outcome_raw', $request->nhmis_outcome);
                $updateData['nhmis_classified_at'] = now();
            }

            $labRequest->update($updateData);

            // Log audit trail
            $action = $isEdit ? 'edit' : ($canSelfApprove ? 'result_self_approved' : 'result_entry');
            $description = $isEdit ? 'Result edited' : ($canSelfApprove ? 'Result self-performed and auto-approved' : 'Result entered');
            $this->logAudit($request->invest_res_entry_id, $action, $description);

            DB::commit();

            if (appsettings('goonline', 0) == 1 && (int)($updateData['status'] ?? $labRequest->status) === 4) {
                DispatchCoreHmsSyncJob::dispatchSafely(new \App\Services\CoreHms\Events\LabSyncEvent(
                    $labRequest->id,
                    $labRequest->patient_id,
                    $labRequest->service->name ?? ($labRequest->free_form_name ?? 'Investigation'),
                    $labRequest->service_id,
                    null,
                    $labRequest->nhmis_outcome,
                    $labRequest->nhmis_outcome_raw,
                    'cash',
                    0.00,
                    $labRequest->result_by,
                    $labRequest->approved_by,
                    'completed',
                    null,
                    now()->toDateTimeString()
                ));
            }

            $message = $isEdit
                ? "Results Updated Successfully"
                : ($canSelfApprove
                    ? "Result saved and auto-approved."
                    : ($requiresApproval
                        ? "Results saved — pending approval"
                        : "Results Saved Successfully"));

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->getMessage(),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => "An error occurred " . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Determine the status of a parameter value based on reference range
     */
    private function determineParameterStatus($param, $value)
    {
        if (!isset($param['reference_range'])) {
            return 'N/A';
        }

        $refRange = $param['reference_range'];
        $type = $param['type'];

        if ($type === 'integer' || $type === 'float') {
            if (isset($refRange['min']) && isset($refRange['max'])) {
                $numValue = floatval($value);
                if ($numValue < $refRange['min']) {
                    return 'Low';
                } elseif ($numValue > $refRange['max']) {
                    return 'High';
                } else {
                    return 'Normal';
                }
            }
        } elseif ($type === 'boolean') {
            if (isset($refRange['reference_value'])) {
                $boolValue = $value === true || $value === 'true';
                $refValue = $refRange['reference_value'] === true;

                return $boolValue === $refValue ? 'Normal' : 'Abnormal';
            }
        } elseif ($type === 'enum') {
            if (isset($refRange['reference_value'])) {
                return $value === $refRange['reference_value'] ? 'Normal' : 'Abnormal';
            }
        }

        return 'N/A';
    }

    /**
     * Format a value for display
     */
    private function formatValue($type, $value)
    {
        if ($value === null || $value === '') {
            return 'N/A';
        }

        if ($type === 'boolean') {
            return $value === true || $value === 'true' ? 'Yes/Positive' : 'No/Negative';
        }

        if ($type === 'float') {
            return number_format(floatval($value), 2);
        }

        return $value;
    }

    /**
     * Format reference range for display
     */
    private function formatReferenceRange($param)
    {
        if (!isset($param['reference_range'])) {
            return 'N/A';
        }

        $refRange = $param['reference_range'];
        $type = $param['type'];

        if ($type === 'integer' || $type === 'float') {
            if (isset($refRange['min']) && isset($refRange['max'])) {
                return $refRange['min'] . ' - ' . $refRange['max'];
            }
        } elseif ($type === 'boolean') {
            if (isset($refRange['reference_value'])) {
                return $refRange['reference_value'] ? 'Yes/Positive' : 'No/Negative';
            }
        } elseif ($type === 'enum') {
            if (isset($refRange['reference_value'])) {
                return $refRange['reference_value'];
            }
        } elseif (isset($refRange['text'])) {
            return $refRange['text'];
        }

        return 'N/A';
    }

    /**
     * Format status badge
     */
    private function formatStatus($status)
    {
        $badges = [
            'Normal' => '<span class="badge badge-success">Normal</span>',
            'High' => '<span class="badge badge-danger">High</span>',
            'Low' => '<span class="badge badge-warning">Low</span>',
            'Abnormal' => '<span class="badge badge-warning">Abnormal</span>',
            'N/A' => '<span class="badge badge-secondary">N/A</span>',
        ];

        return $badges[$status] ?? $status;
    }

    /**
     * Soft delete a lab request with reason
     */
    public function deleteRequest(Request $request, $id)
    {
        try {
            $request->validate([
                'reason' => 'required|string|min:10',
            ]);

            $labRequest = LabServiceRequest::findOrFail($id);

            // Check if user has permission to delete
            if (Auth::id() != $labRequest->doctor_id && !Auth::user()->hasAnyRole(['SUPERADMIN', 'ADMIN'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have permission to delete this request.',
                ], 403);
            }

            // Check if request can be deleted (no billing, no results)
            if ($labRequest->billed_by || $labRequest->result) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete a billed request or one with results.',
                ], 400);
            }

            $labRequest->deleted_by = Auth::id();
            $labRequest->deletion_reason = $request->reason;
            $labRequest->save();
            $labRequest->delete();

            // Log audit
            $this->logAudit($id, 'delete', 'Lab request deleted', null, [
                'reason' => $request->reason,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Lab request deleted successfully.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Restore a deleted lab request
     */
    public function restoreRequest($id)
    {
        try {
            $labRequest = LabServiceRequest::withTrashed()->findOrFail($id);

            if (!$labRequest->trashed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This request is not deleted.',
                ], 400);
            }

            $labRequest->restore();
            $labRequest->deleted_by = null;
            $labRequest->deletion_reason = null;
            $labRequest->save();

            // Log audit
            $this->logAudit($id, 'restore', 'Lab request restored from trash');

            return response()->json([
                'success' => true,
                'message' => 'Lab request restored successfully.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error restoring request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Dismiss a lab request with reason
     */
    /**
     * Close a free-form request by recording that no EMR result was captured.
     */
    public function dismissFreeForm(Request $request, $id)
    {
        $labRequest = LabServiceRequest::findOrFail($id);

        if (!$labRequest->is_free_form) {
            return response()->json([
                'success' => false,
                'message' => 'Only free-form requests can be closed this way.',
            ], 422);
        }

        if ((int) $labRequest->status === 4) {
            return response()->json([
                'success' => false,
                'message' => 'This request already has a recorded result.',
            ], 422);
        }

        $note = 'This was requested but no results were recorded on EMR.';

        $labRequest->update([
            'result' => '<p>' . $note . '</p>',
            'status' => 4,
            'result_date' => now(),
            'result_by' => Auth::id(),
        ]);

        $this->logAudit($id, 'result_entry', $note);

        return response()->json([
            'success' => true,
            'message' => 'Free-form request closed with no EMR result.',
        ]);
    }

    public function dismissRequest(Request $request, $id)
    {
        try {
            $request->validate([
                'reason' => 'required|string|min:10',
            ]);

            $labRequest = LabServiceRequest::findOrFail($id);

            $labRequest->dismissed_at = now();
            $labRequest->dismissed_by = Auth::id();
            $labRequest->dismiss_reason = $request->reason;
            $labRequest->status = 0; // Set to dismissed status
            $labRequest->save();

            // Log audit
            $this->logAudit($id, 'dismiss', 'Lab request dismissed', null, [
                'reason' => $request->reason,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Lab request dismissed successfully.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error dismissing request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Restore a dismissed lab request
     */
    public function undismissRequest($id)
    {
        try {
            $labRequest = LabServiceRequest::findOrFail($id);

            if (!$labRequest->dismissed_at) {
                return response()->json([
                    'success' => false,
                    'message' => 'This request is not dismissed.',
                ], 400);
            }

            // Restore to appropriate status based on progress
            $newStatus = 1; // Default to billing
            if ($labRequest->billed_by) {
                $newStatus = 2; // Sample collection
            }
            if ($labRequest->sample_taken_by) {
                $newStatus = 3; // Result entry
            }

            $labRequest->dismissed_at = null;
            $labRequest->dismissed_by = null;
            $labRequest->dismiss_reason = null;
            $labRequest->status = $newStatus;
            $labRequest->save();

            // Log audit
            $this->logAudit($id, 'undismiss', 'Lab request restored from dismissed');

            return response()->json([
                'success' => true,
                'message' => 'Lab request restored successfully.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error restoring request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get deleted requests
     */
    public function getDeletedRequests(Request $request, $patientId = null)
    {
        try {
            $query = LabServiceRequest::onlyTrashed()
                ->with(['service', 'doctor', 'patient.user']);

            return $this->trashList($request, $query, $patientId, 'deleted_at', 'deleted_by');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading deleted requests: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get dismissed requests (including any dismissed in bulk before the dismissal was recorded: status 0).
     */
    public function getDismissedRequests(Request $request, $patientId = null)
    {
        try {
            $query = LabServiceRequest::where(function ($q) {
                $q->whereNotNull('dismissed_at')->orWhere('status', 0);
            })->with(['service', 'doctor', 'patient.user']);

            return $this->trashList($request, $query, $patientId, 'dismissed_at', 'dismissed_by');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading dismissed requests: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * The Dismissed / Deleted lists. Without `per_page` it is the whole list (the web panel); with `per_page`
     * it is one page, searchable by patient or service (the staff app).
     */
    private function trashList(Request $request, $query, $patientId, string $orderColumn, string $byColumn)
    {
        if ($patientId) {
            $query->where('patient_id', $patientId);
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->where('free_form_name', 'like', "%{$term}%")
                    ->orWhereHas('service', fn ($s) => $s->where('service_name', 'like', "%{$term}%"))
                    ->orWhereHas('patient.user', fn ($u) => $u->where('surname', 'like', "%{$term}%")->orWhere('firstname', 'like', "%{$term}%"))
                    ->orWhereHas('patient', fn ($p) => $p->where('file_no', 'like', "%{$term}%"));
            });
        }
        $query->orderByRaw("COALESCE({$orderColumn}, updated_at) DESC");

        $names = fn ($rows) => \App\Models\User::whereIn('id', $rows->pluck($byColumn)->filter()->unique())
            ->get(['id', 'surname', 'firstname', 'othername'])
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->surname . ' ' . $u->firstname . ($u->othername ? ' ' . $u->othername : ''))]);
        $decorate = function ($rows) use ($names, $byColumn) {
            $by = $names($rows);

            return $rows->map(function ($r) use ($by, $byColumn) {
                $a = $r->toArray();
                $a['by_name'] = $by[$r->{$byColumn}] ?? null;
                $a['service_name'] = $r->is_free_form ? $r->free_form_name : ($r->service->service_name ?? null);
                $a['patient_name'] = $r->patient && $r->patient->user
                    ? trim($r->patient->user->surname . ' ' . $r->patient->user->firstname . ($r->patient->user->othername ? ' ' . $r->patient->user->othername : ''))
                    : null;
                $a['file_no'] = $r->patient->file_no ?? null;
                $a['requested_by'] = $r->doctor ? trim($r->doctor->surname . ' ' . $r->doctor->firstname) : null;

                return $a;
            })->values();
        };

        if ($request->has('per_page')) {
            $per = max(1, min(100, (int) $request->query('per_page', 20)));
            $page = $query->paginate($per, ['*'], 'page', max(1, (int) $request->query('page', 1)));

            return response()->json([
                'data' => $decorate(collect($page->items())),
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $per,
            ]);
        }

        return response()->json($decorate($query->get()));
    }

    /**
     * Get audit logs for a request or patient
     */
    public function getAuditLogs(Request $request)
    {
        try {
            $query = \App\Models\LabWorkbenchAuditLog::with(['user', 'labServiceRequest.service']);

            if ($request->has('lab_service_request_id')) {
                $query->where('lab_service_request_id', $request->lab_service_request_id);
            }

            if ($request->has('patient_id')) {
                $query->whereHas('labServiceRequest', function ($q) use ($request) {
                    $q->where('patient_id', $request->patient_id);
                });
            }

            if ($request->has('action')) {
                $query->where('action', $request->action);
            }

            if ($request->has('from_date')) {
                $query->whereDate('created_at', '>=', $request->from_date);
            }

            if ($request->has('to_date')) {
                $query->whereDate('created_at', '<=', $request->to_date);
            }

            $logs = $query->orderBy('created_at', 'desc')->paginate(50);

            return response()->json($logs);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading audit logs: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Log audit trail
     */
    private function logAudit($labServiceRequestId, $action, $description = null, $oldValues = null, $newValues = null)
    {
        try {
            \App\Models\LabWorkbenchAuditLog::create([
                'lab_service_request_id' => $labServiceRequestId,
                'user_id' => Auth::id(),
                'action' => $action,
                'description' => $description,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        } catch (\Exception $e) {
            Log::error('Audit log error: ' . $e->getMessage());
        }
    }

    /**
     * Store a new lab request from workbench
     */
    public function storeLabRequest(Request $request)
    {
        try {
            $request->validate([
                'patient_id' => 'required|exists:patients,id',
                'service_ids' => 'required|array',
                'service_ids.*' => 'required|string',
                'clinical_notes' => 'nullable|string',
            ]);

            // Validate regular services exist
            $regularServiceIds = array_filter($request->service_ids, function ($id) {
                return strpos($id, 'FF_') !== 0;
            });

            if (count($regularServiceIds) > 0) {
                $existingCount = \App\Models\Service::whereIn('id', $regularServiceIds)->count();
                if ($existingCount !== count($regularServiceIds)) {
                    return response()->json(['success' => false, 'message' => 'One or more selected services are invalid.'], 422);
                }
            }

            DB::beginTransaction();

            $createdRequests = [];
            foreach ($request->service_ids as $index => $serviceId) {
                $labRequest = new LabServiceRequest();

                if (strpos($serviceId, 'FF_') === 0) {
                    $labRequest->service_id = null;
                    $labRequest->is_free_form = true;
                    $labRequest->free_form_name = str_replace(' [Free-form]', '', substr($serviceId, 3));
                } else {
                    $labRequest->service_id = $serviceId;
                }

                $labRequest->patient_id = $request->patient_id;
                $labRequest->doctor_id = Auth::id();
                $labRequest->note = $request->clinical_notes[$index] ?? $request->clinical_notes ?? '';
                $labRequest->status = 1; // Billing status
                $labRequest->save();

                $createdRequests[] = $labRequest->id;

                // Log audit
                $this->logAudit($labRequest->id, 'create', 'Lab request created from workbench');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($createdRequests) . ' lab request(s) created successfully',
                'request_ids' => $createdRequests,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error creating lab request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get lab reports with filters for DataTable
     */
    public function getLabReports(Request $request)
    {
        try {
            $query = LabServiceRequest::with([
                'service',
                'patient.user',
                'patient.hmo.scheme',
                'doctor',
                'biller',
                'resultBy',
            ]);

            // Apply filters
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('service_id')) {
                $query->where('service_id', $request->service_id);
            }

            if ($request->filled('doctor_id')) {
                $query->where('doctor_id', $request->doctor_id);
            }

            if ($request->filled('hmo_id')) {
                $query->whereHas('patient', function ($q) use ($request) {
                    $q->where('hmo_id', $request->hmo_id);
                });
            }

            if ($request->filled('patient_search')) {
                $search = $request->patient_search;
                $cleanSearch = str_replace(' ', '', $search);
                $query->where(function ($q) use ($search, $cleanSearch) {
                    $q->where('lab_number', 'like', "%{$search}%")
                        ->orWhereRaw("REPLACE(lab_number, ' ', '') LIKE ?", ["%{$cleanSearch}%"])
                        ->orWhereHas('patient', function ($pq) use ($search) {
                            $pq->where('file_no', 'like', "%{$search}%")
                                ->orWhereHas('user', function ($uq) use ($search) {
                                    $uq->where('surname', 'like', "%{$search}%")
                                        ->orWhere('firstname', 'like', "%{$search}%");
                                });
                        });
                });
            }

            return Datatables::of($query)
                ->addIndexColumn()
                ->editColumn('created_at', function ($row) {
                    return $this->formatDateTime($row->created_at);
                })
                ->addColumn('lab_number', function ($row) {
                    return $row->lab_number
                        ? '<span class="badge bg-info text-white font-monospace">' . htmlspecialchars($row->lab_number) . '</span>'
                        : '<span class="text-muted">—</span>';
                })
                ->addColumn('file_no', function ($row) {
                    return $row->patient->file_no ?? 'N/A';
                })
                ->addColumn('patient_name', function ($row) {
                    return $row->patient && $row->patient->user
                        ? $row->patient->user->surname . ' ' . $row->patient->user->firstname
                        : 'N/A';
                })
                ->addColumn('service_name', function ($row) {
                    $html = htmlspecialchars($row->service_name ?? '');
                    if ($row->treatment_plan_id && $row->treatmentPlan && $row->treatmentPlan->isAccessibleBy(Auth::user(), 'lab')) {
                        $html .= "<br><a href='#' class='tp-view-link badge mt-1' style='background-color: #e0f2f1; color: #00796b; border: 1px solid #00897b; text-decoration: none;' data-plan-id='{$row->treatment_plan_id}' onclick='ClinicalOrdersKit.viewTreatmentPlan({$row->treatment_plan_id}); return false;'><i class='fa fa-clipboard-list'></i> " . htmlspecialchars($row->treatment_plan_name) . "</a>";
                    }

                    return $html;
                })
                ->addColumn('doctor_name', function ($row) {
                    return $row->doctor ? $row->doctor->surname . ' ' . $row->doctor->firstname : 'N/A';
                })
                ->addColumn('hmo_name', function ($row) {
                    return $row->patient && $row->patient->hmo ? $row->patient->hmo->name : 'N/A';
                })
                ->addColumn('status_badge', function ($row) {
                    $badges = [
                        1 => '<span class="badge badge-warning">Awaiting Billing</span>',
                        2 => '<span class="badge badge-info">Awaiting Sample</span>',
                        3 => '<span class="badge badge-primary">Awaiting Results</span>',
                        4 => '<span class="badge badge-success">Completed</span>',
                        5 => '<span class="badge" style="background-color: #6f42c1; color: #fff;">Pending Approval</span>',
                        6 => '<span class="badge badge-danger"><i class="mdi mdi-close-circle"></i> Rejected</span>',
                    ];

                    return $badges[$row->status] ?? '<span class="badge badge-secondary">Unknown</span>';
                })
                ->addColumn('tat', function ($row) {
                    if ($row->status == 4 && $row->result_date) {
                        $created = Carbon::parse($row->created_at);
                        $completed = Carbon::parse($row->result_date);
                        $hours = $created->diffInHours($completed);

                        return $hours . 'h';
                    }

                    return 'N/A';
                })
                ->addColumn('actions', function ($row) {
                    return '<button class="btn btn-sm btn-info view-request-details" data-id="' . $row->id . '">
                        <i class="mdi mdi-eye"></i>
                    </button>';
                })
                ->rawColumns(['status_badge', 'actions', 'service_name', 'lab_number'])
                ->make(true);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'An error occurred while fetching reports.',
                'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error',
            ], 500);
        }
    }

    /**
     * Get doctors who have made lab requests
     */
    public function getRequestingDoctors()
    {
        try {
            $doctors = LabServiceRequest::with('doctor')
                ->select('doctor_id')
                ->distinct()
                ->whereNotNull('doctor_id')
                ->get()
                ->pluck('doctor')
                ->filter()
                ->map(function ($doctor) {
                    return [
                        'id' => $doctor->id,
                        'name' => $doctor->surname . ' ' . $doctor->firstname,
                    ];
                })
                ->sortBy('name')
                ->values();

            return response()->json($doctors);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to load doctors',
                'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error',
            ], 500);
        }
    }

    /**
     * Get HMOs grouped by scheme for filter dropdown
     */
    public function getHmosForFilter()
    {
        try {
            $hmos = \App\Models\Hmo::with('scheme')
                ->where('status', 1)
                ->orderBy('name')
                ->get()
                ->groupBy(function ($hmo) {
                    return $hmo->scheme ? $hmo->scheme->name : 'Uncategorized';
                })
                ->map(function ($group) {
                    return $group->map(function ($hmo) {
                        return [
                            'id' => $hmo->id,
                            'name' => $hmo->name,
                        ];
                    })->values();
                });

            return response()->json($hmos);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to load HMOs',
                'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error',
            ], 500);
        }
    }

    /**
     * Get lab services for filter dropdown
     */
    public function getLabServicesForFilter(Request $request)
    {
        try {
            // Get investigation/lab service category ID from app settings
            $labCategoryId = appsettings('investigation_category_id', 2);

            $query = \App\Models\Service::orderBy('service_name');

            // Filter by lab/investigation category or department
            if ($request->filled('department_id')) {
                $deptId = $request->department_id;
                $query->where(function ($sub) use ($deptId) {
                    $sub->where('department_id', $deptId)
                        ->orWhereHas('category', fn ($c) => $c->where('department_id', $deptId));
                });
            } elseif ($labCategoryId) {
                $query->where(function ($sub) use ($labCategoryId) {
                    $sub->where('category_id', $labCategoryId)
                        ->orWhereHas('category', fn ($c) => $c->where('id', $labCategoryId)->orWhere('category_name', 'like', '%lab%'))
                        ->orWhereHas('department', fn ($d) => $d->where('name', 'like', '%laborat%')->orWhere('name', 'like', '%haematolog%')->orWhere('name', 'like', '%patholog%'));
                });
            }

            $services = $query->get()
                ->map(function ($service) {
                    return [
                        'id' => $service->id,
                        'name' => $service->service_name,
                    ];
                });

            return response()->json($services);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to load services',
                'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error',
            ], 500);
        }
    }

    /**
     * Get lab statistics for reports dashboard
     */
    public function getLabStatistics(Request $request)
    {
        try {
            // Apply same date/filter logic as reports
            $query = LabServiceRequest::query();

            if ($request->has('date_from') && $request->date_from) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }

            if ($request->has('date_to') && $request->date_to) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Apply other filters if present
            if ($request->has('status') && $request->status) {
                $query->where('status', $request->status);
            }
            if ($request->has('service_id') && $request->service_id) {
                $query->where('service_id', $request->service_id);
            }
            if ($request->has('doctor_id') && $request->doctor_id) {
                $query->where('doctor_id', $request->doctor_id);
            }

            // Status counts (global, ignoring status filter for the pie chart usually, but here we filter everything based on user selection?
            // Usually charts show decomposition of the current selection. If I select status=Pending, the chart is boring (100% Pending).
            // But let's keep consistency: The base query applies to summary numbers.
            // For charts, we might want to relax the status filter if we want to show distribution,
            // but for "Revenue" and "Total" matching the filter is correct.

            $totalRequests = (clone $query)->count();
            $completed = (clone $query)->where('status', 4)->count();
            $pending = (clone $query)->whereIn('status', [1, 2, 3])->count();

            // Average TAT
            $avgTAT = (clone $query)->where('status', 4)
                ->whereNotNull('result_date')
                ->whereNotNull('created_at')
                ->get()
                ->map(function ($req) {
                    $created = \Carbon\Carbon::parse($req->created_at);
                    $completed = \Carbon\Carbon::parse($req->result_date);

                    return $created->diffInHours($completed);
                })
                ->average();

            // Revenue calculation disabled
            $estimatedRevenue = 0;
            // Let's look at `topServices` logic again.

            // Requests by status (Format for JS: [{status: 1, count: 10}, ...])
            $byStatus = (clone $query)
                ->select('status', DB::raw('count(*) as count'))
                ->groupBy('status')
                ->get()
                ->map(function ($item) {
                    return [
                        'status' => $item->status,
                        'count' => $item->count,
                    ];
                });

            // Monthly trends (last 6 months)
            $monthlyTrends = [];
            for ($i = 5; $i >= 0; $i--) {
                $month = Carbon::now()->subMonths($i);
                // Filters should apply here too?
                // Usually trends ignore the date filter (fixed range) or respect if wider.
                // Let's just use the basic query without date filters for the trend or it will be empty if date range is small.
                // But we must apply other filters (doctor, service).

                $trendQuery = LabServiceRequest::query();
                if ($request->has('doctor_id') && $request->doctor_id) {
                    $trendQuery->where('doctor_id', $request->doctor_id);
                }
                // ... apply other non-date filters ...

                $count = $trendQuery->whereYear('created_at', $month->year)
                    ->whereMonth('created_at', $month->month)
                    ->count();

                $monthlyTrends[] = [
                    'month' => $month->format('M Y'),
                    'count' => $count,
                ];
            }

            // Top services
            $topServices = LabServiceRequest::with('service')
                ->select('service_id', DB::raw('count(*) as total'))
                ->groupBy('service_id')
                ->orderBy('total', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($item) {
                    return [
                        'name' => $item->service_name, // JS expects 'name'
                        'count' => $item->total,
                        'revenue' => 0, // Placeholder
                    ];
                });

            // Top doctors
            $topDoctors = LabServiceRequest::with('doctor')
                ->select('doctor_id', DB::raw('count(*) as total'))
                ->whereNotNull('doctor_id')
                ->groupBy('doctor_id')
                ->orderBy('total', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($item) {
                    return [
                        'doctor' => $item->doctor, // Pass full object for JS ({firstname, surname})
                        'count' => $item->total,
                        'revenue' => 0, // Placeholder
                    ];
                });

            return response()->json([
                'summary' => [
                    'total_requests' => $totalRequests,
                    'completed_requests' => $completed,
                    'pending_requests' => $pending,
                    'estimated_revenue' => 0,
                    'avg_tat' => $avgTAT ? round($avgTAT) : 0,
                ],
                'by_status' => $byStatus,
                'monthly_trends' => $monthlyTrends,
                'top_services' => $topServices,
                'top_doctors' => $topDoctors,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'An error occurred while fetching statistics.',
                'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error',
            ], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  RESULT APPROVAL WORKFLOW
    // ═══════════════════════════════════════════════════════════

    /**
     * Check if the authenticated user is a unit head or dept head.
     */
    private function authorizeApprover()
    {
        $user = Auth::user();
        $isSuper = $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin']);
        $staff = $user->staff_profile;

        if (!$isSuper && (!$staff || (!$staff->is_unit_head && !$staff->is_dept_head))) {
            abort(403, 'Only Unit Heads and Department Heads can approve results.');
        }
    }

    /**
     * Get the approval queue (status 5 = pending, status 6 = rejected).
     */
    public function getApprovalQueue(Request $request)
    {
        $this->authorizeApprover();

        try {
            $query = LabServiceRequest::with(['service', 'patient', 'patient.user', 'encounter', 'resultBy', 'rejector'])
                ->whereIn('status', [5, 6])
                ->orderBy('result_date', 'asc');

            // Optional filter by status
            if ($request->has('filter_status') && in_array($request->filter_status, [5, 6])) {
                $query->where('status', $request->filter_status);
            }

            $items = $query->get()->map(function ($item) {
                return [
                    'id' => $item->id,
                    'service_name' => $item->service_name,
                    'patient_name' => $item->patient && $item->patient->user
                        ? $item->patient->user->surname . ' ' . $item->patient->user->firstname
                        : 'N/A',
                    'patient_id' => $item->patient_id,
                    'lab_number' => $item->lab_number,
                    'entered_by' => $item->result_by ? userfullname($item->result_by) : 'N/A',
                    'result_date' => $item->result_date ? date('d M Y H:i', strtotime($item->result_date)) : null,
                    'status' => $item->status,
                    'status_label' => $item->status == 5 ? 'Pending Approval' : 'Rejected',
                    'rejection_reason' => $item->rejection_reason,
                    'rejected_by_name' => $item->rejector ? ($item->rejector->surname . ' ' . $item->rejector->firstname) : null,
                    'rejected_at' => $item->rejected_at ? date('d M Y H:i', strtotime($item->rejected_at)) : null,
                ];
            });

            // Counts
            $pendingCount = $items->where('status', 5)->count();
            $rejectedCount = $items->where('status', 6)->count();

            return response()->json([
                'success' => true,
                'data' => $items->values(),
                'pending_count' => $pendingCount,
                'rejected_count' => $rejectedCount,
                'total_count' => $items->count(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Get count of pending approval items (for badge polling).
     */
    public function getApprovalCount()
    {
        try {
            $user = Auth::user();
            $isSuper = $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin']);
            $staff = $user->staff_profile;
            if (!$isSuper && (!$staff || (!$staff->is_unit_head && !$staff->is_dept_head))) {
                return response()->json(['count' => 0]);
            }

            $count = LabServiceRequest::where('status', 5)->count();

            return response()->json(['count' => $count]);
        } catch (\Exception $e) {
            return response()->json(['count' => 0]);
        }
    }

    /**
     * Get a single pending result for review.
     */
    public function getApprovalDetail($id)
    {
        $this->authorizeApprover();

        try {
            $item = LabServiceRequest::with(['service', 'patient', 'patient.user', 'encounter', 'resultBy', 'rejector'])
                ->findOrFail($id);

            if (!in_array($item->status, [5, 6])) {
                return response()->json(['success' => false, 'message' => 'This result is not pending approval.'], 422);
            }

            $approver = Auth::user();
            $approverStaff = $approver->staff_profile ?? $approver->staff;
            $approverCadre = $approverStaff?->specialization?->name
                ?: ($approverStaff?->cadre?->name
                ?: ($approverStaff?->job_title ?: 'Pathologist / Head of Laboratory'));

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $item->id,
                    'service_name' => $item->service_name,
                    'patient_name' => $item->patient && $item->patient->user
                        ? userfullname($item->patient->user->id)
                        : 'N/A',
                    'patient_id' => $item->patient_id,
                    'lab_number' => $item->lab_number,
                    'encounter_id' => $item->encounter_id,
                    'result_html' => $item->pending_result,
                    'result_data' => $item->pending_result_data,
                    'attachments' => $item->pending_attachments,
                    'entered_by' => $item->entered_by_name ?: ($item->result_by ? userfullname($item->result_by) : 'N/A'),
                    'entered_by_designation' => $item->entered_by_designation,
                    'approved_by_name' => $item->approved_by_name ?: userfullname(Auth::id()),
                    'approved_by_designation' => $item->approved_by_designation ?: $approverCadre,
                    'result_date' => $item->result_date ? date('d M Y H:i', strtotime($item->result_date)) : null,
                    'status' => $item->status,
                    'rejection_reason' => $item->rejection_reason,
                    'rejected_by_name' => $item->rejector ? userfullname($item->rejector->id) : null,
                    'rejected_at' => $item->rejected_at ? date('d M Y H:i', strtotime($item->rejected_at)) : null,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Approve a pending result — moves pending → live columns, status → 4.
     */
    public function approveResult($id)
    {
        $this->authorizeApprover();

        try {
            $labRequest = LabServiceRequest::findOrFail($id);

            if ($labRequest->status != 5) {
                return response()->json(['success' => false, 'message' => 'This result is not pending approval.'], 422);
            }

            DB::beginTransaction();

            $approver = Auth::user();
            $approverStaff = $approver->staff_profile ?? $approver->staff;
            $approverCadre = $approverStaff?->specialization?->name
                ?: ($approverStaff?->cadre?->name
                ?: ($approverStaff?->job_title ?: 'Pathologist / Head of Laboratory'));

            $approvedByName = request('approved_by_name') ?: ($labRequest->approved_by_name ?: userfullname(Auth::id()));
            $approvedByDesignation = request('approved_by_designation') ?: ($labRequest->approved_by_designation ?: $approverCadre);

            $labRequest->update([
                // Move pending → live
                'result' => $labRequest->pending_result,
                'result_data' => $labRequest->pending_result_data,
                'attachments' => $labRequest->pending_attachments,
                // Clear pending
                'pending_result' => null,
                'pending_result_data' => null,
                'pending_attachments' => null,
                // Approval metadata
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'approved_by_name' => $approvedByName,
                'approved_by_designation' => $approvedByDesignation,
                'status' => 4, // Completed
            ]);

            $this->logAudit($id, 'result_approved', 'Result approved by ' . Auth::user()->surname . ' ' . Auth::user()->firstname);

            DB::commit();

            if (appsettings('goonline', 0) == 1) {
                DispatchCoreHmsSyncJob::dispatchSafely(new \App\Services\CoreHms\Events\LabSyncEvent(
                    $labRequest->id,
                    $labRequest->patient_id,
                    $labRequest->service->name ?? ($labRequest->free_form_name ?? 'Investigation'),
                    $labRequest->service_id,
                    null,
                    $labRequest->nhmis_outcome,
                    $labRequest->nhmis_outcome_raw,
                    'cash',
                    0.00,
                    $labRequest->result_by,
                    $labRequest->approved_by,
                    'completed',
                    null,
                    now()->toDateTimeString()
                ));
            }

            return response()->json(['success' => true, 'message' => 'Result approved successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Self-approve a pending lab result (for the requesting clinician).
     * Bypasses the unit/dept head restriction but verifies the caller is the original requester
     * and has the self-approve setting enabled for their role.
     */
    public function selfApproveResult($id)
    {
        try {
            $labRequest = LabServiceRequest::findOrFail($id);

            $user = Auth::user();
            $isRequester = (int) $user->id === (int) $labRequest->doctor_id;
            $hasClaimedIntent = (bool) $labRequest->self_perform_intent;
            $isBiller = (int) $user->id === (int) $labRequest->billed_by;

            if (!$isRequester && !$hasClaimedIntent && !$isBiller) {
                return response()->json(['success' => false, 'message' => 'You can only self-approve requests you requested or self-performed.'], 403);
            }

            $canSelfApprove = false;
            if ($user->hasRole('DOCTOR') && appsettings('doctor_self_approve_lab_result')) {
                $canSelfApprove = true;
            }
            if ($user->hasRole('NURSE') && appsettings('nurse_self_approve_lab_result')) {
                $canSelfApprove = true;
            }

            if (!$canSelfApprove) {
                return response()->json(['success' => false, 'message' => 'Self-approval is not enabled for your role.'], 403);
            }

            if ($labRequest->status == 4) {
                return response()->json(['success' => true, 'message' => 'Result is already approved.']);
            }

            if ($labRequest->status != 5) {
                return response()->json(['success' => false, 'message' => 'Result is not pending approval.'], 422);
            }

            DB::beginTransaction();

            $labRequest->update([
                'result' => $labRequest->pending_result,
                'result_data' => $labRequest->pending_result_data,
                'attachments' => $labRequest->pending_attachments,
                'pending_result' => null,
                'pending_result_data' => null,
                'pending_attachments' => null,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'self_perform_intent' => true,
                'status' => 4,
            ]);

            $this->logAudit($id, 'result_self_approved', 'Result self-approved by ' . Auth::user()->surname . ' ' . Auth::user()->firstname);

            DB::commit();

            if (appsettings('goonline', 0) == 1) {
                DispatchCoreHmsSyncJob::dispatchSafely(new \App\Services\CoreHms\Events\LabSyncEvent(
                    $labRequest->id,
                    $labRequest->patient_id,
                    $labRequest->service->name ?? ($labRequest->free_form_name ?? 'Investigation'),
                    $labRequest->service_id,
                    null,
                    $labRequest->nhmis_outcome,
                    $labRequest->nhmis_outcome_raw,
                    'cash',
                    0.00,
                    $labRequest->result_by,
                    $labRequest->approved_by,
                    'completed',
                    null,
                    now()->toDateTimeString()
                ));
            }

            return response()->json(['success' => true, 'message' => 'Result approved successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Reject a pending result — status → 6, record reason.
     */
    public function rejectResult(Request $request, $id)
    {
        $this->authorizeApprover();

        try {
            $request->validate(['rejection_reason' => 'required|string|max:500']);

            $labRequest = LabServiceRequest::findOrFail($id);

            if ($labRequest->status != 5) {
                return response()->json(['success' => false, 'message' => 'This result is not pending approval.'], 422);
            }

            DB::beginTransaction();

            $labRequest->update([
                'status' => 6, // Rejected
                'rejected_by' => Auth::id(),
                'rejected_at' => now(),
                'rejection_reason' => $request->rejection_reason,
            ]);

            $this->logAudit($id, 'result_rejected', 'Result rejected: ' . $request->rejection_reason);

            DB::commit();

            return response()->json(['success' => true, 'message' => 'Result rejected. The technician will be notified.']);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Reverse a previously approved result — moves live → pending, status → 5.
     * Only the person who approved can reverse it.
     */
    public function reverseApproval($id)
    {
        $this->authorizeApprover();

        try {
            $labRequest = LabServiceRequest::findOrFail($id);

            if ($labRequest->status != 4 || !$labRequest->approved_by) {
                return response()->json(['success' => false, 'message' => 'This result has not been approved or is not eligible for reversal.'], 422);
            }

            // Only the person who approved can reverse
            if ($labRequest->approved_by != Auth::id()) {
                return response()->json(['success' => false, 'message' => 'Only the person who approved this result can reverse the approval.'], 403);
            }

            DB::beginTransaction();

            $labRequest->update([
                // Move live → pending
                'pending_result' => $labRequest->result,
                'pending_result_data' => $labRequest->result_data,
                'pending_attachments' => $labRequest->attachments,
                // Clear live result
                'result' => null,
                'result_data' => null,
                'attachments' => null,
                // Clear approval metadata
                'approved_by' => null,
                'approved_at' => null,
                // Set back to pending approval
                'status' => 5,
            ]);

            $this->logAudit($id, 'approval_reversed', 'Approval reversed by ' . Auth::user()->surname . ' ' . Auth::user()->firstname);

            DB::commit();

            return response()->json(['success' => true, 'message' => 'Approval has been reversed. The result is now pending approval again.']);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Get the next sequential lab number.
     * Uses intelligent pattern recognition, finds true maximum sequence across active formats,
     * and guarantees collision avoidance across the entire database.
     * Also checks if the selected patient already has an active lab number today to offer reuse.
     */
    public function getNextLabNumber(Request $request)
    {
        $patientId = $request->input('patient_id');
        $patientExistingLabNo = null;

        if ($patientId) {
            // Check if this patient already has a lab number assigned today
            $todayPatientLab = LabServiceRequest::where('patient_id', $patientId)
                ->whereNotNull('lab_number')
                ->where('lab_number', '!=', '')
                ->where(function ($q) {
                    $q->whereDate('sample_date', Carbon::today())
                      ->orWhereDate('created_at', Carbon::today());
                })
                ->orderBy('id', 'desc')
                ->first();

            if ($todayPatientLab) {
                $patientExistingLabNo = $todayPatientLab->lab_number;
            }
        }

        // Fetch recent requests with lab numbers ordered by recent activity (sample_date or created_at)
        $recentRequests = LabServiceRequest::whereNotNull('lab_number')
            ->where('lab_number', '!=', '')
            ->orderByRaw('COALESCE(sample_date, updated_at, created_at) DESC')
            ->limit(100)
            ->get(['id', 'lab_number', 'sample_date', 'created_at']);

        $recentLabNumbers = $recentRequests->pluck('lab_number')->unique()->values()->take(5)->toArray();

        if ($recentRequests->isEmpty()) {
            $year = date('y');
            $defaultNo = "LAB{$year} - 0001";

            return response()->json([
                'lab_number' => $defaultNo,
                'last_lab_number' => null,
                'recent_lab_numbers' => [],
                'patient_existing_lab_number' => $patientExistingLabNo,
                'format_pattern' => "LAB{$year} - ####",
                'format_example' => "LAB{$year} - 0001",
            ]);
        }

        $latestRecord = $recentRequests->first();
        $lastLabNo = $latestRecord->lab_number;

        // Calculate next sequential number strictly higher than any existing number in this pattern
        $nextLabNo = $this->calculateNextLabNumber($recentRequests, $lastLabNo);

        // Detect and describe the format pattern
        $formatInfo = $this->detectLabNumberFormat($lastLabNo);

        return response()->json([
            'lab_number' => $nextLabNo,
            'last_lab_number' => $lastLabNo,
            'recent_lab_numbers' => $recentLabNumbers,
            'patient_existing_lab_number' => $patientExistingLabNo,
            'format_pattern' => $formatInfo['pattern'],
            'format_example' => $formatInfo['example'],
        ]);
    }

    /**
     * Calculate the next sequential lab number ensuring zero collisions
     */
    private function calculateNextLabNumber($recentRequests, string $referenceLabNo): string
    {
        // Parse reference format: prefix + numeric + suffix
        if (!preg_match('/^(.*?)(\d+)(\D*)$/', $referenceLabNo, $matches)) {
            return $this->incrementLastNumericSegment($referenceLabNo);
        }

        $prefix = $matches[1];
        $refNumber = $matches[2];
        $suffix = $matches[3];
        $numLength = strlen($refNumber);

        // Normalized prefix for matching (strip spaces and lowercase)
        $cleanPrefix = strtolower(str_replace(' ', '', $prefix));

        // Scan recent requests to find the TRUE maximum integer sequence for this prefix
        $maxSeq = intval($refNumber);
        foreach ($recentRequests as $req) {
            $val = trim($req->lab_number);
            if (preg_match('/^(.*?)(\d+)(\D*)$/', $val, $m)) {
                $curCleanPrefix = strtolower(str_replace(' ', '', $m[1]));
                // Compare prefixes ignoring whitespace differences (e.g. "LAB26 - " vs "LAB26-")
                if ($curCleanPrefix === $cleanPrefix) {
                    $curSeq = intval($m[2]);
                    // Guard against anomalies (length check ensures we don't accidentally match phone numbers or timestamps)
                    if (strlen($m[2]) <= $numLength + 2 && $curSeq > $maxSeq) {
                        $maxSeq = $curSeq;
                    }
                }
            }
        }

        // Generate candidate
        $candidateSeq = $maxSeq + 1;
        $candidate = $prefix . str_pad($candidateSeq, $numLength, '0', STR_PAD_LEFT) . $suffix;

        // Guaranteed collision avoidance: check against the entire database
        // Normalizing whitespace so "LAB26 - 11628" matches "LAB26-11628"
        $normalizedCandidate = str_replace(' ', '', $candidate);
        while (LabServiceRequest::whereRaw("REPLACE(lab_number, ' ', '') = ?", [$normalizedCandidate])->exists()) {
            $candidateSeq++;
            $candidate = $prefix . str_pad($candidateSeq, $numLength, '0', STR_PAD_LEFT) . $suffix;
            $normalizedCandidate = str_replace(' ', '', $candidate);
        }

        return $candidate;
    }

    /**
     * Check if a lab number already exists, with space normalization and patient differentiation
     */
    public function checkLabNumberExists(Request $request)
    {
        $labNo = trim($request->input('lab_number', ''));
        $patientId = $request->input('patient_id');

        if (empty($labNo)) {
            return response()->json([
                'exists' => false,
                'count' => 0,
                'items' => [],
                'belongs_to_current_patient' => false,
                'belongs_to_other_patient' => false,
                'other_patient_name' => null,
            ]);
        }

        $normalized = str_replace(' ', '', $labNo);

        $existing = LabServiceRequest::where(function ($q) use ($labNo, $normalized) {
            $q->where('lab_number', $labNo)
              ->orWhereRaw("REPLACE(lab_number, ' ', '') = ?", [$normalized]);
        })
            ->with(['patient.user', 'service'])
            ->limit(10)
            ->get();

        $belongsToCurrent = false;
        $belongsToOther = false;
        $otherPatientName = null;

        if ($patientId && $existing->isNotEmpty()) {
            $belongsToCurrent = $existing->where('patient_id', $patientId)->isNotEmpty();
            $otherRequests = $existing->where('patient_id', '!=', $patientId);
            $belongsToOther = $otherRequests->isNotEmpty();
            if ($belongsToOther) {
                $firstOther = $otherRequests->first();
                $otherPatientName = $firstOther->patient && $firstOther->patient->user
                    ? $firstOther->patient->user->surname . ' ' . $firstOther->patient->user->firstname
                    : 'Another Patient';
            }
        } elseif ($existing->isNotEmpty()) {
            $belongsToOther = true;
            $firstOther = $existing->first();
            $otherPatientName = $firstOther->patient && $firstOther->patient->user
                ? $firstOther->patient->user->surname . ' ' . $firstOther->patient->user->firstname
                : 'Another Patient';
        }

        $items = $existing->map(function ($req) {
            return [
                'id' => $req->id,
                'patient_id' => $req->patient_id,
                'patient_name' => $req->patient && $req->patient->user
                    ? $req->patient->user->surname . ' ' . $req->patient->user->firstname
                    : 'Unknown',
                'service_name' => $req->service_name,
                'lab_number' => $req->lab_number,
            ];
        });

        return response()->json([
            'exists' => $existing->isNotEmpty(),
            'count' => $existing->count(),
            'items' => $items,
            'belongs_to_current_patient' => $belongsToCurrent,
            'belongs_to_other_patient' => $belongsToOther,
            'other_patient_name' => $otherPatientName,
        ]);
    }

    /**
     * Detect the format pattern of a lab number
     */
    private function detectLabNumberFormat(string $labNo): array
    {
        $pattern = '';
        $example = '';

        if (preg_match('/^([A-Za-z]+)[-]?(\d+)$/', $labNo, $matches)) {
            // Format: LAB0001 or LAB-0001
            $prefix = $matches[1];
            $hasHyphen = strpos($labNo, '-') !== false;
            $numLength = strlen($matches[2]);
            $pattern = $prefix . ($hasHyphen ? '-' : '') . str_repeat('#', $numLength);
            $example = $prefix . ($hasHyphen ? '-' : '') . str_pad('X', $numLength, '0', STR_PAD_LEFT);
        } elseif (preg_match('/^(\d+)[-](\d+)[-](\d+)$/', $labNo, $matches)) {
            // Format: 14-38-78
            $pattern = str_repeat('#', strlen($matches[1])) . '-' . str_repeat('#', strlen($matches[2])) . '-' . str_repeat('#', strlen($matches[3]));
            $example = 'XX-XX-XX';
        } elseif (preg_match('/^(\d+)([A-Za-z]+)$/', $labNo, $matches)) {
            // Format: 7809LAB
            $numLength = strlen($matches[1]);
            $suffix = $matches[2];
            $pattern = str_repeat('#', $numLength) . $suffix;
            $example = str_repeat('X', $numLength) . $suffix;
        } elseif (preg_match('/^\d+$/', $labNo)) {
            // Pure numeric
            $pattern = str_repeat('#', strlen($labNo));
            $example = 'Sequential number';
        } else {
            $pattern = 'Custom';
            $example = $labNo;
        }

        return [
            'pattern' => $pattern,
            'example' => $example,
        ];
    }

    /**
     * Increment only the last numeric segment of a lab number.
     * Same logic as reception file number incrementing.
     * Examples:
     *   LAB-0001  → LAB-0002
     *   LAB0099   → LAB0100
     *   14-38-78  → 14-38-79
     *   7809LAB   → 7810LAB
     */
    private function incrementLastNumericSegment(string $value): string
    {
        if (preg_match('/^(.*?)(\d+)(\D*)$/', $value, $matches)) {
            $prefix = $matches[1];
            $number = $matches[2];
            $suffix = $matches[3];

            $originalLength = strlen($number);
            $incrementedNumber = intval($number) + 1;
            $newNumber = str_pad($incrementedNumber, $originalLength, '0', STR_PAD_LEFT);

            return $prefix . $newNumber . $suffix;
        }

        return $value . '1';
    }
}
