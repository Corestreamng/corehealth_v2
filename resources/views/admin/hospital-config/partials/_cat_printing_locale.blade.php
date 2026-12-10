<div class="hc-cat-panel" id="cat-printing_locale" data-category="printing_locale">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'printing_locale') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-printer-pos mr-2"></i>Printing &amp; Localization</h4>
                <small class="text-muted">Display language, currency symbol, timezone, thermal receipt paper width, and receipt dosage display</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- Localization Settings -->
        <div class="hc-card" data-keywords="localization language currency symbol timezone">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-earth mr-2"></i>Localization Settings</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="language english french dutch spanish portuguese arabic chinese">
                        <label class="form-label font-weight-bold text-secondary">Language</label>
                        @php
                            $languages = [
                                'en' => 'English',
                                'fr' => 'French (Français)',
                                'nl' => 'Dutch (Nederlands)',
                                'es' => 'Spanish (Español)',
                                'pt' => 'Portuguese (Português)',
                                'ar' => 'Arabic (العربية)',
                                'zh' => 'Chinese (中文)'
                            ];
                            $currentLanguage = old('language', $config->language ?? 'en');
                        @endphp
                        <select class="form-control" name="language">
                            @foreach($languages as $code => $label)
                                <option value="{{ $code }}" {{ $currentLanguage == $code ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">System display language</small>
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="currency symbol naira dollar euro">
                        <label class="form-label font-weight-bold text-secondary">Currency Symbol</label>
                        <input type="text" class="form-control" name="currency_symbol"
                               value="{{ old('currency_symbol', $config->currency_symbol ?? '₦') }}">
                        <small class="text-muted">Global currency symbol (e.g., ₦, $, €, £)</small>
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="timezone lagos accra utc london">
                        <label class="form-label font-weight-bold text-secondary">System Timezone</label>
                        @php
                            $timezones = [
                                'Africa/Lagos' => 'Africa/Lagos (WAT)',
                                'Africa/Accra' => 'Africa/Accra (GMT)',
                                'Africa/Johannesburg' => 'Africa/Johannesburg (SAST)',
                                'Africa/Nairobi' => 'Africa/Nairobi (EAT)',
                                'Africa/Cairo' => 'Africa/Cairo (EET)',
                                'UTC' => 'UTC',
                                'Europe/London' => 'Europe/London (GMT/BST)',
                                'Europe/Paris' => 'Europe/Paris (CET)',
                                'America/New_York' => 'America/New_York (EST)',
                                'America/Los_Angeles' => 'America/Los_Angeles (PST)',
                                'Asia/Dubai' => 'Asia/Dubai (GST)',
                                'Asia/Kolkata' => 'Asia/Kolkata (IST)',
                            ];
                            $currentTimezone = old('timezone', $config->timezone ?? 'Africa/Lagos');
                        @endphp
                        <select class="form-control" name="timezone">
                            @foreach($timezones as $tz => $label)
                                <option value="{{ $tz }}" {{ $currentTimezone == $tz ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">Timezone for schedules &amp; timestamps</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Printing Settings -->
        <div class="hc-card" data-keywords="printing thermal printer width receipt prescription dose">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-printer-pos mr-2"></i>Printing Settings</h5>
            </div>
            <div class="hc-card-body">
                <div class="row mb-3 hc-searchable-row" data-keywords="thermal printer paper width 58mm 76mm 80mm 112mm">
                    <div class="col-md-7 mb-3">
                        <label class="form-label font-weight-bold text-secondary" for="thermal_printer_width">Thermal Printer Paper Width</label>
                        <select class="form-control" name="thermal_printer_width" id="thermal_printer_width">
                            <optgroup label="─── 2-inch rolls (57.5 mm) ───">
                                <option value="xp58" {{ ($config->thermal_printer_width ?? 'w80') === 'xp58' ? 'selected' : '' }}>
                                    XP-58 / 48 mm effective print width — Xprinter XP-58IIL, Rongta RPP02N, POS-5805DD
                                </option>
                                <option value="w58" {{ ($config->thermal_printer_width ?? 'w80') === 'w58' ? 'selected' : '' }}>
                                    58 mm / 54 mm effective print width — Generic 58 mm (ZJ-5890K, Sewoo LK-T210)
                                </option>
                            </optgroup>
                            <optgroup label="─── 3-inch rolls (76 mm) ───">
                                <option value="w76" {{ ($config->thermal_printer_width ?? 'w80') === 'w76' ? 'selected' : '' }}>
                                    76 mm / 72 mm effective print width — Epson TM-U220, Star SP200/SP700, Bixolon SRP-270
                                </option>
                            </optgroup>
                            <optgroup label="─── 3-inch rolls (80 mm) — MOST COMMON ───">
                                <option value="w80" {{ ($config->thermal_printer_width ?? 'w80') === 'w80' ? 'selected' : '' }}>
                                    ★ 80 mm / 78 mm effective print width [DEFAULT] — Epson TM-T20III, TM-T88VI, Star TSP143IV
                                </option>
                            </optgroup>
                            <optgroup label="─── 4-inch rolls (112 mm) ───">
                                <option value="w112" {{ ($config->thermal_printer_width ?? 'w80') === 'w112' ? 'selected' : '' }}>
                                    112 mm / 104 mm effective print width — Epson TM-T70, Rongta RP850
                                </option>
                            </optgroup>
                        </select>
                        <small class="text-muted mt-1 d-block">
                            <i class="mdi mdi-lightbulb-outline text-warning"></i>
                            <strong>80 mm</strong> is standard for hospital reception &amp; billing POS thermal printers.
                        </small>
                    </div>
                    <div class="col-md-5 mb-3 d-flex align-items-center">
                        <div id="thermal-width-preview" class="border rounded p-3 w-100 text-center bg-light">
                            <i class="mdi mdi-printer-pos mdi-36px d-block mb-1 text-primary"></i>
                            <div id="thermal-preview-roll" class="font-weight-bold">80 mm roll</div>
                            <div id="thermal-preview-print" class="small text-muted">78 mm printable width</div>
                            <span class="badge badge-success mt-2" id="thermal-preview-badge">Default</span>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-top hc-searchable-row" data-keywords="prescription dosage receipt frequency duration">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" for="showPrescriptionDoseSwitch" style="cursor:pointer;">
                                Show Dose, Frequency &amp; Duration on Product/Pharmacy Receipts
                            </label>
                            <small class="text-muted d-block">When enabled, printed A4 and Thermal payment receipts display the prescribed dosage instructions under each medication line item.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="showPrescriptionDoseSwitch" name="show_prescription_dose_on_receipt" value="1" {{ ($config->show_prescription_dose_on_receipt ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>Printing &amp; Localization</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Printing &amp; Localization
            </button>
        </div>
    </form>
</div>
