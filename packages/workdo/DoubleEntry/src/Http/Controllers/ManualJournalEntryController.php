<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Workdo\DoubleEntry\Http\Requests\StoreManualJournalEntryRequest;
use Workdo\DoubleEntry\Http\Requests\UpdateManualJournalEntryRequest;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Services\JournalService;

class ManualJournalEntryController extends Controller
{
    
    protected $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    /**
     * List manual journal entries - redirect to LedgerSummary
     */
    public function index(Request $request)
    {
        return redirect()->route('double-entry.ledger-summary.index');
    }

    /**
     * Show create form
     */
    public function create()
    {
        $accounts = ChartOfAccount::where('is_active', true)
            ->select('id', 'account_code', 'account_name', 'is_active')
            ->orderBy('account_code')
            ->get()
            ->unique('account_code')
            ->values();

        return inertia('DoubleEntry/ManualJournalEntry/Create', [
            'accounts' => $accounts
        ]);
    }

    /**
     * Store a new manual journal entry (status = draft)
     */
    public function store(StoreManualJournalEntryRequest $request)
    {
        $validated = $request->validated();

        $totalDebit  = 0;
        $totalCredit = 0;

        foreach ($validated['items'] as $item) {
            $debit  = (float) ($item['debit_amount'] ?? 0);
            $credit = (float) ($item['credit_amount'] ?? 0);

            if (($debit > 0 && $credit > 0) || ($debit == 0 && $credit == 0)) {
                return back()->with('error', __('Each line item must have either a debit or a credit amount, not both or neither.'));
            }

            $totalDebit  += $debit;
            $totalCredit += $credit;
        }

        if (abs($totalDebit - $totalCredit) > 0.01) {
            return back()->with('error', __('Journal entry is not balanced. Debit and credit must be equal.'));
        }

        DB::transaction(function () use ($validated, $totalDebit, $totalCredit) {

            $journalEntry = JournalEntry::create([
                'journal_number' => JournalEntry::generateJournalNumber(),
                'journal_date'   => $validated['journal_date'],
                'entry_type'     => 'manual',
                'reference_type' => $validated['reference_type'] ?? '',
                'reference_id'   => null,
                'description'    => $validated['description'],
                'total_debit'    => $totalDebit,
                'total_credit'   => $totalCredit,
                'status'         => 'draft',
                'creator_id'     => Auth::id(),
                'created_by'     => creatorId(),
            ]);

            foreach ($validated['items'] as $item) {
                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id'       => $item['account_id'],
                    'description'      => $item['description'] ?? '',
                    'debit_amount'     => $item['debit_amount'] ?? 0,
                    'credit_amount'    => $item['credit_amount'] ?? 0,
                    'creator_id'       => Auth::id(),
                    'created_by'       => creatorId(),
                ]);
            }
        });

        return redirect()->route('double-entry.ledger-summary.index')->with('success', __('Journal entry created successfully'));
    }

    /**
     * Show single manual journal entry
     */
    public function show($id)
    {
        $entry = JournalEntry::with('items.account')
            ->where('created_by', creatorId())
            ->where('entry_type', 'manual')
            ->findOrFail($id);

        return inertia('DoubleEntry/ManualJournalEntry/Show', [
            'entry' => $entry
        ]);
    }

    /**
     * Show edit form for draft manual journal entry
     */
    public function edit($id)
    {
        $entry = JournalEntry::with('items')
            ->where('created_by', creatorId())
            ->where('entry_type', 'manual')
            ->findOrFail($id);

        if ($entry->status !== 'draft') {
            return back()->with('error', __('Only draft entries can be edited.'));
        }

        $accounts = ChartOfAccount::where('is_active', true)
            ->select('id', 'account_code', 'account_name', 'is_active')
            ->orderBy('account_code')
            ->get()
            ->unique('account_code')
            ->values();

        return inertia('DoubleEntry/ManualJournalEntry/Edit', [
            'entry' => $entry,
            'accounts' => $accounts
        ]);
    }

    /**
     * Update a draft manual journal entry
     */
    public function update(UpdateManualJournalEntryRequest $request, $id)
    {
        $entry = JournalEntry::where('created_by', creatorId())
            ->where('entry_type', 'manual')
            ->findOrFail($id);

        if ($entry->status !== 'draft') {
            return back()->with('error', __('Only draft entries can be updated.'));
        }

        $validated = $request->validated();

        $totalDebit  = 0;
        $totalCredit = 0;

        foreach ($validated['items'] as $item) {
            $debit  = (float) ($item['debit_amount'] ?? 0);
            $credit = (float) ($item['credit_amount'] ?? 0);

            if (($debit > 0 && $credit > 0) || ($debit == 0 && $credit == 0)) {
                return back()->with('error', __('Each line item must have either a debit or a credit amount, not both or neither.'));
            }

            $totalDebit  += $debit;
            $totalCredit += $credit;
        }

        if (abs($totalDebit - $totalCredit) > 0.01) {
            return back()->with('error', __('Journal entry is not balanced. Debit and credit must be equal.'));
        }

        DB::transaction(function () use ($entry, $validated, $totalDebit, $totalCredit) {
            $entry->update([
                'journal_date'   => $validated['journal_date'],
                'description'    => $validated['description'],
                'reference_type' => $validated['reference_type'] ?? '',
                'total_debit'    => $totalDebit,
                'total_credit'   => $totalCredit,
            ]);

            $entry->items()->delete();

            foreach ($validated['items'] as $item) {
                JournalEntryItem::create([
                    'journal_entry_id' => $entry->id,
                    'account_id'       => $item['account_id'],
                    'description'      => $item['description'] ?? '',
                    'debit_amount'     => $item['debit_amount'] ?? 0,
                    'credit_amount'    => $item['credit_amount'] ?? 0,
                    'creator_id'       => Auth::id(),
                    'created_by'       => creatorId(),
                ]);
            }
        });

        return redirect()->route('double-entry.ledger-summary.index')->with('success', __('Journal entry updated successfully'));
    }

    /**
     * Delete a draft manual journal entry
     */
    public function destroy($id)
    {
        $entry = JournalEntry::where('created_by', creatorId())
            ->where('entry_type', 'manual')
            ->findOrFail($id);

        if ($entry->status !== 'draft') {
            return back()->with('error', __('Only draft entries can be deleted.'));
        }

        DB::transaction(function () use ($entry) {
            $entry->items()->delete();
            $entry->delete();
        });

        return redirect()->route('double-entry.ledger-summary.index')->with('success', __('Journal entry deleted successfully'));
    }

    /**
     * Post a draft manual journal entry (change status from draft to posted)
     * Updates account balances using JournalService
     */
    public function post($id)
    {
        $entry = JournalEntry::with('items')
            ->where('created_by', creatorId())
            ->where('entry_type', 'manual')
            ->findOrFail($id);

        if ($entry->status !== 'draft') {
            return back()->with('error', __('Only draft entries can be posted.'));
        }

        if (abs($entry->total_debit - $entry->total_credit) > 0.01) {
            return back()->with('error', __('Journal entry is not balanced. Debit and credit must be equal.'));
        }

        $entry->update(['status' => 'posted']);

        $this->journalService->updateAccountBalances($entry);

        return redirect()->route('double-entry.ledger-summary.index')->with('success', __('Journal entry posted successfully.'));
    }
}
