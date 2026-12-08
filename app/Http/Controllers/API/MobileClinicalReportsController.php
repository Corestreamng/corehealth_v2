<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\ClinicalReportsController;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\Hmo;
use App\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Clinical Reports for the staff app (the web panel shared by Health Records and Nursing).
 *
 * Every figure comes from ClinicalReportsController, the controller behind the web panel; this class only calls it
 * and cuts the long lists into pages (`page`, `per_page`, `search`), because the web sends them whole (the HMO and
 * diagnosis feeds are megabytes). No report logic lives here.
 */
class MobileClinicalReportsController extends Controller
{
    public function __construct(private ClinicalReportsController $web)
    {
    }

    /** Clinics, HMOs and wards for the filter bar (the same lists the web panel's selects show). */
    public function filters(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'clinics' => Clinic::where('status', 1)->orderBy('name')->get(['id', 'name']),
            'hmos' => Hmo::where('status', 1)->orderBy('name')->get(['id', 'name']),
            'wards' => Ward::where('is_active', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function overview(Request $request): JsonResponse
    {
        return $this->ok($this->data($this->web->getClinicalStats($request)));
    }

    public function unitVisits(Request $request): JsonResponse
    {
        $d = $this->data($this->web->getUnitVisits($this->forWeb($request)));

        return $this->ok($this->drillPage($d, $request));
    }

    public function hmoTrends(Request $request): JsonResponse
    {
        $d = $this->data($this->web->getHmoTrends($this->forWeb($request)));
        // The web draws one line per HMO from `daily`; the app gets the per-day total and the per-HMO totals.
        $series = [];
        foreach ($d['daily'] ?? [] as $row) {
            $series[$row['day']] = ($series[$row['day']] ?? 0) + (int) $row['total'];
        }
        ksort($series);
        $d['series'] = collect($series)->map(fn ($t, $day) => ['day' => $day, 'total' => $t])->values()->all();
        $d['totals'] = collect($d['totals'] ?? [])->map(fn ($t) => [
            'hmo_id' => $t['hmo_id'], 'hmo_name' => $t['hmo_name'], 'total' => $t['total'], 'unique_patients' => $t['unique_patients'],
        ])->all();
        unset($d['daily']);

        return $this->ok($this->drillPage($d, $request));
    }

    /** Diagnosis search (at least 2 characters). Encounters are fetched per diagnosis by diagnosisEncounters(). */
    public function diagnosis(Request $request): JsonResponse
    {
        $request->validate(['keyword' => 'required|string|min:2']);
        $rows = collect($this->data($this->web->searchDiagnosis($request)))
            ->map(function ($r) {
                unset($r['encounters']);

                return $r;
            })->all();

        return $this->ok($this->page($rows, $request));
    }

    /** The encounters of one diagnosis (`icd_code`, `diagnosis_name`): the web's expandable row. */
    public function diagnosisEncounters(Request $request): JsonResponse
    {
        $request->merge(['type' => 'diagnosis']);

        return $this->ok($this->page($this->records($this->web->getDrillDownDetails($request)), $request));
    }

    public function encounter(int $id): JsonResponse
    {
        return $this->ok($this->data($this->web->getEncounterDrillDown($id)));
    }

    /** sub_category: summary, enrollments, anc_visits, deliveries, babies, postnatal. */
    public function maternity(Request $request): JsonResponse
    {
        $d = $this->data($this->web->getMaternityReport($request));

        return $this->ok($this->paged($d, 'data', $request));
    }

    public function mortality(Request $request): JsonResponse
    {
        return $this->drill('mortality', $request);
    }

    public function surgeries(Request $request): JsonResponse
    {
        return $this->drill('surgeries', $request);
    }

    public function vaccinations(Request $request): JsonResponse
    {
        return $this->ok($this->paged($this->data($this->web->getVaccinations($request)), 'rows', $request));
    }

    public function referrals(Request $request): JsonResponse
    {
        return $this->ok($this->paged($this->data($this->web->getReferrals($request)), 'rows', $request));
    }

    public function occupancy(Request $request): JsonResponse
    {
        return $this->ok($this->paged($this->data($this->web->getOccupancy($request)), 'current_patients', $request));
    }

    public function dns(Request $request): JsonResponse
    {
        return $this->ok($this->data($this->web->getDnsReport($request)));
    }

    /** The web already pages this one (`page`, `per_page`); passed straight through. */
    public function dnsDrillDown(Request $request): JsonResponse
    {
        return $this->web->getDnsDrillDown($request);
    }

    private function drill(string $type, Request $request): JsonResponse
    {
        $request->merge(['type' => $type]);

        return $this->ok($this->page($this->records($this->web->getDrillDownDetails($request)), $request));
    }

    /** @return array<string, mixed> */
    private function data(mixed $response): array
    {
        $d = $response instanceof JsonResponse ? $response->getData(true) : [];

        return is_array($d) ? $d : [];
    }

    /** The drill-down feed is a bare list on some types and {records: [...]} on others. */
    private function records(mixed $response): array
    {
        $d = $this->data($response);

        return array_values($d['records'] ?? $d);
    }

    private function ok(array $payload): JsonResponse
    {
        return response()->json(['success' => true] + $payload);
    }

    /**
     * The web methods page the drill-down in SQL when they get `per_page`; a search has to see every row, so then the
     * request goes without it and the adapter pages (and searches) the whole list as before.
     */
    private function forWeb(Request $request): Request
    {
        if (trim((string) $request->get('search', '')) === '') {
            return $request;
        }
        $copy = $request->duplicate();
        $copy->query->remove('per_page');

        return $copy;
    }

    /** The drill-down as a page: already one page (with `drill_total`) when the web paged it in SQL. */
    private function drillPage(array $d, Request $request): array
    {
        if (isset($d['drill_total'])) {
            $d['drill_down'] = [
                'rows' => array_values($d['drill_down'] ?? []),
                'total' => (int) $d['drill_total'],
                'page' => max((int) $request->get('page', 1), 1),
                'per_page' => min(max((int) $request->get('per_page', 25), 1), 100),
            ];
            unset($d['drill_total']);

            return $d;
        }

        return $this->paged($d, 'drill_down', $request);
    }

    /** Replace $payload[$key] with a page of it, keeping every other figure. */
    private function paged(array $payload, string $key, Request $request): array
    {
        $payload[$key] = $this->page(array_values((array) ($payload[$key] ?? [])), $request);

        return $payload;
    }

    /** @return array{rows: array, total: int, page: int, per_page: int} */
    private function page(array $rows, Request $request): array
    {
        $search = mb_strtolower(trim((string) $request->get('search', '')));
        if ($search !== '') {
            $rows = array_values(array_filter($rows, fn ($r) => str_contains(mb_strtolower(json_encode($r, JSON_UNESCAPED_UNICODE)), $search)));
        }
        $perPage = min(max((int) $request->get('per_page', 25), 1), 100);
        $page = max((int) $request->get('page', 1), 1);

        return [
            'rows' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'total' => count($rows),
            'page' => $page,
            'per_page' => $perPage,
        ];
    }
}
