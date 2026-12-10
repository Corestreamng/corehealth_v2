<div class="hc-cat-panel" id="cat-system" data-category="system">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'system') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-server-security mr-2"></i>System &amp; Backups</h4>
                <small class="text-muted">System availability, debug error reporting, automated daily backups, retention, and compression</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- System Status -->
        <div class="hc-card" data-keywords="system active debug mode maintenance error">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-cogs mr-2"></i>System Status &amp; Diagnostics</h5>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="system active enable disable">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" for="active" style="cursor:pointer;">System Active</label>
                            <small class="text-muted d-block">Enable/disable the entire system</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" id="active" name="active" value="1" {{ $config->active ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="debug mode error messages">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" for="debug_mode" style="cursor:pointer;">Debug Mode</label>
                            <small class="text-muted d-block">Show detailed error messages</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="hidden" name="debug_mode" value="0">
                            <input type="checkbox" id="debug_mode" name="debug_mode" value="1" {{ $config->debug_mode ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Backup Settings -->
        <div class="hc-card" data-keywords="backup compression gzip sql daily auto backup retention prune external drive storage">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-database-lock mr-2"></i>Automated Daily Backup Settings</h5>
                <span class="badge badge-light border text-muted">
                    Last auto-backup: {{ $config->last_database_backup_date ? \Carbon\Carbon::parse($config->last_database_backup_date)->format('d M Y') : 'Not yet run' }}
                </span>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="auto backup enabled daily database storage">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="auto_backup_enabled" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-database-clock-outline text-primary mr-1"></i>Enable Automated Daily Database Backup
                            </label>
                            <small class="text-muted d-block">When on, the first request each day automatically creates a database dump in <code>storage/app/backups/corehealth</code>. Turn off if you manage backups externally or want to stop saving daily dumps to storage.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="auto_backup_enabled" name="auto_backup_enabled" value="1" {{ ($config->auto_backup_enabled ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="backup compression gzip">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="backup_compression" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-zip-box-outline text-info mr-1"></i>Enable Backup Compression
                            </label>
                            <small class="text-muted d-block">Compress database backups (<code>.sql.gz</code>) to save disk space. Requires gzip on server.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="backup_compression" name="backup_compression" value="1" {{ $config->backup_compression ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="auto prune delete old backups">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="backup_auto_prune" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-delete-clock-outline text-warning mr-1"></i>Auto-Prune Old Backups
                            </label>
                            <small class="text-muted d-block">Automatically delete local backup files older than the retention period below after each daily backup.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="backup_auto_prune" name="backup_auto_prune" value="1" {{ ($config->backup_auto_prune ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="replicate external drives usb mounted">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="backup_replicate_external" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-usb-flash-drive-outline text-success mr-1"></i>Replicate to Mounted External Drives
                            </label>
                            <small class="text-muted d-block">Copy each daily backup to detected mounted external/removable drives automatically.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="backup_replicate_external" name="backup_replicate_external" value="1" {{ ($config->backup_replicate_external ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="mt-3 pt-3 border-top hc-searchable-row" data-keywords="backup retention days keep">
                    <label class="form-label font-weight-bold text-secondary" for="backup_retention_days">Backup Retention Period (Days)</label>
                    <div class="input-group" style="max-width: 260px;">
                        <input type="number" class="form-control" id="backup_retention_days" name="backup_retention_days"
                               value="{{ old('backup_retention_days', $config->backup_retention_days ?? 7) }}" min="0" max="3650">
                        <div class="input-group-append"><span class="input-group-text">days</span></div>
                    </div>
                    <small class="text-muted d-block mt-1">Default: 7 days. Set to <code>0</code> (or disable Auto-Prune) to keep all backups indefinitely.</small>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>System &amp; Backups</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save System &amp; Backups
            </button>
        </div>
    </form>
</div>
