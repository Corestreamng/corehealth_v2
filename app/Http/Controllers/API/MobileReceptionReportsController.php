<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReceptionWorkbenchController;
use App\Models\Clinic;
use App\Models\Hmo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Health Records "Reports" (Overview, Registrations, Queue Report, Visits) for the staff app.
 *
 * The figures and the DataTables pages come from ReceptionWorkbenchController, the controller behind the web view;
 * this class only trims each table row to the columns the web table shows (the web feed also carries whole patient
 * records and sync identifiers, which a phone has no use for).
 */
class MobileReceptionReportsController extends Controller
{
    /** Columns the web tables show, per report. `id` and `patient_id` stay so a row can open its patient. */
    private const COLUMNS = [
        'registrations' => ['date', 'file_no', 'patient_name', 'gender', 'age', 'phone', 'hmo', 'registered_by'],
        'queue' => ['datetime', 'file_no', 'patient_name', 'clinic', 'doctor', 'service', 'status', 'wait_time'],
        'visits' => ['date', 'file_no', 'patient_name', 'clinic', 'doctor', 'reason', 'hmo', 'type'],
    ];

    public function __construct(private ReceptionWorkbenchController $web)
    {
    }

    public function filters(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'clinics' => Clinic::where('status', 1)->orderBy('name')->get(['id', 'name']),
            'hmos' => Hmo::where('status', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function statistics(Request $request)
    {
        return $this->web->getReportsStatistics($request);
    }

    public function chartData(Request $request)
    {
        return $this->web->getChartData($request);
    }

    public function registrations(Request $request): JsonResponse
    {
        return $this->table('registrations', $this->web->getRegistrationsReport($request));
    }

    public function queue(Request $request): JsonResponse
    {
        return $this->table('queue', $this->web->getQueueReport($request));
    }

    public function visits(Request $request): JsonResponse
    {
        return $this->table('visits', $this->web->getVisitsReport($request));
    }

    private function table(string $report, mixed $response): JsonResponse
    {
        $body = $response instanceof JsonResponse ? $response->getData(true) : [];
        $keep = array_flip(self::COLUMNS[$report]);
        $body['data'] = collect($body['data'] ?? [])->map(function ($row) use ($keep, $report) {
            $out = array_intersect_key((array) $row, $keep);
            foreach ($out as $k => $v) {
                $out[$k] = is_string($v) ? trim(html_entity_decode(strip_tags($v))) : $v;
            }
            // `id` of the registrations feed is the patient; the other feeds carry patient_id themselves
            $out['patient_id'] = $row['patient_id'] ?? ($report === 'registrations' ? ($row['id'] ?? null) : null);

            return $out;
        })->values()->all();

        return response()->json($body);
    }
}
