<?php

namespace App\Observers\Accounting;

use App\Models\Accounting\Account;
use App\Models\StockBatchPayment;
use App\Services\Accounting\AccountingService;
use App\Services\Accounting\SubAccountService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

/**
 * Paying the supplier of a credit stock batch (no purchase order).
 *
 * DEBIT:  2100 Accounts Payable + supplier sub-account (the intake credited it)
 * CREDIT: the paying bank's GL account, or 1010 Cash in Hand
 */
class StockBatchPaymentObserver
{
    public function created(StockBatchPayment $payment): void
    {
        if ($payment->journal_entry_id) {
            return;
        }

        try {
            $batch = $payment->batch;
            $supplier = $payment->supplier ?? $batch?->supplier;
            $subAccount = $supplier ? App::make(SubAccountService::class)->getOrCreateSupplierSubAccount($supplier) : null;
            $apAccount = $subAccount ? Account::find($subAccount->account_id) : Account::where('code', '2100')->first();
            $cashAccount = $this->cashBankAccount($payment);

            if (!$apAccount || !$cashAccount) {
                Log::warning('StockBatchPaymentObserver: accounts not configured', ['payment_id' => $payment->id]);

                return;
            }

            $name = $supplier?->company_name ?? 'Supplier';
            $lines = [
                [
                    'account_id' => $apAccount->id,
                    'sub_account_id' => $subAccount?->id,
                    'debit_amount' => $payment->amount,
                    'credit_amount' => 0,
                    'description' => "AP cleared: batch {$batch?->batch_number} - {$name}",
                    'supplier_id' => $supplier?->id,
                    'product_id' => $batch?->product_id,
                    'category' => 'batch_payment',
                ],
                [
                    'account_id' => $cashAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $payment->amount,
                    'description' => 'Supplier payment via ' . str_replace('_', ' ', $payment->payment_method),
                    'supplier_id' => $supplier?->id,
                    'category' => 'batch_payment',
                ],
            ];

            $entry = App::make(AccountingService::class)->createAndPostAutomatedEntry(
                StockBatchPayment::class,
                $payment->id,
                "Supplier Payment | Batch: {$batch?->batch_number} | Supplier: {$name} | Amount: " . number_format($payment->amount, 2)
                    . ' | Method: ' . $payment->payment_method . ($payment->reference_number ? " | Ref: {$payment->reference_number}" : ''),
                $lines,
                $payment->payment_date?->toDateString()
            );

            $payment->journal_entry_id = $entry->id;
            $payment->saveQuietly();
        } catch (\Exception $e) {
            Log::error('StockBatchPaymentObserver: failed to post', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);
        }
    }

    protected function cashBankAccount(StockBatchPayment $payment): ?Account
    {
        if ($payment->bank_id && $payment->bank?->account_id) {
            return Account::find($payment->bank->account_id);
        }

        return Account::where('code', $payment->payment_method === 'cash' ? '1010' : '1020')->first();
    }
}
