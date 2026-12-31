<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\LedgerSummaryService;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\DoubleEntry\Services\AccountingReportExcelExportService;

class LedgerSummaryController extends Controller
{
    protected $ledgerSummaryService;

    public function __construct(LedgerSummaryService $ledgerSummaryService)
    {
        $this->ledgerSummaryService = $ledgerSummaryService;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-ledger-summary')){
            if ($request->view === 'journals') {
                return $this->journals($request);
            }

            $entries = $this->ledgerSummaryService->getAllLedgerEntries(
                $request->from_date,
                $request->to_date,
                $request->account_id
            );

            $accounts = ChartOfAccount::query()
                ->where('created_by', creatorId())
                ->orderBy('account_code', 'asc')
                ->select('id', 'account_code', 'account_name')
                ->get();

            return Inertia::render('DoubleEntry/LedgerSummary/Index', [
                'entries' => $entries,
                'accounts' => $accounts,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    /** The same books as whole journals, drafts included. */
    private function journals(Request $request)
    {
        $entries = JournalEntry::with(['items.account:id,account_code,account_name', 'approver:id,name'])
            ->where('created_by', creatorId())
            ->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('journal_number', 'like', "%{$search}%")
                ->orWhere('reference_type', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")))
            ->when(in_array($request->status, ['draft', 'posted', 'reversed'], true), fn ($q) => $q->where('status', $request->status))
            ->when($request->account_id, fn ($q, $account) => $q->whereHas('items', fn ($items) => $items->where('account_id', $account)))
            ->when($request->date_from, fn ($q, $date) => $q->whereDate('journal_date', '>=', $date))
            ->when($request->date_to, fn ($q, $date) => $q->whereDate('journal_date', '<=', $date))
            ->orderByDesc('journal_date')->orderByDesc('id')
            ->paginate($request->integer('per_page', 10) ?: 10)->withQueryString();

        $entries->through(fn ($entry) => [
            'journal_date' => $entry->journal_date->format('Y-m-d'),
            'items' => $entry->items->map(fn ($item) => [
                'id' => $item->id,
                'account_code' => $item->account?->account_code,
                'account_name' => $item->account?->account_name,
                'description' => $item->description,
                'debit_amount' => $item->debit_amount,
                'credit_amount' => $item->credit_amount,
            ])->all(),
            // Stage C3: approval of manual journals.
            'approved_by_name' => $entry->approver?->name,
            'can_approve' => \Workdo\Account\Services\JournalApproval::refusal($entry, Auth::user()) === null,
            'waiting_approval' => \Workdo\Account\Services\JournalApproval::waiting($entry),
            'can_post' => $entry->isDraft() && \Workdo\Account\Services\JournalApproval::postRefusal($entry, Auth::user()) === null,
        ] + $entry->only(['id', 'journal_number', 'entry_type', 'reference_type', 'description', 'total_debit', 'total_credit', 'status']));

        return Inertia::render('DoubleEntry/LedgerSummary/Journals', [
            'entries' => $entries,
            'accounts' => ChartOfAccount::where('created_by', creatorId())->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
        ]);
    }

    public function print(Request $request)
    {
        if(Auth::user()->can('print-ledger-summary')){
            $entries = $this->ledgerSummaryService->getAllLedgerEntries(
                $request->from_date,
                $request->to_date,
                $request->account_id,
                false
            );

            $accounts = ChartOfAccount::query()
                ->where('created_by', creatorId())
                ->reportable()
                ->orderBy('account_code', 'asc')
                ->select('id', 'account_code', 'account_name')
                ->get();

            $selectedAccount = null;
            if ($request->account_id) {
                $selectedAccount = $accounts->firstWhere('id', $request->account_id);
            }

            return Inertia::render('DoubleEntry/LedgerSummary/Print', [
                'entries' => $entries,
                'selectedAccount' => $selectedAccount,
                'filters' => [
                    'from_date' => $request->from_date,
                    'to_date' => $request->to_date,
                ],
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function excel(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-ledger-summary'), 403);
        $filters = $request->validate([
            'from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'account_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('chart_of_accounts', 'id')->where(fn ($q) => $q->where('created_by', creatorId()))],
        ]);
        $entries = $this->ledgerSummaryService->getAllLedgerEntries($filters['from_date'] ?? null, $filters['to_date'] ?? null, $filters['account_id'] ?? null, false);
        $rows = $entries->map(fn ($entry) => [$entry->journal_date, $entry->account_code, $entry->account_name,
            $entry->reference_type, $entry->description ?: $entry->journal_description, (float) $entry->debit_amount, (float) $entry->credit_amount])->all();
        $path = $exporter->create(__('Ledger Summary'), [__('Period') => ($filters['from_date'] ?? __('All')).' to '.($filters['to_date'] ?? __('All'))],
            [__('Date'), __('Account Code'), __('Account Name'), __('Reference'), __('Description'), __('Debit'), __('Credit')], $rows, ['F', 'G']);
        return response()->download($path, 'LS-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend(true);
    }
}
