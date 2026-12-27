<?php

namespace Workdo\HrAdvanced\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** CSV, Excel and PDF of a report result (same columns and rows as on screen). */
class ReportExporter
{
    /** Cells starting with = + - @ would run as formulas in Excel: neutralise them. */
    public static function safe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
    }

    /** Header cells and body lines (array of arrays, in column order) of a result. */
    public function table(array $result): array
    {
        $keys = array_column($result['columns'], 'key');
        $head = array_column($result['columns'], 'label');
        $lines = [];
        foreach ($result['rows'] as $row) {
            $lines[] = array_map(fn ($k) => self::safe($row[$k] ?? null), $keys);
        }
        $totals = $result['totals'] ?? null;
        if ($totals && array_intersect_key($totals, array_flip($keys))) {
            $lines[] = array_map(fn ($k) => self::safe($totals[$k] ?? null), $keys);
        }

        return [$head, $lines];
    }

    public function csv(array $result, string $name)
    {
        [$head, $lines] = $this->table($result);

        return response()->streamDownload(function () use ($head, $lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($lines as $line) {
                fputcsv($out, $line);
            }
            fclose($out);
        }, $name . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(array $result, string $name)
    {
        [$head, $lines] = $this->table($result);
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([$head, ...$lines], null, 'A1');
        $tmp = tempnam(sys_get_temp_dir(), 'hra-rep-');
        (new Xlsx($book))->save($tmp);

        return response()->download($tmp, $name . '.xlsx')->deleteFileAfterSend(true);
    }

    /** A4 landscape PDF: bilingual title, company name, generated date, the table. Arabic is shaped by mPDF. */
    public function pdf(HrReport $report, array $result, int $companyId, array $filters, string $name)
    {
        if (!class_exists(\Mpdf\Mpdf::class)) {
            throw ValidationException::withMessages(['format' => __('PDF output is not available on this server.')]);
        }
        [$head, $lines] = $this->table($result);
        $e = fn ($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $company = (string) DB::table('users')->where('id', $companyId)->value('name');

        $html = '<style>body{font-family:dejavusans,sans-serif;font-size:8pt;color:#111}table{border-collapse:collapse;width:100%}'
            . 'th{background:#e8e8e8;border:0.4pt solid #555;padding:3px 4px;text-align:left}td{border:0.4pt solid #999;padding:3px 4px;vertical-align:top}'
            . 'h1{font-size:13pt;margin:0}.ar{direction:rtl;text-align:right}.muted{color:#555;font-size:8pt}</style>'
            . '<table><tr><td style="border:0"><h1>' . $e($report->title()) . '</h1></td><td style="border:0" class="ar"><h1>' . $e($report->titleAr()) . '</h1></td></tr></table>'
            . '<p class="muted">' . $e($company) . ' | ' . $e(__('Generated')) . ': ' . $e(now()->format('Y-m-d H:i')) . $this->filterLine($filters, $e) . '</p>'
            . '<table><thead><tr>';
        foreach ($head as $h) {
            $html .= '<th>' . $e($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($lines as $line) {
            $html .= '<tr>';
            foreach ($line as $cell) {
                $html .= '<td>' . $e(is_array($cell) ? json_encode($cell, JSON_UNESCAPED_UNICODE) : $cell) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        $tmp = storage_path('app/mpdf-tmp');
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'L', 'tempDir' => $tmp,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'autoArabic' => true,
            'default_font' => 'dejavusans', 'default_font_size' => 8,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12,
            'useSubstitutions' => true,
        ]);
        $mpdf->SetTitle($report->title());
        $mpdf->SetCreator('HR Advanced');
        $mpdf->WriteHTML($html);
        $pdf = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $name . '.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function filterLine(array $filters, callable $e): string
    {
        $parts = [];
        if (!empty($filters['date_from'])) {
            $parts[] = $filters['date_from'] . ' - ' . $filters['date_to'];
        }

        return $parts ? ' | ' . $e(implode(', ', $parts)) : '';
    }
}
