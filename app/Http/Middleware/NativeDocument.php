<?php

namespace App\Http\Middleware;

use App\Services\Print\PdfRenderer;
use App\Services\Print\SelfContainedHtml;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

/**
 * A printable document for the staff app. With `_document=1` a print route answers with what the device needs to
 * draw it with its own browser engine, so nothing extra is needed on the server (shared hosting has no Chromium):
 *
 *   - a print page (Blade) or `*_a4` / `*_thermal` HTML in JSON → `{kind: "html", a4?, thermal?, paper}`, each page
 *     self-contained;
 *   - a file the server already builds (dompdf PDF, Excel) → passed through as it is.
 *
 * The page is the web's own, from the same controller method; only its packaging differs.
 */
class NativeDocument
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->boolean('_document')) {
            return $next($request);
        }
        // Controllers that also serve JSON must give the page here
        $request->headers->set('Accept', 'text/html');
        $request->headers->remove('X-Requested-With');
        // Pages that extend the web layout expect what the web middleware shares
        if (!View::shared('errors')) {
            View::share('errors', new ViewErrorBag());
        }

        $response = $next($request);
        if (!$response->isSuccessful()) {
            return $response;
        }

        $documents = [];
        if ($response instanceof JsonResponse) {
            foreach ((array) $response->getData(true) as $key => $value) {
                if (is_string($value) && $value !== '' && preg_match('/_(a4|thermal)$/', (string) $key, $m)) {
                    $documents[$m[1]] ??= $value;
                }
            }
        } elseif ($response instanceof Response && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $documents[str_contains($request->path(), 'thermal') ? 'thermal' : 'a4'] = (string) $response->getContent();
        } else {
            return $response; // a PDF or spreadsheet the server built
        }
        if (!$documents) {
            return response()->json(['success' => false, 'message' => 'There is nothing to print here.'], 422);
        }

        return response()->json([
            'success' => true,
            'kind' => 'html',
            'paper' => PdfRenderer::paper(),
        ] + array_map(fn (string $html) => SelfContainedHtml::make($html), $documents));
    }
}
