<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\StockBatch;
use App\Services\SupplierBatchPayables;
use Illuminate\Http\Request;

/**
 * Accounts pays suppliers for credit batches received without a purchase order
 * (Aged Payables → Credit Batches). The web and the staff app use this controller.
 */
class SupplierBatchPaymentController extends Controller
{
    public const ROLES = ['SUPERADMIN', 'ADMIN', 'super-admin', 'ACCOUNTS', 'accounts'];

    public function __construct(protected SupplierBatchPayables $payables)
    {
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(self::ROLES), 403);

        $rows = $this->payables->outstanding(null, (int) $request->input('supplier_id') ?: null)->map(fn ($r) => [
            'batch_id' => $r['batch']->id,
            'batch_number' => $r['batch']->batch_number,
            'date' => $r['batch']->created_at?->format('Y-m-d'),
            'supplier_id' => $r['batch']->supplier_id,
            'supplier_name' => $r['batch']->supplier?->company_name,
            'product_name' => $r['batch']->product?->product_name,
            'store_name' => $r['batch']->store?->store_name,
            'quantity' => (int) $r['batch']->initial_qty,
            'unit_cost' => (float) $r['batch']->cost_price,
            'value' => $r['value'],
            'returned' => $r['returned'],
            'paid' => $r['paid'],
            'balance' => $r['balance'],
        ]);

        return response()->json(['data' => $rows->values(), 'total' => round($rows->sum('balance'), 2)]);
    }

    public function store(Request $request, StockBatch $batch)
    {
        abort_unless($request->user()->hasAnyRole(self::ROLES), 403);

        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bank_transfer,cheque',
            'bank_id' => 'required_unless:payment_method,cash|nullable|exists:banks,id',
            'payment_date' => 'nullable|date|before_or_equal:today',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $payment = $this->payables->pay($batch, $data, $request->user());
        $balance = $this->payables->balanceOf($batch->fresh())['balance'];

        return response()->json([
            'success' => true,
            'message' => 'Payment of ₦' . number_format($payment->amount, 2) . " recorded for batch {$batch->batch_number}. Balance: ₦" . number_format($balance, 2) . '.',
            'payment_id' => $payment->id,
            'journal_entry_id' => $payment->fresh()->journal_entry_id,
            'balance' => $balance,
        ]);
    }
}
