<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Workdo\DoubleEntry\Models\CloseChecklistItem;
use Workdo\DoubleEntry\Models\CloseChecklistTask;

/**
 * Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist. It reads and records only: it never closes or
 * reopens a month, never posts, and never stops a closing. Which tasks, owners and due dates apply, and whether an
 * open task should ever stop a closing, are waiting for approval by the accounts team.
 */
class CloseChecklist
{
    public const ENABLED = 'close_checklist_enabled';

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    public static function validMonth(string $month): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month);
    }

    /** Users of the company that can own a task: the company itself and its staff. Clients and vendors are not. */
    public function owners(int $company): array
    {
        return User::where(fn ($q) => $q->where('id', $company)->orWhere('created_by', $company))
            ->whereNotIn('type', ['client', 'vendor', 'customer'])
            ->where(fn ($q) => $q->whereNull('is_disable')->orWhere('is_disable', 0))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public function closedThrough(int $company): ?string
    {
        $through = DB::table('accounting_period_locks')->where('company_id', $company)->value('closed_through');

        return $through ? substr((string) $through, 0, 7) : null;
    }

    /** Each task of the month with its state. Switched-off tasks show only when they were finished that month. */
    public function month(int $company, string $month, ?string $today = null): array
    {
        $today ??= now()->toDateString();
        $end = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth();
        $through = $this->closedThrough($company);
        $owners = $this->owners($company);
        $items = CloseChecklistItem::where('created_by', $company)->where('month', $month)->active()->get()->keyBy('task_id');
        $reopens = DB::table('audit_logs')->where('company_id', $company)->where('document_type', 'accounting_period')->where('action', 'reopened')
            ->where('document_number', '<=', $month)->orderByDesc('created_at')->pluck('created_at');
        $names = User::whereIn('id', $items->pluck('completed_by')->unique())->pluck('name', 'id');
        $rows = [];
        foreach (CloseChecklistTask::where('created_by', $company)->orderBy('sort')->orderBy('id')->get() as $task) {
            $item = $items->get($task->id);
            if (!$task->is_active && !$item) {
                continue;
            }
            // Provisional: a task counts from the month before it was made (that month is closed after it), not for older months.
            if (!$item && $month < $task->created_at->startOfMonth()->subMonth()->format('Y-m')) {
                continue;
            }
            $due = $task->due_days === null ? null : $end->addDays($task->due_days)->toDateString();
            $flags = [];
            if ($task->owner_id === null) {
                $flags[] = __('No owner set.');
            } elseif (!isset($owners[$task->owner_id])) {
                $flags[] = __('The owner is no longer an active user of this company.');
            }
            if ($item) {
                $status = $item->status;
                if ($item->month_closed_at_completion) {
                    $flags[] = __('Finished after the month was closed.');
                }
                $reopenedAfter = $reopens->first(fn ($at) => $at > $item->completed_at->toDateTimeString());
                if ($reopenedAfter) {
                    $flags[] = __('The month was reopened after this was finished: check it again.');
                }
            } else {
                $status = $due !== null && $today > $due ? 'overdue' : 'open';
            }
            $rows[] = [
                'task_id' => $task->id,
                'name' => $item?->task_name ?? $task->name,
                'description' => $task->description,
                'active' => $task->is_active,
                'owner_id' => $task->owner_id,
                'owner' => $task->owner_id === null ? null : ($owners[$task->owner_id] ?? $task->owner?->name),
                'due' => $due,
                'status' => $status,
                'item_id' => $item?->id,
                'evidence' => $item?->evidence,
                'evidence_link' => $item?->evidence_link,
                'completed_by' => $item ? ($names[$item->completed_by] ?? null) : null,
                'completed_at' => $item?->completed_at?->toIso8601String(),
                'flags' => $flags,
            ];
        }

        return [
            'month' => $month,
            'closed' => $through !== null && $month <= $through,
            'rows' => $rows,
            'open' => count(array_filter($rows, fn ($r) => in_array($r['status'], ['open', 'overdue', 'anomaly'], true))),
        ];
    }

    /** Open tasks of the months a closing would cover. Shown on the Accounting Periods page only; it does not stop the closing. */
    public function openForClosing(int $company, array $months): array
    {
        if (!self::enabled($company) || !CloseChecklistTask::where('created_by', $company)->where('is_active', true)->exists()) {
            return [];
        }
        $out = [];
        foreach ($months as $month) {
            $state = $this->month($company, $month);
            foreach ($state['rows'] as $row) {
                if (in_array($row['status'], ['open', 'overdue', 'anomaly'], true)) {
                    $out[] = ['month' => $month, 'task' => $row['name'].($row['status'] === 'anomaly' ? ' ('.__('Anomaly').')' : ''), 'owner' => $row['owner'], 'overdue' => $row['status'] === 'overdue'];
                }
            }
        }

        return $out;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'done' => __('Done'),
            'not_applicable' => __('Not applicable this month'),
            'anomaly' => __('Anomaly'),
            'overdue' => __('Overdue'),
            default => __('Not done'),
        };
    }

    public function report(array $filters): array
    {
        $company = creatorId();
        $month = substr((string) ($filters['as_of_date'] ?? now()->toDateString()), 0, 7);
        $columns = [
            ['key' => 'task', 'label' => __('Task'), 'type' => 'text'],
            ['key' => 'owner', 'label' => __('Owner'), 'type' => 'text'],
            ['key' => 'due', 'label' => __('Due date'), 'type' => 'text'],
            ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
            ['key' => 'by', 'label' => __('Finished by'), 'type' => 'text'],
            ['key' => 'at', 'label' => __('Finished at'), 'type' => 'text'],
            ['key' => 'evidence', 'label' => __('Evidence'), 'type' => 'text'],
            ['key' => 'flags', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        $notes = [
            __('Provisional (Shakir Step 5): the month-end close checklist is waiting for approval by the accounts team. It records tasks only: it never closes or reopens a month, never posts, and does not stop a closing.'),
            __('The month is taken from the as-of date. A task finished after the month was closed, or before the month was reopened, is flagged.'),
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The month-end close checklist is switched off for this company. A user with the right to manage it can switch it on on the Close Checklist page.')]];
        }
        if (!Auth::user()?->can('view-close-checklist')) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => array_merge([__('You do not have the right to see the close checklist.')], $notes)];
        }
        $state = $this->month($company, $month);
        $rows = [];
        $count = ['done' => 0, 'not_applicable' => 0, 'anomaly' => 0, 'open' => 0, 'overdue' => 0];
        $flagged = 0;
        foreach ($state['rows'] as $r) {
            $count[$r['status']]++;
            $flagged += $r['flags'] ? 1 : 0;
            $rows[] = [
                'task' => $r['name'].($r['active'] ? '' : ' ('.__('switched off').')'),
                'owner' => $r['owner'] ?? __('Not set'),
                'due' => $r['due'] ?? '',
                'status' => self::statusLabel($r['status']),
                'by' => $r['completed_by'] ?? '',
                'at' => $r['completed_at'] ? CarbonImmutable::parse($r['completed_at'])->format('Y-m-d H:i') : '',
                'evidence' => trim(($r['evidence'] ?? '').($r['evidence_link'] ? ' '.$r['evidence_link'] : '')),
                'flags' => implode(' ', $r['flags']),
                '_style' => $r['flags'] || in_array($r['status'], ['overdue', 'anomaly'], true) ? 'warning' : null,
                '_link' => array_filter(['task' => Route::has('double-entry.close-checklist.index') ? route('double-entry.close-checklist.index', ['month' => $month]) : null]),
            ];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Month'), 'value' => CarbonImmutable::createFromFormat('!Y-m', $month)->locale(app()->getLocale())->translatedFormat('F Y'), 'type' => 'text'],
                ['label' => __('Month closed'), 'value' => $state['closed'] ? __('Yes') : __('No'), 'type' => 'text'],
                ['label' => __('Tasks'), 'value' => count($rows), 'type' => 'number'],
                ['label' => __('Done'), 'value' => $count['done'], 'type' => 'number'],
                ['label' => __('Not applicable this month'), 'value' => $count['not_applicable'], 'type' => 'number'],
                ['label' => __('Not done'), 'value' => $count['open'] + $count['overdue'], 'type' => 'number', 'warning' => ($count['open'] + $count['overdue']) > 0],
                ['label' => __('Of which overdue'), 'value' => $count['overdue'], 'type' => 'number', 'warning' => $count['overdue'] > 0],
                ['label' => __('Anomaly'), 'value' => $count['anomaly'], 'type' => 'number', 'warning' => $count['anomaly'] > 0],
                ['label' => __('Tasks that need a look'), 'value' => $flagged, 'type' => 'number', 'warning' => $flagged > 0],
            ],
            'notes' => $notes,
        ];
    }
}
