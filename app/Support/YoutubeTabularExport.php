<?php

declare(strict_types=1);

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class YoutubeTabularExport
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $columns
     * @param  array<string, string>  $labels
     */
    public static function csvContent(array $rows, array $columns, array $labels, string $delimiterChar): string
    {
        $sep = $delimiterChar === ',' ? ',' : ';';
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_map(fn (string $c): string => $labels[$c] ?? $c, $columns), $sep);
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $c) {
                $v = $row[$c] ?? '';
                if (is_float($v) || is_int($v)) {
                    $line[] = (string) $v;
                } elseif ($v === null) {
                    $line[] = '';
                } else {
                    $line[] = (string) $v;
                }
            }
            fputcsv($fh, $line, $sep);
        }
        rewind($fh);
        $content = stream_get_contents($fh);
        fclose($fh);

        return is_string($content) ? $content : '';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $columns
     * @param  array<string, string>  $labels
     */
    public static function xlsxBinary(array $rows, array $columns, array $labels): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $colIndex = 1;
        foreach ($columns as $key) {
            $sheet->setCellValue([$colIndex, 1], $labels[$key] ?? $key);
            $colIndex++;
        }
        $rowIndex = 2;
        foreach ($rows as $row) {
            $colIndex = 1;
            foreach ($columns as $key) {
                $v = $row[$key] ?? '';
                $sheet->setCellValue([$colIndex, $rowIndex], $v === null ? '' : $v);
                $colIndex++;
            }
            $rowIndex++;
        }
        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }
}
