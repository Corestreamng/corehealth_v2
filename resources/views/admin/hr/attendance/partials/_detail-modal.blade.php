<div class="modal fade" id="att-detail-modal" tabindex="-1" aria-labelledby="att-detail-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="att-detail-title">Attendance detail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="att-card">
                            <div class="fw-semibold mb-2">Day summary</div>
                            <div id="att-detail-summary"></div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="fw-semibold mb-2">Raw punch events</div>
                        <div class="table-responsive">
                            <table class="att-table">
                                <thead>
                                    <tr><th>Time</th><th>Event</th><th>Source</th><th>Terminal / method</th><th>State</th></tr>
                                </thead>
                                <tbody id="att-detail-events">
                                    <tr><td colspan="5" class="att-empty">Loading…</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @can('attendance.adjust')
                <hr>
                <form id="att-adjust-form">
                    <div class="fw-semibold mb-2">Adjust this day</div>
                    <p class="text-muted small mb-3">Adjustments void the existing raw events and keep a permanent audit trail. A reason is required.</p>
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="att-replacement-in">Replacement clock-in</label>
                            <input type="time" class="form-control" id="att-replacement-in" name="replacement_in">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="att-replacement-out">Replacement clock-out</label>
                            <input type="time" class="form-control" id="att-replacement-out" name="replacement_out">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="att-adjust-reason">Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="att-adjust-reason" name="reason" rows="2" required placeholder="Explain why this day is being corrected"></textarea>
                        </div>
                    </div>
                    <div class="mt-3 text-end">
                        <button type="submit" class="btn btn-primary"><i class="mdi mdi-check mr-1"></i>Save adjustment</button>
                    </div>
                </form>
                @endcan
            </div>
        </div>
    </div>
</div>
