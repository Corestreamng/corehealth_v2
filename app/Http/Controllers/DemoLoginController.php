<?php

namespace App\Http\Controllers;

use App\Services\Demo\DemoMode;
use App\Support\Auth\StaffLoginPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * One-tap sign-in to the public demo, one account per role (config/demo-accounts.json).
 * Answers 404 on every install that is not in demo mode (all branded installs).
 */
class DemoLoginController extends Controller
{
    public function login(Request $request, string $key)
    {
        abort_unless(DemoMode::active(), 404);
        $account = DemoMode::account($key);
        abort_unless($account, 404);

        $user = DemoMode::ensure($account);
        if (!$user) {
            return redirect()->route('login')->withErrors(['email' => 'The demo account could not be opened. Please try again.']);
        }
        if ($message = StaffLoginPolicy::refusal($user)) {
            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(\App\Providers\RouteServiceProvider::HOME);
    }

    /** The demo logins as JSON, for tools and AI assistants trying CoreHealth. */
    public function accounts()
    {
        abort_unless(DemoMode::active(), 404);

        return response()->json([
            'about' => 'Public demo logins for CoreHealth EMR by CorestreamNG. Data is fictional or masked and is reset every midnight.',
            'login_url' => route('login'),
            'password' => DemoMode::password(),
            'accounts' => collect(DemoMode::accounts())->map(fn ($a) => [
                'role' => $a['role'],
                'label' => $a['label'],
                'email' => $a['email'],
                'workspace' => $a['workspace'],
                'one_tap_login' => route('demo.login', $a['key']),
            ])->values(),
        ]);
    }
}
