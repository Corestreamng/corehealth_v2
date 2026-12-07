<?php

namespace Tests\Feature\NativeClient;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Staff app, Clinical Reports (the panel shared by Health Records and Nursing): ClinicalReportsController through a
 * thin pager. Long lists come as pages, never whole; the figures are the web's.
 */
class ClinicalReportsMobileTest extends TestCase
{
    private const Q = ['date_from' => '2020-01-01', 'date_to' => '2030-12-31'];

    private function staff(string $role): User
    {
        if (!Role::where('name', $role)->exists()) {
            $this->markTestSkipped("{$role} role missing.");
        }
        $user = User::factory()->create(['status' => 1]);
        $user->assignRole($role);

        return $user;
    }

    private function report(string $path, array $q = [])
    {
        return $this->getJson('/api/mobile/clinical-reports/' . $path . '?' . http_build_query(self::Q + $q), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_clinical_staff_pass_and_others_do_not()
    {
        foreach (['NURSE', 'ADMIN'] as $role) {
            Sanctum::actingAs($this->staff($role));
            $this->report('filters')->assertOk()->assertJsonStructure(['clinics', 'hmos', 'wards']);
        }
        Sanctum::actingAs($this->staff('BILLER'));
        $this->report('overview')->assertStatus(403);
    }

    public function test_every_tab_answers_with_the_webs_figures()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $this->report('overview')->assertOk()->assertJsonStructure(['total_encounters', 'unique_patients', 'encounters_by_day']);
        $this->report('unit-visits')->assertOk()->assertJsonStructure(['summary', 'drill_down']);
        $hmo = $this->report('hmo-trends')->assertOk()->assertJsonStructure(['totals', 'series', 'drill_down'])->json();
        $this->assertArrayNotHasKey('daily', $hmo);
        $this->report('vaccinations')->assertOk()->assertJsonStructure(['byVaccine', 'rows' => ['rows', 'total', 'page', 'per_page']]);
        $this->report('referrals')->assertOk()->assertJsonStructure(['summary', 'rows' => ['rows', 'total']]);
        $this->report('occupancy')->assertOk()->assertJsonStructure(['wards', 'avg_los_days', 'current_patients' => ['rows', 'total']]);
        $this->report('mortality')->assertOk()->assertJsonStructure(['rows', 'total']);
        $this->report('surgeries')->assertOk()->assertJsonStructure(['rows', 'total']);
        $this->report('dns')->assertOk()->assertJsonStructure(['kpis', 'ward_census', 'clinics']);
        $this->report('dns-drill-down', ['metric' => 'gopd', 'per_page' => 5])->assertOk()->assertJsonStructure(['records', 'total_records', 'last_page']);
        foreach (['summary', 'enrollments', 'anc_visits', 'deliveries', 'babies', 'postnatal'] as $sub) {
            $this->report('maternity', ['sub_category' => $sub])->assertOk()->assertJsonStructure(['summary']);
        }
    }

    public function test_lists_are_cut_into_pages_and_searchable()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $page = $this->report('referrals', ['per_page' => 2])->assertOk()->json('rows');
        $this->assertLessThanOrEqual(2, count($page['rows']));
        if ($page['total'] > 2) {
            $this->assertSame(2, count($page['rows']));
            $second = $this->report('referrals', ['per_page' => 2, 'page' => 2])->json('rows');
            $this->assertNotSame($page['rows'][0]['id'], $second['rows'][0]['id']);
        }
        $none = $this->report('referrals', ['search' => 'zzzz-no-such-text'])->json('rows');
        $this->assertSame(0, $none['total']);
    }

    public function test_diagnosis_search_needs_two_characters_and_drops_the_encounter_dump()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $this->report('diagnosis', ['keyword' => 'a'])->assertStatus(422);
        $res = $this->report('diagnosis', ['keyword' => 'malaria', 'per_page' => 5])->assertOk()->json();
        $this->assertLessThanOrEqual(5, count($res['rows']));
        foreach ($res['rows'] as $r) {
            $this->assertArrayNotHasKey('encounters', $r);
            $this->assertArrayHasKey('total_encounters', $r);
        }
        if ($res['rows']) {
            $this->report('diagnosis-encounters', ['icd_code' => $res['rows'][0]['icd_code'], 'diagnosis_name' => $res['rows'][0]['diagnosis'], 'per_page' => 5])
                ->assertOk()->assertJsonStructure(['rows', 'total']);
        }
    }

    public function test_health_records_reports_are_trimmed_to_the_webs_columns()
    {
        Sanctum::actingAs($this->staff('RECEPTIONIST'));
        $q = '?date_from=2020-01-01&date_to=2030-12-31&draw=1&start=0&length=3';
        $h = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->getJson('/api/mobile/reception/reports/statistics' . $q, $h)->assertOk()->assertJsonStructure(['new_registrations', 'total_queued', 'top_clinics']);
        $this->getJson('/api/mobile/reception/reports/chart-data' . $q, $h)->assertOk()->assertJsonStructure(['registration_trends', 'hmo_distribution', 'peak_hours']);
        foreach (['registrations' => 'patient_name', 'queue' => 'clinic', 'visits' => 'reason'] as $report => $column) {
            $page = $this->getJson("/api/mobile/reception/reports/{$report}" . $q, $h)->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'data'])->json();
            $this->assertLessThanOrEqual(3, count($page['data']));
            foreach ($page['data'] as $row) {
                $this->assertArrayHasKey($column, $row);
                $this->assertArrayNotHasKey('wecare_sync_uuid', $row);
                $this->assertArrayNotHasKey('patient', $row);
            }
        }
        Sanctum::actingAs($this->staff('BILLER'));
        $this->getJson('/api/mobile/reception/reports/statistics', $h)->assertStatus(403);
    }

    public function test_maternity_reports_the_web_view_uses_all_answer()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $q = '?date_from=2020-01-01&date_to=2030-12-31';
        foreach (['summary', 'delivery-stats', 'anc-defaulters', 'high-risk-register', 'immunization-coverage', 'admissions-stats'] as $report) {
            $this->getJson("/api/mobile/maternity/reports/{$report}" . $q, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        }
    }

    public function test_pharmacy_aggregate_and_audit_routes_follow_the_webs_guards()
    {
        $h = ['X-Requested-With' => 'XMLHttpRequest'];
        $q = '?store_id=1&mode=given&group_by=category&start_date=2020-01-01&end_date=2030-12-31';
        Sanctum::actingAs($this->staff('ADMIN'));
        $this->getJson('/api/mobile/pharmacy/reports/summary' . $q, $h)->assertOk();
        $this->getJson('/api/mobile/pharmacy/reports/export-stock?stock_level=all', $h)->assertOk();
        // the web's inventory-reports routes are for SUPERADMIN, ADMIN, STORE and ACCOUNTS; the app mirrors that
        Sanctum::actingAs($this->staff('BILLER'));
        $this->getJson('/api/mobile/pharmacy/reports/summary' . $q, $h)->assertStatus(403);
    }

    public function test_drill_downs_are_counted_in_sql_and_pages_do_not_repeat()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $clinic = \App\Models\Clinic::where('status', 1)->value('id');
        if (!$clinic) {
            $this->markTestSkipped('No clinic.');
        }
        $one = $this->report('unit-visits', ['clinic_id' => $clinic, 'per_page' => 5, 'page' => 1])->assertOk()->json('drill_down');
        $two = $this->report('unit-visits', ['clinic_id' => $clinic, 'per_page' => 5, 'page' => 2])->json('drill_down');
        $this->assertLessThanOrEqual(5, count($one['rows']));
        $this->assertSame($one['total'], $two['total']);
        $ids = fn ($p) => array_map(fn ($r) => $r['patient_id'] . '|' . $r['date'], $p['rows']);
        // pages do not repeat a row (ties of the same minute may share a key, so only distinct keys are compared)
        $this->assertSame([], array_values(array_intersect(array_unique($ids($one)), array_unique($ids($two)))) ?: [], 'the second page repeats rows of the first');
        // a search sees every row, not just the page
        $this->report('unit-visits', ['clinic_id' => $clinic, 'search' => 'zzzz-none'])->assertOk()->assertJsonPath('drill_down.total', 0);
        // DNS drill-down: totals come from SQL; the page is what was asked for
        $d = $this->report('dns-drill-down', ['metric' => 'gopd', 'per_page' => 5, 'page' => 1])->assertOk()->json();
        $this->assertLessThanOrEqual(5, count($d['records']));
        $this->assertGreaterThanOrEqual(count($d['records']), $d['total_records']);
    }

    public function test_the_web_still_gets_whole_lists_when_it_does_not_ask_for_a_page()
    {
        $c = app(\App\Http\Controllers\ClinicalReportsController::class);
        $r = \Illuminate\Http\Request::create('/x', 'GET', self::Q + ['clinic_id' => \App\Models\Clinic::value('id')]);
        $d = $c->getUnitVisits($r)->getData(true);
        $this->assertArrayNotHasKey('drill_total', $d);
        $m = app(\App\Http\Controllers\MaternityWorkbenchController::class);
        $this->assertArrayNotHasKey('total', $m->getAncDefaulters(\Illuminate\Http\Request::create('/x', 'GET'))->getData(true));
    }

    public function test_maternity_queues_are_paged_on_request_and_whole_otherwise()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $whole = $this->getJson('/api/mobile/maternity/queue/active-anc')->assertOk()->json();
        $this->assertTrue(array_is_list($whole), 'without per_page the queue is the plain list the web reads');
        $page = $this->getJson('/api/mobile/maternity/queue/active-anc?page=1&per_page=5')->assertOk()->json();
        $this->assertLessThanOrEqual(5, count($page['rows']));
        $this->assertSame(count($whole), $page['total']);
        $this->assertSame(array_slice(array_column($whole, 'id'), 0, 5), array_column($page['rows'], 'id'));
        $this->getJson('/api/mobile/maternity/queue/high-risk?page=1&per_page=5&search=zzzz-none')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_nursing_admitted_patients_page_on_request_and_pages_cover_the_whole_list()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $whole = $this->getJson('/api/mobile/nursing/admitted-patients')->assertOk()->json();
        $this->assertTrue(array_is_list($whole));
        $ids = [];
        for ($p = 1; $p <= (int) ceil(max(count($whole), 1) / 5); $p++) {
            $page = $this->getJson("/api/mobile/nursing/admitted-patients?page={$p}&per_page=5")->assertOk()->json();
            $this->assertSame(count($whole), $page['total']);
            $ids = array_merge($ids, array_column($page['rows'], 'admission_id'));
        }
        $expected = array_column($whole, 'admission_id');
        sort($ids);
        sort($expected);
        $this->assertSame($expected, $ids, 'pages together are the whole list, no row repeated or missing');
    }

    public function test_referrals_carry_their_rows_in_the_page_the_app_reads()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $d = $this->report('referrals', ['per_page' => 5])->assertOk()->json();
        $this->assertIsArray($d['rows']['rows'] ?? null, 'the app reads rows.rows and rows.total');
        $this->assertArrayHasKey('total', $d['rows']);
        $this->assertCount(min(5, $d['rows']['total']), $d['rows']['rows']);
    }

    public function test_vaccinations_carry_their_table_rows_in_the_page_the_app_reads()
    {
        Sanctum::actingAs($this->staff('ADMIN'));
        $d = $this->report('vaccinations', ['per_page' => 5])->assertOk()->json();
        $this->assertIsArray($d['rows']['rows'] ?? null);
        $this->assertArrayHasKey('total', $d['rows']);
        $this->assertArrayHasKey('byVaccine', $d, 'the chart data stays beside the page');
    }
}
