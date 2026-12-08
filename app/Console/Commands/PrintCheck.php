<?php

namespace App\Console\Commands;

use App\Services\Print\PdfRenderer;
use App\Services\Print\PdfUnavailable;
use Illuminate\Console\Command;

/** Run after installing a server: can it make the PDFs that downloads and the staff app need? */
class PrintCheck extends Command
{
    protected $signature = 'print:check';

    protected $description = 'Check that this server can make PDFs (A4 and the configured thermal roll)';

    public function handle(PdfRenderer $renderer): int
    {
        $this->line('Excel, CSV and printing from the browser need nothing more than PHP.');
        $this->line('Chromium: ' . ($renderer->binary() ?: 'not found (set CHROMIUM_PATH in .env)'));
        if ($reason = $renderer->unavailableReason()) {
            $this->warn($reason);
            $this->line('Without Chromium: table PDFs are written by PHP (at most ' . config('print.pdf_row_limit_basic') . ' rows); receipts print from the web browser; the staff app cannot print documents.');
            $this->line('cPanel with root (VPS): install Chromium (dnf install chromium), enable the "sockets" PHP extension in EasyApache, allow proc_open, set CHROMIUM_PATH.');

            return self::FAILURE;
        }

        try {
            $a4 = $renderer->a4('<html><body><h1>Print check</h1></body></html>');
            $roll = $renderer->thermal('<html><body><p>Print check</p></body></html>');
        } catch (PdfUnavailable $e) {
            $this->error($e->getMessage() . ' ' . ($e->getPrevious()?->getMessage() ?? ''));

            return self::FAILURE;
        }
        $this->info(sprintf('A4 %d bytes, thermal (%s) %d bytes. PDFs work.', strlen($a4), appsettings('thermal_printer_width') ?: 'w80', strlen($roll)));

        return self::SUCCESS;
    }
}
