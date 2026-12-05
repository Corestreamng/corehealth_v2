<?php

namespace App\Services\Print;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * A table written to a file as its rows arrive: Excel and CSV are streamed to disk whatever their size; PDF and
 * print keep the rows for the branded page (and are limited by the caller).
 */
class TableFile
{
    private string $path;

    private $csv = null;

    private ?Writer $xlsx = null;

    /** @var array<int, array<int, string>> */
    private array $rows = [];

    public int $count = 0;

    public function __construct(public readonly string $kind, private readonly array $headings, private readonly string $title, private readonly string $subtitle)
    {
        $this->path = tempnam(sys_get_temp_dir(), 'export');
        $hospital = (string) (appsettings('site_name') ?: '');
        if ($kind === 'csv') {
            $this->csv = fopen($this->path, 'w');
            fwrite($this->csv, "\xEF\xBB\xBF");
            $this->line($this->headings);
        } elseif ($kind === 'xlsx') {
            $this->xlsx = new Writer();
            $this->xlsx->openToFile($this->path);
            foreach (array_filter([$hospital, $title, $subtitle]) as $heading) {
                $this->xlsx->addRow(new Row([new Cell\StringCell($heading)]));
            }
            $this->xlsx->addRow(new Row([]));
            $this->xlsx->addRow(new Row(array_map(fn ($h) => new Cell\StringCell($h), array_values($this->headings))));
        }
    }

    /** @param  array<int, string>  $cells  plain text, one per heading */
    public function add(array $cells): void
    {
        $this->count++;
        if ($this->csv) {
            $this->line($cells);
        } elseif ($this->xlsx) {
            // Always explicit cells: text beginning with "=" must never become a formula
            $this->xlsx->addRow(new Row(array_map(function (string $text) {
                $number = TableText::number($text);

                return $number === null ? new Cell\StringCell($text) : new Cell\NumericCell($number);
            }, array_values($cells))));
        } else {
            $this->rows[] = array_values($cells);
        }
    }

    private function line(array $cells): void
    {
        // A cell a spreadsheet would run as a formula is written as text
        $safe = array_map(fn ($c) => preg_match('/^[=+@\t\r]|^-(?![\d.])/', (string) $c) ? "'" . $c : $c, array_values($cells));
        fputcsv($this->csv, $safe);
    }

    /** The printable page of the collected rows. */
    public function html(bool $printNow = false): string
    {
        return view('print.table', [
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'headings' => array_values($this->headings),
            'rows' => $this->rows,
            'landscape' => $this->landscape(),
            'printNow' => $printNow,
        ])->render();
    }

    public function landscape(): bool
    {
        return count($this->headings) > 5;
    }

    /** Finish the file and return where it is (CSV and Excel). */
    public function close(): string
    {
        if ($this->csv) {
            fclose($this->csv);
            $this->csv = null;
        }
        $this->xlsx?->close();
        $this->xlsx = null;

        return $this->path;
    }
}
