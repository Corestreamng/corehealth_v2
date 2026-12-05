<?php

namespace App\Http\Middleware;

use App\Services\Print\PdfRenderer;
use App\Services\Print\PdfUnavailable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Print routes answer with the document's HTML as `<name>_a4` and `<name>_thermal` (receipt, invoice, statement,
 * deposit receipt). With `format=pdf` (and `paper=a4|thermal`) the same HTML comes back as a PDF, after the
 * route's own checks and data: nothing about the document is built twice.
 */
class PrintableDocument
{
    public function __construct(private PdfRenderer $renderer)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($request->input('format') !== 'pdf' || !$response instanceof JsonResponse || !$response->isSuccessful()) {
            return $response;
        }

        $paper = $request->input('paper') === 'thermal' ? 'thermal' : 'a4';
        $data = (array) $response->getData(true);
        $name = null;
        foreach ($data as $key => $value) {
            if (str_ends_with((string) $key, "_{$paper}") && is_string($value) && $value !== '') {
                $name = $key;

                break;
            }
        }
        if (!$name) {
            return response()->json(['success' => false, 'message' => 'This document has no ' . ($paper === 'a4' ? 'A4' : 'thermal') . ' layout.'], 422);
        }

        try {
            $pdf = $paper === 'thermal' ? $this->renderer->thermal($data[$name]) : $this->renderer->a4($data[$name]);
        } catch (PdfUnavailable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 503);
        }

        $file = str_replace('_', '-', $name) . '-' . now()->format('Ymd-His') . '.pdf';

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $file . '"']);
    }
}
