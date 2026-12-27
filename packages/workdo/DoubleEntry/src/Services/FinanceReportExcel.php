<?php

namespace Workdo\DoubleEntry\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Writes a finance report (as FinanceReportRegistry::run returns it) to an .xlsx file and returns its path. */
class FinanceReportExcel
{
    public function __construct(private AccountingReportExcelExportService $exporter)
    {
    }

    public function file(array $data): string
    {
        $headers = array_map(fn ($column) => $column['label'], $data['columns']);
        $numeric = [];
        foreach ($data['columns'] as $index => $column) {
            if (in_array($column['type'], ['money', 'number', 'percent'], true)) {
                $numeric[] = Coordinate::stringFromColumnIndex($index + 1);
            }
        }
        $firstKey = $data['columns'][0]['key'] ?? null;
        $rows = array_map(function ($row) use ($data, $firstKey) {
            return array_map(function ($column) use ($row, $firstKey) {
                $value = $row[$column['key']] ?? '';
                if (($row['_type'] ?? '') === 'percent' && $column['type'] === 'money' && is_numeric($value)) {
                    $value = number_format((float) $value, 1).'%';
                }
                if ($column['key'] === $firstKey && !empty($row['level'])) {
                    $value = str_repeat('    ', (int) $row['level']).$value;
                }

                return $value;
            }, $data['columns']);
        }, $data['rows']);

        $metadata = [__('Period') => $data['period']];
        foreach ($data['summary'] as $item) {
            $metadata[$item['label']] = $item['value'];
        }
        // The notes are part of the report (for example the cost centre and its warning), as on screen and in the PDF.
        foreach (array_values($data['notes'] ?? []) as $index => $note) {
            $metadata[$index === 0 ? __('Note') : __('Note').' '.($index + 1)] = $note;
        }

        return $this->exporter->create($data['title'], $metadata, $headers, $rows, $numeric);
    }
}
