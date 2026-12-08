<?php

/*
| Printing and exports (docs/developer/print-and-export-plan.md). PDFs are made by a Chromium on this server,
| so the web, a download and the staff app show the same page.
*/
return [
    // Path of the Chromium/Chrome binary; empty = look in the usual places
    'chromium_path' => env('CHROMIUM_PATH'),
    // Needed when PHP runs as root (the Docker image)
    'no_sandbox' => (bool) env('CHROMIUM_NO_SANDBOX', false),
    'timeout_ms' => (int) env('CHROMIUM_TIMEOUT_MS', 30000),
    // PDF and print take at most this many rows of a table; Excel and CSV take them all
    'pdf_row_limit' => (int) env('PRINT_PDF_ROW_LIMIT', 5000),
    // The same when the server has no Chromium and PHP writes the PDF itself
    'pdf_row_limit_basic' => (int) env('PRINT_PDF_ROW_LIMIT_BASIC', 1000),
    // How long one export may run: the whole of a large table takes longer than an ordinary request
    'export_seconds' => (int) env('PRINT_EXPORT_SECONDS', 600),
    // Rows fetched per round when a table is exported
    'export_chunk' => (int) env('PRINT_EXPORT_CHUNK', 1000),
];
