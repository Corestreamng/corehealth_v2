<!-- Dismissed prescriptions (trash): browse, search, restore -->
<button type="button" class="ph-trash-btn" id="ph-trash-open" title="Dismissed prescriptions" aria-label="Dismissed prescriptions">
    <i class="mdi mdi-trash-can-outline"></i><span class="badge" id="ph-trash-count">0</span>
</button>
<div class="ph-trash-panel" id="ph-trash-panel" role="dialog" aria-label="Dismissed prescriptions">
    <div class="ph-trash-head">
        <h5><i class="mdi mdi-trash-can-outline"></i> Dismissed prescriptions</h5>
        <button type="button" id="ph-trash-close" aria-label="Close">&times;</button>
    </div>
    <div class="ph-trash-tools">
        <input type="search" id="ph-trash-search" class="form-control" placeholder="Search patient, file no or product">
        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" id="ph-trash-mine"> <span class="form-check-label">Only the selected patient</span></label>
    </div>
    <div class="ph-trash-body" id="ph-trash-list"></div>
    <div class="ph-trash-foot">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="ph-trash-prev">&lsaquo; Prev</button>
        <small class="text-muted" id="ph-trash-page"></small>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="ph-trash-next">Next &rsaquo;</button>
    </div>
</div>

<!-- My Transactions Modal (Global Access) -->
{{-- Transactions Console (shared): What I did (billed, dispensed, returns) and, with biller rights, the cash views --}}
@include('admin.shared._my_transactions_modal', ['activityWorkbench' => 'pharmacy'])

<!-- Transaction Details Modal -->
<div class="modal fade" id="transactionDetailsModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background: var(--hospital-primary); color: white;">
                <h5 class="modal-title"><i class="mdi mdi-file-document-outline"></i> Transaction Details</h5>
                <button type="button" data-bs-dismiss="modal" class="btn-close text-white btn-close-white" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="transaction-details-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="detail-group">
                            <label class="detail-label">Transaction ID</label>
                            <div class="detail-value" id="detail-id"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-group">
                            <label class="detail-label">Date & Time</label>
                            <div class="detail-value" id="detail-datetime"></div>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-6">
                        <div class="detail-group">
                            <label class="detail-label">Patient Name</label>
                            <div class="detail-value" id="detail-patient"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-group">
                            <label class="detail-label">File Number</label>
                            <div class="detail-value" id="detail-file-no"></div>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-12">
                        <div class="detail-group">
                            <label class="detail-label">Product</label>
                            <div class="detail-value" id="detail-product"></div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Quantity</label>
                            <div class="detail-value" id="detail-quantity"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Unit Price</label>
                            <div class="detail-value" id="detail-unit-price"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Subtotal</label>
                            <div class="detail-value" id="detail-subtotal"></div>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Payment Method</label>
                            <div class="detail-value" id="detail-payment-method"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Bank</label>
                            <div class="detail-value" id="detail-bank"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Reference No</label>
                            <div class="detail-value" id="detail-reference"></div>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Total Amount</label>
                            <div class="detail-value text-primary" style="font-size: 1.2rem; font-weight: bold;" id="detail-total"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Discount</label>
                            <div class="detail-value text-danger" style="font-size: 1.2rem; font-weight: bold;" id="detail-discount"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-group">
                            <label class="detail-label">Net Amount</label>
                            <div class="detail-value text-success" style="font-size: 1.2rem; font-weight: bold;" id="detail-net"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="print-transaction-detail">
                    <i class="mdi mdi-printer"></i> Print Receipt
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Receipt Preview Modal -->
<div class="modal fade" id="receiptPreviewModal" tabindex="-1" role="dialog" aria-hidden="true" style="z-index: 1070;">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document" style="z-index: 1071;">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="mdi mdi-receipt"></i> Receipt Preview</h5>
                <button type="button" data-dismiss="modal" data-bs-dismiss="modal" class="btn-close text-white btn-close-white" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="receipt-modal-tabs">
                    <button class="receipt-modal-tab active" data-format="a4">
                        <i class="mdi mdi-file-document"></i> A4 Receipt
                    </button>
                    <button class="receipt-modal-tab" data-format="thermal">
                        <i class="mdi mdi-receipt"></i> Thermal Receipt
                    </button>
                </div>
                <div class="receipt-modal-content">
                    <div class="receipt-modal-pane active" id="modal-receipt-a4"></div>
                    <div class="receipt-modal-pane" id="modal-receipt-thermal" style="display: none;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="modal-print-a4">
                    <i class="mdi mdi-printer"></i> Print A4
                </button>
                <button type="button" class="btn btn-info" id="modal-print-thermal">
                    <i class="mdi mdi-printer"></i> Print Thermal
                </button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">
                    <i class="fa fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Free-form dispense: no billing, mark as dispensed only --}}
<div class="modal fade" id="dispenseFreeFormModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="mdi mdi-pill"></i> Dispense Free-form Medication</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-2">Free-form items are not billed. Confirm quantity and mark as dispensed.</p>
                <input type="hidden" id="ff-dispense-request-id">
                <div class="mb-2">
                    <label class="form-label">Medication</label>
                    <div class="form-control-plaintext fw-semibold" id="ff-dispense-item-name"></div>
                </div>
                <div class="mb-2">
                    <label class="form-label">Quantity dispensed</label>
                    <input type="number" class="form-control" id="ff-dispense-qty" min="1" value="1">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-info" id="btn-confirm-ff-dispense"><i class="mdi mdi-check"></i> Confirm Dispense</button>
            </div>
        </div>
    </div>
</div>

@include('admin.partials.patient-form-modal')
@include('admin.partials.combo_confirm_modal')
@include('admin.partials.bundle_view_modal')
@include('admin.partials.bundle_remove_modal')
@include('admin.partials.clinical_context_modal')
@include('admin.partials.store_context_override_modal')

@php
    $pharmModalStoreIds = !empty($managedStoreIds)
        ? implode(',', $managedStoreIds)
        : ($resolvedStore ? (string)$resolvedStore->id : (optional($stores->first())->id ? (string)$stores->first()->id : '2'));
    $pharmModalStoreName = $resolvedStore->store_name ?? (optional($stores->first())->store_name ?? 'Pharmacy Store');
@endphp
@include('admin.inventory.components.summary-report-modal', [
    'modalId' => 'summaryReportsModal',
    'tabPrefix' => 'pharm-modal-sr',
    'storeIds' => $pharmModalStoreIds,
    'storeName' => $pharmModalStoreName,
    'modalTitle' => 'Dispense & Requisition Summary',
])
