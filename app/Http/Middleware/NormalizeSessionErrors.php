<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * Ensures the shared Blade `$errors` variable is always a ViewErrorBag even if legacy code
 * flashed a plain array into `session('errors')`.
 */
class NormalizeSessionErrors
{
    public function handle(Request $request, Closure $next)
    {
        $shared = View::shared('errors');
        if (is_array($shared)) {
            $bag = new ViewErrorBag();
            $bag->put('default', new MessageBag(Arr::flatten($shared)));
            View::share('errors', $bag);
        }

        return $next($request);
    }
}
