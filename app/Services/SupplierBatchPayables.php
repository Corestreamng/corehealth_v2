<?php

namespace App\Services;

use App\Models\StockBatch;
use App\Models\StockBatchPayment;
use App\Models\StockBatchReturn;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the hospital owes suppliers for stock batches received on credit without a purchase order
 * (tally card → Add Batch → On Credit), and paying it.
 *
 * Owed = cost × quantity received − approved returns settled as an AP credit note − payments.
 */
class SupplierBatchPayables
{
    /**
     * Credit batches with a balance, oldest first. Each row: batch, supplier, value, returned, paid, balance.
     */
    public function outstanding(?Carbon $asOf = null, ?int $supplierId = null): Collection
    {
        $batches = StockBatch::with(['supplier', 'product', 'store'])
            ->where('source', StockBatch::SOURCE_MANUAL)
            ->where('acquisition_type', StockBatch::ACQUISITION_CREDIT)
            ->where(fn ($q) => $q->where('is_donation', false)->orWhereNull('is_donation'))
            ->whereNull('voided_at')
            ->whereNotNull('journal_entry_id')
            ->where('cost_price', '>', 0)
            ->when($asOf, fn ($q) => $q->where('created_at', '<=', $asOf))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderBy('created_at')
            ->get();

        return $this->withBalances($batches)->filter(fn ($row) => $row['balance'] > 0.009)->values();
    }

    public function balanceOf(StockBatch $batch): array
    {
        return $this->withBalances(collect([$batch]))->first();
    }

    protected function withBalances(Collection $batches): Collection
    {
        $ids = $batches->pluck('id');
        $paid = StockBatchPayment::whereIn('stock_batch_id', $ids)->groupBy('stock_batch_id')
            ->selectRaw('stock_batch_id, SUM(amount) as total')->pluck('total', 'stock_batch_id');
        $returned = StockBatchReturn::whereIn('stock_batch_id', $ids)
            ->where('status', 'approved')->where('settlement_type', 'ap_credit_note')
            ->groupBy('stock_batch_id')->selectRaw('stock_batch_id, SUM(total_value) as total')->pluck('total', 'stock_batch_id');

        return $batches->map(function (StockBatch $batch) use ($paid, $returned) {
            $value = round((float) $batch->cost_price * (int) $batch->initial_qty, 2);
            $ret = round((float) ($returned[$batch->id] ?? 0), 2);
            $pd = round((float) ($paid[$batch->id] ?? 0), 2);

            return [
                'batch' => $batch,
                'value' => $value,
                'returned' => $ret,
                'paid' => $pd,
                'balance' => round(max(0, $value - $ret - $pd), 2),
            ];
        });
    }

    /**
     * Pay the supplier of a credit batch (all or part of its balance).
     */
    public function pay(StockBatch $batch, array $data, User $payer): StockBatchPayment
    {
        return DB::transaction(function () use ($batch, $data, $payer) {
            StockBatch::whereKey($batch->id)->lockForUpdate()->first();
            if ($batch->source !== StockBatch::SOURCE_MANUAL || $batch->acquisition_type !== StockBatch::ACQUISITION_CREDIT || $batch->voided_at) {
                throw ValidationException::withMessages(['amount' => 'Only a credit batch received without a purchase order is paid here.']);
            }
            $balance = $this->balanceOf($batch)['balance'];
            $amount = round((float) $data['amount'], 2);
            if ($amount > $balance + 0.009) {
                throw ValidationException::withMessages(['amount' => 'The batch balance is ₦' . number_format($balance, 2) . '.']);
            }

            return StockBatchPayment::create([
                'stock_batch_id' => $batch->id,
                'supplier_id' => $batch->supplier_id,
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'bank_id' => $data['payment_method'] === 'cash' ? null : ($data['bank_id'] ?? null),
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'paid_by' => $payer->id,
            ]);
        });
    }
}
