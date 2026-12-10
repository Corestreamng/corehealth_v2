<!-- Modal: Register Partner EMR SDK Client -->
<div class="modal fade" id="registerSdkClientModal" tabindex="-1" role="dialog" aria-labelledby="registerSdkClientModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
            <div class="modal-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-dark" id="registerSdkClientModalLabel">
                    <i class="mdi mdi-key-plus text-primary mr-1"></i> Register Partner EMR API Client
                </h5>
                <button type="button" class="close btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <form action="{{ route('hospital-config.sdk-clients.store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <p class="text-muted small mb-4">
                        Provision credentials for external EMR instances, telemetry microservices, or partner web applications that need to mint single-encounter session tokens or consume clinical notes.
                    </p>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Client Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" required placeholder="e.g. eHealth Africa Clinic EMR">
                            <small class="text-muted">Human-readable name for this partner application.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Organization</label>
                            <input type="text" class="form-control" name="organization" placeholder="e.g. eHealth Africa Global">
                            <small class="text-muted">Partner institution or hospital network.</small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Custom Client ID <span class="text-muted font-weight-normal">(Optional)</span></label>
                            <input type="text" class="form-control font-monospace" name="client_id" placeholder="e.g. partner-emr-clinic-1">
                            <small class="text-muted">Leave blank to auto-generate a slug identifier.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Initial Secret <span class="text-muted font-weight-normal">(Optional)</span></label>
                            <input type="text" class="form-control font-monospace" name="client_secret" placeholder="Leave blank for secure 40-char string">
                            <small class="text-muted">Leave blank to auto-generate a cryptographic secret.</small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Rate Limit (Requests / Min)</label>
                            <input type="number" class="form-control" name="rate_limit_rpm" value="120" min="10" max="3600">
                            <small class="text-muted">Default: 120 RPM. Protects LLM inference against floods.</small>
                        </div>
                    </div>

                    <div class="mb-3 pt-2 border-top">
                        <label class="form-label font-weight-bold mb-2">Authorized Scopes</label>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_all" name="allowed_scopes[]" value="*" checked>
                                    <label class="custom-control-label font-weight-bold" for="scope_all">Full Access (*)</label>
                                    <small class="text-muted d-block pl-4">Grants all Scribe and Interop privileges</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_session" name="allowed_scopes[]" value="scribe:session">
                                    <label class="custom-control-label" for="scope_session">scribe:session</label>
                                    <small class="text-muted d-block pl-4">Mint scoped single-encounter tokens</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_process" name="allowed_scopes[]" value="scribe:process">
                                    <label class="custom-control-label" for="scope_process">scribe:process</label>
                                    <small class="text-muted d-block pl-4">Transcribe audio &amp; run Gemini note structuring</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_sign" name="allowed_scopes[]" value="scribe:sign">
                                    <label class="custom-control-label" for="scope_sign">scribe:sign</label>
                                    <small class="text-muted d-block pl-4">Sign notes &amp; dispatch clinical orders</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_orders" name="allowed_scopes[]" value="orders:dispatch">
                                    <label class="custom-control-label" for="scope_orders">orders:dispatch</label>
                                    <small class="text-muted d-block pl-4">Dispatch lab &amp; pharmacy order lines</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_compositions" name="allowed_scopes[]" value="interop:compositions">
                                    <label class="custom-control-label" for="scope_compositions">interop:compositions</label>
                                    <small class="text-muted d-block pl-4">Query openEHR &amp; FHIR standard compositions</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary font-weight-bold"><i class="mdi mdi-check mr-1"></i> Register Client</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: View .env Configuration Snippet -->
<div class="modal fade" id="envSnippetModal" tabindex="-1" role="dialog" aria-labelledby="envSnippetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
            <div class="modal-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-dark" id="envSnippetModalLabel">
                    <i class="mdi mdi-file-code-outline text-info mr-1"></i> Partner EMR Environment Configuration
                </h5>
                <button type="button" class="close btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">
                    Paste these environment variables directly into your Node.js Express (<code>sdks/js-scribe-sdk</code>) or Python FastAPI (<code>sdks/python-scribe-sdk</code>) backend <code>.env</code> file:
                </p>
                <pre class="bg-dark text-light p-3 rounded font-monospace" id="envSnippetContent" style="font-size: 0.88rem; line-height: 1.6; user-select: all;"></pre>
                <small class="text-muted d-block mt-2">
                    <i class="mdi mdi-information-outline text-info mr-1"></i>
                    If you don't know the client secret, use the <strong>Rotate Secret</strong> button on the client table to mint a fresh secret key.
                </small>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary font-weight-bold" onclick="copySnippetToClipboard()">
                    <i class="mdi mdi-content-copy mr-1"></i> Copy .env Snippet
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden Action Forms for SDK Operations -->
<form id="rotateSdkClientForm" method="POST" style="display:none;">@csrf</form>
<form id="toggleSdkClientForm" method="POST" style="display:none;">@csrf</form>
<form id="deleteSdkClientForm" method="POST" style="display:none;">@csrf @method('DELETE')</form>
<form id="revokeSdkTokenForm" method="POST" style="display:none;">@csrf</form>
