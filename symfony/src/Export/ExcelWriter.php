<?php

declare(strict_types=1);

namespace App\Export;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * F0.4 — the one place a spreadsheet is written.
 *
 * The legacy screens each built their own PHPExcel workbook with yellow
 * headers; the port has one small writer, so every export looks the same and a
 * new report costs a `headings` array and a `rows` array. It is deliberately
 * free of request globals: the controller decides the data and the filename.
 *
 * Money is written as a NUMBER carrying a `#,##0.00` format (never a
 * pre-formatted string), so the shop can still sum a column in Excel — most of
 * the legacy columns were text and could not be added up.
 */
final class ExcelWriter
{
    /**
     * @param  list<string>        $headings column titles, in order
     * @param  list<list<mixed>>   $rows     one array per row, values in heading order
     * @param  array{
     *     title?: string,
     *     sheet?: string,
     *     subtitle?: string|null,
     *     money?: list<int>,
     *     quantity?: list<int>,
     *     total?: array<int,mixed>|null,
     *     widths?: array<int,int>
     * } $options
     *     `money`/`quantity` are 0-based column indexes; `total` is a final row
     *     (a missing column stays empty) drawn bold with a rule above it.
     */
    public function bytes(array $headings, array $rows, array $options = []): string
    {
        $sheet = $this->sheet($headings, $rows, $options);
        $spreadsheet = $sheet->getParent();

        $writer = new Xlsx($spreadsheet);

        // PhpSpreadsheet writes to a stream; the temp file keeps the response a
        // plain string, so a caller (or a test) can have the bytes without a
        // kernel.
        $path = (string) tempnam(sys_get_temp_dir(), 'sp-export-');

        try {
            $writer->save($path);
            $bytes = (string) file_get_contents($path);
        } finally {
            @unlink($path);
            $spreadsheet?->disconnectWorksheets();
        }

        return $bytes;
    }

    /**
     * @param  list<string>        $headings
     * @param  list<list<mixed>>   $rows
     * @param  array<string,mixed> $options
     */
    public function download(string $filename, array $headings, array $rows, array $options = []): Response
    {
        $bytes = $this->bytes($headings, $rows, $options);

        return new Response($bytes, Response::HTTP_OK, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => $this->disposition($filename),
            'Content-Length' => (string) \strlen($bytes),
            // A report is a snapshot: never let a proxy hand back yesterday's
            // after the shop has been trading all morning.
            'Cache-Control' => 'no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /* ------------------------------------------------------------------ sheet */

    /**
     * @param  list<string>        $headings
     * @param  list<list<mixed>>   $rows
     * @param  array<string,mixed> $options
     */
    private function sheet(array $headings, array $rows, array $options): Worksheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // The tab label can be more specific than the header line: the header
        // carries the business, the tab says which report it is.
        $sheet->setTitle($this->sheetName((string) ($options['sheet'] ?? $options['title'] ?? 'Report')));
        $sheet->setShowGridlines(false);

        $columns = max(1, \count($headings));
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        $row = 1;

        if ((string) ($options['title'] ?? '') !== '') {
            $sheet->mergeCells('A1:' . $lastColumn . '1');
            $sheet->setCellValue('A1', (string) $options['title']);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getRowDimension(1)->setRowHeight(26);
            $row = 2;
        }

        if ((string) ($options['subtitle'] ?? '') !== '') {
            $sheet->mergeCells('A' . $row . ':' . $lastColumn . $row);
            $sheet->setCellValue('A' . $row, (string) $options['subtitle']);
            $sheet->getStyle('A' . $row)->getFont()->setSize(10)->getColor()->setRGB('64748B');
            $row++;
        }

        // One empty row between the heading block and the column titles, as a
        // printed report has.
        if ($row > 1) {
            $row++;
        }

        $headerRow = $row;

        foreach (array_values($headings) as $index => $heading) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . $headerRow, $heading);
        }

        $sheet->getStyle('A' . $headerRow . ':' . $lastColumn . $headerRow)->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'F1F5F9']],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(20);

        $firstDataRow = $headerRow + 1;

        foreach (array_values($rows) as $offset => $values) {
            $line = $firstDataRow + $offset;

            foreach (array_values($values) as $column => $value) {
                if ($column >= $columns) {
                    break;
                }

                $this->put($sheet, $column + 1, $line, $value);
            }
        }

        $lastDataRow = $firstDataRow + \count($rows) - 1;

        // Nothing to list: the total goes straight under the column titles, not
        // after a blank line. An empty ledger is a header and a closing balance.
        if (\count($rows) === 0) {
            $lastDataRow = $headerRow;
        } else {
            $this->align($sheet, $options['money'] ?? [], $firstDataRow, $lastDataRow, NumberFormat::FORMAT_NUMBER_00);
            $this->align($sheet, $options['quantity'] ?? [], $firstDataRow, $lastDataRow, '0.###');

            // The filter spans the data only — a title row above it would be
            // sorted along with the customers otherwise.
            $sheet->setAutoFilter('A' . $headerRow . ':' . $lastColumn . $lastDataRow);
        }

        if (isset($options['total']) && \is_array($options['total'])) {
            $totalRow = $lastDataRow + 1;

            foreach (array_values($options['total']) as $column => $value) {
                if ($column >= $columns) {
                    break;
                }

                $this->put($sheet, $column + 1, $totalRow, $value);
            }

            $sheet->getStyle('A' . $totalRow . ':' . $lastColumn . $totalRow)->applyFromArray([
                'font' => ['bold' => true],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '0F172A']]],
            ]);

            $this->align($sheet, $options['money'] ?? [], $totalRow, $totalRow, NumberFormat::FORMAT_NUMBER_00);
            $this->align($sheet, $options['quantity'] ?? [], $totalRow, $totalRow, '0.###');
        }

        // Freeze under the column titles so a long list keeps its headings.
        $sheet->freezePane('A' . $firstDataRow);

        $this->widths($sheet, $headings, $rows, $options['widths'] ?? []);

        return $sheet;
    }

    /**
     * Numbers stay numbers; everything else is text, written explicitly so a
     * value starting with `=`, `+` or `@` cannot become a formula.
     */
    private function put(Worksheet $sheet, int $columnIndex, int $row, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $cell = Coordinate::stringFromColumnIndex($columnIndex) . $row;

        if (\is_int($value) || \is_float($value)) {
            $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);

            return;
        }

        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
    }

    /** @param list<int> $columns */
    private function align(Worksheet $sheet, array $columns, int $firstRow, int $lastRow, string $format): void
    {
        foreach ($columns as $index) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $range = $column . $firstRow . ':' . $column . max($firstRow, $lastRow);

            $sheet->getStyle($range)->getNumberFormat()->setFormatCode($format);
            $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
    }

    /**
     * Column widths from the widest cell, clamped so one long note cannot make a
     * column a metre wide.
     *
     * @param list<string>      $headings
     * @param list<list<mixed>> $rows
     * @param array<int,int>    $explicit
     */
    private function widths(Worksheet $sheet, array $headings, array $rows, array $explicit): void
    {
        for ($index = 0; $index < \count($headings); $index++) {
            $width = isset($explicit[$index])
                ? (float) $explicit[$index]
                : (float) max(12, mb_strlen($headings[$index]) + 4);

            if (!isset($explicit[$index])) {
                foreach ($rows as $values) {
                    $value = array_values($values)[$index] ?? null;

                    if ($value === null || $value === '' || \is_bool($value)) {
                        continue;
                    }

                    $width = max($width, min(48.0, mb_strlen((string) $value) + 3));
                }
            }

            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }
    }

    /**
     * A worksheet name is capped at 31 characters and may not contain
     * `\ / ? * [ ] :` — Excel refuses the whole file otherwise.
     */
    private function sheetName(string $name): string
    {
        $clean = trim((string) preg_replace('/[\\\\\\/?*\\[\\]:]+/u', ' ', $name));

        return mb_substr($clean === '' ? 'Report' : $clean, 0, 31);
    }

    /**
     * `filename="…"` for plain names plus the RFC 5987 form for anything else,
     * so a customer called "Aïcha Diallo" keeps her name in the saved file.
     */
    private function disposition(string $filename): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7E]/', '_', $filename);

        return 'attachment; filename="' . str_replace(['"', '\\'], '', $ascii)
            . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
    }
}
