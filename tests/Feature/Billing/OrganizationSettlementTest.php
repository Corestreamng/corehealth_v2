<?php

namespace Tests\Feature\Billing;

use App\Models\Accounting\JournalEntry;
use App\Models\Bank;
use App\Models\Organization;
use App\Models\OrganizationBill;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Settling an organisation's bills used to fail on every attempt (it wrote a `balance` column the
 * organisations table does not have), so nothing an organisation paid could be recorded.
 */
class OrganizationSettlementTest extends TestCase
{
    public function test_a_part_payment_clears_the_receivable_and_leaves_the_rest_outstanding(): void
    {
        $admin = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'SUPERADMIN', 'guard_name' => 'web']));
        $this->actingAs($admin);

        $org = Organization::create(['name' => 'Settlement Test Ltd', 'status' => true]);
        $bill = OrganizationBill::create([
            'patient_id' => Patient::query()->value('id'), 'organization_id' => $org->id,
            'payment_id' => Payment::query()->value('id'), 'total_amount' => 20735, 'discount_amount' => 0,
            'outstanding_amount' => 20735, 'status' => 'pending',
        ]);
        $this->assertEquals(20735, $org->fresh()->balance, 'the balance is what its bills still owe');

        $bank = Bank::query()->first();
        $r = $this->post(route('organizations.settle', $org->id), [
            'bill_ids' => [$bill->id], 'payment_method' => 'TRANSFER', 'bank_id' => $bank->id,
            'amount_paid' => 15000, 'discount_amount' => 0, 'notes' => 'Part payment',
        ]);
        $r->assertSessionHas('success');

        $bill->refresh();
        $this->assertEquals(5735, (float) $bill->outstanding_amount);
        $this->assertSame('pending', $bill->status);
        $this->assertEquals(5735, $org->fresh()->balance);

        $payment = Payment::find($bill->settlement_payment_id);
        $this->assertEquals(15000, (float) $payment->total);
        $entry = JournalEntry::where('reference_type', Payment::class)->where('reference_id', $payment->id)->first();
        $this->assertNotNull($entry, 'the settlement is posted');
        $this->assertStringContainsString('Settlement Test Ltd', $entry->description);
        $ar = $entry->lines()->whereHas('account', fn ($a) => $a->where('code', '1131'))->sum('credit');
        $this->assertEquals(15000, (float) $ar, 'Accounts Receivable - Organisations is credited');
        $this->assertEquals($entry->lines()->sum('debit'), $entry->lines()->sum('credit'));

        // Aged receivables lists what the organisation still owes, by bill, and counts it once
        $report = app(\App\Services\Accounting\ReportService::class)->getAgedReceivables(now()->toDateString());
        $row = collect($report['categories']['organization_receivables']['details'])->firstWhere('id', $bill->id);
        $this->assertNotNull($row);
        $this->assertSame('Settlement Test Ltd', $row['name']);
        $this->assertEquals(5735, $row['amount']);
        $this->assertEquals(15000, $row['paid']);
        $glCodes = collect($report['categories']['gl_receivables']['details'])->pluck('account_code')->all();
        $this->assertEmpty(array_intersect($glCodes, ['1130', '1131']), 'staff and organisation control accounts are not added a second time');

        $page = $this->get(route('accounting.reports.aged-receivables'));
        $this->assertSame(200, $page->status(), substr(strip_tags($page->getContent()), 0, 300));
        $page->assertSee('Organisation Receivables')->assertSee('Settlement Test Ltd');
    }
}
