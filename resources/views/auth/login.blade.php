@extends('layouts.app')

@section('content')
@php
    $primaryColor = appsettings()->hos_color ?? '#011b33';
    $hoverColor = adjustBrightness($primaryColor, 30);
    $focusShadow = hexToRgba($primaryColor, 0.1);
    $hoverShadow = hexToRgba($primaryColor, 0.2);

@endphp
<style>
    .auth-wrapper {
        min-height: 100vh;
        display: flex;
        background: #ffffff;
    }

    .auth-left {
        flex: 1;
        background: linear-gradient(135deg, {{ $primaryColor }} 0%, {{ $hoverColor }} 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 3rem;
        position: relative;
        overflow: hidden;
    }

    .auth-left::before {
        content: '';
        position: absolute;
        width: 500px;
        height: 500px;
        background: rgba(255, 255, 255, 0.05);
        border-radius: 50%;
        top: -200px;
        right: -200px;
    }

    .auth-left::after {
        content: '';
        position: absolute;
        width: 300px;
        height: 300px;
        background: rgba(255, 255, 255, 0.03);
        border-radius: 50%;
        bottom: -100px;
        left: -100px;
    }

    .auth-left-content {
        position: relative;
        z-index: 2;
        color: white;
        max-width: 500px;
    }

    .auth-left-content h1 {
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 1.5rem;
        line-height: 1.2;
    }

    .auth-left-content p {
        font-size: 1.1rem;
        opacity: 0.9;
        line-height: 1.6;
    }

    .auth-right {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 3rem;
        background: #f8f9fa;
    }

    .auth-form-container {
        width: 100%;
        max-width: 450px;
        background: white;
        padding: 3rem;
        border-radius: 12px;
        box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06);
    }

    .auth-form-header {
        margin-bottom: 2rem;
    }

    .auth-form-header h2 {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1a1a1a;
        margin-bottom: 0.5rem;
    }

    .auth-form-header p {
        color: #6c757d;
        margin: 0;
    }

    .form-label {
        font-weight: 500;
        color: #333;
        margin-bottom: 0.5rem;
        font-size: 0.9rem;
    }

    .form-control {
        padding: 0.75rem 1rem;
        font-size: 0.95rem;
        border: 1.5px solid #e0e0e0;
        border-radius: 8px;
        transition: all 0.3s ease;
    }

    .form-control:focus {
        border-color: {{ $primaryColor }};
        box-shadow: 0 0 0 0.2rem {{ $focusShadow }};
    }

    .form-control.is-invalid {
        border-color: #dc3545;
    }

    .btn-auth-primary {
        width: 100%;
        padding: 0.875rem 1rem;
        font-size: 1rem;
        font-weight: 600;
        background: {{ $primaryColor }};
        border: none;
        border-radius: 8px;
        color: white;
        transition: all 0.3s ease;
        margin-top: 1rem;
    }

    .btn-auth-primary:hover {
        background: {{ $hoverColor }};
        transform: translateY(-1px);
        box-shadow: 0 4px 12px {{ $hoverShadow }};
    }

    .btn-auth-primary:active {
        transform: translateY(0);
    }

    .auth-link {
        color: {{ $primaryColor }};
        text-decoration: none;
        font-weight: 500;
        transition: color 0.3s ease;
    }

    .auth-link:hover {
        color: {{ $hoverColor }};
        text-decoration: none;
    }

    .form-check-input:checked {
        background-color: {{ $primaryColor }};
        border-color: {{ $primaryColor }};
    }

    .form-check-label {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .divider {
        text-align: center;
        margin: 1.5rem 0;
        color: #6c757d;
        font-size: 0.85rem;
    }

    .brand-logo {
        display: inline-block;
        max-width: 120px;
        max-height: 80px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 12px;
        padding: 0.75rem;
        margin-bottom: 2rem;
    }

    .brand-logo img {
        width: 100%;
        height: auto;
        object-fit: contain;
    }

    .brand-logo .brand-initials {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 80px;
        height: 60px;
        font-size: 1.8rem;
        font-weight: 700;
        color: white;
    }

    @media (max-width: 991px) {
        .auth-left {
            display: none;
        }

        .auth-right {
            flex: 1;
            padding: 2rem 1rem;
        }

        .auth-form-container {
            padding: 2rem 1.5rem;
        }
    }
</style>

<div class="auth-wrapper">
    <div class="auth-left">
        <div class="auth-left-content">
            <div class="brand-logo">
                @if(appsettings()->logo)
                    <img src="data:image/jpeg;base64,{{ appsettings()->logo }}" alt="{{ appsettings()->site_abbreviation ?? 'Logo' }}" />
                @else
                    <span class="brand-initials">{{ substr(appsettings()->site_abbreviation ?? 'CH', 0, 2) }}</span>
                @endif
            </div>
            <h1>{{ __('auth.welcome_back_to') }} {{ appsettings()->site_abbreviation ?? 'CoreHealth' }}</h1>
            <p>{{ __('auth.secure_efficient_management') }}</p>
        </div>
    </div>

    <div class="auth-right">
        <div class="auth-form-container">
            <div class="auth-form-header">
                <h2>{{ __('auth.sign_in') }}</h2>
                <p>{{ __('auth.enter_credentials') }}</p>
            </div>

            @if ($errors->has('email'))
                <div class="alert alert-danger d-flex align-items-start mb-3 p-3 shadow-sm rounded" role="alert" style="background-color: #fff5f5; border: 1px solid #fed7d7; border-left: 4px solid #e53e3e;">
                    <i class="mdi mdi-alert-circle text-danger mr-2" style="font-size: 1.4rem; line-height: 1.2;"></i>
                    <div style="flex: 1;">
                        <strong class="d-block text-danger mb-1" style="font-size: 0.95rem;">
                            @if(str_contains(strtolower($errors->first('email')), 'suspend'))
                                <i class="mdi mdi-account-off mr-1"></i> Account Suspended
                            @elseif(str_contains(strtolower($errors->first('email')), 'terminat') || str_contains(strtolower($errors->first('email')), 'resign') || str_contains(strtolower($errors->first('email')), 'retir'))
                                <i class="mdi mdi-account-remove mr-1"></i> Employment Concluded
                            @elseif(str_contains(strtolower($errors->first('email')), 'deactivat') || str_contains(strtolower($errors->first('email')), 'inactive'))
                                <i class="mdi mdi-account-lock mr-1"></i> Account Deactivated
                            @elseif(str_contains(strtolower($errors->first('email')), 'locum') || str_contains(strtolower($errors->first('email')), 'shift pass'))
                                <i class="mdi mdi-badge-account-alert-outline mr-1"></i> Locum Shift Pass Notice
                            @else
                                Authentication Alert
                            @endif
                        </strong>
                        <div class="text-dark" style="font-size: 0.875rem; line-height: 1.45;">{{ $errors->first('email') }}</div>
                    </div>
                </div>
            @endif

            @if (session('status'))
                <div class="alert alert-success mb-3 p-3 rounded shadow-sm" style="background-color: #f0fff4; border: 1px solid #c6f6d5; border-left: 4px solid #38a169;">
                    <div class="d-flex align-items-center">
                        <i class="mdi mdi-check-circle text-success mr-2" style="font-size: 1.25rem;"></i>
                        <span class="text-dark" style="font-size: 0.875rem;">{{ session('status') }}</span>
                    </div>
                </div>
            @endif

            @include('auth.partials._demo_logins')

            <ul class="nav nav-pills nav-fill mb-3" id="loginTypeTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link {{ old('login_mode') === 'locum' ? '' : 'active' }} py-2 font-weight-bold" id="tab-standard-login" data-toggle="pill" data-bs-toggle="pill" href="#pane-standard-login" data-bs-target="#pane-standard-login" role="tab" aria-controls="pane-standard-login" aria-selected="{{ old('login_mode') === 'locum' ? 'false' : 'true' }}">
                        <i class="mdi mdi-account-lock-outline me-1"></i> Standard Login
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ old('login_mode') === 'locum' ? 'active' : '' }} py-2 font-weight-bold" id="tab-locum-login" data-toggle="pill" data-bs-toggle="pill" href="#pane-locum-login" data-bs-target="#pane-locum-login" role="tab" aria-controls="pane-locum-login" aria-selected="{{ old('login_mode') === 'locum' ? 'true' : 'false' }}">
                        <i class="mdi mdi-badge-account-outline me-1"></i> Locum Shift Pass
                    </a>
                </li>
            </ul>

            <div class="tab-content">
                {{-- Standard Login Pane --}}
                <div class="tab-pane fade {{ old('login_mode') === 'locum' ? '' : 'show active' }}" id="pane-standard-login" role="tabpanel">
                    <form method="POST" action="{{ route('login') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="email" class="form-label">{{ __('auth.email_address') }}</label>
                            <input id="email" type="email" class="form-control @error('email') is-invalid @enderror"
                                   name="email" value="{{ old('email') }}" required autocomplete="email" @unless(\App\Services\Demo\DemoMode::active()) autofocus @endunless
                                   placeholder="{{ __('auth.enter_your_email') }}">

                            @error('email')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">{{ __('auth.password_label') }}</label>
                            <input id="password" type="password" class="form-control @error('password') is-invalid @enderror"
                                   name="password" required autocomplete="current-password"
                                   placeholder="{{ __('auth.enter_your_password') }}">

                            @error('password')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="remember" id="remember"
                                       {{ old('remember') ? 'checked' : '' }}>
                                <label class="form-check-label" for="remember">
                                    {{ __('auth.remember_me') }}
                                </label>
                            </div>

                            @if (Route::has('password.request'))
                                <a class="auth-link" href="{{ route('password.request') }}">
                                    {{ __('auth.forgot_password') }}
                                </a>
                            @endif
                        </div>

                        <button type="submit" class="btn btn-auth-primary">
                            {{ __('auth.sign_in') }}
                        </button>

                        @if (Route::has('register'))
                            <div class="text-center mt-4">
                                <span class="text-muted">{{ __('auth.no_account') }} </span>
                                <a class="auth-link" href="{{ route('register') }}">
                                    {{ __('auth.sign_up') }}
                                </a>
                            </div>
                        @endif
                    </form>
                </div>

                {{-- Locum Shift Pass Pane --}}
                <div class="tab-pane fade {{ old('login_mode') === 'locum' ? 'show active' : '' }}" id="pane-locum-login" role="tabpanel">
                    <form method="POST" action="{{ route('login.locum-pass') }}">
                        @csrf
                        <input type="hidden" name="login_mode" value="locum">

                        <div class="mb-3">
                            <label for="locum_identifier" class="form-label">Phone Number or Email</label>
                            <input id="locum_identifier" type="text" class="form-control @error('identifier') is-invalid @enderror"
                                   name="identifier" value="{{ old('identifier') }}" required
                                   placeholder="e.g. 08012345678 or doc@hospital.com">
                            @error('identifier')
                                <span class="invalid-feedback d-block" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="locum_pin" class="form-label">6-Digit Shift Pass PIN</label>
                            <input id="locum_pin" type="password" maxlength="6" pattern="[0-9]{6}" inputmode="numeric"
                                   class="form-control text-center @error('pin') is-invalid @enderror"
                                   style="font-size: 1.5rem; letter-spacing: 6px; font-weight: 700;"
                                   name="pin" required placeholder="••••••">
                            @error('pin')
                                <span class="invalid-feedback d-block" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                            <small class="text-muted d-block mt-1">Shift-bounded PIN issued by your Medical Director or HOD.</small>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="remember" id="locum_remember">
                            <label class="form-check-label" for="locum_remember">
                                Keep workbench session active during shift
                            </label>
                        </div>

                        <button type="submit" class="btn btn-auth-primary">
                            <i class="mdi mdi-login me-1"></i> Sign In With Shift Pass
                        </button>

                        <div class="text-center mt-3 text-muted small">
                            <i class="mdi mdi-shield-check text-success"></i> Regulatory & HIPAA Non-Repudiation Verified.
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/auth-login.js') }}"></script>
@endsection
