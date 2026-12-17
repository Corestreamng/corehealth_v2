<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Fruitcake\Cors\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\AddRobotsTag::class,
        \App\Http\Middleware\MaskDemoPii::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\NormalizeSessionErrors::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\DatabaseQueryTagger::class,
            \App\Http\Middleware\LocalizationMiddleware::class,
            \App\Http\Middleware\CheckSuspension::class,
            \App\Http\Middleware\ExportsDataTable::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\DatabaseQueryTagger::class,
            \App\Http\Middleware\LocalizationMiddleware::class,
            \App\Http\Middleware\ExportsDataTable::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $routeMiddleware = [
        'printable' => \App\Http\Middleware\PrintableDocument::class,
        'native.document' => \App\Http\Middleware\NativeDocument::class,
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'role' => \Spatie\Permission\Middlewares\RoleMiddleware::class,
        'native.workspace' => \App\Http\Middleware\EnsureNativeWorkspace::class,
        'native.condition' => \App\Http\Middleware\EnsureNativeCondition::class,
        'mobile.json' => \App\Http\Middleware\MobileRedirectToJson::class,
        'permission' => \Spatie\Permission\Middlewares\PermissionMiddleware::class,
        'role_or_permission' => \Spatie\Permission\Middlewares\RoleOrPermissionMiddleware::class,
        'auth.basic.sha256' => \App\Http\Middleware\BasicAuthSha256::class,
        'check.suspension' => \App\Http\Middleware\CheckSuspension::class,
        'interop.auth' => \App\Interoperability\Http\Middleware\AuthenticateInterop::class,
        'interop.ndpa' => \App\Interoperability\Http\Middleware\CheckNdpaConsent::class,
        'interop.sdk' => \App\Interoperability\Http\Middleware\AuthenticateSdkToken::class,
        'attendance.terminal' => \App\Http\Middleware\AuthenticateAttendanceTerminal::class,
    ];
}
