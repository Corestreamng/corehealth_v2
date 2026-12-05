<?php

namespace App\Http\Middleware;

use App\Services\Seo\SeoService;
use Closure;
use Illuminate\Http\Request;

/**
 * Keeps everything but the public pages out of search engines and AI indexes:
 * login, staff workbenches, patient portal, APIs, exports and files answer with
 * `X-Robots-Tag: noindex, nofollow`. The public pages (welcome page, robots.txt,
 * sitemap.xml, llms.txt, brand images, documentation on the product site) are left alone;
 * the welcome page sets its own robots meta tag.
 */
class AddRobotsTag
{
    protected const PUBLIC_PATHS = ['/', 'robots.txt', 'sitemap.xml', 'llms.txt', 'llms-full.txt', 'brand/*'];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($response->headers->has('X-Robots-Tag')) {
            return $response;
        }

        $seo = app(SeoService::class);
        $public = $request->is(...self::PUBLIC_PATHS)
            || ($request->is('docs', 'docs/*') && $seo->isProductHost());

        if (!$public || !$seo->indexable()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
