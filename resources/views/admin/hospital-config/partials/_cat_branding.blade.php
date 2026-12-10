<div class="hc-cat-panel" id="cat-branding" data-category="branding">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'branding') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-domain mr-2"></i>Hospital &amp; Branding</h4>
                <small class="text-muted">Facility identity, dashboard mode, contact details, logos, colors, and public SEO</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- General Settings -->
        <div class="hc-card" data-keywords="site name abbreviation version dashboard cockpit classic notification sound description header footer">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-cog-outline mr-2"></i>General Settings</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="site name hospital title">
                        <label class="form-label font-weight-bold text-secondary">Site Name *</label>
                        <input type="text" class="form-control @error('site_name') is-invalid @enderror"
                               name="site_name" value="{{ old('site_name', $config->site_name) }}" required>
                        @error('site_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="abbreviation short name sidebar">
                        <label class="form-label font-weight-bold text-secondary">Site Abbreviation</label>
                        <input type="text" class="form-control" name="site_abbreviation"
                               value="{{ old('site_abbreviation', $config->site_abbreviation) }}"
                               placeholder="e.g. CH" maxlength="10">
                        <small class="text-muted">Used in sidebar when no logo is set.</small>
                    </div>

                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="version release">
                        <label class="form-label font-weight-bold text-secondary">Version</label>
                        <input type="text" class="form-control" name="version"
                               value="{{ old('version', $config->version) }}">
                    </div>

                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dashboard mode cockpit classic">
                        <label class="form-label font-weight-bold text-secondary">Default Dashboard Experience</label>
                        <select class="form-control" name="dashboard_mode">
                            <option value="cockpit" {{ old('dashboard_mode', $config->dashboard_mode ?? 'cockpit') === 'cockpit' ? 'selected' : '' }}>
                                Operational Cockpit (Condensed Zero-Scroll Tri-Column)
                            </option>
                            <option value="classic" {{ old('dashboard_mode', $config->dashboard_mode ?? 'cockpit') === 'classic' ? 'selected' : '' }}>
                                Classic Operations Dashboard (Multi-Role Tabs &amp; Detailed Charts)
                            </option>
                        </select>
                        <small class="text-muted">Choose the default landing dashboard layout for staff and clinical administrators.</small>
                    </div>

                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="notification sound chat audio">
                        <div class="feature-toggle-row">
                            <div>
                                <label class="mb-0 font-weight-bold" for="notificationSoundSwitch" style="cursor:pointer;">Notification Sound</label>
                                <small class="text-muted d-block">Enable chat notification sounds</small>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="notificationSoundSwitch" name="notification_sound" value="1" {{ $config->notification_sound ? 'checked' : '' }}>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="description about">
                        <label class="form-label font-weight-bold text-secondary">Description</label>
                        <textarea class="form-control" name="description" rows="3">{{ old('description', $config->description) }}</textarea>
                    </div>

                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="header text">
                        <label class="form-label font-weight-bold text-secondary">Header Text</label>
                        <input type="text" class="form-control" name="header_text"
                               value="{{ old('header_text', $config->header_text) }}">
                    </div>

                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="footer text">
                        <label class="form-label font-weight-bold text-secondary">Footer Text</label>
                        <input type="text" class="form-control" name="footer_text"
                               value="{{ old('footer_text', $config->footer_text) }}">
                    </div>
                </div>
            </div>
        </div>

        <!-- Contact Information -->
        <div class="hc-card" data-keywords="contact address phone email social">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-card-account-phone-outline mr-2"></i>Contact Information</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="address location">
                        <label class="form-label font-weight-bold text-secondary">Contact Address</label>
                        <textarea class="form-control" name="contact_address" rows="2">{{ old('contact_address', $config->contact_address) }}</textarea>
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="phones telephone">
                        <label class="form-label font-weight-bold text-secondary">Contact Phones</label>
                        <input type="text" class="form-control" name="contact_phones"
                               value="{{ old('contact_phones', $config->contact_phones) }}" placeholder="+234 800 000 0000">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="emails">
                        <label class="form-label font-weight-bold text-secondary">Contact Emails</label>
                        <input type="text" class="form-control" name="contact_emails"
                               value="{{ old('contact_emails', $config->contact_emails) }}" placeholder="info@hospital.com">
                    </div>
                    <div class="col-md-12 mb-0 hc-searchable-row" data-keywords="social links twitter facebook">
                        <label class="form-label font-weight-bold text-secondary">Social Links</label>
                        <input type="text" class="form-control" name="social_links"
                               value="{{ old('social_links', $config->social_links) }}" placeholder="Twitter, Facebook, etc.">
                    </div>
                </div>
            </div>
        </div>

        <!-- Branding & Public Page / SEO -->
        <div class="hc-card" data-keywords="logo favicon primary color theme branded homepage seo google bing robots sitemap">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-palette-outline mr-2"></i>Branding, Public Page &amp; SEO</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="logo image">
                        <label class="form-label font-weight-bold text-secondary">Logo</label>
                        @if($config->logo)
                            <div class="text-center mb-2 p-2 bg-light rounded">
                                <img src="data:image/jpeg;base64,{{ $config->logo }}" alt="Logo" style="max-width: 140px; max-height: 80px; border-radius: 6px;">
                            </div>
                        @endif
                        <input type="file" class="form-control" name="logo" accept="image/*">
                        <small class="text-muted">Recommended: PNG or JPG, max 2MB</small>
                    </div>

                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="favicon icon">
                        <label class="form-label font-weight-bold text-secondary">Favicon</label>
                        @if($config->favicon)
                            <div class="text-center mb-2 p-2 bg-light rounded">
                                <img src="data:image/png;base64,{{ $config->favicon }}" alt="Favicon" style="max-width: 32px; max-height: 32px;">
                            </div>
                        @endif
                        <input type="file" class="form-control" name="favicon" accept="image/*">
                        <small class="text-muted">Recommended: 32x32px PNG</small>
                    </div>

                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="primary color theme branding">
                        <label class="form-label font-weight-bold text-secondary">Primary Color</label>
                        <div class="input-group" style="max-width: 280px;">
                            <input type="color" class="form-control form-control-color" name="hos_color"
                                   value="{{ old('hos_color', $config->hos_color ?? '#011b33') }}" style="height: 44px; max-width: 64px;">
                            <input type="text" class="form-control" value="{{ old('hos_color', $config->hos_color ?? '#011b33') }}" readonly>
                        </div>
                        <small class="text-muted">Used for sidebar, buttons, and accents</small>
                    </div>
                </div>

                <div class="pt-3 border-top hc-searchable-row" data-keywords="show branded homepage demo welcome page">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="show_branded_homepage" class="mb-0 font-weight-bold" style="cursor: pointer;">Show Branded Homepage</label>
                            <small class="text-muted d-block">When enabled, welcome page (route /) displays hospital branding, logo, and colors. When disabled, displays clean unbranded CoreHealth demo page.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="show_branded_homepage" id="show_branded_homepage" value="1" {{ ($config->show_branded_homepage ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="pt-3 mt-2 border-top" id="seo-settings">
                    <h6 class="font-weight-bold mb-2">Search Engines &amp; AI</h6>
                    <div class="feature-toggle-row mb-3 hc-searchable-row" data-keywords="seo indexable google bing ai list">
                        <div>
                            <label for="seo_indexable" class="mb-0 font-weight-bold" style="cursor: pointer;">Let search engines and AI assistants list this site</label>
                            <small class="text-muted d-block">Google, Bing and AI assistants can list the welcome page (and, on the CoreHealth demo, the documentation). Staff and patient pages are never listed. Turn off on test and training copies.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="seo_indexable" id="seo_indexable" value="1" {{ ($config->seo_indexable ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>

                    <div class="mb-3 hc-searchable-row" data-keywords="facility website url">
                        <label class="form-label font-weight-bold text-secondary" for="seo_facility_website">Facility Website</label>
                        <input type="url" class="form-control" name="seo_facility_website" id="seo_facility_website" placeholder="https://www.yourhospital.com"
                               value="{{ old('seo_facility_website', $config->seo_facility_website ?? '') }}">
                        <small class="text-muted">Only if the facility has its own website besides CoreHealth. Search engines then treat that website as the facility's main page.</small>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="google search console verification">
                            <label class="form-label font-weight-bold text-secondary" for="seo_google_verification">Google Search Console Code</label>
                            <input type="text" class="form-control" name="seo_google_verification" id="seo_google_verification" placeholder="Paste the code or the whole meta tag"
                                   value="{{ old('seo_google_verification', $config->seo_google_verification ?? '') }}">
                        </div>
                        <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="bing webmaster verification">
                            <label class="form-label font-weight-bold text-secondary" for="seo_bing_verification">Bing Webmaster Code</label>
                            <input type="text" class="form-control" name="seo_bing_verification" id="seo_bing_verification" placeholder="Paste the code or the whole meta tag"
                                   value="{{ old('seo_bing_verification', $config->seo_bing_verification ?? '') }}">
                        </div>
                    </div>
                    <small class="text-muted d-block">Public files for this site: <code>{{ url('/robots.txt') }}</code>, <code>{{ url('/sitemap.xml') }}</code>, <code>{{ url('/llms.txt') }}</code>.</small>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>Hospital &amp; Branding</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Hospital &amp; Branding
            </button>
        </div>
    </form>
</div>
