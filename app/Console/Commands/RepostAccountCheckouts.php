<?php

namespace App\Console\Commands;

use App\Models\Accounting\JournalEntry;
use App\Models\Payment;
use App\Observers\Accounting\PaymentObserver;
use App\Services\Accounting\AccountingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Checkouts paid from a patient's account (payment_type ACC_WITHDRAW, method ACCOUNT) were booked
 * DR 2200 Patient Deposits / CR Cash or Bank, as if money had been paid out, because the observer ran
 * before the bill lines were linked. This reverses each such entry and posts DR 2200 / CR Revenue on the
 * original date. Preview by default.
 */
class RepostAccountCheckouts extends Command
{
    protected $signature = 'accounting:repost-account-checkouts {--apply : Reverse and re-post (default is a preview)} {--payment=* : Only these payment ids}';

    protected $description = 'Re-post pay-from-account checkouts that were booked as cash paid out';

    public function handle(AccountingService $accounting): int
    {
        $apply = (bool) $this->option('apply');
        $userId = (int) (\App\Models\User::whereHas('roles', fn ($q) => $q->whereIn('name', ['SUPERADMIN', 'ADMIN']))->value('id') ?? 1);
        $count = 0;
        $total = 0.0;
        $failed = 0;

        $payments = Payment::where('payment_type', 'ACC_WITHDRAW')->where('payment_method', 'ACCOUNT')
            ->when($this->option('payment'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->orderBy('id')->get();
        foreach ($payments as $payment) {
            $entry = JournalEntry::with('lines.account')
                ->where('reference_type', Payment::class)->where('reference_id', $payment->id)
                ->where('status', '!=', 'reversed')->whereNull('reversed_by_id')->whereNull('reversal_of_id')
                ->whereDoesntHave('lines', fn ($l) => $l->where('credit', '>', 0)->whereHas('account', fn ($a) => $a->where('code', 'like', '4%')))
                ->whereHas('lines', fn ($l) => $l->where('credit', '>', 0)->whereHas('account', fn ($a) => $a->where('code', 'like', '10%')))
                ->latest('id')->first();
            if (!$entry) {
                continue;
            }
            $count++;
            $total += abs((float) $payment->total);
            $this->line(sprintf('Payment #%d  ₦%s  JE #%d  %s', $payment->id, number_format(abs((float) $payment->total), 2), $entry->id, $entry->entry_date?->format('Y-m-d') ?? ''));
            if (!$apply) {
                continue;
            }

            try {
                DB::transaction(function () use ($accounting, $entry, $payment, $userId) {
                    $date = $entry->entry_date?->format('Y-m-d');
                    $accounting->reverseEntry($entry, $userId, 'Pay-from-account checkout was booked as cash paid out; re-posted to revenue', $date);
                    app(PaymentObserver::class)->createPatientAccountJournalEntry($payment->fresh(), $date);
                });
            } catch (\Throwable $e) {
                $failed++;
                $this->error("  Payment #{$payment->id}: {$e->getMessage()}");
            }
        }

        $this->info(($apply ? 'Re-posted' : 'Would re-post') . " {$count} checkouts, ₦" . number_format($total, 2) . ($failed ? "; {$failed} failed" : '') . '.');
        if (!$apply && $count) {
            $this->comment('Run again with --apply to reverse and re-post them.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
