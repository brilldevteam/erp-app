<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\CwipCost;
use Workdo\DoubleEntry\Models\CwipProject;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): capital work in progress (CWIP).
 *
 * A project collects posted bill lines and journal lines as its cost. Projects live outside the Assets module,
 * so nothing depreciates them. Capitalisation is a preview only: the proposed journal is Dr fixed asset
 * account, Cr CWIP account for the project's cost. There is no code that posts it or creates an asset.
 * A cost is taken at its base amount (bill line: quantity x price less discount x the bill's rate, before
 * tax; journal line: debit less credit). Costs that were posted to an account other than the project's CWIP
 * account are flagged, because capitalising them would need a reclassification first.
 */
class CwipPreview
{
    public const ENABLED = 'cwip_enabled';

    public function __construct(private PeriodSchedules $schedules)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    public function accounts(int $company): array
    {
        return $this->schedules->accounts($company);
    }

    public function accountLabel(int $company, ?int $id): string
    {
        return $this->schedules->accountLabel($company, $id);
    }

    /** Lines of one bill or journal of the company, found by number (or one line by id). */
    public function sourceLines(int $company, string $type, ?string $number = null, ?int $lineId = null): array
    {
        if ($type === 'purchase_invoice') {
            $lines = $lineId ? array_filter([$this->schedules->sourceLine($company, 'purchase_invoice', $lineId)]) : $this->schedules->documentLines($company, 'purchase_invoice', (string) $number);

            return array_values(array_map(fn ($l) => $l + [
                'final' => in_array($l['status'], ['posted', 'partial', 'paid', 'overdue'], true),
                'url' => $this->schedules->sourceUrl('purchase_invoice', $l['document_id']),
            ], $lines));
        }
        $query = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)
            ->select('i.id as line_id', 'j.id as document_id', 'j.journal_number as number', 'j.journal_date as date', 'j.status', 'i.account_id', 'i.description', 'i.debit_amount', 'i.credit_amount');
        $lineId ? $query->where('i.id', $lineId) : $query->where('j.journal_number', trim((string) $number));

        return $query->orderBy('i.id')->get()->map(fn ($r) => [
            'line_id' => (int) $r->line_id,
            'document_id' => (int) $r->document_id,
            'number' => (string) $r->number,
            'date' => substr((string) $r->date, 0, 10),
            'status' => (string) $r->status,
            'label' => trim($this->accountLabel($company, $r->account_id ? (int) $r->account_id : null).($r->description ? ' - '.$r->description : '')),
            'amount' => round((float) $r->debit_amount - (float) $r->credit_amount, 2),
            'account_id' => $r->account_id ? (int) $r->account_id : null,
            'final' => $r->status === 'posted',
            'cancelled' => $r->status === 'reversed',
            'url' => Route::has('account.journal-entries.show') && auth()->user()?->can('view-journal-entries') ? route('account.journal-entries.show', (int) $r->document_id) : null,
        ])->all();
    }

    /** Project cost lines with their current source and flags, the total and the capitalisation preview. */
    public function detail(CwipProject $project): array
    {
        $company = (int) $project->created_by;
        $lock = app(PeriodLock::class);
        $costs = [];
        $total = 0.0;
        $flags = [];
        $outsideCwip = 0;
        $changed = 0;
        if ($project->status === 'cancelled') {
            $flags[] = ['cancelled', __('Project cancelled: :reason', ['reason' => (string) $project->cancel_reason])];
        }
        foreach (['cwip_account_id' => [__('CWIP account'), 'assets'], 'asset_account_id' => [__('Fixed asset account'), 'assets']] as $field => [$label, $category]) {
            $account = $project->{$field} ? ($this->accounts($company)[(int) $project->{$field}] ?? null) : null;
            if (!$account) {
                $flags[] = ['missing_account', __(':account is missing.', ['account' => $label])];
            } elseif (!$account['active'] || $account['category'] !== $category) {
                $flags[] = ['missing_account', __(':account :code is inactive or not an asset account.', ['account' => $label, 'code' => $account['code']])];
            }
        }
        if ($project->cwip_account_id && $project->cwip_account_id === $project->asset_account_id) {
            $flags[] = ['missing_account', __('The CWIP account and the fixed asset account are the same.')];
        }
        if (!$project->asset_category_id) {
            $flags[] = ['no_category', __('No asset category is chosen for the asset this project would become.')];
        }
        foreach ($project->costs()->orderBy('id')->get() as $cost) {
            $source = $this->sourceLines($company, $cost->source_type, null, (int) $cost->source_line_id)[0] ?? null;
            $lineFlags = [];
            if (!$source) {
                $lineFlags[] = __('The source line no longer exists.');
            } else {
                if (!$source['final']) {
                    $lineFlags[] = __(':number is not posted (status :status).', ['number' => $source['number'], 'status' => $source['status']]);
                }
                if (!empty($source['cancelled'])) {
                    $lineFlags[] = __(':number is cancelled or reversed.', ['number' => $source['number']]);
                }
                if (abs($source['amount'] - (float) $cost->source_amount) >= 0.005) {
                    $changed++;
                    $lineFlags[] = __('The source line changed after it was linked: it was :old, now :new.', ['old' => number_format((float) $cost->source_amount, 2), 'new' => number_format($source['amount'], 2)]);
                }
                if ($project->cwip_account_id && $source['account_id'] && $source['account_id'] !== (int) $project->cwip_account_id) {
                    $outsideCwip += $source['final'] && empty($source['cancelled']) ? 1 : 0;
                    $lineFlags[] = __('Posted to :account, not to the CWIP account: it would need a reclassification first.', ['account' => $this->accountLabel($company, $source['account_id'])]);
                }
                if ($source['amount'] <= 0) {
                    $lineFlags[] = __('The line is not a cost (amount :amount).', ['amount' => number_format($source['amount'], 2)]);
                }
            }
            $usable = $source && $source['final'] && empty($source['cancelled']);
            $amount = $usable ? $source['amount'] : null;
            if ($usable) {
                $total += $amount;
            }
            $costs[] = [
                'id' => $cost->id,
                'type' => __(CwipCost::SOURCES[$cost->source_type] ?? $cost->source_type),
                'number' => $source['number'] ?? null,
                'date' => $source['date'] ?? null,
                'label' => $source['label'] ?? null,
                'url' => $source['url'] ?? null,
                'linked_amount' => (float) $cost->source_amount,
                'amount' => $amount,
                'closed' => $source ? $lock->isClosed($company, $source['date']) : false,
                'flags' => $lineFlags,
            ];
        }
        if (!$costs) {
            $flags[] = ['no_costs', __('No cost lines are linked yet.')];
        }
        if (collect($costs)->contains(fn ($c) => $c['flags'])) {
            $flags[] = ['cost_lines', __('Some cost lines need a look.')];
        }
        $total = round($total, 2);

        // The capitalisation preview is "not ready to post" while anything below is open. Posting is not
        // built at all; this only stops the preview from looking like a journal that could be posted as it is.
        $blockers = [];
        if ($project->status === 'cancelled') {
            $blockers[] = __('The project is cancelled.');
        }
        if (collect($flags)->contains(fn ($f) => $f[0] === 'missing_account')) {
            $blockers[] = __('The CWIP account or the fixed asset account is missing or not valid.');
        }
        if ($outsideCwip > 0) {
            $blockers[] = __(':count counted cost line(s) are posted outside the CWIP account and need a reclassification first.', ['count' => $outsideCwip]);
        }
        if ($changed > 0) {
            $blockers[] = __(':count cost line(s) changed after they were linked.', ['count' => $changed]);
        }
        if ($total <= 0) {
            $blockers[] = __('There is no counted cost to capitalise.');
        }

        return [
            'costs' => $costs,
            'total' => $total,
            'excluded' => collect($costs)->whereNull('amount')->count(),
            'capitalisation' => array_map(fn ($l) => $l + ['account' => $this->accountLabel($company, $l['account_id'])], [
                ['account_id' => $project->asset_account_id, 'side' => 'debit', 'debit' => $total, 'credit' => 0.0],
                ['account_id' => $project->cwip_account_id, 'side' => 'credit', 'debit' => 0.0, 'credit' => $total],
            ]),
            'capitalisation_ready' => $blockers === [],
            'capitalisation_blockers' => $blockers,
            'flags' => $flags,
        ];
    }

    /** Finance report "Capital Work in Progress (Provisional)". */
    public function report(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'project', 'label' => __('Project'), 'type' => 'text'],
            ['key' => 'source', 'label' => __('Source document'), 'type' => 'text'],
            ['key' => 'date', 'label' => __('Date'), 'type' => 'text'],
            ['key' => 'line', 'label' => __('Line'), 'type' => 'text'],
            ['key' => 'amount', 'label' => __('Cost'), 'type' => 'money'],
            ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
            ['key' => 'flags', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        $notes = [
            __('Provisional (Shakir Step 5): CWIP projects and the capitalisation journal are waiting for approval by the accounts team. Nothing is posted, no asset is created, and existing assets do not change.'),
            __('CWIP projects are not fixed assets yet, so they are not depreciated. Proposed capitalisation journal: Dr fixed asset account, Cr CWIP account for the project cost.'),
            __('A cost line counts only while its bill or journal is posted and not cancelled or reversed. Lines posted to an account other than the CWIP account are flagged.'),
            __('A capitalisation preview is not ready to post while the project has no counted cost, a missing account, changed lines, or counted lines posted outside the CWIP account. Posting is not built in any case.'),
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Capital work in progress is switched off for this company. A user with the right to manage it can switch it on on the CWIP page.')]];
        }
        $rows = [];
        $total = 0.0;
        $ready = 0.0;
        $flagged = 0;
        $excluded = 0;
        $cancelled = 0;
        $notReady = 0;
        foreach (CwipProject::where('created_by', $company)->orderBy('number')->get() as $project) {
            if ($project->status === 'cancelled') {
                $cancelled++;
                continue;
            }
            $d = $this->detail($project);
            $flagged += $d['flags'] ? 1 : 0;
            $excluded += $d['excluded'];
            $rows[] = [
                'project' => $project->number.' - '.$project->name,
                'amount' => $d['total'],
                'status' => __(CwipProject::STATUSES[$project->status]).'; '.($d['capitalisation_ready'] ? __('capitalisation preview complete') : __('capitalisation preview not ready to post')),
                'flags' => collect($d['flags'])->pluck(1)->merge($d['capitalisation_blockers'])->implode(' '),
                '_style' => $d['flags'] ? 'warning' : 'subtotal',
                '_link' => array_filter(['project' => Route::has('double-entry.cwip.show') ? route('double-entry.cwip.show', $project->id) : null]),
            ];
            foreach ($d['costs'] as $c) {
                $rows[] = [
                    'source' => trim($c['type'].' '.($c['number'] ?? __('missing'))),
                    'date' => $c['date'], 'line' => $c['label'], 'amount' => $c['amount'],
                    'status' => $c['amount'] === null ? __('Not counted') : ($c['closed'] ? __('Closed period') : ''),
                    'flags' => implode(' ', $c['flags']), 'level' => 1,
                    '_style' => $c['flags'] ? 'warning' : null,
                    '_link' => array_filter(['source' => $c['url']]),
                ];
            }
            $total += $d['total'];
            $ready += $project->status === 'ready' && $d['capitalisation_ready'] ? $d['total'] : 0;
            $notReady += $d['capitalisation_ready'] ? 0 : 1;
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('CWIP cost (counted lines)'), 'value' => round($total, 2), 'type' => 'money'],
                ['label' => __('Of which ready to capitalise (status ready, preview complete)'), 'value' => round($ready, 2), 'type' => 'money'],
                ['label' => __('Projects whose capitalisation preview is not ready to post'), 'value' => $notReady, 'type' => 'number', 'warning' => $notReady > 0],
                ['label' => __('Cost lines not counted'), 'value' => $excluded, 'type' => 'number', 'warning' => $excluded > 0],
                ['label' => __('Projects that need a look'), 'value' => $flagged, 'type' => 'number', 'warning' => $flagged > 0],
                ['label' => __('Cancelled projects (not shown)'), 'value' => $cancelled, 'type' => 'number'],
            ],
            'notes' => $notes,
        ];
    }
}
