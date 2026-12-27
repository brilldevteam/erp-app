<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\Account\Services\ModuleLock;
use Workdo\DoubleEntry\Models\CloseChecklistItem;
use Workdo\DoubleEntry\Models\CloseChecklistTask;
use Workdo\DoubleEntry\Services\CloseChecklist;

/**
 * Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist. Records tasks and evidence only. Nothing here
 * closes or reopens a month: that stays on the Accounting Periods page with its own rights.
 */
class CloseChecklistController extends Controller
{
    public function __construct(private CloseChecklist $checklist)
    {
    }

    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('view-close-checklist'), 403);
        $company = (int) creatorId();
        $month = (string) $request->query('month', now()->format('Y-m'));
        if (!CloseChecklist::validMonth($month)) {
            $month = now()->format('Y-m');
        }
        $user = Auth::user();

        return Inertia::render('DoubleEntry/CloseChecklist/Index', [
            'enabled' => CloseChecklist::enabled($company),
            'month' => $month,
            'state' => $this->checklist->month($company, $month),
            'tasks' => CloseChecklistTask::where('created_by', $company)->orderBy('sort')->orderBy('id')
                ->get(['id', 'name', 'description', 'owner_id', 'due_days', 'sort', 'is_active']),
            'owners' => collect($this->checklist->owners($company))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'canManage' => $user->can('manage-close-checklist'),
            'canComplete' => $user->can('complete-close-checklist'),
            'userId' => $user->id,
            'moduleLocks' => $user->can(ModuleLock::PERMISSION) ? [
                'enabled' => ModuleLock::enabled($company),
                'modules' => app(ModuleLock::class)->state($company),
            ] : null,
        ]);
    }

    /** D4c: switch for module locks (provisional). */
    public function moduleLockSwitch(Request $request)
    {
        abort_unless(Auth::user()->can(ModuleLock::PERMISSION), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = (int) creatorId();
        $old = ModuleLock::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(ModuleLock::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Module locks', 'changed', [ModuleLock::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('Module locks are switched on.') : __('Module locks are switched off.'));
    }

    public function lockModule(Request $request, ModuleLock $locks)
    {
        $data = $request->validate([
            'module' => ['required', Rule::in(array_keys(ModuleLock::MODULES))],
            'locked_through' => 'required|date_format:Y-m-d',
            'reason' => 'required|string|min:3|max:500',
        ]);
        $locks->lock((int) creatorId(), $data['module'], $data['locked_through'], $data['reason']);

        return back()->with('success', __('Module locked. Transactions of this module on or before the date are refused.'));
    }

    public function unlockModule(Request $request, string $module, ModuleLock $locks)
    {
        abort_unless(isset(ModuleLock::MODULES[$module]), 404);
        $data = $request->validate(['reason' => 'required|string|min:3|max:500']);
        $locks->unlock((int) creatorId(), $module, $data['reason']);

        return back()->with('success', __('Module unlocked.'));
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage(false);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = (int) creatorId();
        $old = CloseChecklist::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(CloseChecklist::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Close checklist', 'changed', [CloseChecklist::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The close checklist is switched on.') : __('The close checklist is switched off.'));
    }

    public function storeTask(Request $request)
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $values = $this->taskValues($request, $company);
        app(AuditTrail::class)->created(fn () => CloseChecklistTask::create($values + ['is_active' => true, 'creator_id' => Auth::id(), 'created_by' => $company]));

        return back()->with('success', __('Task saved.'));
    }

    public function updateTask(Request $request, CloseChecklistTask $task)
    {
        $this->authorizeManage();
        $this->own($task);
        $values = $this->taskValues($request, (int) $task->created_by);
        $values['is_active'] = $request->boolean('is_active', $task->is_active);
        app(AuditTrail::class)->record($task, 'changed', fn () => $task->update($values));

        return back()->with('success', __('Task saved.'));
    }

    public function complete(Request $request, CloseChecklistTask $task)
    {
        $this->authorizeComplete($task);
        $data = $request->validate([
            'month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'status' => ['required', Rule::in(array_keys(CloseChecklistItem::STATUSES))],
            'evidence' => 'required|string|min:5|max:2000',
            'evidence_link' => ['nullable', 'string', 'max:500', 'url:http,https'],
        ]);
        if ($data['month'] > now()->format('Y-m')) {
            throw ValidationException::withMessages(['month' => __('A task cannot be finished for a month that has not started.')]);
        }
        if (!$task->is_active) {
            throw ValidationException::withMessages(['task' => __('This task is switched off.')]);
        }
        $company = (int) $task->created_by;
        $through = $this->checklist->closedThrough($company);
        DB::transaction(function () use ($task, $data, $company, $through) {
            CloseChecklistTask::whereKey($task->id)->lockForUpdate()->first();
            if (CloseChecklistItem::where('task_id', $task->id)->where('month', $data['month'])->active()->exists()) {
                throw ValidationException::withMessages(['task' => __('This task is already finished for this month.')]);
            }
            app(AuditTrail::class)->created(fn () => CloseChecklistItem::create([
                'task_id' => $task->id, 'month' => $data['month'], 'task_name' => $task->name, 'status' => $data['status'],
                'evidence' => $data['evidence'], 'evidence_link' => $data['evidence_link'] ?? null,
                'month_closed_at_completion' => $through !== null && $data['month'] <= $through,
                'completed_by' => Auth::id(), 'completed_at' => now(), 'creator_id' => Auth::id(), 'created_by' => $company,
            ]), 'completed');
        });

        return back()->with('success', __('Task finished for the month. No month was closed.'));
    }

    public function undo(Request $request, CloseChecklistItem $item)
    {
        abort_unless((int) $item->created_by === (int) creatorId(), 404);
        $task = CloseChecklistTask::findOrFail($item->task_id);
        $this->authorizeComplete($task);
        $data = $request->validate(['reason' => 'required|string|min:5|max:500']);
        if ($item->undone_at !== null) {
            throw ValidationException::withMessages(['item' => __('This record is already undone.')]);
        }
        app(AuditTrail::class)->record($item, 'undone', fn () => $item->update(['undone_at' => now(), 'undone_by' => Auth::id(), 'undo_reason' => $data['reason']]));

        return back()->with('success', __('Marked as not done again. The earlier record stays in the history.'));
    }

    private function taskValues(Request $request, int $company): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'description' => 'nullable|string|max:2000',
            'owner_id' => 'nullable|integer',
            'due_days' => 'nullable|integer|min:0|max:365',
            'sort' => 'nullable|integer|min:0|max:9999',
        ]);
        if (!empty($data['owner_id']) && !array_key_exists((int) $data['owner_id'], $this->checklist->owners($company))) {
            throw ValidationException::withMessages(['owner_id' => __('Choose an active user of this company.')]);
        }

        return [
            'name' => $data['name'], 'description' => $data['description'] ?? null,
            'owner_id' => empty($data['owner_id']) ? null : (int) $data['owner_id'],
            'due_days' => $data['due_days'] ?? null, 'sort' => $data['sort'] ?? 0,
        ];
    }

    private function own(CloseChecklistTask $task): void
    {
        abort_unless((int) $task->created_by === (int) creatorId(), 404);
    }

    private function authorizeManage(bool $change = true): void
    {
        abort_unless(Auth::user()->can('manage-close-checklist'), 403);
        if ($change && !CloseChecklist::enabled()) {
            abort(403, __('The close checklist is switched off for this company.'));
        }
    }

    /** The task owner with the right to complete tasks, or a user who manages the checklist. Provisional rule. */
    private function authorizeComplete(CloseChecklistTask $task): void
    {
        $this->own($task);
        $user = Auth::user();
        abort_unless($user->can('manage-close-checklist') || ($user->can('complete-close-checklist') && (int) $task->owner_id === (int) $user->id), 403);
        if (!CloseChecklist::enabled()) {
            abort(403, __('The close checklist is switched off for this company.'));
        }
    }
}
