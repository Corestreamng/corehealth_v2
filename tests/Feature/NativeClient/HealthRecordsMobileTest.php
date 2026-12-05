<?php

namespace Tests\Feature\NativeClient;

use App\Models\Encounter;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * All Encounters and the NHMIS monthly report in the staff app: the web controllers answering JSON,
 * with the web's own restrictions.
 */
class HealthRecordsMobileTest extends TestCase
{
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private function as(string $role): User
    {
        $u = User::factory()->create(['status' => 1]);
        $u->assignRole($role);
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_all_encounters_lists_pages_and_opens_a_record()
    {
        $this->as('SUPERADMIN');
        $this->getJson('/api/mobile/encounters', self::AJAX)->assertOk()->assertJsonStructure(['clinics', 'hmos', 'doctors']);
        $r = $this->getJson('/api/mobile/encounters/list?draw=1&start=0&length=5&search[regex]=false&start_date=2020-01-01&end_date=2030-01-01', self::AJAX);
        $this->assertSame(200, $r->status(), substr($r->getContent(), 0, 300));
        $this->assertLessThanOrEqual(5, count($r->json('data')));
        if ($r->json('data')) {
            $r->assertJsonStructure(['data' => [['id', 'summary' => ['patient', 'payer', 'date', 'status', 'orders']]]]);
        }
        $this->assertSame([], $r->json('kpis'), 'a list page does not recompute the headline figures');
        $k = $this->getJson('/api/mobile/encounters/kpi-strip?start_date=2020-01-01&end_date=2030-01-01', self::AJAX);
        $this->assertSame(200, $k->status(), substr($k->getContent(), 0, 300));
        $this->assertArrayHasKey('kpis', $k->json());
        $id = Encounter::query()->value('id');
        if ($id) {
            $this->getJson("/api/mobile/encounters/details/{$id}", self::AJAX)->assertOk()->assertJsonStructure(['html', 'title']);
        }
    }

    public function test_the_optimised_figures_match_counting_the_long_way()
    {
        $this->as('SUPERADMIN');
        $range = 'start_date=2026-01-01&end_date=2030-01-01';
        $strip = collect($this->getJson("/api/mobile/encounters/kpi-strip?{$range}", self::AJAX)->json('kpis'))->pluck('value', 'label');
        $long = Encounter::query()->whereBetween('created_at', ['2026-01-01 00:00:00', '2030-01-01 23:59:59'])
            ->whereHas('patient', fn ($q) => $q->whereHas('encounters', null, '=', 1))->count();
        $this->assertSame(number_format($long), $strip['New patients']);
        $filtered = $this->getJson("/api/mobile/encounters/list?{$range}&draw=1&start=0&length=5&is_new_patient=1", self::AJAX)->json('recordsTotal');
        $this->assertSame($long, (int) $filtered);
    }

    public function test_a_prescription_is_flagged_on_its_encounter()
    {
        $this->as('SUPERADMIN');
        $rx = \App\Models\ProductRequest::query()->whereNotNull('encounter_id')->whereHas('encounter')->latest('id')->first();
        if (!$rx) {
            $this->markTestSkipped('no prescription with an encounter');
        }
        $e = Encounter::find($rx->encounter_id);
        $day = $e->created_at->toDateString();
        $rows = $this->getJson("/api/mobile/encounters/list?start_date={$day}&end_date={$day}&draw=1&start=0&length=200", self::AJAX)->json('data');
        $row = collect($rows)->firstWhere('id', $e->id);
        if ($row) {
            $this->assertStringContainsString('Rx', $row['summary']['orders']);
        }
    }

    public function test_the_nhmis_form_comes_as_data_and_compiles_saves_and_drills_down()
    {
        $this->as('SUPERADMIN');
        $r = $this->getJson('/api/mobile/nhmis?year=2019&month=1', self::AJAX);
        $this->assertSame(200, $r->status(), substr($r->getContent(), 0, 300));
        $this->assertCount(5, $r->json('pages'));
        $id = $r->json('report.id');
        $row = $r->json('pages.0.sections.0.rows.0');
        $this->assertSame('row_1', $row['id']);

        $c = $this->postJson('/api/mobile/nhmis/compile', ['year' => 2019, 'month' => 1], self::AJAX);
        $this->assertSame(200, $c->status(), substr($c->getContent(), 0, 300));
        $this->postJson('/api/mobile/nhmis/save-values', ['report_id' => $id, 'values' => ['row_1:total' => ['override_value' => 7, 'override_reason' => 'Register count']]], self::AJAX)->assertOk();
        $after = $this->getJson('/api/mobile/nhmis?year=2019&month=1', self::AJAX)->json('values');
        $this->assertSame(7.0, (float) $after['row_1:total']['final']);
        $this->assertTrue((bool) $after['row_1:total']['is_overridden']);

        $d = $this->getJson("/api/mobile/nhmis/drill-down?report_id={$id}&cell_key=row_1:total&per_page=5", self::AJAX);
        $this->assertSame(200, $d->status(), substr($d->getContent(), 0, 300));
        $this->assertArrayHasKey('records', $d->json());

        $this->postJson('/api/mobile/nhmis/update-status', ['report_id' => $id, 'status' => 'locked'], self::AJAX)->assertOk();
        $this->postJson('/api/mobile/nhmis/compile', ['year' => 2019, 'month' => 1], self::AJAX)->assertStatus(403);
    }

    public function test_the_nhmis_report_stays_closed_to_an_ordinary_receptionist()
    {
        $this->as('RECEPTIONIST');
        $this->getJson('/api/mobile/nhmis', self::AJAX)->assertStatus(403);
    }
}
