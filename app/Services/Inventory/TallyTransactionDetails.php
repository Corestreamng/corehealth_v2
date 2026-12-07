<?php

namespace App\Services\Inventory;

use App\Models\Accounting\JournalEntry;
use App\Models\ImmunizationRecord;
use App\Models\MedicationAdministration;
use App\Models\Patient;
use App\Models\PharmacyReturn;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductRequest;
use App\Models\PurchaseOrder;
use App\Models\StockBatch;
use App\Models\StockBatchTransaction;
use App\Models\StockUtilization;
use App\Models\StoreRequisition;
use App\Models\User;

/**
 * Everything worth knowing about one tally-card line: the movement, its batch, the document that
 * caused it (requisition, bill, dispense, utilisation, PO…), the patient, the ledger entries and
 * the Ops Audit status. Feeds the tally card's "Details" panel.
 */
class TallyTransactionDetails
{
    public function for(StockBatchTransaction $tx): array
    {
        $tx->loadMissing(['stockBatch.product', 'stockBatch.store', 'stockBatch.supplier', 'performer']);
        $batch = $tx->stockBatch;
        $qty = abs((int) $tx->qty);
        $cost = (float) ($batch->cost_price ?? 0);

        return [
            'movement' => [
                'id' => $tx->id,
                'date' => $tx->created_at?->format('d M Y H:i'),
                'type' => $tx->type_label ?? ucwords(str_replace('_', ' ', $tx->type)),
                'direction' => in_array($tx->type, ['in', 'return'], true) ? 'in' : ($tx->type === 'adjustment' ? 'adjustment' : 'out'),
                'qty' => $qty,
                'unit' => $batch?->product?->base_unit_name ?? 'unit',
                'unit_cost' => $cost,
                'value' => round($qty * $cost, 2),
                'batch_balance_after' => $tx->balance_after,
                'performed_by' => $this->name($tx->performer),
                'notes' => $tx->notes,
                'voided' => (bool) ($tx->is_voided || $tx->voided_at),
                'void_reason' => $tx->void_reason,
            ],
            'batch' => $batch ? [
                'id' => $batch->id,
                'number' => $batch->batch_number,
                'name' => $batch->batch_name,
                'product' => $batch->product?->product_name,
                'product_code' => $batch->product?->product_code,
                'store' => $batch->store?->store_name,
                'supplier' => $batch->supplier?->company_name,
                'source' => $batch->source ? ucwords(str_replace('_', ' ', $batch->source)) : null,
                'acquisition' => $this->acquisition($batch),
                'received' => $batch->received_date?->format('d M Y'),
                'expiry' => $batch->expiry_date?->format('d M Y'),
                'unit_cost' => $cost,
                'initial_qty' => (int) $batch->initial_qty,
                'current_qty' => (int) $batch->current_qty,
                'donation' => (bool) $batch->is_donation,
            ] : null,
            'reference' => $this->reference($tx),
            'journals' => $this->journals($tx),
            'audit' => [
                'audited' => (bool) $tx->is_audited,
                'audited_by' => $this->name(User::find($tx->audited_by)),
                'audited_at' => optional($tx->audited_at)->format('d M Y H:i'),
                'queried' => (bool) $tx->is_queried,
                'query_notes' => $tx->query_notes,
                'resolved' => (bool) $tx->query_resolved_at,
                'resolution' => $tx->query_resolution_notes,
            ],
        ];
    }

    protected function acquisition(StockBatch $batch): ?string
    {
        if ($batch->is_donation) {
            return 'Donation (no cost, no journal)';
        }

        return match ($batch->acquisition_type) {
            'credit' => $batch->source === 'manual' ? 'On credit (Accounts Payable)' : null,
            'cash' => 'Cash / petty cash',
            'opening_stock' => 'Opening stock (equity)',
            default => null,
        };
    }

    protected function reference(StockBatchTransaction $tx): ?array
    {
        $type = class_basename($tx->reference_type ?? '');
        $id = $tx->reference_id;

        switch ($type) {
            case 'StoreRequisition':
                $r = StoreRequisition::with(['fromStore', 'toStore', 'requester', 'approver', 'fulfiller'])->find($id);

                return $r ? [
                    'kind' => 'Requisition',
                    'title' => $r->requisition_number,
                    'url' => route('inventory.requisitions.show', $r->id),
                    'fields' => [
                        'Status' => ucfirst($r->status),
                        'From' => $r->fromStore?->store_name,
                        'To' => $r->toStore?->store_name,
                        'Requested by' => $this->name($r->requester) . ' · ' . $r->created_at?->format('d M Y H:i'),
                        'Approved by' => $r->approver ? $this->name($r->approver) . ' · ' . optional($r->approved_at)->format('d M Y H:i') : null,
                        'Fulfilled by' => $r->fulfiller ? $this->name($r->fulfiller) . ' · ' . optional($r->fulfilled_at)->format('d M Y H:i') : null,
                        'Request notes' => $r->request_notes,
                    ],
                ] : null;

            case 'ProductOrServiceRequest':
                $p = ProductOrServiceRequest::with(['product.price', 'service.price', 'payment'])->find($id);
                if (!$p) {
                    return null;
                }
                $patient = Patient::with('user')->where('user_id', $p->user_id)->first();

                return [
                    'kind' => 'Clinical bill',
                    'title' => 'Bill line #' . $p->id,
                    'url' => null,
                    'patient' => $this->patient($patient),
                    'fields' => [
                        'Item' => $p->product?->product_name ?? $p->service?->service_name,
                        'Quantity' => $p->qty,
                        'Patient pays' => '₦' . number_format($p->effectivePayable(), 2),
                        'HMO covers' => (float) $p->claims_amount > 0 ? '₦' . number_format($p->claims_amount, 2) : null,
                        'Billing' => $p->payment_id ? 'Paid (' . ($p->payment?->payment_type ?? 'payment') . ' #' . $p->payment_id . ')' : 'Not yet paid',
                        'Billed by' => $this->name(User::find($p->staff_user_id)),
                    ],
                ];

            case 'ProductRequest':
                $p = ProductRequest::with(['patient.user', 'product'])->find($id);

                return $p ? [
                    'kind' => 'Pharmacy dispense',
                    'title' => 'Prescription #' . $p->id,
                    'url' => null,
                    'patient' => $this->patient($p->patient),
                    'fields' => [
                        'Drug' => $p->product?->product_name,
                        'Quantity' => $p->qty,
                        'Dose' => $p->dose,
                        'Prescribed by' => $this->name(User::find($p->doctor_id)),
                        'Dispensed by' => $this->name(User::find($p->dispensed_by)),
                        'Dispensed on' => $p->dispense_date ? \Carbon\Carbon::parse($p->dispense_date)->format('d M Y H:i') : null,
                    ],
                ] : null;

            case 'StockUtilization':
                $u = StockUtilization::with(['patient.user'])->find($id);

                return $u ? [
                    'kind' => $u->utilization_type === 'internal' ? 'Departmental use' : 'Used on a patient',
                    'title' => 'Utilisation #' . $u->id,
                    'url' => null,
                    'patient' => $this->patient($u->patient),
                    'fields' => [
                        'Reason' => $u->reason,
                        'Quantity' => $u->qty . ($u->unit ? ' ' . $u->unit : ''),
                        'Billed to patient' => $u->utilization_type === 'patient' ? ($u->is_billed ? 'Yes' : 'No') : null,
                        'Period' => $u->start_date ? trim($u->start_date . ' → ' . ($u->end_date ?? '')) : null,
                        'Recorded by' => $this->name(User::find($u->created_by)),
                        'Notes' => $u->notes,
                    ],
                ] : null;

            case 'MedicationAdministration':
                $m = $id ? MedicationAdministration::with(['patient.user'])->find($id)
                    // older doses did not record their id: match on batch and time
                    : MedicationAdministration::with(['patient.user'])->where('dispensed_from_batch_id', $tx->stock_batch_id)
                        ->whereBetween('created_at', [$tx->created_at->copy()->subSeconds(10), $tx->created_at->copy()->addSeconds(10)])->first();

                return [
                    'kind' => 'Drug chart dose (ward stock)',
                    'title' => $m ? 'Administration #' . $m->id : 'Drug chart dose',
                    'url' => null,
                    'patient' => $this->patient($m?->patient),
                    'fields' => $m ? [
                        'Dose' => $m->dose,
                        'Route' => $m->route,
                        'Given at' => $m->administered_at ? \Carbon\Carbon::parse($m->administered_at)->format('d M Y H:i') : null,
                        'Given by' => $this->name(User::find($m->administered_by)),
                        'Billed' => $m->product_or_service_request_id ? 'Yes, bill line #' . $m->product_or_service_request_id : 'No',
                        'Comment' => $m->comment,
                    ] : [],
                ];

            case 'PurchaseOrder':
                $po = PurchaseOrder::with('supplier')->find($id);

                return $po ? [
                    'kind' => 'Purchase order receipt',
                    'title' => $po->po_number,
                    'url' => route('inventory.purchase-orders.show', $po->id),
                    'fields' => [
                        'Supplier' => $po->supplier?->company_name,
                        'Status' => ucwords(str_replace('_', ' ', $po->status)),
                        'Payment' => ucwords(str_replace('_', ' ', (string) $po->payment_status)),
                        'Total' => '₦' . number_format($po->total_amount, 2),
                        'Paid' => '₦' . number_format($po->amount_paid, 2),
                    ],
                ] : null;

            case 'PharmacyReturn':
                $r = PharmacyReturn::with(['patient.user'])->find($id);

                return $r ? [
                    'kind' => 'Drug returned by patient',
                    'title' => 'Return #' . $r->id,
                    'url' => null,
                    'patient' => $this->patient($r->patient),
                    'fields' => [
                        'Returned' => $r->qty_returned . ' of ' . $r->original_qty,
                        'Condition' => ucfirst((string) $r->return_condition),
                        'Reason' => $r->return_reason,
                        'Back on the shelf' => $r->restock ? 'Yes' : 'No',
                        'Refund' => '₦' . number_format($r->refund_amount, 2),
                        'Status' => ucfirst((string) $r->status),
                    ],
                ] : null;

            case 'ImmunizationRecord':
                $i = ImmunizationRecord::with(['patient.user'])->find($id);

                return $i ? [
                    'kind' => 'Immunisation',
                    'title' => 'Immunisation #' . $i->id,
                    'url' => null,
                    'patient' => $this->patient($i->patient),
                    'fields' => ['Vaccine' => $i->vaccine_name, 'Dose' => $i->dose_number, 'Given by' => $this->name(User::find($i->administered_by))],
                ] : null;
        }

        return $type ? ['kind' => $type, 'title' => $id ? '#' . $id : $type, 'url' => null, 'fields' => []] : null;
    }

    /** Ledger entries this line produced: the movement's own cost entry, and the batch intake/transfer entry on its first receipt. */
    protected function journals(StockBatchTransaction $tx): array
    {
        $ids = collect([$tx->journal_entry_id]);
        $ids = $ids->merge(JournalEntry::where('reference_type', StockBatchTransaction::class)->where('reference_id', $tx->id)->pluck('id'));
        if ($tx->reference_type && $tx->reference_id && in_array(class_basename($tx->reference_type), ['StockUtilization', 'PharmacyReturn'], true)) {
            $ids = $ids->merge(JournalEntry::where('reference_type', $tx->reference_type)->where('reference_id', $tx->reference_id)->pluck('id'));
        }
        if ($tx->type === 'in' && $tx->stockBatch?->journal_entry_id) {
            $first = StockBatchTransaction::where('stock_batch_id', $tx->stock_batch_id)->where('type', 'in')->min('id');
            if ((int) $first === (int) $tx->id) {
                $ids->push($tx->stockBatch->journal_entry_id);
            }
        }

        return JournalEntry::with('lines.account')->whereIn('id', $ids->filter()->unique()->all())->orderBy('id')->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'number' => $e->entry_number,
                'date' => optional($e->entry_date)->format('d M Y'),
                'description' => $e->description,
                'status' => ucfirst($e->status),
                'url' => route('accounting.journal-entries.show', $e->id),
                'lines' => $e->lines->map(fn ($l) => [
                    'account' => trim(($l->account?->code ?? '') . ' ' . ($l->account?->name ?? '')),
                    'debit' => (float) $l->debit,
                    'credit' => (float) $l->credit,
                ])->values(),
            ])->values()->all();
    }

    protected function patient(?Patient $p): ?array
    {
        if (!$p) {
            return null;
        }

        return ['name' => $this->name($p->user), 'file_no' => $p->file_no, 'id' => $p->id];
    }

    protected function name(?User $u): ?string
    {
        if (!$u) {
            return null;
        }

        return trim($u->surname . ' ' . $u->firstname . ($u->othername ? ' ' . $u->othername : '')) ?: ($u->name ?? null);
    }
}
