<?php

namespace Tests\Feature\Billing;

use App\Models\Accounting\JournalEntry;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * A checkout paid from the patient's account (including an overdraft) is revenue taken against the
 * deposit liability: DR 2200 / CR revenue. It was booked as cash paid out (CR 1010) because the
 * observer ran before Billing linked the bill lines.
 */
class AccountCheckoutJournalTest extends TestCase
{
    protected function linesOf(Payment $payment): \Illuminate\Support\Collection
    {
        $entry = JournalEntry::with('lines.account')->where('reference_type', Payment::class)->where('reference_id', $payment->id)
            ->where('status', '!=', JournalEntry::STATUS_REVERSED)->whereNull('reversal_of_id')->latest('id')->first();
        $this->assertNotNull($entry, 'the payment is posted');

        return $entry->lines->map(fn ($l) => [$l->account->code, (float) $l->debit, (float) $l->credit]);
    }

    public function test_a_pay_from_account_checkout_is_revenue_not_cash_out(): void
    {
        $this->actingAs(User::factory()->create(['status' => 1, 'is_admin' => 1]));
        $payment = Payment::create([
            'patient_id' => Patient::query()->value('id'), 'user_id' => auth()->id(), 'total' => -71100,
            'reference_no' => 'TEST-ACC-' . uniqid(), 'payment_type' => 'ACC_WITHDRAW', 'payment_method' => 'ACCOUNT',
        ]);
        $lines = $this->linesOf($payment);
        $this->assertTrue($lines->contains(fn ($l) => $l[0] === '2200' && $l[1] == 71100), 'DR Patient Deposits');
        $this->assertTrue($lines->contains(fn ($l) => str_starts_with($l[0], '4') && $l[2] == 71100), 'CR revenue');
        $this->assertFalse($lines->contains(fn ($l) => str_starts_with($l[0], '10') && $l[2] > 0), 'no cash or bank leaves');
    }

    public function test_a_cash_withdrawal_still_pays_out_cash(): void
    {
        $this->actingAs(User::factory()->create(['status' => 1, 'is_admin' => 1]));
        $payment = Payment::create([
            'patient_id' => Patient::query()->value('id'), 'user_id' => auth()->id(), 'total' => -500,
            'reference_no' => 'TEST-WD-' . uniqid(), 'payment_type' => 'ACC_WITHDRAW', 'payment_method' => 'CASH',
        ]);
        $this->assertTrue($this->linesOf($payment)->contains(fn ($l) => str_starts_with($l[0], '10') && $l[2] == 500));
    }

    public function test_the_repost_command_corrects_an_old_checkout(): void
    {
        $this->actingAs(User::factory()->create(['status' => 1, 'is_admin' => 1]));
        // An old checkout, booked the wrong way (as a cash payout)
        $payment = Payment::create([
            'patient_id' => Patient::query()->value('id'), 'user_id' => auth()->id(), 'total' => -1200,
            'reference_no' => 'TEST-OLD-' . uniqid(), 'payment_type' => 'ACC_WITHDRAW', 'payment_method' => 'CASH',
        ]);
        $payment->payment_method = 'ACCOUNT';
        $payment->saveQuietly();

        Artisan::call('accounting:repost-account-checkouts', ['--apply' => true, '--payment' => [$payment->id]]);

        $lines = $this->linesOf($payment);
        $this->assertTrue($lines->contains(fn ($l) => str_starts_with($l[0], '4') && $l[2] == 1200), 'now revenue');
        $this->assertSame(1, JournalEntry::where('reference_type', Payment::class)->where('reference_id', $payment->id)->where('status', JournalEntry::STATUS_REVERSED)->count(), 'the wrong entry is reversed, not deleted');
    }
}
