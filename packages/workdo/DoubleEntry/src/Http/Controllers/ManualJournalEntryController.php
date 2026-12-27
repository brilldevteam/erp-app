<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalAttachmentService;
use Workdo\Account\Services\JournalService;
use Workdo\DoubleEntry\Http\Requests\StoreManualJournalEntryRequest;
use Workdo\DoubleEntry\Http\Requests\UpdateManualJournalEntryRequest;

/** Draft journals from the Ledger Summary page. Uses the same permissions as Accounting > Journal Entries. */
class ManualJournalEntryController extends Controller
{
    public function __construct(protected JournalService $journalService)
    {
    }

    public function index()
    {
        return $this->backToJournals();
    }

    public function create()
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        return inertia('DoubleEntry/ManualJournalEntry/Create', [
            'accounts' => $this->accounts(),
            'costCentres' => \Workdo\Account\Services\CostCentres::options(),
        ]);
    }

    public function store(StoreManualJournalEntryRequest $request)
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validated();

        app(AuditTrail::class)->created(function () use ($validated) {
            $entry = JournalEntry::create($this->header($validated) + [
                'entry_type' => 'manual',
                'reference_id' => null,
                'status' => 'draft',
                'creator_id' => Auth::id(),
                'created_by' => creatorId(),
            ]);

            $entry->items()->createMany($this->lines($validated));

            return $entry;
        });

        return $this->backToJournals()->with('success', __('Journal entry created successfully'));
    }

    /** The journal page in Accounting shows everything about one journal. */
    public function show($id)
    {
        return redirect()->route('account.journal-entries.show', $id);
    }

    public function edit($id)
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        $entry = $this->manualJournals()->with('items')->findOrFail($id);

        if (!$entry->isDraft()) {
            return back()->with('error', __('Only draft entries can be edited.'));
        }

        return inertia('DoubleEntry/ManualJournalEntry/Edit', [
            // Plain date: a UTC time sent back by the page would move it one day.
            'entry' => ['journal_date' => $entry->journal_date->format('Y-m-d')] + $entry->toArray(),
            'accounts' => $this->accounts(),
            'costCentres' => \Workdo\Account\Services\CostCentres::options(null, $entry->items->pluck('cost_centre_id')->filter()->all()),
        ]);
    }

    public function update(UpdateManualJournalEntryRequest $request, $id)
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validated();

        $updated = app(AuditTrail::class)->record($this->manualJournals()->findOrFail($id), 'changed', function () use ($validated, $id) {
            $entry = $this->manualJournals()->lockForUpdate()->findOrFail($id);

            if (!$entry->isDraft()) {
                return false;
            }

            $entry->update($this->header($validated));
            $oldLines = $entry->items()->pluck('cost_centre_id', 'id')->all();
            $entry->items()->delete();
            $entry->items()->createMany($this->lines($validated, $oldLines));

            return true;
        });

        return $updated
            ? $this->backToJournals()->with('success', __('Journal entry updated successfully'))
            : back()->with('error', __('Only draft entries can be updated.'));
    }

    public function destroy($id)
    {
        if (!Auth::user()->can('delete-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        $entry = $this->manualJournals()->findOrFail($id);

        if (!$entry->isDraft()) {
            return back()->with('error', __('Only draft entries can be deleted.'));
        }

        $paths = $entry->attachments()->withTrashed()->pluck('file_path')->all();
        $deleted = app(AuditTrail::class)->record($entry, 'deleted', function () use ($entry) {
            $entry->items()->delete();

            return $entry->delete();
        }, status: 'draft');
        if ($deleted === false) {
            return back()->with('error', __('Only draft entries can be deleted.'));
        }
        (new JournalAttachmentService())->cleanup($paths);

        return $this->backToJournals()->with('success', __('Journal entry deleted successfully'));
    }

    /** Draft to posted: from now on the journal counts in the books. Locked, so a double click cannot post twice. */
    public function post($id)
    {
        if (!Auth::user()->can('create-journal-entries')) {
            return back()->with('error', __('Permission denied'));
        }

        $error = app(AuditTrail::class)->record($this->manualJournals()->findOrFail($id), 'posted', function () use ($id) {
            $entry = $this->manualJournals()->with('items')->lockForUpdate()->findOrFail($id);

            if (!$entry->isDraft()) {
                return __('Only draft entries can be posted.');
            }

            $debit = round((float) $entry->items->sum('debit_amount'), 2);
            if ($debit <= 0 || $debit !== round((float) $entry->items->sum('credit_amount'), 2)) {
                return __('Journal entry is not balanced. Debit and credit must be equal.');
            }

            $entry->update(['status' => 'posted']);
            $this->journalService->updateAccountBalances($entry);

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : $this->backToJournals()->with('success', __('Journal entry posted successfully.'));
    }

    private function manualJournals()
    {
        return JournalEntry::where('created_by', creatorId())->where('entry_type', 'manual');
    }

    private function accounts()
    {
        return ChartOfAccount::where('created_by', creatorId())
            ->where('is_active', true)
            ->orderBy('account_code')
            ->with('accountType.category')
            ->get(['id', 'account_code', 'account_name', 'is_active', 'account_type_id', 'created_by'])
            ->each(fn ($account) => $account->setAttribute('can_cost_centre', \Workdo\Account\Services\CostCentres::carries($account)));
    }

    private function header(array $validated): array
    {
        return [
            'journal_date' => $validated['journal_date'],
            'reference_type' => ($validated['reference_type'] ?? null) ?: 'Manual Journal',
            'description' => $validated['description'],
            'total_debit' => round(collect($validated['items'])->sum(fn ($item) => round((float) ($item['debit_amount'] ?? 0), 2)), 2),
            'total_credit' => round(collect($validated['items'])->sum(fn ($item) => round((float) ($item['credit_amount'] ?? 0), 2)), 2),
        ];
    }

    private function lines(array $validated, array $oldLines = []): array
    {
        return array_map(function ($item) use ($validated, $oldLines) {
            if (isset($item['id']) && !array_key_exists($item['id'], $oldLines)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('The selected journal line is not available.')]);
            }

            return [
            'account_id' => $item['account_id'],
            'cost_centre_id' => \Workdo\Account\Services\CostCentres::forLine(
                (int) $item['account_id'],
                \Workdo\Account\Services\CostCentres::resolve(
                    $item['cost_centre_id'] ?? null,
                    isset($item['id']) ? $oldLines[$item['id']] : null
                )
            ),
            'contact_id' => $item['contact_id'] ?? null,
            'description' => ($item['description'] ?? null) ?: $validated['description'],
            'debit_amount' => round((float) ($item['debit_amount'] ?? 0), 2),
            'credit_amount' => round((float) ($item['credit_amount'] ?? 0), 2),
            'creator_id' => Auth::id(),
            'created_by' => creatorId(),
            ];
        }, array_values($validated['items']));
    }

    private function backToJournals()
    {
        return redirect()->route('double-entry.ledger-summary.index', ['view' => 'journals']);
    }
}
