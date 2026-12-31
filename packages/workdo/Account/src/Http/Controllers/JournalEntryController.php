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
use Workdo\Account\Services\JournalApproval;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\PeriodLock;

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
            ->with(['items.account', 'reversal:id,journal_number,reversal_of_id', 'reversalOf:id,journal_number'])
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
        $closedThrough = app(PeriodLock::class)->closedThrough(creatorId());
        $journalEntries->getCollection()->load('approver:id,name');
        $journalEntries->getCollection()->each(fn (JournalEntry $entry) => $entry
            ->setAttribute('can_reverse', $entry->status === 'posted' && !$entry->reversal && !$entry->reversal_of_id && !JournalReversal::belongsToZohoDocument($entry))
            ->setAttribute('month_closed', $closedThrough !== null && $entry->journal_date->toDateString() <= $closedThrough)
            ->setAttribute('day', $entry->journal_date->toDateString())
            ->setAttribute('approved_by_name', $entry->approver?->name)
            ->setAttribute('waiting_approval', JournalApproval::waiting($entry))
            // Per-row, from the same server rules the approve and post actions use.
            ->setAttribute('can_approve', JournalApproval::refusal($entry, Auth::user()) === null)
            ->setAttribute('can_post', $entry->entry_type === 'manual' && $entry->isDraft() && JournalApproval::postRefusal($entry, Auth::user()) === null));

        return Inertia::render('Account/JournalEntries/Index', [
            // Stage C3: approval of manual journals is decided by the approve-journal-entries permission.
            'approval' => ['canPostRoute' => \Illuminate\Support\Facades\Route::has('double-entry.manual-journal-entries.post')],
            'journalEntries' => $journalEntries,
            'closedThrough' => $closedThrough,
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
            'costCentres' => \Workdo\Account\Services\CostCentres::options(),
            'projects' => \Workdo\Account\Services\Projects::options(),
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
            ->values()
            ->map(function ($item, $index) use ($validated, $rate) {
                return [
                    'account_id' => $item['account_id'],
                    // Shakir #51 (C1a 8d): a project only on an income or expense line, active and of this company.
                    'project_id' => \Workdo\Account\Services\Projects::forEnteredLine((int) $item['account_id'],
                        \Workdo\Account\Services\Projects::resolve($item['project_id'] ?? null, [], "items.$index.project_id"), "items.$index.project_id"),
                    // Finance phase 2 E2a: a group company only on an account flagged as intercompany, linked by a grant.
                    'counterparty_company_id' => \Workdo\Account\Services\Intercompany::forEnteredLine((int) $item['account_id'], $item['counterparty_company_id'] ?? null, "items.$index.counterparty_company_id"),
                    'cost_centre_id' => \Workdo\Account\Services\CostCentres::forLine(
                        (int) $item['account_id'],
                        \Workdo\Account\Services\CostCentres::resolve($item['cost_centre_id'] ?? null)
                    ),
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
        // Stage C3: a user without approve-journal-entries saves a draft that waits for approval; an approver posts it
        // directly and is recorded as its approver.
        $needsApproval = JournalApproval::needsApproval(Auth::user());
        $selfApproved = JournalApproval::active() && !$needsApproval;
        try {
            DB::transaction(function () use ($validated, $currency, $items, $totalDebit, $totalCredit, $request, $documents, &$paths, $needsApproval, $selfApproved) {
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
                    'status' => $needsApproval ? 'draft' : 'posted',
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);

                if ($selfApproved) {
                    $journalEntry->forceFill(['approved_by' => Auth::id(), 'approved_at' => now()])->save();
                }
                $journalEntry->items()->createMany($items->toArray());
                app(AuditTrail::class)->created(fn () => $journalEntry);
                $documents->store($journalEntry, $request->file('attachments', []), $paths);
            });
        } catch (\Throwable $exception) {
            $documents->cleanup($paths);
            throw $exception;
        }

        return redirect()->route('account.journal-entries.index')->with('success', $needsApproval
            ? __('Journal entry saved as a draft. A user who can approve journals must approve it before it is posted.')
            : __('Journal entry recorded successfully.'));
    }

    /** Stage C3: approve a draft manual journal. It still has to be posted; posting is a separate step. */
    public function approve(JournalEntry $journalEntry)
    {
        abort_unless((int) $journalEntry->created_by === (int) creatorId(), 404);
        $error = app(AuditTrail::class)->record($journalEntry, 'approved', function () use ($journalEntry) {
            $entry = JournalEntry::where('created_by', creatorId())->lockForUpdate()->findOrFail($journalEntry->id);
            if ($reason = JournalApproval::refusal($entry, Auth::user())) {
                return $reason;
            }
            $entry->approved_by = Auth::id();
            $entry->approved_at = now();
            $entry->save();

            return null;
        }, status: 'draft');
        if ($error === false) {
            $error = __('Only draft manual journals can be approved.');
        }

        return $error ? back()->with('error', $error) : back()->with('success', __('Journal entry approved. It can now be posted.'));
    }

    /** Stage C3: the old on/off switch. Approval now follows the approve-journal-entries permission, so it changes nothing. */
    public function approvalSetting(\Illuminate\Http\Request $request)
    {
        abort_unless(Auth::user()->type === 'company' && Auth::user()->can('approve-journal-entries'), 403);

        return back()->with('error', __('Journal approval has no switch. Users with the approve journal entries permission post journals directly; other users save drafts for them to approve.'));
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
            'journalEntry' => tap($journalEntry->load(['items.account', 'items.costCentre:id,code,name', 'attachments.uploader:id,name', 'reversal:id,journal_number,journal_date,reversal_of_id', 'reversalOf:id,journal_number,journal_date']), fn ($entry) => JournalEntryItem::attachContactNames($entry->items, creatorId())),
            'canAttach' => Auth::user()->can('create-journal-entries'),
            'canRemoveAttachment' => Auth::user()->can('delete-journal-entries'),
            // Finance phase 2 D2d (provisional): a posted reversing journal can be cancelled as a pair.
            'canCancelReversing' => class_exists(\Workdo\DoubleEntry\Services\ReversingJournals::class)
                && $journalEntry->status === 'posted' && $journalEntry->reverses_on && !$journalEntry->reversing_cancelled_at
                && \Workdo\DoubleEntry\Services\ReversingJournals::enabled((int) creatorId())
                && Auth::user()->can(\Workdo\DoubleEntry\Services\ReversingJournals::PERMISSION),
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
     * Cancel a posted manual journal without deleting it. In an open month both journals get the status reversed, so
     * neither counts. A journal of a closed month stays as it is, and the opposite journal is posted in an open month.
     */
    public function reverse(\Illuminate\Http\Request $request, JournalEntry $journalEntry)
    {
        if (!Auth::user()->can('reverse-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        if ($journalEntry->created_by !== creatorId() || $journalEntry->entry_type !== 'manual') {
            return redirect()->route('account.journal-entries.index')->with('error', __('Permission denied'));
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
            'date' => 'nullable|date_format:Y-m-d',
        ]);
        if (JournalReversal::belongsToZohoDocument($journalEntry)) {
            return back()->with('error', __('This journal belongs to a document imported from Zoho, and reversing it would leave the document as it is. Use a credit note, a debit note or a new journal instead.'));
        }

        try {
            DB::transaction(function () use ($journalEntry, $validated) {
                $reversal = app(JournalReversal::class)->reverse($journalEntry, [
                    'reference_type' => 'Manual Journal Reversal',
                    'reference_id' => $journalEntry->id,
                    'description' => "Reversal of {$journalEntry->journal_number}: {$validated['reason']}",
                ], keepClosed: true, date: $validated['date'] ?? null);
                app(AuditTrail::class)->created(fn () => $reversal);

                if ($reversal->status === 'reversed') {
                    $original = JournalEntry::findOrFail($journalEntry->id);
                    app(AuditTrail::class)->record($original, 'reversed', fn () => $original->update(['status' => 'reversed']));
                }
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
            ->with('accountType.category')
            ->get(['id', 'account_code', 'account_name', 'normal_balance', 'account_type_id', 'created_by'])
            ->each(fn ($account) => $account->setAttribute('can_cost_centre', \Workdo\Account\Services\CostCentres::carries($account)));
    }
}
