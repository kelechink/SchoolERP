<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

/** Report sections (title, headings, rows) one after another on a sheet. */
class ReportSectionsExport implements FromArray, ShouldAutoSize
{
    public function __construct(private string $title, private array $sections) {}

    public static function text(mixed $cell): string
    {
        return is_array($cell) ? (string) ($cell['v'] ?? '') : (string) $cell;
    }

    public function array(): array
    {
        $out = [[$this->title], []];
        foreach ($this->sections as $section) {
            $out[] = [$section['title']];
            $out[] = $section['headings'];
            foreach ($section['rows'] as $row) {
                $out[] = array_map([self::class, 'text'], $row);
            }
            $out[] = [];
        }

        return $out;
    }
}
