<?php

namespace Workdo\DoubleEntry\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AccountingReportExcelExportService
{
    /** With $textOnly every cell is written as text, so a value that starts with = is never read as a formula. */
    public function create(string $title, array $metadata, array $headers, array $rows, array $numericColumns = [], bool $textOnly = false): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft($textOnly && app()->getLocale() === 'ar');
        $sheet->setTitle(substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $title), 0, 31) ?: 'Report');
        $lastColumn = Coordinate::stringFromColumnIndex(max(1, count($headers)));

        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle("A1:{$lastColumn}1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $rowNumber = 2;
        foreach ($metadata as $label => $value) {
            $sheet->setCellValue("A{$rowNumber}", $label);
            $textOnly
                ? $sheet->setCellValueExplicit("B{$rowNumber}", (string) $value, DataType::TYPE_STRING)
                : $sheet->setCellValue("B{$rowNumber}", $value);
            $sheet->getStyle("A{$rowNumber}")->getFont()->setBold(true);
            $rowNumber++;
        }
        $rowNumber++;
        $headerRow = $rowNumber;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF111827');

        foreach ($rows as $row) {
            $rowNumber++;
            if ($textOnly) {
                foreach (array_values($row) as $index => $value) {
                    $sheet->setCellValueExplicit([$index + 1, $rowNumber], (string) $value, DataType::TYPE_STRING);
                }
                continue;
            }
            // fromArray() compares with != null, which also skips 0; write each cell so a zero shows as 0, as on screen.
            foreach (array_values($row) as $index => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $sheet->setCellValue([$index + 1, $rowNumber], $value);
            }
        }

        foreach ($numericColumns as $column) {
            $sheet->getStyle("{$column}".($headerRow + 1).":{$column}{$rowNumber}")
                ->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("{$column}".($headerRow + 1).":{$column}{$rowNumber}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$rowNumber}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$rowNumber}")->getAlignment()->setWrapText(true);
        foreach (range(1, count($headers)) as $index) {
            $column = Coordinate::stringFromColumnIndex($index);
            $sheet->getColumnDimension($column)->setWidth(in_array($column, $numericColumns, true) ? 18 : 28);
        }
        $sheet->freezePane('A'.($headerRow + 1));
        if ($rows !== []) {
            $sheet->setAutoFilter("A{$headerRow}:{$lastColumn}{$rowNumber}");
        }

        $temporary = tempnam(sys_get_temp_dir(), 'accounting-report-');
        (new Xlsx($spreadsheet))->save($temporary);
        $spreadsheet->disconnectWorksheets();

        return $temporary;
    }
}
