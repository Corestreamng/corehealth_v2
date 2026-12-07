{{-- Pay the supplier of a credit batch received without a purchase order (Aged Payables → Credit Batches) --}}
<div class="modal fade" id="payBatchModal" tabindex="-1" role="dialog" aria-hidden="true"
     data-url="{{ url('/accounting/reports/batch-payables') }}" data-token="{{ csrf_token() }}">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="mdi mdi-cash-fast mr-1"></i> Pay Supplier</h5>
                <button type="button" class="close text-white" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <form id="payBatchForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="font-weight-bold" id="pay_batch_supplier">Supplier</div>
                        <small class="text-muted">Batch <code id="pay_batch_number"></code> · Balance <strong id="pay_batch_balance">₦0.00</strong></small>
                    </div>
                    <div class="form-group mb-3">
                        <label class="form-label font-weight-bold">Payment Method <span class="text-danger">*</span></label>
                        <select name="payment_method" id="pay_batch_method" class="form-control" required>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cheque">Cheque</option>
                            <option value="cash">Cash</option>
                        </select>
                    </div>
                    <div class="form-group mb-3" id="pay_batch_bank_group">
                        <label class="form-label font-weight-bold">Paying Bank <span class="text-danger">*</span></label>
                        <select name="bank_id" id="pay_batch_bank" class="form-control">
                            <option value="">-- Select Hospital Bank --</option>
                            @foreach($activeBanks ?? [] as $bank)
                                <option value="{{ $bank->id }}">{{ $bank->name }} ({{ $bank->account_number }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group mb-3">
                        <label class="form-label font-weight-bold">Amount (₦) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" name="amount" id="pay_batch_amount" class="form-control font-weight-bold" required>
                    </div>
                    <div class="form-group mb-3">
                        <label class="form-label font-weight-bold">Reference</label>
                        <input type="text" name="reference_number" maxlength="100" class="form-control" placeholder="Transfer or cheque number">
                    </div>
                    <div class="small p-2 rounded" style="background:#f8fafc; border:1px solid #e2e8f0;" id="pay_batch_preview"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success" id="pay_batch_submit"><i class="mdi mdi-check mr-1"></i>Record Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
