<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\LedgerSummaryService;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;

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
            $query = JournalEntry::with('items.account')
                ->where('created_by', creatorId())
                ->when($request->search, function($q) use ($request) {
                    $q->where('journal_number', 'like', '%' . $request->search . '%')
                      ->orWhere('description', 'like', '%' . $request->search . '%');
                })
                ->when($request->status, function($q) use ($request) {
                    $q->where('status', $request->status);
                })
                ->when($request->date_from, function($q) use ($request) {
                    $q->whereDate('journal_date', '>=', $request->date_from);
                })
                ->when($request->date_to, function($q) use ($request) {
                    $q->whereDate('journal_date', '<=', $request->date_to);
                })
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->orderBy('journal_date', 'desc'));

            $entries = $query->paginate(request('per_page', 10))->withQueryString();

            // Map items to include account data
            $entries->getCollection()->transform(function($entry) {
                $entry->items->transform(function($item) {
                    $item->account_code = $item->account->account_code ?? '';
                    $item->account_name = $item->account->account_name ?? '';
                    return $item;
                });
                return $entry;
            });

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
                ->where('is_active', 1)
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
}
