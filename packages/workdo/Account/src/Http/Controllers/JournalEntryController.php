<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Account\Http\Requests\StoreJournalEntryRequest;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;

class JournalEntryController extends Controller
{
    public function index()
    {
        if (!Auth::user()->can('manage-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        // Same company + manual-entry scope for the list and the summary cards.
        $scope = fn () => JournalEntry::query()
            ->where('created_by', creatorId())
            ->where('entry_type', 'manual');

        $query = $scope()
            ->with(['items.account'])
            ->when(request('search'), function ($q) {
                $search = request('search');
                $q->where(function ($query) use ($search) {
                    $query->where('journal_number', 'like', "%{$search}%")
                        ->orWhere('reference_type', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('items', fn ($items) => $items->whereIn('contact_id', DB::table('users')
                            ->leftJoin('vendors', 'vendors.user_id', '=', 'users.id')
                            ->leftJoin('customers', 'customers.user_id', '=', 'users.id')
                            ->where('users.created_by', creatorId())
                            ->where(fn ($contact) => $contact->where('users.name', 'like', "%{$search}%")
                                ->orWhere('vendors.company_name', 'like', "%{$search}%")
                                ->orWhere('customers.company_name', 'like', "%{$search}%"))
                            ->select('users.id')));
                });
            })
            ->when(request('status') && request('status') !== 'all', fn ($q) => $q->where('status', request('status')))
            ->when(request('date_from'), fn ($q) => $q->whereDate('journal_date', '>=', request('date_from')))
            ->when(request('date_to'), fn ($q) => $q->whereDate('journal_date', '<=', request('date_to')))
            ->when(request('sort'), function ($q) {
                $allowed = ['journal_number', 'journal_date', 'total_debit', 'total_credit', 'status', 'created_at'];
                $sort = in_array(request('sort'), $allowed, true) ? request('sort') : 'created_at';
                $direction = request('direction') === 'asc' ? 'asc' : 'desc';
                $q->orderBy($sort, $direction)->orderBy('id', $direction);
            }, fn ($q) => $q->latest()->latest('id'));

        $journalEntries = $query->paginate(request('per_page', 10))->withQueryString();
        JournalEntryItem::attachContactNames($journalEntries->getCollection()->flatMap->items, creatorId());

        return Inertia::render('Account/JournalEntries/Index', [
            'journalEntries' => $journalEntries,
            'summary' => [
                'total' => $scope()->count(),
                'draft' => $scope()->where('status', 'draft')->count(),
                'this_month' => $scope()->where('status', 'posted')
                    ->whereBetween('journal_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->count(),
                'this_month_amount' => (float) $scope()->where('status', 'posted')
                    ->whereBetween('journal_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->sum('total_debit'),
            ],
            'filters' => request()->only(['search', 'status', 'date_from', 'date_to', 'sort', 'direction', 'per_page']),
        ]);
    }

    public function create()
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        return Inertia::render('Account/JournalEntries/Create', [
            'accounts' => $this->accountOptions(),
            'contacts' => JournalEntryItem::contactOptions(creatorId()),
        ]);
    }

    public function store(StoreJournalEntryRequest $request)
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validated();
        $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues(
            [...$validated, 'foreign_amount' => collect($validated['items'])->sum(fn ($item) => (float) ($item['debit_amount'] ?? 0))],
            'foreign_amount'
        );
        $rate = (float) $currency['exchange_rate'];
        $items = collect($validated['items'])
            ->map(function ($item) use ($validated, $rate) {
                return [
                    'account_id' => $item['account_id'],
                    'contact_id' => $item['contact_id'] ?? null,
                    'description' => $item['description'] ?: $validated['description'],
                    'debit_amount' => round((float) ($item['debit_amount'] ?? 0) * $rate, 2),
                    'credit_amount' => round((float) ($item['credit_amount'] ?? 0) * $rate, 2),
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ];
            });

        $totalDebit = round($items->sum('debit_amount'), 2);
        $totalCredit = round($items->sum('credit_amount'), 2);

        $paths = [];
        $documents = new \Workdo\Account\Services\JournalAttachmentService();
        try {
            DB::transaction(function () use ($validated, $currency, $items, $totalDebit, $totalCredit, $request, $documents, &$paths) {
                $journalEntry = JournalEntry::create([
                    'journal_date' => $validated['journal_date'],
                    'entry_type' => 'manual',
                    'reference_type' => $validated['reference_type'] ?: 'Manual Journal',
                    'reference_id' => null,
                    'description' => $validated['description'],
                    'total_debit' => $totalDebit,
                    'total_credit' => $totalCredit,
                    'currency_code' => $currency['currency_code'],
                    'exchange_rate' => $currency['exchange_rate'],
                    'foreign_amount' => collect($validated['items'])->sum(fn ($item) => (float) ($item['debit_amount'] ?? 0)),
                    'base_amount' => $currency['base_amount'],
                    'status' => 'posted',
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);

                $journalEntry->items()->createMany($items->toArray());
                app(AuditTrail::class)->created(fn () => $journalEntry);
                $documents->store($journalEntry, $request->file('attachments', []), $paths);
            });
        } catch (\Throwable $exception) {
            $documents->cleanup($paths);
            throw $exception;
        }

        return redirect()->route('account.journal-entries.index')->with('success', __('Journal entry recorded successfully.'));
    }

    public function show(JournalEntry $journalEntry)
    {
        if (!Auth::user()->can('view-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        if ($journalEntry->created_by !== creatorId() || $journalEntry->entry_type !== 'manual') {
            return redirect()->route('account.journal-entries.index')->with('error', __('Permission denied'));
        }

        return Inertia::render('Account/JournalEntries/View', [
            'journalEntry' => tap($journalEntry->load(['items.account', 'attachments.uploader:id,name']), fn ($entry) => JournalEntryItem::attachContactNames($entry->items, creatorId())),
            'canAttach' => Auth::user()->can('create-journal-entries'),
            'canRemoveAttachment' => Auth::user()->can('delete-journal-entries'),
        ]);
    }

    public function destroy(JournalEntry $journalEntry)
    {
        if (!Auth::user()->can('delete-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        if ($journalEntry->created_by !== creatorId() || $journalEntry->entry_type !== 'manual') {
            return redirect()->route('account.journal-entries.index')->with('error', __('Permission denied'));
        }

        // Posted journals stay on record (CEO decision, 2026-12-13): correct them with Reverse instead.
        if ($journalEntry->status !== 'draft') {
            return back()->with('error', __('Posted journals cannot be deleted. Use Reverse to cancel one.'));
        }

        $paths = $journalEntry->attachments()->withTrashed()->pluck('file_path')->all();
        if (app(AuditTrail::class)->record($journalEntry, 'deleted', fn () => $journalEntry->delete(), status: 'draft') === false) {
            return back()->with('error', __('Posted journals cannot be deleted. Use Reverse to cancel one.'));
        }
        (new \Workdo\Account\Services\JournalAttachmentService())->cleanup($paths);

        return redirect()->route('account.journal-entries.index')->with('success', __('Journal entry deleted successfully.'));
    }

    /**
     * Cancel a posted manual journal without deleting it: an opposite journal is recorded and both are marked
     * reversed, so neither counts in the reports while both stay on record with the reason.
     */
    public function reverse(\Illuminate\Http\Request $request, JournalEntry $journalEntry)
    {
        if (!Auth::user()->can('reverse-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        if ($journalEntry->created_by !== creatorId() || $journalEntry->entry_type !== 'manual') {
            return redirect()->route('account.journal-entries.index')->with('error', __('Permission denied'));
        }

        $validated = $request->validate(['reason' => 'required|string|max:500']);

        try {
            DB::transaction(function () use ($journalEntry, $validated) {
                $original = JournalEntry::whereKey($journalEntry->id)->lockForUpdate()->with('items')->first();
                if (!$original || $original->status !== 'posted') {
                    throw new \RuntimeException(__('Only posted journals can be reversed.'));
                }

                $reversal = JournalEntry::create([
                    'journal_date' => now()->toDateString(),
                    'entry_type' => 'manual',
                    'reference_type' => 'Manual Journal Reversal',
                    'reference_id' => $original->id,
                    'description' => "Reversal of {$original->journal_number}: {$validated['reason']}",
                    'total_debit' => $original->total_credit,
                    'total_credit' => $original->total_debit,
                    'currency_code' => $original->currency_code,
                    'exchange_rate' => $original->exchange_rate,
                    'foreign_amount' => $original->foreign_amount,
                    'base_amount' => $original->base_amount,
                    'status' => 'reversed',
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);

                foreach ($original->items as $item) {
                    JournalEntryItem::create([
                        'journal_entry_id' => $reversal->id,
                        'account_id' => $item->account_id,
                        'contact_id' => $item->contact_id,
                        'description' => 'Reversal: ' . $item->description,
                        'debit_amount' => $item->credit_amount,
                        'credit_amount' => $item->debit_amount,
                        'creator_id' => Auth::id(),
                        'created_by' => creatorId(),
                    ]);
                }

                app(AuditTrail::class)->created(fn () => $reversal);

                app(AuditTrail::class)->record($original, 'reversed', fn () => $original->update(['status' => 'reversed']));
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('The journal has been reversed.'));
    }

    private function accountOptions()
    {
        return ChartOfAccount::query()
            ->where('created_by', creatorId())
            ->where('is_active', true)
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'normal_balance']);
    }
}
