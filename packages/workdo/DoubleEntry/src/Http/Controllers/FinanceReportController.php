<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\AccountingReportExcelExportService;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;

/** Phase 1 finance reports: one JSON, print (PDF) and Excel endpoint for every report key. */
class FinanceReportController extends Controller
{
    public function catalogue()
    {
        $this->authorizeReports();

        return response()->json(['reports' => FinanceReportRegistry::catalogue(), 'sections' => FinanceReportRegistry::sections()]);
    }

    public function show(Request $request, string $report)
    {
        return response()->json($this->build($request, $report));
    }

    public function print(Request $request, string $report)
    {
        return Inertia::render('DoubleEntry/Reports/Print/FinanceReport', ['report' => $this->build($request, $report)]);
    }

    public function excel(Request $request, string $report, AccountingReportExcelExportService $exporter)
    {
        $data = $this->build($request, $report);

        $headers = array_map(fn ($column) => $column['label'], $data['columns']);
        $numeric = [];
        foreach ($data['columns'] as $index => $column) {
            if (in_array($column['type'], ['money', 'number', 'percent'], true)) {
                $numeric[] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
            }
        }
        $firstKey = $data['columns'][0]['key'] ?? null;
        $rows = array_map(function ($row) use ($data, $firstKey) {
            return array_map(function ($column) use ($row, $firstKey) {
                $value = $row[$column['key']] ?? '';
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

        $path = $exporter->create($data['title'], $metadata, $headers, $rows, $numeric);

        return response()->download($path, $report.'-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function build(Request $request, string $report): array
    {
        $this->authorizeReports();
        abort_unless(FinanceReportRegistry::exists($report), 404);

        $filters = FinanceReportRegistry::filters($report, $request->only(['from_date', 'to_date', 'as_of_date']));

        return FinanceReportRegistry::run($report, $filters);
    }

    private function authorizeReports(): void
    {
        abort_unless(Auth::user()->can('manage-double-entry-reports'), 403);
    }
}
