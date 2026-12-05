<?php

namespace App\Http\Middleware;

use App\Services\Demo\DemoMode;
use App\Services\Demo\DemoPiiMasker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * On a demo install (non-branded, see DemoMode) every patient and staff identity is shown masked,
 * on the web, the APIs and the apps. Branded installs pass straight through, untouched.
 */
class MaskDemoPii
{
    public function handle(Request $request, Closure $next)
    {
        if (!DemoMode::active()) {
            return $next($request);
        }

        DemoPiiMasker::register();

        $response = $next($request);

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }
        $type = (string) $response->headers->get('Content-Type');
        if (!preg_match('#text/html|application/json|text/plain|text/csv#', $type) || $request->is('docs', 'docs/*')) {
            return $response;
        }

        $content = $response->getContent();
        if (is_string($content) && $content !== '') {
            $response->setContent(DemoPiiMasker::scrubText($content, $this->publishedNumbers()));
        }

        return $response;
    }

    /** Numbers the install publishes on purpose (vendor and Hospital Config contacts) stay visible. */
    protected function publishedNumbers(): array
    {
        $settings = appsettings();

        return array_merge(
            [config('seo.vendor.phone')],
            preg_split('/[,;\/|]+/', (string) ($settings->contact_phones ?? '')) ?: []
        );
    }
}
