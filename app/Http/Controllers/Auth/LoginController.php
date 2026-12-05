<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Support\Auth\StaffLoginPolicy;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Handle post-authentication checks for employment status, deactivation, and locum passes.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  mixed  $user
     * @return mixed
     */
    protected function authenticated(Request $request, $user)
    {
        // Employment status, deactivation, suspension and locum passes (shared with the app hand-off)
        if ($message = StaffLoginPolicy::refusal($user)) {
            return $this->rejectLogin($request, $message);
        }

        return redirect()->intended($this->redirectPath());
    }

    /**
     * Demo logins (non-branded installs only) are created with their role on first use.
     */
    protected function attemptLogin(Request $request)
    {
        \App\Services\Demo\DemoMode::prepareLogin($request->input($this->username()), $request->input('password'));

        return $this->guard()->attempt($this->credentials($request), $request->boolean('remember'));
    }

    /**
     * Terminate session and redirect to login with error message.
     */
    protected function rejectLogin(Request $request, string $message)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }
}
