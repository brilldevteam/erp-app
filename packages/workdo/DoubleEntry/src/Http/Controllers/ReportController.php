<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\JournalSource;
use Workdo\DoubleEntry\Services\ReportService;
use Workdo\DoubleEntry\Services\GeneralLedgerExcelExportService;
use Workdo\DoubleEntry\Services\AccountingReportExcelExportService;
use Workdo\Account\Models\ChartOfAccount;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    protected $reportService;

    public function __construct(ReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    public function index()
    {
        if(Auth::user()->can('manage-double-entry-reports')){

            $currentYear = date('Y');
            $financialYear = [
                'year_start_date' => "$currentYear-01-01",
                'year_end_date' => "$currentYear-12-31",
            ];

            return Inertia::render('DoubleEntry/Reports/Index', [
                'financialYear' => $financialYear,
                'costCentres' => \Workdo\Account\Services\CostCentres::reportOptions(),
            ]);

        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function generalLedger(Request $request)
    {
        abort_unless(Auth::user()->can('view-general-ledger'), 403);

        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name']);

        $currentYear = date('Y');
        $financialYear = [
            'year_start_date' => "$currentYear-01-01",
            'year_end_date' => "$currentYear-12-31",
        ];

        $firstAccount = $accounts->first();
        $accountId = $request->account_id ?: ($firstAccount ? $firstAccount->id : null);

        $filters = [
            'account_id' => $accountId,
            'from_date' => $request->from_date ?: $financialYear['year_start_date'],
            'to_date' => $request->to_date ?: $financialYear['year_end_date'],
            'cost_centre' => $request->query('cost_centre'),
        ];

        $data = $accountId ? $this->reportService->getGeneralLedger($filters) : null;

        $selectedAccount = $accountId
            ? ChartOfAccount::where('created_by', creatorId())->find($accountId)
            : null;

        return response()->json([
            'data' => $data,
            'accounts' => $accounts,
            'selectedAccount' => $selectedAccount,
            'financialYear' => $financialYear,
            'costCentres' => \Workdo\Account\Services\CostCentres::reportOptions(),
        ]);
    }

    public function printGeneralLedger(Request $request)
    {
        abort_unless(Auth::user()->can('print-general-ledger'), 403);
        $validated = $this->validateGeneralLedgerFilters($request);

        $filters = [
            'account_id' => $validated['account_id'],
            'from_date' => $validated['from_date'],
            'to_date' => $validated['to_date'],
            'cost_centre' => $validated['cost_centre'] ?? null,
        ];

        $data = $this->reportService->getGeneralLedger($filters);

        $selectedAccount = ChartOfAccount::where('created_by', creatorId())
            ->findOrFail($validated['account_id']);

        return Inertia::render('DoubleEntry/Reports/Print/GeneralLedger', [
            'data' => $data,
            'selectedAccount' => $selectedAccount,
            'filters' => $filters,
        ]);
    }

    public function exportGeneralLedger(Request $request, GeneralLedgerExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-general-ledger'), 403);
        $filters = $this->validateGeneralLedgerFilters($request);
        $account = ChartOfAccount::where('created_by', creatorId())
            ->findOrFail($filters['account_id']);
        $path = $exporter->create($this->reportService->getGeneralLedger($filters), $account, $filters);
        $filename = 'GL-'.$account->account_code.'-'.$filters['from_date'].'-to-'.$filters['to_date'].'.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** Most ledgers and lines in one multi-ledger file, so a request cannot exhaust the server. */
    private const MULTI_LEDGER_MAX_ACCOUNTS = 50;
    private const MULTI_LEDGER_MAX_LINES = 20000;

    public function exportGeneralLedgerMulti(Request $request, GeneralLedgerExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-general-ledger'), 403);

        $filters = $request->validate([
            'account_ids' => ['required', 'array', 'min:1', 'max:'.self::MULTI_LEDGER_MAX_ACCOUNTS],
            'account_ids.*' => [
                'required',
                'integer',
                'distinct',
                \Illuminate\Validation\Rule::exists('chart_of_accounts', 'id')
                    ->where(fn ($query) => $query->where('created_by', creatorId())),
            ],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'cost_centre' => ['nullable', 'string', 'max:30'],
        ]);

        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->whereIn('id', $filters['account_ids'])
            ->orderBy('account_code')
            ->get();
        abort_if($accounts->count() !== count($filters['account_ids']), 404);

        $lines = \Workdo\Account\Models\JournalEntryItem::join('journal_entries', 'journal_entry_items.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.created_by', creatorId())
            ->whereIn('journal_entry_items.account_id', $accounts->pluck('id'))
            ->whereBetween('journal_entries.journal_date', [$filters['from_date'], $filters['to_date']]);
        if ($centreFilter = \Workdo\Account\Services\CostCentres::filter($filters['cost_centre'] ?? null)) {
            $centreFilter->apply($lines);
        }
        $lines = $lines->count();
        if ($lines > self::MULTI_LEDGER_MAX_LINES) {
            return back()->with('error', __('Too many lines for one file (:lines). Choose fewer accounts or a shorter period (up to :max lines).', [
                'lines' => number_format($lines),
                'max' => number_format(self::MULTI_LEDGER_MAX_LINES),
            ]));
        }

        $ledgers = $accounts->map(fn (ChartOfAccount $account) => [
            'account' => $account,
            'data' => $this->reportService->getGeneralLedger([
                'account_id' => $account->id,
                'from_date' => $filters['from_date'],
                'to_date' => $filters['to_date'],
                'cost_centre' => $filters['cost_centre'] ?? null,
            ]),
        ])->all();

        $path = $exporter->createMany($ledgers, $filters);
        $filename = 'GL-'.$accounts->count().'-accounts-'.$filters['from_date'].'-to-'.$filters['to_date'].'.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function validateGeneralLedgerFilters(Request $request): array
    {
        return $request->validate([
            'account_id' => [
                'required',
                'integer',
                \Illuminate\Validation\Rule::exists('chart_of_accounts', 'id')
                    ->where(fn ($query) => $query->where('created_by', creatorId())),
            ],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'cost_centre' => ['nullable', 'string', 'max:30'],
        ]);
    }

    public function accountStatement(Request $request)
    {
        abort_unless(Auth::user()->can('view-account-statement'), 403);

        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name']);

        $currentYear = date('Y');
        $financialYear = [
            'year_start_date' => "$currentYear-01-01",
            'year_end_date' => "$currentYear-12-31",
        ];

        $firstAccount = $accounts->first();
        $accountId = $request->account_id ?: ($firstAccount ? $firstAccount->id : null);

        $filters = [
            'account_id' => $accountId,
            'from_date' => $request->from_date ?: $financialYear['year_start_date'],
            'to_date' => $request->to_date ?: $financialYear['year_end_date'],
        ];

        $data = $accountId ? $this->reportService->getGeneralLedger($filters) : null;

        $selectedAccount = null;
        if ($accountId) {
            $selectedAccount = ChartOfAccount::where('created_by', creatorId())->find($accountId);
        }

        return response()->json([
            'data' => $data,
            'accounts' => $accounts,
            'selectedAccount' => $selectedAccount,
            'financialYear' => $financialYear,
        ]);
    }

    public function printAccountStatement(Request $request)
    {
        abort_unless(Auth::user()->can('print-account-statement'), 403);

        $filters = [
            'account_id' => $request->account_id,
            'from_date' => $request->from_date,
            'to_date' => $request->to_date,
        ];

        $data = $this->reportService->getGeneralLedger($filters);

        $selectedAccount = null;
        if ($request->account_id) {
            $selectedAccount = ChartOfAccount::where('created_by', creatorId())->find($request->account_id);
        }

        return Inertia::render('DoubleEntry/Reports/Print/AccountStatement', [
            'data' => $data,
            'selectedAccount' => $selectedAccount,
            'filters' => $filters,
        ]);
    }

    public function exportAccountStatement(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-account-statement'), 403);
        $filters = $this->validateGeneralLedgerFilters($request);
        $account = ChartOfAccount::where('created_by', creatorId())->findOrFail($filters['account_id']);
        $data = $this->reportService->getGeneralLedger($filters);
        $rows = [[__('Opening Balance'), '', '', '', '', (float) $data['opening_balance']]];
        foreach ($data['transactions'] as $transaction) {
            $rows[] = [$transaction['date'], $transaction['description'], $transaction['reference_type'].' #'.$transaction['reference_id'],
                (float) $transaction['debit'], (float) $transaction['credit'], (float) $transaction['balance']];
        }
        $rows[] = [__('Closing Balance'), '', '', '', '', (float) $data['closing_balance']];
        $path = $exporter->create(__('Account Statement'), [__('Account') => $account->account_code.' - '.$account->account_name, __('Period') => $filters['from_date'].' to '.$filters['to_date']],
            [__('Date'), __('Description'), __('Reference'), __('Debit'), __('Credit'), __('Balance')], $rows, ['D', 'E', 'F']);
        return response()->download($path, 'AS-'.$account->account_code.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend(true);
    }

    public function journalEntry(Request $request)
    {
        abort_unless(Auth::user()->can('view-journal-entry'), 403);

        return response()->json($this->reportService->getJournalEntries($this->journalEntryFilters($request)));
    }

    /** Choices for the User and Source filters of the journal report. */
    public function journalEntryOptions()
    {
        abort_unless(Auth::user()->can('view-journal-entry'), 403);

        return response()->json($this->reportService->getJournalEntryOptions());
    }

    private function journalEntryFilters(Request $request): array
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date'],
            'status' => ['nullable', 'string', 'in:draft,posted,reversed'],
            'user_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'in:'.implode(',', JournalSource::TYPES)],
            'source' => ['nullable', 'string', 'max:255'],
            'approval' => ['nullable', 'string', 'in:'.implode(',', array_keys(\Workdo\DoubleEntry\Services\ReportService::APPROVAL_LABELS))],
        ]);
        $currentYear = date('Y');
        $filters['from_date'] = ($filters['from_date'] ?? null) ?: "$currentYear-01-01";
        $filters['to_date'] = ($filters['to_date'] ?? null) ?: "$currentYear-12-31";

        return $filters;
    }

    public function printJournalEntry(Request $request)
    {
        abort_unless(Auth::user()->can('print-journal-entry'), 403);
        $filters = $this->journalEntryFilters($request);
        $data = $this->reportService->getJournalEntries($filters);

        return Inertia::render('DoubleEntry/Reports/Print/JournalEntry', [
            'data' => $data,
            'filters' => $filters,
        ]);
    }

    public function exportJournalEntry(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-journal-entry'), 403);
        $request->validate(['from_date' => ['required', 'date'], 'to_date' => ['required', 'date', 'after_or_equal:from_date']]);
        $filters = $this->journalEntryFilters($request);
        $rows = [];
        foreach ($this->reportService->getJournalEntries($filters) as $entry) {
            foreach ($entry['items'] as $item) {
                $rows[] = [$entry['date'], $entry['journal_number'], $entry['reference_type'], $item['account_code'], $item['account_name'],
                    $item['description'] ?: $entry['description'], (float) $item['debit'], (float) $item['credit'], $entry['status'], $entry['type'], $entry['source'], $entry['created_by'],
                    $entry['approval_label'], $entry['approved_by'], $entry['approved_at'] ?? ''];
            }
        }
        $path = $exporter->create(__('Journal Entry Report'), [__('Period') => $filters['from_date'].' to '.$filters['to_date']],
            [__('Date'), __('Journal Number'), __('Reference'), __('Account Code'), __('Account Name'), __('Description'), __('Debit'), __('Credit'), __('Status'), __('Type'), __('Source'), __('Created By'), __('Approval'), __('Approved By'), __('Approved At')], $rows, ['G', 'H']);
        return response()->download($path, 'JE-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend(true);
    }

    public function accountBalance(Request $request)
    {
        abort_unless(Auth::user()->can('view-account-balance'), 403);

        $currentYear = date('Y');
        $asOfDate = $request->as_of_date ?: "$currentYear-12-31";
        $accountType = $request->account_type;
        $showZeroBalances = $request->show_zero_balances === 'true';

        $data = $this->reportService->getAccountBalances([
            'as_of_date' => $asOfDate,
            'account_type' => $accountType,
            'show_zero_balances' => $showZeroBalances,
        ]);

        return response()->json($data);
    }

    public function printAccountBalance(Request $request)
    {
        abort_unless(Auth::user()->can('print-account-balance'), 403);

        $currentYear = date('Y');
        $asOfDate = $request->as_of_date ?: "$currentYear-12-31";
        $accountType = $request->account_type;
        $showZeroBalances = $request->show_zero_balances === 'true';

        $data = $this->reportService->getAccountBalances([
            'as_of_date' => $asOfDate,
            'account_type' => $accountType,
            'show_zero_balances' => $showZeroBalances,
        ]);

        return Inertia::render('DoubleEntry/Reports/Print/AccountBalance', [
            'data' => $data,
            'filters' => [
                'as_of_date' => $asOfDate,
                'account_type' => $accountType,
            ],
        ]);
    }

    public function exportAccountBalance(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-account-balance'), 403);
        $filters = $request->validate(['as_of_date' => ['required', 'date'], 'account_type' => ['nullable', 'string'], 'show_zero_balances' => ['nullable']]);
        $filters['show_zero_balances'] = filter_var($filters['show_zero_balances'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data = $this->reportService->getAccountBalances($filters);
        $rows = [];
        foreach ($data['grouped'] as $group => $values) foreach ($values['accounts'] as $account) {
            $rows[] = [$group, $account['account_code'], $account['account_name'], $account['debit'], $account['credit'], $account['net_balance']];
        }
        $rows[] = [__('Totals'), '', '', $data['totals']['debit'], $data['totals']['credit'], $data['totals']['net']];
        $path = $exporter->create(__('Account Balance'), [__('As of') => $filters['as_of_date']],
            [__('Account Type'), __('Account Code'), __('Account Name'), __('Debit'), __('Credit'), __('Net Balance')], $rows, ['D', 'E', 'F']);
        return response()->download($path, 'AB-'.$filters['as_of_date'].'.xlsx')->deleteFileAfterSend(true);
    }

    public function cashFlow(Request $request)
    {
        abort_unless(Auth::user()->can('view-cash-flow'), 403);

        $currentYear = date('Y');
        $fromDate = $request->from_date ?: "$currentYear-01-01";
        $toDate = $request->to_date ?: "$currentYear-12-31";

        $data = $this->reportService->getCashFlow([
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);

        return response()->json($data);
    }

    public function printCashFlow(Request $request)
    {
        abort_unless(Auth::user()->can('print-cash-flow'), 403);

        $currentYear = date('Y');
        $fromDate = $request->from_date ?: "$currentYear-01-01";
        $toDate = $request->to_date ?: "$currentYear-12-31";

        $data = $this->reportService->getCashFlow([
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);

        return Inertia::render('DoubleEntry/Reports/Print/CashFlow', [
            'data' => $data,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
        ]);
    }

    public function exportCashFlow(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-cash-flow'), 403);
        $filters = $request->validate(['from_date' => ['required', 'date'], 'to_date' => ['required', 'date', 'after_or_equal:from_date']]);
        $data = $this->reportService->getCashFlow($filters);
        $rows = [[__('Beginning Cash'), $data['beginning_cash']], [__('Operating Activities'), $data['operating']],
            [__('Investing Activities'), $data['investing']], [__('Financing Activities'), $data['financing']],
            [__('Net Cash Flow'), $data['net_cash_flow']], [__('Ending Cash'), $data['ending_cash']]];
        $path = $exporter->create(__('Cash Flow'), [__('Period') => $filters['from_date'].' to '.$filters['to_date']], [__('Section'), __('Amount')], $rows, ['B']);
        return response()->download($path, 'CF-'.$filters['from_date'].'-to-'.$filters['to_date'].'.xlsx')->deleteFileAfterSend(true);
    }

    public function expenseReport(Request $request)
    {
        $currentYear = date('Y');
        $fromDate = $request->from_date ?: "$currentYear-01-01";
        $toDate = $request->to_date ?: "$currentYear-12-31";

        $data = $this->reportService->getExpenseReport([
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'cost_centre' => $request->query('cost_centre'),
            'split_by_cost_centre' => $request->boolean('split_by_cost_centre'),
        ]);

        return response()->json($data);
    }

    public function printExpenseReport(Request $request)
    {
        $currentYear = date('Y');
        $fromDate = $request->from_date ?: "$currentYear-01-01";
        $toDate = $request->to_date ?: "$currentYear-12-31";

        $data = $this->reportService->getExpenseReport([
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'cost_centre' => $request->query('cost_centre'),
            'split_by_cost_centre' => $request->boolean('split_by_cost_centre'),
        ]);

        return Inertia::render('DoubleEntry/Reports/Print/ExpenseReport', [
            'data' => $data,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'cost_centre' => $request->query('cost_centre'),
                'split_by_cost_centre' => $request->boolean('split_by_cost_centre'),
            ],
        ]);
    }

    public function exportExpenseReport(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-expense-report'), 403);
        $filters = $request->validate(['from_date' => ['required', 'date'], 'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'cost_centre' => ['nullable', 'string', 'max:30'], 'split_by_cost_centre' => ['nullable', 'boolean']]);
        $data = $this->reportService->getExpenseReport($filters);
        $split = $data['split_by_cost_centre'] ?? false;
        $centres = $split ? ($data['cost_centres'] ?? []) : [];
        $keys = $split ? [...array_keys($centres), 'none'] : [];
        // Total of each cost centre column, so the split adds up on the sheet.
        $centreTotals = array_map(fn ($key) => round(array_sum(array_map(fn ($expense) => $expense['breakdown'][$key] ?? 0, $data['expenses'])), 2), $keys);
        if (count($centres) > 8) {
            $headers = [__('Account Code'), __('Account Name'), __('Cost Centre'), __('Amount')];
            $rows = [];
            foreach ($data['expenses'] as $expense) {
                $rows[] = [$expense['account_code'], $expense['account_name'], __('Total'), $expense['amount']];
                foreach ($keys as $key) {
                    $rows[] = ['', '', $centres[$key] ?? __('Not assigned'), $expense['breakdown'][$key] ?? 0];
                }
            }
            $rows[] = ['', __('Total Expenses'), __('Total'), $data['total_expenses']];
            foreach ($keys as $index => $key) {
                $rows[] = ['', '', $centres[$key] ?? __('Not assigned'), $centreTotals[$index]];
            }
            $numeric = ['D'];
        } else {
            $headers = [__('Account Code'), __('Account Name'), ...array_values($centres),
                ...($split ? [__('Not assigned')] : []), __('Amount')];
            $rows = array_map(fn ($expense) => [$expense['account_code'], $expense['account_name'],
                ...array_map(fn ($key) => $expense['breakdown'][$key] ?? 0, $keys), $expense['amount']], $data['expenses']);
            $rows[] = ['', __('Total Expenses'), ...$centreTotals, $data['total_expenses']];
            $numeric = array_map(fn ($index) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index), range(3, count($headers)));
        }
        $metadata = [__('Period') => $filters['from_date'].' to '.$filters['to_date']];
        if ($centreFilter = \Workdo\Account\Services\CostCentres::filter($filters['cost_centre'] ?? null)) {
            $metadata[__('Cost Centre')] = $centreFilter->none ? __('Not assigned')
                : (\Workdo\Account\Models\CostCentre::forCompany()->find($centreFilter->id)?->code ?? __('Unavailable cost centre'));
        }
        $path = $exporter->create(__('Expense Report'), $metadata, $headers, $rows, $numeric);
        return response()->download($path, 'ER-'.$filters['from_date'].'-to-'.$filters['to_date'].'.xlsx')->deleteFileAfterSend(true);
    }
}
