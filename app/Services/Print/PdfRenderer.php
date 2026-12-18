<?php

namespace App\Services\Print;

use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Communication\Message;
use Illuminate\Support\Facades\Log;

/**
 * Turns one of our own printable HTML pages into a PDF with the server's Chromium, so a download and the staff
 * app get exactly what the web prints. The browser has no network: pages carry their own styles and images.
 */
class PdfRenderer
{
    /** Roll width in millimetres of each "Thermal Printer Paper Width" setting (Hospital Config). */
    public const ROLLS = ['xp58' => 57.5, 'w58' => 57.5, 'w76' => 76.0, 'w80' => 80.0, 'w112' => 112.0];

    private const COMMON_PATHS = ['/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/snap/bin/chromium', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'];

    /** The configured thermal roll: its setting key, roll width and the width the printer can mark. */
    public static function paper(?string $key = null): array
    {
        $key = $key ?: (appsettings('thermal_printer_width') ?: 'w80');

        return ['key' => $key, 'roll_mm' => self::ROLLS[$key] ?? 80.0, 'print_mm' => (float) rtrim(getThermalPrinterWidth(), 'm')];
    }

    public function binary(): ?string
    {
        $configured = config('print.chromium_path');
        if ($configured) {
            return is_executable($configured) ? $configured : null;
        }
        foreach (self::COMMON_PATHS as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Why Chromium cannot be used here, or null when it can. Shared and cPanel hosting often lacks the binary,
     * forbids starting programs, or has no sockets extension.
     */
    public function unavailableReason(): ?string
    {
        if (!class_exists(BrowserFactory::class)) {
            return 'The Chromium driver is not installed (composer require chrome-php/chrome).';
        }
        if (!function_exists('proc_open')) {
            return 'PHP may not start programs here (proc_open is in disable_functions).';
        }
        if (!extension_loaded('sockets')) {
            return 'The PHP "sockets" extension is not enabled.';
        }
        if (!$this->binary()) {
            return 'Chromium is not installed, or CHROMIUM_PATH is wrong.';
        }

        return null;
    }

    /** An A4 page, as the document's own print styles lay it out. */
    public function a4(string $html, bool $landscape = false): string
    {
        return $this->render($html, function ($page, int $timeout) use ($landscape) {
            return $page->pdf([
                'printBackground' => true,
                'preferCSSPageSize' => !$landscape,
                'landscape' => $landscape,
                'paperWidth' => 8.27,
                'paperHeight' => 11.69,
                'marginTop' => 0.39,
                'marginBottom' => 0.39,
                'marginLeft' => 0.39,
                'marginRight' => 0.39,
            ]);
        });
    }

    /**
     * One slip on the facility's thermal roll: the page is the roll's width, the printed area the printer's,
     * and the length that of the content.
     */
    public function thermal(string $html, ?string $widthKey = null): string
    {
        $widthKey = $widthKey ?: (appsettings('thermal_printer_width') ?: 'w80');
        $roll = self::ROLLS[$widthKey] ?? self::ROLLS['w80'];
        $printable = (float) (['xp58' => 48, 'w58' => 54, 'w76' => 72, 'w80' => 78, 'w112' => 104][$widthKey] ?? 78);
        $side = max(0, ($roll - $printable) / 2);
        $px = fn (float $mm) => (int) round($mm * 96 / 25.4);

        return $this->render($html, function ($page, int $timeout) use ($roll, $printable, $side, $px) {
            // Measured as it will print: print styles, at the printed width
            $page->getSession()->sendMessageSync(new Message('Emulation.setEmulatedMedia', ['media' => 'print']));
            $page->setViewport($px($printable), 200)->await($timeout);
            $height = (float) $page->evaluate('Math.ceil(document.body.getBoundingClientRect().height)')->getReturnValue($timeout);

            return $page->pdf([
                'printBackground' => true,
                'preferCSSPageSize' => false,
                'paperWidth' => $roll / 25.4,
                'paperHeight' => max(30.0, $height * 25.4 / 96 + 4) / 25.4,
                'marginTop' => 0,
                'marginBottom' => 0,
                'marginLeft' => $side / 25.4,
                'marginRight' => $side / 25.4,
            ]);
        }, ['@page { size: auto !important; margin: 0 !important; }']);
    }

    private function render(string $html, \Closure $print, array $extraCss = []): string
    {
        if ($reason = $this->unavailableReason()) {
            throw new PdfUnavailable('This server cannot make this PDF: ' . $reason . ' Printing from the web browser still works.');
        }
        $binary = $this->binary();
        $timeout = (int) config('print.timeout_ms', 30000);
        if ($extraCss) {
            $style = '<style>' . implode("\n", $extraCss) . '</style>';
            $html = str_contains($html, '</body>') ? str_replace('</body>', $style . '</body>', $html) : $html . $style;
        }

        $browser = null;

        try {
            $noSandbox = (bool) config('print.no_sandbox');
            $flags = ['--host-resolver-rules=MAP * ~NOTFOUND', '--disable-gpu', '--disable-dev-shm-usage'];
            if ($noSandbox) {
                $flags[] = '--disable-setuid-sandbox';
            }
            $browser = (new BrowserFactory($binary))->createBrowser([
                'headless' => true,
                'noSandbox' => $noSandbox,
                'startupTimeout' => 20,
                // Every name resolves to nothing: a page can never reach out while it is being printed
                'customFlags' => $flags,
            ]);
            $page = $browser->createPage();
            $page->setHtml($html, $timeout);

            return base64_decode($print($page, $timeout)->getBase64($timeout));
        } catch (\Throwable $e) {
            Log::error('PDF rendering failed', ['error' => $e->getMessage()]);

            throw new PdfUnavailable('The PDF could not be made. Print from the browser, or ask your administrator to run "php artisan print:check".', 0, $e);
        } finally {
            $browser?->close();
        }
    }
}
