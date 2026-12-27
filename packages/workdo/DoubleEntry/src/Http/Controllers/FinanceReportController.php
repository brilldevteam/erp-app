<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\FinanceReports\DrillDown;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;

/** Phase 1 finance reports: one JSON, print (PDF) and Excel endpoint for every report key. */
class FinanceReportController extends Controller
{
    public function catalogue()
    {
        $this->authorizeReports();

        $sections = FinanceReportRegistry::sections();

        return response()->json([
            'reports' => FinanceReportRegistry::catalogue(),
            'sections' => $sections,
            'cost_centres' => \Workdo\Account\Services\CostCentres::reportOptions(),
            'budgets' => \Workdo\DoubleEntry\Services\FinanceReports\BudgetReports::options(),
            'projects' => \Workdo\DoubleEntry\Services\FinanceReports\ProjectReports::options(),
            'currencies' => \Workdo\DoubleEntry\Services\FinanceReports\CurrencyFilter::options(),
            // Cash and bank accounts for the Payment Run "Pay from" filter (names masked as in the reports).
            'pay_from_accounts' => collect(app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class)->accounts())
                ->filter(fn ($account) => $account['is_cash'])->map(fn ($account, $id) => ['id' => $id, 'label' => $account['label']])->values(),
            // Reports with a page of their own.
            'pages' => array_map(
                fn ($page) => ['title' => $page[0], 'section_label' => $sections['controls'], 'url' => route($page[2])],
                array_values(array_filter([
                    [__('Audit Trail'), 'view-audit-trail', 'double-entry.audit-trail.index'],
                    [__('Period Closing'), 'view-accounting-periods', 'account.accounting-periods.index'],
                ], fn ($page) => Auth::user()->can($page[1])))
            ),
        ]);
    }

    public function show(Request $request, string $report)
    {
        return response()->json($this->build($request, $report));
    }

    public function print(Request $request, string $report)
    {
        $data = $this->build($request, $report);
        // Links and drill-downs are for the screen only.
        $data['rows'] = array_map(fn ($row) => array_diff_key($row, ['_link' => 1, '_drill' => 1, '_user_id' => 1]), $data['rows']);
        $data['summary'] = array_map(fn ($item) => array_diff_key($item, ['_drill' => 1]), $data['summary']);

        return Inertia::render('DoubleEntry/Reports/Print/FinanceReport', ['report' => $data]);
    }

    /** The ledger lines or documents behind one figure. The request repeats the instruction the report gave for it. */
    public function drill(Request $request, DrillDown $drillDown)
    {
        $this->authorizeReports();
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_merge(['ledger'], DrillDown::DOCUMENT_KINDS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => [$request->input('kind') === 'ledger' ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'accounts' => ['required_if:kind,ledger', 'nullable', 'string', 'max:10000', 'regex:/^\d+(,\d+)*$/'],
            'sign' => ['nullable', Rule::in([1, -1])],
            'side' => ['nullable', Rule::in(['net', 'debit', 'credit'])],
            'party' => ['nullable', 'integer'],
            'product' => ['nullable', 'integer'],
            'bucket' => ['nullable', 'string', 'max:30'],
            'measure' => ['nullable', Rule::in(['pending', 'approved', 'spent', 'open'])],
            'cost_centre' => ['nullable', 'string', 'max:30'],
            'project' => ['nullable', 'string', 'max:30'],
        ]);
        $page = (int) ($data['page'] ?? 1);

        if ($data['kind'] === 'ledger') {
            return response()->json($drillDown->ledgerLines(
                array_map('intval', explode(',', $data['accounts'])), $data['from'] ?? null, $data['to'],
                (int) ($data['sign'] ?? 1), $data['side'] ?? 'net', $page, $data['cost_centre'] ?? null, $data['project'] ?? null
            ));
        }
        // These figures are for a period or a date; without one the list would be of something else.
        if (in_array($data['kind'], ['customer_payments', 'product_sales', 'petty_cash_requests', 'petty_cash_reimbursements', 'po_commitments'], true)) {
            $request->validate(['from' => ['required'], 'to' => ['required']]);
        }
        if ($data['kind'] === 'bill_aging') {
            $request->validate(['to' => ['required']]);
        }

        return response()->json($drillDown->documentList($data['kind'], $data, $page));
    }

    /** One journal with its lines and source document, opened from any report. */
    public function journal(int $id, DrillDown $drillDown)
    {
        $user = Auth::user();
        abort_unless($user->can('manage-double-entry-reports') || $user->can('view-journal-entry') || $user->can('view-general-ledger'), 403);

        return response()->json($drillDown->journal($id) ?? abort(404));
    }

    public function excel(Request $request, string $report, \Workdo\DoubleEntry\Services\FinanceReportExcel $excel)
    {
        $path = $excel->file($this->build($request, $report));

        return response()->download($path, $report.'-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function build(Request $request, string $report): array
    {
        $this->authorizeReports();
        abort_unless(FinanceReportRegistry::exists($report), 404);

        $filters = FinanceReportRegistry::filters($report, $request->only(['from_date', 'to_date', 'as_of_date', 'cost_centre', 'pay_from', 'budget', 'project', 'currency']));

        return FinanceReportRegistry::run($report, $filters);
    }

    private function authorizeReports(): void
    {
        abort_unless(Auth::user()->can('manage-double-entry-reports'), 403);
    }
}
