<?php

namespace Tests\Feature\Print;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Every printable document the web has, as the staff app asks for it (`_document=1`): either a self-contained
 * page for the device to draw, or the file the server builds. A document with no record in the test data is
 * reported as skipped, so the gaps are visible.
 */
class NativeDocumentsTest extends TestCase
{
    private function admin(): User
    {
        $u = User::factory()->create(['status' => 1]);
        $u->assignRole('SUPERADMIN');
        Sanctum::actingAs($u);

        return $u;
    }

    private function id(string $table, ?callable $where = null): ?int
    {
        $q = DB::table($table);
        if ($where) {
            $where($q);
        }

        return $q->orderByDesc('id')->value('id');
    }

    public function documents(): array
    {
        $range = 'start_date=2000-01-01&end_date=2030-01-01&date_from=2000-01-01&date_to=2030-01-01';

        return [
            'receipt' => ['post', 'billing/print-receipt', 'receipt'],
            'invoice' => ['post', 'billing/print-invoice', 'invoice'],
            'account statement' => ['post', 'billing/patient/{statementPatient}/generate-statement', 'statement'],
            'deposit receipt' => ['get', 'billing/print-deposit-receipt/{deposit}', null],
            'accounting deposit receipt' => ['get', 'print/patient-deposit-receipt/{deposit}', null],
            'admission bill' => ['get', 'print/admission-bill/{admission}', null],
            'my transactions' => ['get', "billing/my-transactions?action=print&{$range}", null],
            'payslip' => ['get', 'hr/payroll/{batch}/payslip/{item}/print', null],
            'antenatal card' => ['get', 'maternity/enrollment/{enrollment}/print-anc-card', null],
            'road to health card' => ['get', 'maternity/enrollment/{enrollment}/print-road-health-card', null],
            'prescription slip' => ['post', 'pharmacy/print-prescription-slip', 'slip'],
            'NHMIS form' => ['get', 'nhmis?year=2019&month=1&action=print', null],
            'clinical DNS report' => ['get', "print/clinical-reports/dns?{$range}", null],
            'credit note' => ['get', 'print/credit-notes/{creditNote}/print', null],
            'cost centres' => ['get', 'print/cost-centers/export-pdf', null],
            'KPI report' => ['get', 'print/kpi/export-pdf', null],
            'patient deposits' => ['get', 'print/patient-deposits/export?format=pdf', null],
            'bank statement' => ['get', "print/reports/bank-statement?bank_account_id={bankAccount}&export=pdf&{$range}", null],
            'procedure record' => ['get', 'print/procedures/{procedure}', null],
            'procedure note' => ['get', 'print/procedures/{procedure}/note', null],
            'my stock' => ['get', "print/my-stock?store_id={store}", null],
            'inventory summary' => ['get', "print/inventory-summary?mode=given&group_by=product&{$range}", null],
            'locum pass' => ['get', 'print/locum-pass/{pass}', null],
            'medical report' => ['get', 'print/medical-reports/{medicalReport}', null],
            'outreach report' => ['get', "print/outreach-report?{$range}", null],
            'pharmacy executive summary' => ['get', "print/pharmacy-executive-summary?{$range}", null],
            'pharmacy stock' => ['get', 'print/pharmacy-stock', null],
            'lab result sheet' => ['get', 'print/service-requests/{labRequest}', null],
            'imaging result sheet' => ['get', 'print/imaging-requests/{imagingRequest}', null],
            'services rendered' => ['get', 'print/patient-services-rendered/{statementPatient}', null],
            'referral letter' => ['get', 'print/referrals/{referral}/letter', null],
        ];
    }

    private function resolve(string $path, array &$body, ?string $kind): ?string
    {
        $billed = DB::table('product_or_service_requests as r')->join('patients as p', 'p.user_id', '=', 'r.user_id')->orderByDesc('r.id');
        if ($kind === 'receipt') {
            $pay = DB::table('payments as y')->join('product_or_service_requests as r', 'r.payment_id', '=', 'y.id')->whereNotNull('y.patient_id')->orderByDesc('y.id')->first(['y.id', 'y.patient_id']);
            if (!$pay) {
                return null;
            }
            $body = ['patient_id' => $pay->patient_id, 'payment_ids' => [$pay->id]];
        }
        if ($kind === 'invoice') {
            $row = (clone $billed)->whereNull('r.payment_id')->first(['r.id', 'p.id as patient_id']);
            if (!$row) {
                return null;
            }
            $body = ['patient_id' => $row->patient_id, 'item_ids' => [$row->id]];
        }
        if ($kind === 'statement') {
            $body = ['date_from' => '2000-01-01', 'date_to' => '2030-01-01'];
        }
        if ($kind === 'slip') {
            $rx = DB::table('product_requests')->whereNotNull('patient_id')->whereNull('deleted_at')->orderByDesc('id')->first(['id', 'patient_id']);
            if (!$rx) {
                return null;
            }
            $body = ['product_request_ids' => [$rx->id]];
        }
        $item = DB::table('payroll_items')->orderByDesc('id')->first(['id', 'payroll_batch_id']);
        $values = [
            'statementPatient' => fn () => (clone $billed)->value('p.id'),
            'deposit' => fn () => $this->id('patient_deposits'),
            'admission' => fn () => $this->id('admission_requests'),
            'batch' => fn () => $item?->payroll_batch_id,
            'item' => fn () => $item?->id,
            'enrollment' => fn () => $this->id('maternity_enrollments'),
            'creditNote' => fn () => $this->id('credit_notes'),
            'bankAccount' => fn () => $this->id('accounts', fn ($q) => $q->where('is_bank_account', true)),
            'procedure' => fn () => $this->id('procedures'),
            'pass' => fn () => $this->id('locum_passes'),
            'store' => fn () => $this->id('stores'),
            'medicalReport' => fn () => $this->id('medical_reports'),
            'labRequest' => fn () => $this->id('lab_service_requests', fn ($q) => $q->whereNotNull('result')),
            'imagingRequest' => fn () => $this->id('imaging_service_requests', fn ($q) => $q->whereNotNull('result')),
            'referral' => fn () => $this->id('specialist_referrals'),
        ];
        foreach ($values as $name => $get) {
            if (str_contains($path, "{{$name}}")) {
                $v = $get();
                if (!$v) {
                    return null;
                }
                $path = str_replace("{{$name}}", (string) $v, $path);
            }
        }

        return $path;
    }

    /** @dataProvider documents */
    public function test_the_app_gets_something_it_can_print(string $method, string $path, ?string $kind)
    {
        $this->admin();
        $body = [];
        $path = $this->resolve($path, $body, $kind);
        if ($path === null) {
            $this->markTestSkipped('no record of this kind in the test data');
        }
        $url = '/api/mobile/' . $path . (str_contains($path, '?') ? '&' : '?') . '_document=1';
        $r = $method === 'post' ? $this->post($url, $body, ['Accept' => 'application/json']) : $this->get($url, ['Accept' => 'application/json']);

        $this->assertSame(200, $r->getStatusCode(), $url . ' → ' . substr(preg_replace('/\s+/', ' ', strip_tags((string) $r->getContent())), 0, 300));
        $type = (string) $r->headers->get('Content-Type');
        if (!str_contains($type, 'json')) {
            $this->assertMatchesRegularExpression('#pdf|sheet|csv|excel#i', $type . ' ' . $r->headers->get('Content-Disposition'), $url);

            return;
        }
        $this->assertSame('html', $r->json('kind'), substr($r->getContent(), 0, 300));
        $this->assertGreaterThan(30, $r->json('paper.print_mm'));
        $pages = array_filter([$r->json('a4'), $r->json('thermal')]);
        $this->assertNotEmpty($pages);
        foreach ($pages as $html) {
            // Nothing on the page needs this server (a device draws it without a session)
            $this->assertDoesNotMatchRegularExpression('#<(img|script)\b[^>]*\bsrc=["\'](https?://(localhost|127\.0\.0\.1)|/)[^"\']*["\']#i', $html, $url);
            $this->assertDoesNotMatchRegularExpression('#<link\b[^>]*rel=["\']stylesheet["\'][^>]*href=["\'](https?://(localhost|127\.0\.0\.1)|/)#i', $html, $url);
        }
    }

    public function test_a_document_keeps_the_web_guard()
    {
        Sanctum::actingAs(User::factory()->create(['status' => 1]));
        $this->getJson('/api/mobile/print/inventory-summary?_document=1')->assertStatus(403);
        $this->getJson('/api/mobile/print/pharmacy-stock?_document=1')->assertStatus(403);
    }
}
