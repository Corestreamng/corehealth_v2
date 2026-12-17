<?php

namespace App\Http\Middleware;

use App\Services\AttendanceService;
use Closure;
use Illuminate\Http\Request;

/**
 * Authenticates an attendance terminal from its bearer token.
 *
 * The terminal app stores the token issued once at registration in the form
 * "<terminal_code>:<raw_token>"; AttendanceService verifies its bcrypt hash.
 */
class AuthenticateAttendanceTerminal
{
    protected AttendanceService $attendance;

    public function __construct(AttendanceService $attendance)
    {
        $this->attendance = $attendance;
    }

    public function handle(Request $request, Closure $next)
    {
        $bearer = $request->bearerToken() ?: $request->header('Authorization');
        $terminal = $this->attendance->authorizeTerminal($bearer);

        if ($terminal) {
            $request->attributes->set('attendance_terminal', $terminal);

            return $next($request);
        }

        // Native staff client terminal login: a Sanctum token belonging to an active
        // account with the ATTENDANCE or HR/Admin role may use the same kiosk endpoints.
        $user = $this->resolveSanctumUser($bearer);
        if ($user && (int) $user->status === 1 && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['ATTENDANCE', 'HR MANAGER', 'ADMIN', 'SUPERADMIN'])) {
            $request->setUserResolver(fn () => $user);
            $request->attributes->set('attendance_terminal', null);

            return $next($request);
        }

        return response()->json([
            'success' => false,
            'code' => 'invalid_terminal_token',
            'message' => 'Terminal authentication failed.',
        ], 401);
    }

    /**
     * Resolve a Sanctum personal access token from the Authorization header.
     */
    protected function resolveSanctumUser(?string $bearer = null): ?\App\Models\User
    {
        $token = trim((string) $bearer);
        if ($token === '') {
            return null;
        }
        if (stripos($token, 'Bearer ') === 0) {
            $token = trim(substr($token, 7));
        }
        if ($token === '') {
            return null;
        }

        try {
            $accessToken = \Laravel\Sanctum\PersonalAccessToken::findToken($token);
            if (!$accessToken) {
                return null;
            }
            $tokenable = $accessToken->tokenable;
            if ($tokenable instanceof \App\Models\User) {
                if ($accessToken->expires_at && $accessToken->expires_at->isPast()) {
                    return null;
                }

                return $tokenable;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }
}
