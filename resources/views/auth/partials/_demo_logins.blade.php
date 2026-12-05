{{-- Public demo logins: shown only on a non-branded install (App\Services\Demo\DemoMode). --}}
@if(\App\Services\Demo\DemoMode::active())
@php($demoAccounts = \App\Services\Demo\DemoMode::accounts())
<link rel="stylesheet" href="{{ asset('css/demo-logins.css') }}">
<section class="demo-logins" id="demo-logins" aria-labelledby="demo-logins-title">
    <h3 id="demo-logins-title">Try CoreHealth EMR: pick a role</h3>
    <p class="demo-logins-lead">One tap signs you in to the live demo with that role's workspace. No sign-up needed. Patient details are fictional or masked, and everything resets at midnight.</p>

    <div class="demo-logins-grid">
        @foreach($demoAccounts as $account)
            <form method="POST" action="{{ route('demo.login', $account['key']) }}">
                @csrf
                <button type="submit" class="demo-login-btn" title="{{ $account['workspace'] }}">
                    <span class="demo-login-role">{{ $account['label'] }}</span>
                    <span class="demo-login-what">{{ $account['workspace'] }}</span>
                </button>
            </form>
        @endforeach
    </div>

    <details class="demo-logins-credentials">
        <summary>Prefer to type it? Demo emails and password</summary>
        <p>Password for every demo account: <code>{{ \App\Services\Demo\DemoMode::password() }}</code>. They also work in the CoreHealth staff app.</p>
        <table>
            <thead><tr><th>Role</th><th>Email</th></tr></thead>
            <tbody>
                @foreach($demoAccounts as $account)
                    <tr><td>{{ $account['label'] }}</td><td><code>{{ $account['email'] }}</code></td></tr>
                @endforeach
            </tbody>
        </table>
        <p>Machine-readable list: <a href="{{ route('demo.accounts') }}">{{ route('demo.accounts') }}</a></p>
    </details>

    <div class="demo-logins-or"><span>or sign in with your own account</span></div>
</section>
@endif
