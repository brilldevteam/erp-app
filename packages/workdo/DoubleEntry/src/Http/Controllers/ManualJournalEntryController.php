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
            'projects' => \Workdo\Account\Services\Projects::options(),
            // Finance phase 2 E2a: group companies a line on an intercompany account may name.
            'groupCompanies' => collect(\Workdo\Account\Services\Intercompany::taggable(creatorId()))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'canReverse' => $this->canReverse(),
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
            'entry' => ['journal_date' => $entry->journal_date->format('Y-m-d'), 'reverses_on' => $entry->reverses_on?->format('Y-m-d')] + $entry->toArray(),
            'accounts' => $this->accounts(),
            'costCentres' => \Workdo\Account\Services\CostCentres::options(null, $entry->items->pluck('cost_centre_id')->filter()->all()),
            'projects' => \Workdo\Account\Services\Projects::options($entry->items->pluck('project_id')->filter()->all()),
            'groupCompanies' => collect(\Workdo\Account\Services\Intercompany::taggable(creatorId()))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'canReverse' => $this->canReverse(),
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
            // Finance phase 2 D2b: a provision draft is made from the figures; it is deleted and made again, not edited.
            if ($entry->reference_type === \Workdo\DoubleEntry\Services\EclProvisionDrafts::REFERENCE) {
                return false;
            }

            $entry->update($this->header($validated));
            // Stage C3: a changed draft needs a new approval, and the person who changed it may not give it.
            // The row is locked above (lockForUpdate), so an edit cannot race with an approval.
            $entry->approved_by = null;
            $entry->approved_at = null;
            $entry->last_edited_by = Auth::id();
            $entry->save();
            $oldLines = $entry->items()->pluck('cost_centre_id', 'id')->all();
            $oldProjects = $entry->items()->pluck('project_id', 'id')->all();
            // Lines are resolved (projects checked) before the old lines are deleted.
            $lines = $this->lines($validated, $oldLines, $oldProjects);
            $entry->items()->delete();
            $entry->items()->createMany($lines);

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
            if ($reason = \Workdo\Account\Services\JournalApproval::postRefusal($entry, Auth::user())) {
                return $reason;
            }
            if (class_exists(\Workdo\DoubleEntry\Services\EclProvisionDrafts::class)
                && ($reason = \Workdo\DoubleEntry\Services\EclProvisionDrafts::postRefusal($entry))) {
                return $reason;
            }

            $debit = round((float) $entry->items->sum('debit_amount'), 2);
            if ($debit <= 0 || $debit !== round((float) $entry->items->sum('credit_amount'), 2)) {
                return __('Journal entry is not balanced. Debit and credit must be equal.');
            }

            // Stage C3: an approver who posts a waiting draft approves it at the same time.
            if (\Workdo\Account\Services\JournalApproval::active() && !$entry->approved_by) {
                $entry->forceFill(['approved_by' => Auth::id(), 'approved_at' => now()]);
            }
            $entry->update(['status' => 'posted']);
            $this->journalService->updateAccountBalances($entry);
            try {
                app(\Workdo\DoubleEntry\Services\ReversingJournals::class)->postReversal($entry);
            } catch (\RuntimeException $e) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(back()->with('error', $e->getMessage()));
            }

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : $this->backToJournals()->with('success', __('Journal entry posted successfully.'));
    }

    /** Finance phase 2 D2d: cancel a posted reversing journal and its reversal with compensating journals. */
    public function cancelReversing(\Illuminate\Http\Request $request, $id)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        try {
            app(\Workdo\DoubleEntry\Services\ReversingJournals::class)->cancel($this->manualJournals()->findOrFail($id), $data['reason']);
        } catch (\Workdo\Account\Exceptions\PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Reversing journal cancelled with compensating journals.'));
    }

    private function canReverse(): bool
    {
        return \Workdo\DoubleEntry\Services\ReversingJournals::enabled((int) creatorId()) && Auth::user()->can(\Workdo\DoubleEntry\Services\ReversingJournals::PERMISSION);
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
            ->get(array_merge(['id', 'account_code', 'account_name', 'is_active', 'account_type_id', 'created_by'],
                \Illuminate\Support\Facades\Schema::hasColumn('chart_of_accounts', 'is_intercompany') ? ['is_intercompany'] : []))
            ->each(fn ($account) => $account->setAttribute('can_cost_centre', \Workdo\Account\Services\CostCentres::carries($account)));
    }

    private function header(array $validated): array
    {
        return [
            'journal_date' => $validated['journal_date'],
            // Finance phase 2 D2d (provisional): a reversal date makes this a reversing journal.
            'reverses_on' => \Workdo\DoubleEntry\Services\ReversingJournals::validatedDate($validated['reverses_on'] ?? null, $validated['journal_date']),
            'reference_type' => ($validated['reference_type'] ?? null) ?: 'Manual Journal',
            'description' => $validated['description'],
            'total_debit' => round(collect($validated['items'])->sum(fn ($item) => round((float) ($item['debit_amount'] ?? 0), 2)), 2),
            'total_credit' => round(collect($validated['items'])->sum(fn ($item) => round((float) ($item['credit_amount'] ?? 0), 2)), 2),
        ];
    }

    private function lines(array $validated, array $oldLines = [], array $oldProjects = []): array
    {
        $ids = array_values(array_filter(array_map(fn ($item) => $item['id'] ?? null, $validated['items']), fn ($id) => $id !== null && $id !== ''));
        if (count($ids) !== count(array_unique(array_map('intval', $ids)))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('The selected journal line is not available.')]);
        }

        $items = array_values($validated['items']);

        return array_map(function ($item, $index) use ($validated, $oldLines, $oldProjects) {
            if (isset($item['id']) && !array_key_exists($item['id'], $oldLines)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('The selected journal line is not available.')]);
            }
            // Shakir #51 (C1a 8d): a project only on an income or expense line; a closed one only on the same line id.
            $keep = isset($item['id']) && ($oldProjects[$item['id']] ?? null) ? [(int) $oldProjects[$item['id']]] : [];
            $projectId = \Workdo\Account\Services\Projects::forEnteredLine((int) $item['account_id'],
                \Workdo\Account\Services\Projects::resolve($item['project_id'] ?? null, $keep, "items.$index.project_id"), "items.$index.project_id");

            return [
            'account_id' => $item['account_id'],
            'project_id' => $projectId,
            // Finance phase 2 E2a: a group company only on an account flagged as intercompany, linked by a grant.
            'counterparty_company_id' => \Workdo\Account\Services\Intercompany::forEnteredLine((int) $item['account_id'], $item['counterparty_company_id'] ?? null, "items.$index.counterparty_company_id"),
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
        }, $items, array_keys($items));
    }

    private function backToJournals()
    {
        return redirect()->route('double-entry.ledger-summary.index', ['view' => 'journals']);
    }
}
