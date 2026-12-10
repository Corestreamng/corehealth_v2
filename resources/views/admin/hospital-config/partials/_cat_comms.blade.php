<div class="hc-cat-panel" id="cat-comms" data-category="comms">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'comms') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-email-send-outline mr-2"></i>Email &amp; Notifications</h4>
                <small class="text-muted">SMTP mail server, appointment email alerts, internal chat, and Tawk.to live support</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- Email / SMTP Configuration -->
        <div class="hc-card" data-keywords="smtp email host port username password encryption tls ssl from appointment">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-email-send-outline mr-2"></i>Email / SMTP Configuration</h5>
            </div>
            <div class="hc-card-body">
                <p class="text-muted small mb-3">
                    <i class="mdi mdi-information-outline"></i> Configure SMTP credentials for sending appointment notification emails. If unconfigured, the system falls back to PHP <code>mail()</code>.
                </p>

                <div class="row">
                    <div class="col-md-8 mb-3 hc-searchable-row" data-keywords="smtp host server">
                        <label class="form-label font-weight-bold text-secondary">SMTP Host</label>
                        <input type="text" class="form-control" name="smtp_host"
                               value="{{ old('smtp_host', $config->smtp_host) }}" placeholder="e.g. smtp.gmail.com, smtp.office365.com">
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="smtp port">
                        <label class="form-label font-weight-bold text-secondary">SMTP Port</label>
                        <input type="number" class="form-control" name="smtp_port"
                               value="{{ old('smtp_port', $config->smtp_port) }}" placeholder="587">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="smtp username">
                        <label class="form-label font-weight-bold text-secondary">SMTP Username</label>
                        <input type="text" class="form-control" name="smtp_username"
                               value="{{ old('smtp_username', $config->smtp_username) }}" placeholder="your-email@hospital.com">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="smtp password">
                        <label class="form-label font-weight-bold text-secondary">SMTP Password</label>
                        <input type="password" class="form-control" name="smtp_password"
                               value="{{ old('smtp_password', $config->smtp_password) }}" placeholder="••••••••">
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="smtp encryption tls ssl">
                        <label class="form-label font-weight-bold text-secondary">Encryption</label>
                        <select class="form-control" name="smtp_encryption">
                            <option value="">None</option>
                            <option value="tls" {{ old('smtp_encryption', $config->smtp_encryption) === 'tls' ? 'selected' : '' }}>TLS</option>
                            <option value="ssl" {{ old('smtp_encryption', $config->smtp_encryption) === 'ssl' ? 'selected' : '' }}>SSL</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="smtp from address">
                        <label class="form-label font-weight-bold text-secondary">From Address</label>
                        <input type="email" class="form-control" name="smtp_from_address"
                               value="{{ old('smtp_from_address', $config->smtp_from_address) }}" placeholder="noreply@hospital.com">
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="smtp from name">
                        <label class="form-label font-weight-bold text-secondary">From Name</label>
                        <input type="text" class="form-control" name="smtp_from_name"
                               value="{{ old('smtp_from_name', $config->smtp_from_name) }}" placeholder="{{ $config->site_name ?? 'Hospital' }}">
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="text-muted font-weight-bold mb-2"><i class="mdi mdi-calendar-clock mr-1"></i>Appointment Email Notifications</h6>

                <div class="hc-searchable-row" data-keywords="appointment email doctors">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="send_appointment_email_to_doctors" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-doctor text-primary mr-1"></i>Send Appointment Emails to Doctors
                            </label>
                            <small class="text-muted d-block">Notify doctors via email when appointments are booked, rescheduled, or cancelled for their clinic</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="send_appointment_email_to_doctors" name="send_appointment_email_to_doctors" value="1" {{ $config->send_appointment_email_to_doctors ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="appointment email patients">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="send_appointment_email_to_patients" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-account-outline text-success mr-1"></i>Send Appointment Emails to Patients
                            </label>
                            <small class="text-muted d-block">Notify patients via email when their appointments are booked, rescheduled, or cancelled</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="send_appointment_email_to_patients" name="send_appointment_email_to_patients" value="1" {{ $config->send_appointment_email_to_patients ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chat & Live Support -->
        <div class="hc-card" data-keywords="chat messenger group chat tawkto live support">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-message-text-outline mr-2"></i>Internal Chat &amp; Live Support</h5>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="chat enabled messenger">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="chat_enabled" class="mb-0 font-weight-bold" style="cursor: pointer;">Chat Enabled</label>
                            <small class="text-muted d-block">Enable the system-wide chat widget and messenger</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="chat_enabled" name="chat_enabled" value="1" {{ $config->chat_enabled ?? true ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="group chat enabled conversations">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="group_chat_enabled" class="mb-0 font-weight-bold" style="cursor: pointer;">Group Chat Enabled</label>
                            <small class="text-muted d-block">Allow group conversations (disable to reduce database load)</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="group_chat_enabled" name="group_chat_enabled" value="1" {{ $config->group_chat_enabled ?? true ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="tawkto chat support widget">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="enable_twakto" class="mb-0 font-weight-bold" style="cursor: pointer;">Enable Tawk.to</label>
                            <small class="text-muted d-block">Enable Tawk.to chat support widget</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="enable_twakto" name="enable_twakto" value="1" {{ $config->enable_twakto ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>Email &amp; Notifications</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Email &amp; Notifications
            </button>
        </div>
    </form>
</div>
