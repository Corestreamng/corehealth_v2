<?php

namespace App\Http\Middleware;

use App\Services\Demo\DemoMode;
use App\Services\Demo\DemoPiiMasker;
use App\Services\Print\PdfRenderer;
use App\Services\Print\PdfUnavailable;
use App\Services\Print\TableFile;
use App\Services\Print\TableText;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Exports any server-side table: a DataTables request with `_export=xlsx|csv|pdf|print` is answered with a file of
 * EVERY row that matches its filters, search and order, not only the page on screen.
 *
 * It sits in the web and API groups and asks the same route for page after page, so each page passes the route's
 * own guards, scopes and column rendering: an export can never show what the screen would not.
 *
 * `_columns[]` and `_headings[]` name the file's columns; `_title` its heading; `_wrap=1` returns the file inside
 * JSON for the staff app.
 */
class ExportsDataTable
{
    private const KINDS = ['xlsx', 'csv', 'pdf', 'print'];

    private const MIME = ['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'csv' => 'text/csv; charset=UTF-8', 'pdf' => 'application/pdf', 'print' => 'text/html; charset=UTF-8'];

    public function __construct(private PdfRenderer $renderer)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $kind = $request->input('_export');
        if (!in_array($kind, self::KINDS, true) || !$request->has('draw')) {
            return $next($request);
        }

        set_time_limit((int) config('print.export_seconds', 600));
        $chunk = max(1, (int) config('print.export_chunk', 1000));
        [$response, $data] = $this->page($request, $next, 0, $chunk);
        if ($data === null) {
            return $response;
        }

        $total = (int) ($data['recordsFiltered'] ?? count($data['data']));
        // Without Chromium (typical on cPanel) a table PDF is written by PHP itself, which is far slower
        $basic = $kind === 'pdf' && $this->renderer->unavailableReason() !== null;
        $limit = (int) config($basic ? 'print.pdf_row_limit_basic' : 'print.pdf_row_limit', $basic ? 1000 : 5000);
        if (in_array($kind, ['pdf', 'print'], true) && $total > $limit) {
            return response()->json(['success' => false, 'message' => number_format($total) . ' rows are too many for PDF or print (the limit is ' . number_format($limit) . '). Narrow the filters, or export to Excel or CSV.'], 422);
        }

        $columns = TableText::columns((array) $request->input('_columns', []), (array) $request->input('_headings', []), (array) ($data['data'][0] ?? []));
        $title = TableText::plain($request->input('_title')) ?: Str::headline(basename($request->path()));
        $file = new TableFile($kind, $columns, $title, $this->subtitle($request, $total));
        $keep = DemoMode::active() ? preg_split('/[,;\/|]+/', (string) appsettings('contact_phones')) : null;

        $offset = 0;
        while ($data !== null) {
            $rows = $data['data'];
            foreach ($rows as $row) {
                $file->add(array_map(function (string $key) use ($row, $keep) {
                    $text = TableText::plain(data_get($row, $key));

                    return $keep === null ? $text : DemoPiiMasker::scrubText($text, $keep);
                }, array_keys($columns)));
            }
            $offset += count($rows);
            // A table that ignores paging sends everything at once; a short page is the last one
            if (count($rows) < $chunk || count($rows) > $chunk || $offset >= $total) {
                break;
            }
            [$response, $data] = $this->page($request, $next, $offset, $chunk);
            if ($data === null) {
                return $response; // never hand over a file that is silently short
            }
        }

        // NDPA: who took which records out of the system
        Log::info('table.export', ['user_id' => optional($request->user())->id, 'path' => $request->path(), 'format' => $kind, 'rows' => $file->count]);

        return $this->send($request, $file, $title);
    }

    /** Chromium when the server has it; the PHP writer otherwise. The table page is simple enough for both. */
    private function tablePdf(TableFile $file): string
    {
        if ($this->renderer->unavailableReason() === null) {
            try {
                return $this->renderer->a4($file->html(), $file->landscape());
            } catch (PdfUnavailable) {
                // Chromium is there but would not start: fall back rather than refuse the file
            }
        }

        return Pdf::loadHTML($file->html())->setPaper('a4', $file->landscape() ? 'landscape' : 'portrait')->output();
    }

    /** One page of the table through the rest of the pipeline: [response, decoded body or null]. */
    private function page(Request $request, Closure $next, int $start, int $length): array
    {
        $request->merge(['start' => $start, 'length' => $length]);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->headers->set('Accept', 'application/json');
        $response = $next($request);
        if (!$response instanceof JsonResponse || !$response->isSuccessful()) {
            return [$response, null];
        }
        $data = $response->getData(true);

        return [$response, is_array($data) && isset($data['data']) && is_array($data['data']) && !isset($data['error']) ? $data : null];
    }

    private function subtitle(Request $request, int $total): string
    {
        $parts = [number_format($total) . ' records'];
        $from = $request->input('start_date') ?: $request->input('date_from');
        $to = $request->input('end_date') ?: $request->input('date_to');
        if (is_string($from) && is_string($to) && $from !== '' && $to !== '') {
            $parts[] = "{$from} to {$to}";
        }
        $search = $request->searchText();
        if ($search !== '') {
            $parts[] = "search: {$search}";
        }
        $parts[] = 'exported ' . now()->format('d M Y H:i') . ($request->user() ? ' by ' . userfullname($request->user()->id) : '');

        return implode('  ·  ', $parts);
    }

    private function send(Request $request, TableFile $file, string $title)
    {
        $kind = $file->kind;
        $name = Str::slug($title) . '-' . now()->format('Ymd-Hi') . '.' . ($kind === 'print' ? 'html' : $kind);

        try {
            $bytes = match ($kind) {
                'pdf' => $this->tablePdf($file),
                'print' => $file->html(!$request->boolean('_wrap')),
                default => null,
            };
        } catch (PdfUnavailable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 503);
        }
        $path = $bytes === null ? $file->close() : null;

        if ($request->boolean('_wrap')) {
            $bytes ??= file_get_contents($path);
            if ($path) {
                @unlink($path);
            }

            return response()->json(['success' => true, 'name' => $name, 'mime' => self::MIME[$kind], 'rows' => $file->count, 'file' => base64_encode($bytes)]);
        }
        $headers = ['Content-Type' => self::MIME[$kind], 'X-Export-Rows' => (string) $file->count];
        if ($path) {
            return response()->download($path, $name, $headers)->deleteFileAfterSend();
        }

        return response($bytes, 200, $headers + ['Content-Disposition' => ($kind === 'print' ? 'inline' : 'attachment') . '; filename="' . $name . '"']);
    }
}
