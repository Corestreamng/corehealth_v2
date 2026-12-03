<?php

namespace App\Http\Controllers;

use App\Helpers\HmoHelper;
use App\Http\Traits\ClinicalOrdersTrait;
use App\Models\Encounter;
use App\Models\ImagingServiceRequest;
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

class ImagingWorkbenchController extends Controller
{
    use ClinicalOrdersTrait;

    /**
     * Get dynamic list of active departments associated with imaging / radiology
     */
    public static function getImagingDepartments()
    {
        $imagingCatId = appsettings('imaging_category_id', 6);
        $deptIdsFromServices = \App\Models\Service::where('category_id', $imagingCatId)
            ->whereNotNull('department_id')
            ->pluck('department_id');

        $deptIdFromCategory = \App\Models\ServiceCategory::find($imagingCatId)?->department_id;

        return \App\Models\Department::where('is_active', true)
            ->where(function ($q) use ($deptIdsFromServices, $deptIdFromCategory) {
                if ($deptIdFromCategory) {
                    $q->orWhere('id', $deptIdFromCategory);
                }
                if ($deptIdsFromServices->isNotEmpty()) {
                    $q->orWhereIn('id', $deptIdsFromServices);
                }
                $q->orWhere('name', 'like', '%radiolog%')
                  ->orWhere('name', 'like', '%imaging%')
                  ->orWhere('name', 'like', '%scan%')
                  ->orWhere('name', 'like', '%x-ray%')
                  ->orWhere('name', 'like', '%ultrasound%')
                  ->orWhere('name', 'like', '%mri%')
                  ->orWhere('name', 'like', '%ct%')
                  ->orWhere('code', 'RAD')
                  ->orWhere('code', 'SR');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
    }

    /**
     * Display the imaging workbench main page
     */
    public function index()
    {
        // Check permission
        if (!Auth::user()->can('see-investigations')) {
            abort(403, 'Unauthorized access to Imaging Workbench');
        }

        $user = Auth::user();
        $staff = $user->staff_profile;
        $isApprover = ($staff && ($staff->is_unit_head || $staff->is_dept_head)) || $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin']);
        $requiresApproval = (bool) appsettings('imaging_results_require_approval');
        $imagingDepartments = self::getImagingDepartments();

        return view('admin.imaging.workbench', compact('isApprover', 'requiresApproval', 'imagingDepartments'));
    }

    /**
     * Search for patients (same logic as receptionist lookup)
     */
    public function searchPatients(Request $request)
    {
        $term = $request->get('term', '');

        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $patients = Patient::with('user')
            ->searchByTerm($term)
            ->limit(10)
            ->get();

        $results = $patients->map(function ($patient) {
            // Count pending imaging requests (status 1 = awaiting billing, 2 = awaiting results)
            $pendingCount = ImagingServiceRequest::where('patient_id', $patient->id)
                ->whereIn('status', [1, 2])
                ->count();

            return [
                'id' => $patient->id,
                'name' => $patient->user->surname . ' ' . $patient->user->firstname . ' ' . $patient->user->othername,
                'file_no' => $patient->file_no,
                'age' => $patient->dob ? \Carbon\Carbon::parse($patient->dob)->age : 'N/A',
                'gender' => $patient->gender ?? 'N/A',
                'phone' => $patient->phone_no ?? 'N/A',
                'photo' => $patient->user && $patient->user->filename ? asset('storage/image/user/' . $patient->user->filename) : asset('assets/images/default-avatar.png'),
                'pending_count' => $pendingCount,
            ];
        });

        return response()->json($results);
    }

    /**
     * Get queue counts (billing, results) - No sample stage for imaging
     */
    public function getQueueCounts()
    {
        // Auto-advance paid requests past billing stage directly to results entry (status 2)
        ImagingServiceRequest::where('status', 1)
            ->whereHas('productOrServiceRequest', function ($q) {
                $q->whereNotNull('payment_id');
            })
            ->update([
                'status' => 2,
                'billed_date' => now(),
                'self_perform_intent' => true,
            ]);

        // ── Performance: Single aggregate query for all queue counts ──
        $counts = ImagingServiceRequest::selectRaw("
            SUM(CASE WHEN status = 1 AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as billing,
            SUM(CASE WHEN status = 2 AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as results,
            SUM(CASE WHEN status IN (5, 6) THEN 1 ELSE 0 END) as approval,
            SUM(CASE WHEN priority = 'emergency' AND status IN (1, 2) AND (is_free_form IS NULL OR is_free_form = 0) THEN 1 ELSE 0 END) as emergency,
            SUM(CASE WHEN is_free_form = 1 AND status IN (1, 2) THEN 1 ELSE 0 END) as freeform
        ")->first();

        $billingCount = (int) ($counts->billing ?? 0);
        $resultCount = (int) ($counts->results ?? 0);
        $emergencyCount = (int) ($counts->emergency ?? 0);
        $approvalCount = (int) ($counts->approval ?? 0);
        $freeformCount = (int) ($counts->freeform ?? 0);

        return response()->json([
            'billing' => $billingCount,
            'results' => $resultCount,
            'freeform' => $freeformCount,
            'total' => $billingCount + $resultCount + $freeformCount,
            'emergency' => $emergencyCount,
            'approval' => $approvalCount,
        ]);
    }

    /**
     * Get patient's pending imaging requests
     */
    public function getPatientRequests($patientId)
    {
        $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($patientId);

        // Auto-advance paid requests for this patient past billing stage directly to results entry
        ImagingServiceRequest::where('patient_id', $patientId)
            ->where('status', 1)
            ->whereHas('productOrServiceRequest', function ($q) {
                $q->whereNotNull('payment_id');
            })
            ->update([
                'status' => 2,
                'billed_date' => now(),
                'self_perform_intent' => true,
            ]);

        // Get all pending imaging requests (including approval/rejection statuses)
        $statuses = [1, 2, 5, 6];

        $requests = ImagingServiceRequest::with(['service', 'doctor', 'biller', 'patient', 'productOrServiceRequest', 'resultBy'])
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
            $bundledCheck = HmoHelper::isBundledItem('imaging', $req->id);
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
            $req->result_by_name = $req->resultBy ? $req->resultBy->surname . ' ' . $req->resultBy->firstname : null;
            $req->result_at_formatted = $req->result_date ? \Carbon\Carbon::parse($req->result_date)->format('M j, h:i A') : null;

            return $req;
        });

        // Group by status - No sample stage for imaging
        $freeform = $requests->filter(fn ($r) => (int) $r->is_free_form === 1 && !in_array($r->status, [5, 6]))->values();
        $standardRequests = $requests->filter(fn ($r) => (int) $r->is_free_form !== 1);

        $billing = $standardRequests->where('status', 1)->values();
        $results = $standardRequests->where('status', 2)->values();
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
            ],
            'requests' => [
                'billing' => $billing,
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
     * Get imaging queue data for DataTable
     */
    public function getImagingQueue(Request $request)
    {
        try {
            // Auto-advance paid requests past billing stage directly to results entry
            ImagingServiceRequest::where('status', 1)
                ->whereHas('productOrServiceRequest', function ($q) {
                    $q->whereNotNull('payment_id');
                })
                ->update([
                    'status' => 2,
                    'billed_date' => now(),
                    'self_perform_intent' => true,
                ]);

            // Base query with all necessary relationships
            $query = ImagingServiceRequest::with([
                'service',
                'patient.user',
                'patient.hmo.scheme',
                'doctor',
                'biller',
                'resultBy',
                'productOrServiceRequest',
            ]);

            // Filter by status if provided
            if ($request->has('status') && $request->status === 'approval') {
                // Special approval queue: pending (5), rejected (6)
                $query->whereIn('status', [5, 6]);
            } elseif ($request->has('status') && $request->status === 'freeform') {
                $query->whereIn('status', [1, 2])->where('is_free_form', 1);
            } elseif ($request->has('status') && $request->status !== 'all') {
                $statuses = explode(',', $request->status);
                $query->whereIn('status', $statuses)->where(function ($q) {
                    $q->whereNull('is_free_form')->orWhere('is_free_form', 0);
                });
            } else {
                // Default to pending statuses (1 = billing, 2 = results)
                $query->whereIn('status', [1, 2])->where(function ($q) {
                    $q->whereNull('is_free_form')->orWhere('is_free_form', 0);
                });
            }

            // Apply date range filter if provided
            if ($request->has('start_date') && $request->has('end_date')) {
                $startDate = \Carbon\Carbon::parse($request->start_date)->startOfDay();
                $endDate = \Carbon\Carbon::parse($request->end_date)->endOfDay();
                $query->whereBetween('created_at', [$startDate, $endDate]);
            }

            // Filter by department if provided (Dynamic Modality filter)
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

                    // First check if this imaging is part of a bundled procedure
                    $bundledCheck = \App\Helpers\HmoHelper::isBundledItem('imaging', $request->id);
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
                        'treatment_plan_id' => ($request->treatment_plan_id && $request->treatmentPlan && $request->treatmentPlan->isAccessibleBy(Auth::user(), 'imaging')) ? $request->treatment_plan_id : null,
                        'treatment_plan_name' => ($request->treatment_plan_id && $request->treatmentPlan && $request->treatmentPlan->isAccessibleBy(Auth::user(), 'imaging')) ? $request->treatment_plan_name : null,
                        'status' => $request->status,
                        'note' => $request->note ?? null,
                        'result' => $request->result ?? null,
                        'attachments' => $request->attachments ?? [],
                        'requested_by' => $request->doctor ? $request->doctor->surname . ' ' . $request->doctor->firstname : 'N/A',
                        'requested_at' => $this->formatDateTime($request->created_at),
                        'billed_by' => $request->biller ? $request->biller->surname . ' ' . $request->biller->firstname : null,
                        'billed_at' => $this->formatDateTime($request->billed_date),
                        'result_by' => $request->resultBy ? $request->resultBy->surname . ' ' . $request->resultBy->firstname : null,
                        'result_at' => $this->formatDateTime($request->result_date),
                        'updated_at' => $this->formatDateTime($request->updated_at),
                        'delivery_check' => $deliveryCheck,
                        'bundled_info' => $bundledInfo, // Add bundled procedure info
                        'priority' => $request->priority ?? 'routine',
                        'approved_by' => $request->approved_by,
                        'approved_at' => $this->formatDateTime($request->approved_at),
                        'is_free_form' => $request->is_free_form,
                    ];
                })
                ->filterColumn('card_data', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->whereHas('patient.user', function ($qu) use ($keyword) {
                            $qu->where('surname', 'like', "%{$keyword}%")
                                ->orWhere('firstname', 'like', "%{$keyword}%");
                        })->orWhereHas('patient', function ($qp) use ($keyword) {
                            $qp->where('file_no', 'like', "%{$keyword}%");
                        })->orWhereHas('service', function ($qs) use ($keyword) {
                            $qs->where('service_name', 'like', "%{$keyword}%");
                        });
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
        $status = $request->get('status', 'all');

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
     * Record billing for selected imaging requests
     */
    public function recordBilling(Request $request)
    {
        try {
            $request->validate([
                'request_ids' => 'required|array',
                'request_ids.*' => 'exists:imaging_service_requests,id',
                'patient_id' => 'nullable|exists:patients,id',
            ]);

            DB::beginTransaction();

            foreach ($request->request_ids as $requestId) {
                $imagingRequest = ImagingServiceRequest::findOrFail($requestId);

                if ($imagingRequest->is_free_form) {
                    continue;
                }

                // Reuse existing ProductOrServiceRequest created at reception when available.
                // Only create a new billing record if none exists.
                $billReq = null;
                if (!empty($imagingRequest->service_request_id)) {
                    $billReq = ProductOrServiceRequest::find($imagingRequest->service_request_id);
                }

                if (!$billReq) {
                    $billReq = new ProductOrServiceRequest();
                    $billReq->user_id = $imagingRequest->patient->user_id;
                    $billReq->staff_user_id = Auth::id();
                    $billReq->service_id = $imagingRequest->service_id;

                    // Apply HMO tariff if patient has HMO
                    try {
                        $hmoData = HmoHelper::applyHmoTariff(
                            $imagingRequest->patient_id,
                            null,
                            $imagingRequest->service_id
                        );
                        if ($hmoData) {
                            $billReq->payable_amount = $hmoData['payable_amount'];
                            $billReq->claims_amount = $hmoData['claims_amount'];
                            $billReq->coverage_mode = $hmoData['coverage_mode'];
                            $billReq->validation_status = $hmoData['validation_status'];
                        } else {
                            // Private patient - standard pricing
                            $service = \App\Models\Service::with('price')->find($imagingRequest->service_id);
                            $billReq->payable_amount = $service->price->sale_price ?? 0;
                        }
                    } catch (\Exception $e) {
                        // Fall back to standard price if HMO tariff is missing
                        $service = \App\Models\Service::with('price')->find($imagingRequest->service_id);
                        $billReq->payable_amount = $service->price->sale_price ?? 0;
                        $billReq->claims_amount = 0;
                        $billReq->coverage_mode = null;

                        \Illuminate\Support\Facades\Log::warning('HMO tariff not found for service in imaging auto-billing, falling back to standard price', [
                            'patient_id' => $imagingRequest->patient_id,
                            'service_id' => $imagingRequest->service_id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    $billReq->save();
                }

                // Update imaging request status to billed (2 = awaiting results)
                // No sample collection stage for imaging
                $imagingRequest->update([
                    'status' => 2,
                    'billed_by' => Auth::id(),
                    'billed_date' => now(),
                    'self_perform_intent' => true,
                    'service_request_id' => $billReq->id,
                ]);

                // Log audit
                $this->logAudit($imagingRequest->id, 'billing', 'Imaging request billed');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($request->request_ids) . ' request(s) billed successfully',
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Validation error: ' . implode(', ', array_map(fn ($errors) => implode(' ', $errors), $ve->errors())),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error recording billing: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Claim self-perform intent for a combo-billed imaging request.
     * Called when a doctor/nurse explicitly chooses to perform an imaging study
     * that was auto-billed as part of a service combo.
     */
    public function claimSelfPerform(Request $request)
    {
        $request->validate([
            'request_id' => 'required|exists:imaging_service_requests,id',
        ]);

        $imagingRequest = ImagingServiceRequest::findOrFail($request->request_id);

        if ($imagingRequest->doctor_id !== Auth::id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        if ($imagingRequest->self_perform_intent) {
            return response()->json(['success' => true, 'message' => 'Already claimed']);
        }

        $imagingRequest->update(['self_perform_intent' => true]);

        $this->logAudit($imagingRequest->id, 'self_perform_claim', 'Doctor claimed self-perform intent for combo imaging request');

        return response()->json(['success' => true, 'message' => 'Self-perform intent recorded']);
    }

    /**
     * Dismiss/cancel selected imaging requests
     */
    public function dismissRequests(Request $request)
    {
        try {
            $request->validate([
                'request_ids' => 'required|array',
                'request_ids.*' => 'exists:imaging_service_requests,id',
                'patient_id' => 'nullable|exists:patients,id',
                'reason' => 'nullable|string|max:1000',
            ]);

            DB::beginTransaction();

            foreach ($request->request_ids as $requestId) {
                $imagingRequest = ImagingServiceRequest::findOrFail($requestId);

                // Update imaging request status to dismissed (0), remembering who, when and why
                $imagingRequest->update([
                    'status' => 0,
                    'dismissed_at' => now(),
                    'dismissed_by' => Auth::id(),
                    'dismiss_reason' => $request->input('reason'),
                ]);

                // Log audit
                $this->logAudit($imagingRequest->id, 'dismiss', 'Imaging request dismissed' . ($request->filled('reason') ? ': ' . $request->input('reason') : ''));
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($request->request_ids) . ' request(s) dismissed successfully',
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Validation error: ' . implode(', ', array_map(fn ($errors) => implode(' ', $errors), $ve->errors())),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error dismissing requests: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get single imaging request with service details
     */
    public function getImagingRequest($id)
    {
        try {
            $request = ImagingServiceRequest::with(['service', 'patient.user', 'doctor', 'resultBy'])
                ->findOrFail($id);

            $serviceId = $request->service_id ?? ($request->productOrServiceRequest?->service_id ?? ($request->service->id ?? null));

            return response()->json([
                'id' => $request->id,
                'patient_id' => $request->patient_id,
                'service_id' => $serviceId,
                'patient' => [
                    'file_no' => $request->patient->file_no ?? 'N/A',
                    'date_of_birth' => $request->patient->dob ?? null,
                    'gender' => $request->patient->gender ?? 'N/A',
                    'user' => [
                        'firstname' => $request->patient->user->firstname ?? 'N/A',
                        'surname' => $request->patient->user->surname ?? 'N/A',
                    ],
                ],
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
                'result_date' => $request->result_date,
                'sample_date' => $request->sample_date ?? null,
                'attachments' => $request->attachments,
                'nhmis_outcome' => $request->nhmis_outcome ?? null,
                'nhmis_outcome_raw' => $request->nhmis_outcome_raw ?? null,
                'results_person' => [
                    'firstname' => $request->resultBy->firstname ?? 'N/A',
                    'surname' => $request->resultBy->surname ?? 'N/A',
                ],
                'doctor' => [
                    'firstname' => $request->doctor->firstname ?? 'N/A',
                    'surname' => $request->doctor->surname ?? 'N/A',
                ],
                'request_type' => 'imaging',
                'requires_approval' => (bool) appsettings('imaging_results_require_approval'),
                'entered_by_name' => $request->entered_by_name,
                'entered_by_designation' => $request->entered_by_designation,
                'approved_by_name' => $request->approved_by_name,
                'approved_by_designation' => $request->approved_by_designation,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading imaging request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get attachments for an imaging request
     */
    public function getRequestAttachments($id)
    {
        try {
            $request = ImagingServiceRequest::findOrFail($id);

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
     * Save result of imaging request
     */
    public function saveResult(Request $request)
    {
        try {
            $requiresApproval = (bool) appsettings('imaging_results_require_approval');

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

            $imagingRequest = ImagingServiceRequest::findOrFail($request->invest_res_entry_id);

            // Authorization: imaging staff can always save, but doctors/nurses need appsetting permission
            $user = Auth::user();
            $isImagingStaff = $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'RADIOLOGIST']);
            if (!$isImagingStaff) {
                $isRequestingDoctor = $user->hasRole('DOCTOR') && $user->id == $imagingRequest->doctor_id;
                $isRequestingNurse = $user->hasRole('NURSE') && $user->id == $imagingRequest->doctor_id;
                if (
                    !($isRequestingDoctor && appsettings('doctor_can_enter_imaging_result'))
                    && !($isRequestingNurse && appsettings('nurse_can_enter_imaging_result'))
                ) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You do not have permission to enter imaging results.',
                    ], 403);
                }
            }

            // Check if service can be delivered (payment + HMO validation)
            if (!$imagingRequest->is_free_form && $imagingRequest->productOrServiceRequest) {
                $deliveryCheck = \App\Helpers\HmoHelper::canDeliverService($imagingRequest->productOrServiceRequest);
                if (!$deliveryCheck['can_deliver'] && $imagingRequest->billed_by != Auth::id()) {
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
            if ($isEdit && $imagingRequest->result_date) {
                $resultDate = Carbon::parse($imagingRequest->result_date);
                $editDuration = appsettings('result_edit_duration') ?? 60;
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
                $structuredData = json_decode($request->invest_res_template_data, true);

                if ($structuredData) {
                    $service = Service::find($imagingRequest->service_id);
                    $template = $service->result_template_v2;

                    if ($template && isset($template['parameters'])) {
                        $enhancedData = [];
                        $htmlResult = '<div class="imaging-result-v2">';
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
                $resultHtml = str_replace('contenteditable="true"', 'contenteditable="false"', $resultHtml);
                $resultHtml = str_replace("contenteditable='true'", "contenteditable='false'", $resultHtml);
            }

            // Handle file uploads
            $attachments = [];
            $existingAttachments = $imagingRequest->attachments;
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
                        $filePath = storage_path('app/public/' . $existingAttachments[$index]['path']);
                        if (file_exists($filePath)) {
                            @unlink($filePath);
                        }
                        unset($existingAttachments[$index]);
                    }
                }
                $existingAttachments = array_values($existingAttachments);
            }

            if ($request->hasFile('result_attachments')) {
                foreach ($request->file('result_attachments') as $file) {
                    $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $file->storeAs('public/imaging_results', $fileName);
                    $attachments[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => 'imaging_results/' . $fileName,
                        'size' => $file->getSize(),
                        'type' => $file->getClientOriginalExtension(),
                    ];
                }
            }

            $allAttachments = array_merge($existingAttachments, $attachments);

            DB::beginTransaction();

            $entrySource = $request->input('entry_source', 'imaging_workbench');
            $isImagingWorkbench = in_array($entrySource, ['imaging_workbench', 'imaging']);
            $isClinicalWorkbench = in_array($entrySource, [
                'doctor_encounter', 'doctor', 'nursing', 'nursing_workbench', 'maternity', 'procedure', 'self_perform',
            ]);

            // Resolve staff specialization / cadre for Entered By
            $staffProfile = $user->staff_profile ?? $user->staff;
            $userCadre = $staffProfile?->specialization?->name
                ?: ($staffProfile?->cadre?->name
                ?: ($staffProfile?->job_title ?: 'Radiologist / Imaging Technician'));
            $enteredByName = $request->input('entered_by_name') ?: userfullname($user->id);
            $enteredByDesignation = $request->input('entered_by_designation') ?: $userCadre;

            // Self-approval bypass check:
            // ONLY applies if performed by clinician in their own clinical workbench (doctor encounter, nursing, etc.)
            // or explicitly claimed as self-performed, NEVER when processed in the Imaging Workbench.
            $canSelfApprove = false;
            if (!$isImagingWorkbench && $isClinicalWorkbench && !$isEdit) {
                $isDoctor = $user->hasRole('DOCTOR') && (bool) appsettings('doctor_self_approve_imaging_result');
                $isNurse = $user->hasRole('NURSE') && (bool) appsettings('nurse_self_approve_imaging_result');

                if ($isDoctor || $isNurse) {
                    $isRequester = (int) $imagingRequest->doctor_id === (int) $user->id;
                    $hasClaimedIntent = (bool) $imagingRequest->self_perform_intent;
                    $isBiller = (int) $imagingRequest->billed_by === (int) $user->id;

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
                    'result_date' => now(),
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
                // Save to pending columns — result not visible until approved in Imaging Workbench
                $updateData = [
                    'pending_result' => $resultHtml,
                    'pending_result_data' => $resultData,
                    'pending_attachments' => !empty($allAttachments) ? json_encode($allAttachments) : null,
                    'status' => 5, // Pending Approval
                    'result_date' => now(),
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
                    'status' => 4, // Completed
                    'entered_by_name' => $enteredByName,
                    'entered_by_designation' => $enteredByDesignation,
                ];

                // If approval workflow is disabled, record the typed approver
                if (!$requiresApproval) {
                    $updateData['approved_by_name'] = $request->input('approved_by_name');
                    $updateData['approved_by_designation'] = $request->input('approved_by_designation');
                }

                if (!$isEdit) {
                    $updateData['result_date'] = now();
                    $updateData['result_by'] = Auth::id();
                }

                // If re-submitting after rejection, clear pending columns
                if ($imagingRequest->status == 6) {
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
            $sId = $imagingRequest->service_id ?? ($imagingRequest->productOrServiceRequest?->service_id ?? null);
            $mapping = ($nhmisTrackingEnabled && $sId) ? \App\Models\NhmisServiceMapping::where('service_id', $sId)->first() : null;
            if ($nhmisTrackingEnabled && !$mapping && $imagingRequest->service_name) {
                $sName = $imagingRequest->service_name;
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

            $imagingRequest->update($updateData);

            // Log audit
            $auditAction = $isEdit ? 'result_edit' : ($canSelfApprove ? 'result_self_approved' : 'result_entry');
            $auditDesc = $isEdit ? 'Imaging result updated' : ($canSelfApprove ? 'Imaging result self-performed and auto-approved' : 'Imaging result entered');
            $this->logAudit($imagingRequest->id, $auditAction, $auditDesc);

            DB::commit();

            $message = $isEdit
                ? 'Results updated successfully'
                : ($canSelfApprove
                    ? 'Result saved and auto-approved.'
                    : ($requiresApproval
                        ? 'Results saved — pending approval'
                        : 'Results saved successfully'));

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
                'message' => 'Error saving results: ' . $e->getMessage(),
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
     * Delete (soft) imaging request
     */
    public function deleteRequest(Request $request, $id)
    {
        try {
            $request->validate(['reason' => 'nullable|string|max:1000']);
            $imagingRequest = ImagingServiceRequest::findOrFail($id);
            $imagingRequest->update(['deleted_by' => Auth::id(), 'deletion_reason' => $request->input('reason')]);
            $imagingRequest->delete();

            $this->logAudit($id, 'delete', 'Imaging request deleted' . ($request->filled('reason') ? ': ' . $request->input('reason') : ''));

            return response()->json([
                'success' => true,
                'message' => 'Request deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Restore deleted imaging request
     */
    public function restoreRequest($id)
    {
        try {
            $imagingRequest = ImagingServiceRequest::withTrashed()->findOrFail($id);

            if (!$imagingRequest->trashed()) {
                return response()->json(['success' => false, 'message' => 'This request is not deleted.'], 400);
            }

            $imagingRequest->restore();
            $imagingRequest->update(['deleted_by' => null, 'deletion_reason' => null]);

            $this->logAudit($id, 'restore', 'Imaging request restored from trash');

            return response()->json([
                'success' => true,
                'message' => 'Request restored successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error restoring request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Dismiss individual imaging request
     */
    /**
     * Close a free-form request by recording that no EMR result was captured.
     */
    public function dismissFreeForm(Request $request, $id)
    {
        $imagingRequest = ImagingServiceRequest::findOrFail($id);

        if (!$imagingRequest->is_free_form) {
            return response()->json([
                'success' => false,
                'message' => 'Only free-form requests can be closed this way.',
            ], 422);
        }

        if ((int) $imagingRequest->status === 4) {
            return response()->json([
                'success' => false,
                'message' => 'This request already has a recorded result.',
            ], 422);
        }

        $note = 'This was requested but no results were recorded on EMR.';

        $imagingRequest->update([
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
            $request->validate(['reason' => 'nullable|string|max:1000']);
            $imagingRequest = ImagingServiceRequest::findOrFail($id);
            $imagingRequest->update([
                'status' => 0,
                'dismissed_at' => now(),
                'dismissed_by' => Auth::id(),
                'dismiss_reason' => $request->input('reason'),
            ]);

            $this->logAudit($id, 'dismiss', 'Imaging request dismissed' . ($request->filled('reason') ? ': ' . $request->input('reason') : ''));

            return response()->json([
                'success' => true,
                'message' => 'Request dismissed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error dismissing request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Undismiss imaging request
     */
    public function undismissRequest($id)
    {
        try {
            $imagingRequest = ImagingServiceRequest::findOrFail($id);

            if ((int) $imagingRequest->status !== 0) {
                return response()->json(['success' => false, 'message' => 'This request is not dismissed.'], 400);
            }

            // Back to the stage it was at: billed requests wait for their result (imaging has no sample step);
            // restoring a billed request to "awaiting billing" would let it be billed twice.
            $imagingRequest->update([
                'status' => $imagingRequest->billed_by ? 2 : 1,
                'dismissed_at' => null,
                'dismissed_by' => null,
                'dismiss_reason' => null,
            ]);

            $this->logAudit($id, 'undismiss', 'Imaging request restored from dismissed');

            return response()->json([
                'success' => true,
                'message' => 'Request undismissed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error undismissing request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get deleted imaging requests
     */
    public function getDeletedRequests(Request $request, $patientId = null)
    {
        try {
            return $this->trashList($request, ImagingServiceRequest::onlyTrashed(), $patientId, 'deleted');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading deleted requests: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get dismissed imaging requests (status 0; older dismissals have no recorded time, reason or person).
     */
    public function getDismissedRequests(Request $request, $patientId = null)
    {
        try {
            return $this->trashList($request, ImagingServiceRequest::where('status', 0), $patientId, 'dismissed');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error loading dismissed requests: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * The Dismissed / Deleted lists. Without `per_page` it is the whole list (the web panel); with `per_page` it
     * is one page, searchable by patient, file number or service (the staff app).
     */
    private function trashList(Request $request, $query, $patientId, string $kind)
    {
        $query->with(['service', 'patient.user', 'doctor']);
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
        $when = $kind === 'deleted' ? 'deleted_at' : 'dismissed_at';
        $byCol = $kind === 'deleted' ? 'deleted_by' : 'dismissed_by';
        $query->orderByRaw("COALESCE({$when}, updated_at) DESC");

        $shape = function ($rows) use ($kind, $when, $byCol) {
            $by = \App\Models\User::whereIn('id', $rows->pluck($byCol)->filter()->unique())
                ->get(['id', 'surname', 'firstname', 'othername'])
                ->mapWithKeys(fn ($u) => [$u->id => trim($u->surname . ' ' . $u->firstname . ($u->othername ? ' ' . $u->othername : ''))]);

            return $rows->map(function ($req) use ($kind, $when, $byCol, $by) {
                $at = $req->{$when} ?? $req->updated_at;

                return [
                    'id' => $req->id,
                    'patient_id' => $req->patient_id,
                    'service_name' => $req->service_name,
                    'is_free_form' => (bool) $req->is_free_form,
                    'patient_name' => $req->patient && $req->patient->user
                        ? $req->patient->user->surname . ' ' . $req->patient->user->firstname
                        : 'N/A',
                    'file_no' => $req->patient->file_no ?? null,
                    $when => $at ? $at->format('h:i a D M j, Y') : null,
                    'at' => $at ? $at->toIso8601String() : null,
                    'reason' => $kind === 'deleted' ? $req->deletion_reason : $req->dismiss_reason,
                    'by_name' => $by[$req->{$byCol}] ?? null,
                    'requested_by' => $req->doctor ? $req->doctor->surname . ' ' . $req->doctor->firstname : 'N/A',
                ];
            })->values();
        };

        if ($request->has('per_page')) {
            $per = max(1, min(100, (int) $request->query('per_page', 20)));
            $page = $query->paginate($per, ['*'], 'page', max(1, (int) $request->query('page', 1)));

            return response()->json([
                'data' => $shape(collect($page->items())),
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $per,
            ]);
        }

        return response()->json($shape($query->get()));
    }

    /**
     * Get imaging history for patient (completed requests)
     */
    public function getImagingHistoryList($patientId)
    {
        $history = ImagingServiceRequest::with(['service', 'doctor', 'biller', 'resultBy'])
            ->where('patient_id', $patientId)
            ->where('status', 4) // Completed
            ->orderBy('created_at', 'desc')
            ->get();

        return Datatables::of($history)
            ->addIndexColumn()
            ->addColumn('info', function ($req) {
                $serviceName = $req->service_name;
                $requestDate = $this->formatDateTime($req->created_at);
                $resultDate = $this->formatDateTime($req->result_date);
                $doctorName = $req->doctor ? $req->doctor->surname . ' ' . $req->doctor->firstname : 'N/A';
                $resultBy = $req->resultBy ? $req->resultBy->surname . ' ' . $req->resultBy->firstname : 'N/A';

                // Build attachments HTML
                $attachmentsHtml = '';
                if ($req->attachments) {
                    $attachments = is_string($req->attachments) ? json_decode($req->attachments, true) : $req->attachments;
                    if (!empty($attachments)) {
                        $attachmentsHtml = '<div class="mt-2"><strong>Attachments:</strong><br>';
                        foreach ($attachments as $att) {
                            $url = asset('storage/' . $att['path']);
                            $attachmentsHtml .= '<a href="' . $url . '" target="_blank" class="badge badge-info mr-1">';
                            $attachmentsHtml .= '<i class="fa fa-file"></i> ' . ($att['name'] ?? 'File') . '</a> ';
                        }
                        $attachmentsHtml .= '</div>';
                    }
                }

                return '
                    <div class="history-card p-3 mb-3 border rounded">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <h6 class="mb-0">
                                <span class="badge badge-primary">' . $serviceName . '</span>
                                ' . ($req->treatment_plan_id && $req->treatmentPlan && $req->treatmentPlan->isAccessibleBy(Auth::user(), 'imaging') ? "<a href='#' class='tp-view-link badge ms-2' style='background-color: #e0f2f1; color: #00796b; border: 1px solid #00897b; text-decoration: none;' data-plan-id='{$req->treatment_plan_id}' onclick='ClinicalOrdersKit.viewTreatmentPlan({$req->treatment_plan_id}); return false;'><i class='fa fa-clipboard-list'></i> " . htmlspecialchars($req->treatment_plan_name) . "</a>" : "") . '
                            </h6>
                            <button class="btn btn-sm btn-success view-invest-result-btn" data-request-id="' . $req->id . '">
                                <i class="fa fa-eye"></i> View Result
                            </button>
                        </div>
                        <div class="small text-muted">
                            <p class="mb-1"><strong>Requested:</strong> ' . $requestDate . ' by ' . $doctorName . '</p>
                            <p class="mb-1"><strong>Result:</strong> ' . $resultDate . ' by ' . $resultBy . '</p>
                        </div>
                        ' . $attachmentsHtml . '
                    </div>
                ';
            })
            ->rawColumns(['info'])
            ->make(true);
    }

    /**
     * Search imaging services
     */
    public function searchServices(Request $request)
    {
        $term = $request->get('term', '');
        $patientId = $request->get('patient_id');
        $imagingCategory = appsettings('imaging_category_id', 6);

        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $query = Service::with(['price', 'category', 'bundleItems.service', 'bundleItems.product'])
            ->where('service_name', 'like', "%{$term}%")
            ->where('status', 1);

        // Filter by department if specified, or by imaging category / imaging department
        if ($request->filled('department_id')) {
            $deptId = $request->department_id;
            $query->where(function ($sub) use ($deptId) {
                $sub->where('department_id', $deptId)
                    ->orWhereHas('category', fn ($c) => $c->where('department_id', $deptId));
            });
        } elseif ($imagingCategory) {
            $query->where(function ($sub) use ($imagingCategory) {
                $sub->where('category_id', $imagingCategory)
                    ->orWhereHas('category', fn ($c) => $c->where('id', $imagingCategory)->orWhere('category_name', 'like', '%imaging%'))
                    ->orWhereHas('department', fn ($d) => $d->where('name', 'like', '%radiolog%')->orWhere('name', 'like', '%imaging%')->orWhere('name', 'like', '%scan%')->orWhere('name', 'like', '%x-ray%')->orWhere('name', 'like', '%ultrasound%'));
            });
        }

        $directServices = $query->limit(15)->get();

        // Also find combos that contain imaging services matching the term
        $relatedCombos = collect();
        if (!$imagingCategory) {
            // If no specific imaging category set, just search for combos with matching items
            $relatedCombos = Service::with(['price', 'category', 'bundleItems.service', 'bundleItems.product'])
                ->where('is_combo', true)
                ->where('status', 1)
                ->whereHas('bundleItems', function ($q) use ($term) {
                    $q->where(function ($subQ) use ($term) {
                        $subQ->where('item_type', 'service')
                            ->whereHas('service', function ($sQ) use ($term) {
                                $sQ->where('service_name', 'like', "%{$term}%");
                            });
                    })->orWhere(function ($subQ) use ($term) {
                        $subQ->where('item_type', 'product')
                            ->whereHas('product', function ($pQ) use ($term) {
                                $pQ->where('product_name', 'like', "%{$term}%");
                            });
                    });
                })
                ->limit(10)
                ->get();
        }

        // Batch-load HMO tariffs
        $hmoMap = [];
        if ($patientId) {
            try {
                $patient = \App\Models\Patient::find($patientId);
                if ($patient && !\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                    $serviceIds = $directServices->pluck('id')
                        ->merge($relatedCombos->pluck('id'))
                        ->unique()
                        ->toArray();

                    $tariffs = \App\Models\HmoTariff::where('hmo_id', $patient->hmo_id)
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
            } catch (\Exception $e) {
                \Log::warning('Imaging search HMO tariff load failed: ' . $e->getMessage());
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
                'price' => $basePrice,
                'category' => $service->category ? $service->category->category_name : 'N/A',
                'hmo' => $hmoData ? [
                    'payable' => $hmoData['payable'],
                    'claims' => $hmoData['claims'],
                    'mode' => $hmoData['mode'],
                ] : null,
                'is_combo' => false,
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
     * Create new imaging request
     */
    public function createRequest(Request $request)
    {
        try {
            $request->validate([
                'patient_id' => 'required|exists:patients,id',
                'service_ids' => 'required|array',
                'service_ids.*' => 'required|string',
                'notes' => 'nullable|array',
                'clinical_notes' => 'nullable|string',
                'special_instructions' => 'nullable|string',
                'urgency' => 'nullable|string|in:routine,urgent,stat',
                'priority' => 'nullable|string|in:normal,high,emergency',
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

            $patient = Patient::findOrFail($request->patient_id);
            $notes = $request->notes ?? [];

            foreach ($request->service_ids as $index => $serviceId) {
                $imagingRequest = new ImagingServiceRequest();
                $imagingRequest->patient_id = $patient->id;

                if (strpos($serviceId, 'FF_') === 0) {
                    $imagingRequest->service_id = null;
                    $imagingRequest->is_free_form = true;
                    $imagingRequest->free_form_name = str_replace(' [Free-form]', '', substr($serviceId, 3));
                } else {
                    $imagingRequest->service_id = $serviceId;
                }

                $imagingRequest->doctor_id = Auth::id();
                // Use individual note if available, otherwise use clinical_notes
                $individualNote = isset($notes[$index]) && !empty($notes[$index]) ? $notes[$index] : '';
                $clinicalNotes = $request->clinical_notes ?? '';
                $imagingRequest->note = $individualNote ?: $clinicalNotes;
                $imagingRequest->status = 1; // Awaiting billing
                $imagingRequest->save();

                $this->logAudit($imagingRequest->id, 'create', 'Imaging request created from workbench');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($request->service_ids) . ' imaging request(s) created successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error creating request: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get audit log for imaging requests
     */
    public function getAuditLog(Request $request)
    {
        try {
            $query = DB::table('imaging_audit_log')
                ->join('users', 'imaging_audit_log.user_id', '=', 'users.id')
                ->select(
                    'imaging_audit_log.*',
                    DB::raw("CONCAT(users.surname, ' ', users.firstname) as user_name")
                )
                ->orderBy('imaging_audit_log.created_at', 'desc');

            if ($request->has('request_id')) {
                $query->where('imaging_audit_log.request_id', $request->request_id);
            }

            if ($request->has('start_date') && $request->has('end_date')) {
                $query->whereBetween('imaging_audit_log.created_at', [
                    $request->start_date . ' 00:00:00',
                    $request->end_date . ' 23:59:59',
                ]);
            }

            $logs = $query->limit(500)->get();

            return response()->json($logs);
        } catch (\Exception $e) {
            // If audit log table doesn't exist, return empty array
            return response()->json([]);
        }
    }

    /**
     * Log audit entry
     */
    private function logAudit($requestId, $action, $description)
    {
        try {
            DB::table('imaging_audit_log')->insert([
                'request_id' => $requestId,
                'action' => $action,
                'description' => $description,
                'user_id' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Exception $e) {
            // Silently fail if audit log table doesn't exist
            Log::warning('Could not log imaging audit: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  REPORTS (imaging's own: the Imaging Reports page used to read the laboratory's)
    // ═══════════════════════════════════════════════════════════

    private function imagingReportQuery(Request $request, bool $withRelations = true)
    {
        $query = $withRelations
            ? ImagingServiceRequest::with(['service', 'patient.user', 'patient.hmo', 'doctor', 'biller', 'resultBy'])
            : ImagingServiceRequest::query();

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
            $query->whereHas('patient', fn ($q) => $q->where('hmo_id', $request->hmo_id));
        }
        if ($request->filled('patient_search')) {
            $search = $request->patient_search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('patient', function ($pq) use ($search) {
                    $pq->where('file_no', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('surname', 'like', "%{$search}%")->orWhere('firstname', 'like', "%{$search}%"));
                });
            });
        }

        return $query;
    }

    /** GET imaging-workbench/reports : the detailed report, a DataTable paged by the server. */
    public function getImagingReports(Request $request)
    {
        try {
            return DataTables::of($this->imagingReportQuery($request))
                ->addIndexColumn()
                ->editColumn('created_at', fn ($row) => $this->formatDateTime($row->created_at))
                ->addColumn('file_no', fn ($row) => $row->patient->file_no ?? 'N/A')
                ->addColumn('patient_name', fn ($row) => $row->patient && $row->patient->user ? $row->patient->user->surname . ' ' . $row->patient->user->firstname : 'N/A')
                ->addColumn('service_name', fn ($row) => htmlspecialchars($row->service_name ?? ''))
                ->addColumn('doctor_name', fn ($row) => $row->doctor ? $row->doctor->surname . ' ' . $row->doctor->firstname : 'N/A')
                ->addColumn('hmo_name', fn ($row) => $row->patient && $row->patient->hmo ? $row->patient->hmo->name : 'N/A')
                ->addColumn('status_badge', function ($row) {
                    // imaging has no sample stage: 2 is "awaiting result"
                    $badges = [
                        1 => '<span class="badge badge-warning">Awaiting Billing</span>',
                        2 => '<span class="badge badge-primary">Awaiting Results</span>',
                        4 => '<span class="badge badge-success">Completed</span>',
                        5 => '<span class="badge" style="background-color: #6f42c1; color: #fff;">Pending Approval</span>',
                        6 => '<span class="badge badge-danger"><i class="mdi mdi-close-circle"></i> Rejected</span>',
                    ];

                    return $badges[$row->status] ?? '<span class="badge badge-secondary">Unknown</span>';
                })
                ->addColumn('tat', function ($row) {
                    if ($row->status == 4 && $row->result_date) {
                        return Carbon::parse($row->created_at)->diffInHours(Carbon::parse($row->result_date)) . 'h';
                    }

                    return 'N/A';
                })
                ->addColumn('actions', fn ($row) => '<button class="btn btn-sm btn-info view-request-details" data-id="' . $row->id . '"><i class="mdi mdi-eye"></i></button>')
                ->rawColumns(['status_badge', 'actions', 'service_name'])
                ->make(true);
        } catch (\Exception $e) {
            return response()->json(['error' => 'An error occurred while fetching reports.', 'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error'], 500);
        }
    }

    /** GET imaging-workbench/statistics : totals, by status, monthly trend, top services and requesting doctors. */
    public function getImagingStatistics(Request $request)
    {
        try {
            $query = $this->imagingReportQuery($request, false);

            $total = (clone $query)->count();
            $completed = (clone $query)->where('status', 4)->count();
            $pending = (clone $query)->whereIn('status', [1, 2])->count();
            $avgTat = (clone $query)->where('status', 4)->whereNotNull('result_date')->get(['created_at', 'result_date'])
                ->map(fn ($r) => Carbon::parse($r->created_at)->diffInHours(Carbon::parse($r->result_date)))->average();

            $byStatus = (clone $query)->select('status', DB::raw('count(*) as count'))->groupBy('status')->get()
                ->map(fn ($i) => ['status' => $i->status, 'count' => $i->count]);

            // the last six months, ignoring the date filter (a fixed trend) but keeping the other filters
            $trendBase = $this->imagingReportQuery(new Request($request->except(['date_from', 'date_to'])), false);
            $monthly = [];
            for ($i = 5; $i >= 0; $i--) {
                $month = Carbon::now()->subMonths($i);
                $monthly[] = ['month' => $month->format('M Y'), 'count' => (clone $trendBase)->whereYear('created_at', $month->year)->whereMonth('created_at', $month->month)->count()];
            }

            $topServices = (clone $query)->with('service')->select('service_id', DB::raw('count(*) as total'))->whereNotNull('service_id')->groupBy('service_id')->orderByDesc('total')->limit(10)->get()
                ->map(fn ($i) => ['name' => $i->service_name, 'count' => $i->total, 'revenue' => 0]);

            $topDoctors = (clone $query)->with('doctor')->select('doctor_id', DB::raw('count(*) as total'))->whereNotNull('doctor_id')->groupBy('doctor_id')->orderByDesc('total')->limit(10)->get()
                ->map(fn ($i) => ['name' => $i->doctor ? $i->doctor->surname . ' ' . $i->doctor->firstname : 'Unknown', 'doctor' => $i->doctor ? ['id' => $i->doctor->id, 'surname' => $i->doctor->surname, 'firstname' => $i->doctor->firstname] : null, 'count' => $i->total, 'revenue' => 0]);

            return response()->json([
                'summary' => ['total_requests' => $total, 'completed_requests' => $completed, 'pending_requests' => $pending, 'estimated_revenue' => 0, 'avg_tat' => round((float) $avgTat, 1)],
                'by_status' => $byStatus,
                'monthly_trends' => $monthly,
                'top_services' => $topServices,
                'top_doctors' => $topDoctors,
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to load statistics', 'message' => config('app.debug') ? $e->getMessage() : 'Internal Server Error'], 500);
        }
    }

    /** GET imaging-workbench/filter-doctors */
    public function getRequestingDoctors()
    {
        $doctors = ImagingServiceRequest::with('doctor')->select('doctor_id')->distinct()->whereNotNull('doctor_id')->get()->pluck('doctor')->filter()
            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->surname . ' ' . $d->firstname])->sortBy('name')->values();

        return response()->json($doctors);
    }

    /** GET imaging-workbench/filter-hmos : active HMOs grouped by scheme. */
    public function getHmosForFilter()
    {
        $hmos = \App\Models\Hmo::with('scheme')->where('status', 1)->orderBy('name')->get()
            ->groupBy(fn ($h) => $h->scheme ? $h->scheme->name : 'Uncategorized')
            ->map(fn ($g) => $g->map(fn ($h) => ['id' => $h->id, 'name' => $h->name])->values());

        return response()->json($hmos);
    }

    /** GET imaging-workbench/filter-services : imaging services for the report filter. */
    public function getImagingServicesForFilter()
    {
        $categoryId = appsettings('imaging_category_id', 6);

        return response()->json(Service::where('category_id', $categoryId)->orderBy('service_name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->service_name]));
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
            $query = ImagingServiceRequest::with(['service', 'patient', 'patient.user', 'encounter', 'resultBy', 'rejector'])
                ->whereIn('status', [5, 6])
                ->orderBy('result_date', 'asc');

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
                    'entered_by' => $item->result_by ? userfullname($item->result_by) : 'N/A',
                    'result_date' => $item->result_date ? date('d M Y H:i', strtotime($item->result_date)) : null,
                    'status' => $item->status,
                    'status_label' => $item->status == 5 ? 'Pending Approval' : 'Rejected',
                    'rejection_reason' => $item->rejection_reason,
                    'rejected_by_name' => $item->rejector ? ($item->rejector->surname . ' ' . $item->rejector->firstname) : null,
                    'rejected_at' => $item->rejected_at ? date('d M Y H:i', strtotime($item->rejected_at)) : null,
                ];
            });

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
            $staff = Auth::user()->staff_profile;
            if (!$staff || (!$staff->is_unit_head && !$staff->is_dept_head)) {
                return response()->json(['count' => 0]);
            }

            $count = ImagingServiceRequest::where('status', 5)->count();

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
            $item = ImagingServiceRequest::with(['service', 'patient', 'patient.user', 'encounter', 'resultBy', 'rejector'])
                ->findOrFail($id);

            if (!in_array($item->status, [5, 6])) {
                return response()->json(['success' => false, 'message' => 'This result is not pending approval.'], 422);
            }

            $approver = Auth::user();
            $approverStaff = $approver->staff_profile ?? $approver->staff;
            $approverCadre = $approverStaff?->specialization?->name
                ?: ($approverStaff?->cadre?->name
                ?: ($approverStaff?->job_title ?: 'Consultant Radiologist / HOD Imaging'));

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $item->id,
                    'service_name' => $item->service_name,
                    'patient_name' => $item->patient && $item->patient->user
                        ? userfullname($item->patient->user->id)
                        : 'N/A',
                    'patient_id' => $item->patient_id,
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
            $imagingRequest = ImagingServiceRequest::findOrFail($id);

            if ($imagingRequest->status != 5) {
                return response()->json(['success' => false, 'message' => 'This result is not pending approval.'], 422);
            }

            DB::beginTransaction();

            $approver = Auth::user();
            $approverStaff = $approver->staff_profile ?? $approver->staff;
            $approverCadre = $approverStaff?->specialization?->name
                ?: ($approverStaff?->cadre?->name
                ?: ($approverStaff?->job_title ?: 'Consultant Radiologist / HOD Imaging'));

            $approvedByName = request('approved_by_name') ?: ($imagingRequest->approved_by_name ?: userfullname(Auth::id()));
            $approvedByDesignation = request('approved_by_designation') ?: ($imagingRequest->approved_by_designation ?: $approverCadre);

            $imagingRequest->update([
                'result' => $imagingRequest->pending_result,
                'result_data' => $imagingRequest->pending_result_data,
                'attachments' => $imagingRequest->pending_attachments,
                'pending_result' => null,
                'pending_result_data' => null,
                'pending_attachments' => null,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'approved_by_name' => $approvedByName,
                'approved_by_designation' => $approvedByDesignation,
                'status' => 4,
            ]);

            $this->logAudit($id, 'result_approved', 'Result approved by ' . Auth::user()->surname . ' ' . Auth::user()->firstname);

            DB::commit();

            return response()->json(['success' => true, 'message' => 'Result approved successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Self-approve a pending imaging result (for the requesting clinician).
     * Bypasses the unit/dept head restriction but verifies the caller is the original requester
     * and has the self-approve setting enabled for their role.
     */
    public function selfApproveResult($id)
    {
        try {
            $imagingRequest = ImagingServiceRequest::findOrFail($id);

            $user = Auth::user();
            $isRequester = (int) $user->id === (int) $imagingRequest->doctor_id;
            $hasClaimedIntent = (bool) $imagingRequest->self_perform_intent;
            $isBiller = (int) $user->id === (int) $imagingRequest->billed_by;

            if (!$isRequester && !$hasClaimedIntent && !$isBiller) {
                return response()->json(['success' => false, 'message' => 'You can only self-approve requests you requested or self-performed.'], 403);
            }

            $canSelfApprove = false;
            if ($user->hasRole('DOCTOR') && appsettings('doctor_self_approve_imaging_result')) {
                $canSelfApprove = true;
            }
            if ($user->hasRole('NURSE') && appsettings('nurse_self_approve_imaging_result')) {
                $canSelfApprove = true;
            }

            if (!$canSelfApprove) {
                return response()->json(['success' => false, 'message' => 'Self-approval is not enabled for your role.'], 403);
            }

            if ($imagingRequest->status == 4) {
                return response()->json(['success' => true, 'message' => 'Result is already approved.']);
            }

            if ($imagingRequest->status != 5) {
                return response()->json(['success' => false, 'message' => 'Result is not pending approval.'], 422);
            }

            DB::beginTransaction();

            $imagingRequest->update([
                'result' => $imagingRequest->pending_result,
                'result_data' => $imagingRequest->pending_result_data,
                'attachments' => $imagingRequest->pending_attachments,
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

            $imagingRequest = ImagingServiceRequest::findOrFail($id);

            if ($imagingRequest->status != 5) {
                return response()->json(['success' => false, 'message' => 'This result is not pending approval.'], 422);
            }

            DB::beginTransaction();

            $imagingRequest->update([
                'status' => 6,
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
            $imagingRequest = ImagingServiceRequest::findOrFail($id);

            if ($imagingRequest->status != 4 || !$imagingRequest->approved_by) {
                return response()->json(['success' => false, 'message' => 'This result has not been approved or is not eligible for reversal.'], 422);
            }

            // Only the person who approved can reverse
            if ($imagingRequest->approved_by != Auth::id()) {
                return response()->json(['success' => false, 'message' => 'Only the person who approved this result can reverse the approval.'], 403);
            }

            DB::beginTransaction();

            $imagingRequest->update([
                // Move live → pending
                'pending_result' => $imagingRequest->result,
                'pending_result_data' => $imagingRequest->result_data,
                'pending_attachments' => $imagingRequest->attachments,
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
     * Apply a service combo (bundle) for imaging workbench.
     * POST /imaging-workbench/clinical-requests/apply-combo
     * Creates parent request (billed once) + child requests (bundled, not billed separately)
     *
     * Payload:
     *   - service_id (int, required): The combo/bundle parent service ID
     *   - patient_id (int, required): Patient ID
     *   - note (string, optional): Clinical note for the bundle
     *
     * Response: { success: true, message: "...", parent_request_id: ..., parent_request_type: "..." }
     */
    public function imagingApplyCombo(Request $request)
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

            // Delegate to ClinicalOrdersTrait::applyServiceCombo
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
}
