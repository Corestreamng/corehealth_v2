<?php

namespace Tests\Feature\Print;

use App\Models\Payment;
use App\Models\User;
use App\Services\Print\PdfRenderer;
use App\Services\Print\PdfUnavailable;
use App\Services\Print\TableText;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Printing and exports: one renderer, one table exporter, for web and staff app. */
class PrintAndExportTest extends TestCase
{
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const RANGE = 'start_date=2000-01-01&end_date=2030-01-01&draw=1&start=0&length=10';

    private function admin(): User
    {
        $u = User::factory()->create(['status' => 1]);
        $u->assignRole('SUPERADMIN');
        Sanctum::actingAs($u);

        return $u;
    }

    private function export(string $extra)
    {
        // Small rounds, so a file needs several of them
        config(['print.export_chunk' => 7]);

        return $this->get('/api/mobile/encounters/list?' . self::RANGE . '&' . $extra, self::AJAX);
    }

    public function test_a_csv_export_holds_every_filtered_row_not_just_the_page()
    {
        $this->admin();
        $total = (int) $this->export('')->json('recordsFiltered');
        $this->assertGreaterThan(14, $total, 'the test data needs more than two rounds of rows');
        $r = $this->export('_export=csv&_columns[]=summary.patient&_columns[]=summary.status&_columns[]=actions&_headings[]=Patient&_headings[]=Status&_headings[]=Actions');
        $this->assertSame(200, $r->getStatusCode(), substr((string) $r->getContent(), 0, 300));
        $this->assertSame((string) $total, $r->headers->get('X-Export-Rows'));
        $lines = file($r->baseResponse->getFile()->getPathname());
        $this->assertCount($total + 1, $lines);
        $this->assertStringContainsString('Patient,Status', $lines[0]);
        $this->assertStringNotContainsString('<', implode('', array_slice($lines, 1, 50)));
    }

    public function test_the_app_gets_an_excel_file_inside_json()
    {
        $this->admin();
        $r = $this->export('_export=xlsx&_wrap=1')->assertOk();
        $this->assertStringEndsWith('.xlsx', $r->json('name'));
        $this->assertStringStartsWith('PK', base64_decode($r->json('file')));
        $this->assertSame((int) $r->json('rows'), (int) $this->export('')->json('recordsFiltered'));
    }

    public function test_pdf_and_print_are_limited_and_say_what_to_do()
    {
        $this->admin();
        config(['print.pdf_row_limit' => 20]);
        $r = $this->export('_export=pdf')->assertStatus(422);
        $this->assertStringContainsString('Excel or CSV', $r->json('message'));
    }

    public function test_the_print_page_carries_the_hospital_letterhead()
    {
        $this->admin();
        $r = $this->export('_export=print&_title=Encounters')->assertOk();
        $this->assertStringContainsString(e(appsettings('site_name')), $r->getContent());
        $this->assertStringContainsString('window.print', $r->getContent());
    }

    public function test_an_export_obeys_the_routes_own_guard()
    {
        Sanctum::actingAs(User::factory()->create(['status' => 1]));
        $this->get('/api/mobile/encounters/list?' . self::RANGE . '&_export=csv', self::AJAX)->assertStatus(403);
    }

    public function test_an_ordinary_table_request_is_untouched()
    {
        $this->admin();
        $r = $this->export('')->assertOk();
        $this->assertCount(10, $r->json('data'));
    }

    public function test_cells_become_plain_text_and_never_formulas()
    {
        $this->assertSame('Ada Obi #12 HMO', TableText::plain('<div>Ada Obi<br><small>#12</small></div><span>HMO</span>'));
        $this->assertSame(1234.5, TableText::number('₦1,234.50'));
        $this->assertNull(TableText::number('0803000000'), 'a phone number stays text');
        $this->assertNull(TableText::number('14-32-97'));
        $this->assertArrayNotHasKey('actions', TableText::columns(['name', 'actions'], ['Name', 'Actions'], []));
    }

    public function test_a_receipt_comes_back_as_a_pdf_on_both_papers()
    {
        if (!app(PdfRenderer::class)->binary()) {
            $this->markTestSkipped('no Chromium on this machine');
        }
        $this->admin();
        $payment = Payment::query()->whereNotNull('patient_id')->whereHas('product_or_service_request')->latest('id')->first();
        if (!$payment) {
            $this->markTestSkipped('no payment to print');
        }
        foreach (['a4', 'thermal'] as $paper) {
            $r = $this->postJson('/api/mobile/billing/print-receipt', ['patient_id' => $payment->patient_id, 'payment_ids' => [$payment->id], 'format' => 'pdf', 'paper' => $paper]);
            $this->assertSame(200, $r->getStatusCode(), substr($r->getContent(), 0, 300));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->postJson('/api/mobile/billing/print-receipt', ['patient_id' => $payment->patient_id, 'payment_ids' => [$payment->id]])->assertJsonStructure(['receipt_a4', 'receipt_thermal']);
    }

    public function test_without_chromium_a_table_pdf_is_still_made()
    {
        $this->admin();
        config(['print.chromium_path' => '/nonexistent/chromium']);
        $r = $this->export('_export=pdf&_columns[]=summary.patient&_headings[]=Patient')->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
        config(['print.pdf_row_limit_basic' => 5]);
        $this->export('_export=pdf')->assertStatus(422);
    }

    public function test_a_server_without_chromium_says_so()
    {
        config(['print.chromium_path' => '/nonexistent/chromium']);
        $this->expectException(PdfUnavailable::class);
        app(PdfRenderer::class)->a4('<p>x</p>');
    }
}
