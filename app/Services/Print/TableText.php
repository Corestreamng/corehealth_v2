<?php

namespace App\Services\Print;

use Illuminate\Support\Str;

/** The words of a table cell: what the web shows, without its markup. */
class TableText
{
    /** Keys a table row carries for the screen, never for a file. */
    private const SCREEN_ONLY = ['DT_RowIndex', 'DT_RowId', 'DT_RowClass', 'DT_RowData', 'DT_RowAttr', 'action', 'actions', 'checkbox', 'select', 'summary', 'row_data', 'card_data'];

    public static function plain(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (!is_scalar($value)) {
            return '';
        }
        $text = preg_replace('#<(br|/div|/p|/li|/tr|/small|/h\d)\b[^>]*>#i', ' $0', (string) $value);
        $text = preg_replace('#<(script|style)\b.*?</\1>#is', '', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * The columns of the file: those the screen asked for (key and heading, in its order), or else every field of
     * a row that is not there only for the screen.
     *
     * @return array<string, string> key => heading
     */
    public static function columns(array $keys, array $headings, array $firstRow): array
    {
        $out = [];
        foreach (array_values($keys) as $i => $key) {
            $heading = self::plain($headings[$i] ?? '');
            if (!is_string($key) || $key === '' || in_array($key, self::SCREEN_ONLY, true) || preg_match('/^actions?$/i', $heading)) {
                continue;
            }
            $out[$key] = $heading !== '' ? $heading : Str::headline($key);
        }
        if (!$out) {
            foreach ($firstRow as $key => $value) {
                if (!in_array($key, self::SCREEN_ONLY, true) && (is_scalar($value) || $value === null)) {
                    $out[$key] = Str::headline((string) $key);
                }
            }
        }

        return $out;
    }

    /** A figure as a number, so a spreadsheet can add it up. File numbers, phones and codes stay text. */
    public static function number(string $text): int|float|null
    {
        $t = preg_replace('/^₦\s?/u', '', $text);
        if (!preg_match('/^-?(0|[1-9]\d{0,2}(,\d{3})+|[1-9]\d{0,13})(\.\d+)?$/', $t)) {
            return null;
        }

        return $t === (string) (int) $t ? (int) $t : (float) str_replace(',', '', $t);
    }
}
