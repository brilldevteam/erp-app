<?php

namespace Workdo\HrAdvanced\Services\Exit;

use App\Models\User;
use App\Services\AuthSessionService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Resignation;
use Workdo\Hrm\Models\Termination;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitTask;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Forms\FormRequestService;
use Workdo\HrAdvanced\Services\Forms\FormSchema;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

/**
 * The life of one exit case.
 *
 *   draft -> in_approval -> clearance -> settlement -> closed          (or cancelled while not closed)
 *
 *  draft        created by HR (from scratch or from an old-module resignation / termination). A contract-cancellation form draft is linked.
 *  in_approval  the cancellation form was submitted (its chain: department head -> HR supervisor -> HR manager -> GM).
 *  clearance    the cancellation form was approved (the employee is "under cancellation"). The exit clearance form opens on its own
 *               N days before the last working day (command hra:exit-clearance; N = setting clearance_open_days_before) or by HR any time.
 *  settlement   the clearance form was approved: the final settlement is calculated, approved and posted (Services/Settlement).
 *  closed       HR closes the case: profile status cancelled / transferred, passport custody closed, login disabled. Never deleted.
 *
 * Forms are created through FormRequestService (never written directly). A form created by the command has no signature: it stays a draft
 * until HR submits it from the form page (or the exit page action with a signature). Hooks called by FormPostingService keep the case in step.
 */
class ExitCaseService
{
    public const HANDOVER_MAX_KB = 5120;
    private const HANDOVER_TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    /** Form statuses that still count as "a clearance / cancellation form exists". */
    private const LIVE_FORM = ['draft', 'submitted', 'in_approval', 'returned', 'approved'];
    private const PASSPORT_AWAY = ['hr_safe', 'pro', 'embassy', 'sponsor'];

    public function __construct(private FormRequestService $forms)
    {
    }

    // ------------------------------------------------------------ create / edit

    /**
     * @param array $input exit_type, residence_outcome?, request_date?, last_working_day, reason?, destination?, airport_id?, hr_notes?,
     *   resignation_id? | termination_id? (old-module record of this employee: fills type, date and reason when not given)
     * @param bool $withForm also create the contract-cancellation form draft
     */
    public function create(int $companyId, User $actor, Employee $employee, array $input, bool $withForm = true): HrExitCase
    {
        $this->assertEmployee($companyId, $employee);
        $input = $this->prefill($companyId, $employee, $input);
        $values = $this->validated($companyId, $input);

        try {
            $case = DB::transaction(function () use ($companyId, $actor, $employee, $values, $withForm) {
                Employee::where('created_by', $companyId)->whereKey($employee->id)->lockForUpdate()->first();
                $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->first();
                if ($profile && in_array($profile->status, ['cancelled', 'transferred'], true)) {
                    throw ValidationException::withMessages(['employee_id' => __('This employee has already left the company.')]);
                }
                if (HrExitCase::forCompany($companyId)->where('employee_id', $employee->id)->open()->exists()) {
                    throw ValidationException::withMessages(['employee_id' => __('This employee already has an open exit case.')]);
                }
                $case = HrExitCase::createForCompany($companyId, $values + ['employee_id' => $employee->id, 'status' => 'draft'], $actor->id);
                $this->ensureTask($case, $actor, 'handover_note', 'handover_note', __('Work handover note signed'), $case->last_working_day);
                ExitEventLogger::log($case, 'created', $actor, null, ['exit_type' => $case->exit_type, 'last_working_day' => $case->last_working_day->toDateString()]);
                if ($withForm) {
                    $this->createCancellationForm($companyId, $actor, $case);
                }

                return $case;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['employee_id' => __('This employee already has an open exit case.')]);
        }

        return $case->fresh();
    }

    /** Case from an old-module resignation or termination record of this company. */
    public function createFromHrm(int $companyId, User $actor, string $source, int $recordId, array $override = [], bool $withForm = true): HrExitCase
    {
        $key = $source === 'termination' ? 'termination_id' : 'resignation_id';
        $employee = $this->employeeOfHrmRecord($companyId, $source, $recordId);

        return $this->create($companyId, $actor, $employee, $override + [$key => $recordId], $withForm);
    }

    /** Draft cases only: the HR fields and the draft cancellation form follow. */
    public function update(int $companyId, User $actor, HrExitCase $case, array $input): HrExitCase
    {
        return DB::transaction(function () use ($companyId, $actor, $case, $input) {
            $case = $this->lock($companyId, $case->id);
            if ($case->status !== 'draft') {
                throw ValidationException::withMessages(['status' => __('Only a draft exit case can be edited.')]);
            }
            $values = $this->validated($companyId, array_merge($case->only(['exit_type', 'residence_outcome', 'request_date', 'last_working_day', 'reason', 'destination', 'airport_id', 'hr_notes']), $input), true);
            $case->fill($values)->save();
            $this->syncCancellationForm($companyId, $actor, $case);
            ExitEventLogger::log($case, 'updated', $actor);

            return $case->fresh();
        });
    }

    private function prefill(int $companyId, Employee $employee, array $input): array
    {
        $resignationId = (int) ($input['resignation_id'] ?? 0);
        $terminationId = (int) ($input['termination_id'] ?? 0);
        if ($resignationId > 0 && $terminationId > 0) {
            throw ValidationException::withMessages(['resignation_id' => __('Choose either a resignation or a termination.')]);
        }
        if ($resignationId > 0 || $terminationId > 0) {
            $source = $resignationId > 0 ? 'resignation' : 'termination';
            $id = $resignationId ?: $terminationId;
            $owner = $this->employeeOfHrmRecord($companyId, $source, $id);
            if ((int) $owner->id !== (int) $employee->id) {
                throw ValidationException::withMessages([$source . '_id' => __('This record belongs to another employee.')]);
            }
            $linked = HrExitCase::forCompany($companyId)->where($source . '_id', $id)->where('status', '!=', 'cancelled')->exists();
            if ($linked) {
                throw ValidationException::withMessages([$source . '_id' => __('This record already has an exit case.')]);
            }
            if ($source === 'resignation') {
                $row = Resignation::where('created_by', $companyId)->findOrFail($id);
                $defaults = [
                    'exit_type' => 'resignation', 'last_working_day' => $this->day($row->last_working_date), 'reason' => $row->reason,
                    'request_date' => $row->created_at?->toDateString(),
                ];
            } else {
                $row = Termination::where('created_by', $companyId)->findOrFail($id);
                $defaults = [
                    'exit_type' => 'termination', 'last_working_day' => $this->day($row->termination_date), 'reason' => $row->reason,
                    'request_date' => $this->day($row->notice_date) ?? $row->created_at?->toDateString(),
                ];
            }
            $input = array_filter($input, fn ($v) => $v !== null && $v !== '') + array_filter($defaults, fn ($v) => $v !== null && $v !== '');
        }
        $input['request_date'] = $input['request_date'] ?? now()->toDateString();

        return $input;
    }

    private function employeeOfHrmRecord(int $companyId, string $source, int $id): Employee
    {
        $row = $source === 'termination' ? Termination::where('created_by', $companyId)->findOrFail($id) : Resignation::where('created_by', $companyId)->findOrFail($id);

        // Old-module records point at users.id: find the employee record of that user in this company.
        return Employee::where('created_by', $companyId)->where('user_id', $row->employee_id)->firstOrFail();
    }

    private function day(mixed $value): ?string
    {
        try {
            return $value ? Carbon::parse($value)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed> the cleaned case fields */
    private function validated(int $companyId, array $input, bool $partial = false): array
    {
        $data = Validator::make($input, [
            'exit_type' => ['required', 'in:' . implode(',', HrExitCase::TYPES)],
            'residence_outcome' => ['nullable', 'in:' . implode(',', HrExitCase::OUTCOMES)],
            'request_date' => ['required', 'date'],
            'last_working_day' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'destination' => ['nullable', 'string', 'max:150'],
            'airport_id' => ['nullable', 'integer'],
            'hr_notes' => ['nullable', 'string', 'max:2000'],
            'resignation_id' => ['nullable', 'integer'],
            'termination_id' => ['nullable', 'integer'],
        ])->validate();

        if (!empty($data['airport_id']) && !HrMaster::forCompany($companyId)->where('type', 'airport')->whereKey($data['airport_id'])->exists()) {
            throw ValidationException::withMessages(['airport_id' => __('Choose an airport from the list.')]);
        }
        foreach (['request_date', 'last_working_day'] as $key) {
            $data[$key] = Carbon::parse($data[$key])->toDateString();
        }
        foreach (['residence_outcome', 'reason', 'destination', 'airport_id', 'hr_notes', 'resignation_id', 'termination_id'] as $key) {
            $data[$key] = ($data[$key] ?? null) === '' ? null : ($data[$key] ?? null);
        }
        if ($partial) {
            unset($data['resignation_id'], $data['termination_id']);
        }

        return $data;
    }

    private function assertEmployee(int $companyId, Employee $employee): void
    {
        abort_unless((int) $employee->created_by === $companyId, 404);
    }

    // ------------------------------------------------------------ cancellation form (contract_cancellation)

    /** The linked draft cancellation form, created from the case data. Null when the form template is not available. */
    public function createCancellationForm(int $companyId, User $actor, HrExitCase $case): ?HrFormRequest
    {
        $template = HrFormTemplate::forCompany($companyId)->where('code', 'contract_cancellation')->first();
        if (!$template || $this->liveForm($companyId, $case->cancellation_form_request_id)) {
            return null;
        }
        $employee = Employee::where('created_by', $companyId)->findOrFail($case->employee_id);
        $form = $this->forms->create($companyId, $actor, $template, $employee, $this->cancellationRequest($case));
        $case->forceFill(['cancellation_form_request_id' => $form->id])->save();
        ExitEventLogger::log($case, 'cancellation_form_created', $actor, $form->number, ['form_request_id' => $form->id]);

        return $form;
    }

    private function cancellationRequest(HrExitCase $case): array
    {
        return array_filter([
            'last_working_day' => $case->last_working_day->toDateString(), 'cancellation_type' => $case->exit_type, 'rp_status' => $case->residence_outcome,
            'destination' => $case->destination, 'destination_airport_id' => $case->airport_id, 'reason' => $case->reason,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function syncCancellationForm(int $companyId, User $actor, HrExitCase $case): void
    {
        $form = $this->liveForm($companyId, $case->cancellation_form_request_id);
        if ($form && in_array($form->status, HrFormRequest::EDITABLE, true)) {
            try {
                $this->forms->updateRequest($companyId, $actor, $form, $this->cancellationRequest($case));
            } catch (ValidationException) {
                // a locked or incomplete form is left as it is: the employee's form is the record
            }
        }
    }

    /** HR (with a signature) submits the cancellation form for the employee: the approval chain starts. */
    public function submitCancellation(int $companyId, User $actor, HrExitCase $case, array $signature): HrExitCase
    {
        $case = $this->lock($companyId, $case->id);
        if ($case->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('The cancellation request has already been submitted.')]);
        }
        if (empty($case->residence_outcome)) {
            throw ValidationException::withMessages(['residence_outcome' => __('This field is required.')]);
        }
        $form = $this->liveForm($companyId, $case->cancellation_form_request_id) ?? $this->createCancellationForm($companyId, $actor, $case);
        if (!$form) {
            throw ValidationException::withMessages(['form' => __('This form is not available.')]);
        }
        $this->forms->submit($companyId, $actor, $form, $signature, $this->cancellationRequest($case));

        return $case->fresh();
    }

    // ------------------------------------------------------------ hooks called by FormPostingService (inside its transaction)

    public function onCancellationSubmitted(int $companyId, HrFormRequest $form): void
    {
        $case = $this->caseOfForm($companyId, $form->id, 'cancellation_form_request_id');
        if ($case && $case->status === 'draft') {
            $case->forceFill(['status' => 'in_approval'])->save();
            ExitEventLogger::log($case, 'cancellation_submitted', null, $form->number);
        }
    }

    public function onCancellationApproved(int $companyId, HrFormRequest $form, User $actor): void
    {
        $case = $this->caseOfForm($companyId, $form->id, 'cancellation_form_request_id');
        if (!$case || !in_array($case->status, ['draft', 'in_approval'], true)) {
            return;
        }
        // The approved form is the record: what the employee and approvers settled replaces the draft values.
        $request = $form->data['request'] ?? [];
        $sync = [];
        if (!empty($request['last_working_day']) && $this->day($request['last_working_day'])) {
            $sync['last_working_day'] = $this->day($request['last_working_day']);
        }
        if (!empty($request['cancellation_type']) && in_array($request['cancellation_type'], HrExitCase::TYPES, true)) {
            $sync['exit_type'] = $request['cancellation_type'];
        }
        if (!empty($request['rp_status']) && in_array($request['rp_status'], HrExitCase::OUTCOMES, true)) {
            $sync['residence_outcome'] = $request['rp_status'];
        }
        foreach (['destination', 'reason'] as $key) {
            if (!empty($request[$key])) {
                $sync[$key] = (string) $request[$key];
            }
        }
        $lwd = Carbon::parse($sync['last_working_day'] ?? $case->last_working_day);
        $days = (int) (MoneySettings::number($companyId, 'clearance_open_days_before') ?? 7);
        $case->forceFill($sync + ['status' => 'clearance', 'clearance_opens_on' => $lwd->copy()->subDays(max(0, $days))->toDateString()])->save();
        ExitEventLogger::log($case, 'cancellation_approved', $actor, $form->number);
    }

    /** Rejected, cancelled or returned cancellation form: the case goes back to draft so HR can fix and resubmit (or cancel the case). */
    public function onCancellationClosed(int $companyId, HrFormRequest $form, string $why): void
    {
        $case = $this->caseOfForm($companyId, $form->id, 'cancellation_form_request_id');
        if ($case && $case->status === 'in_approval') {
            $case->forceFill(['status' => 'draft'])->save();
            ExitEventLogger::log($case, 'cancellation_' . $why, null, $form->number);
        }
    }

    public function onClearanceStepApproved(int $companyId, HrFormRequest $form, HrApprovalRequestStep $step, User $actor): void
    {
        $case = $this->caseOfForm($companyId, $form->id, 'clearance_form_request_id');
        if (!$case || !$step->form_section) {
            return;
        }
        $task = HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('task_key', 'clearance:' . $step->form_section)->first();
        if ($task && $task->status === 'open') {
            $task->forceFill(['status' => 'done', 'completed_at' => now(), 'completed_by' => $actor->id])->save();
            ExitEventLogger::log($case, 'clearance_section_done', $actor, $step->name_en, ['section' => $step->form_section]);
        }
    }

    public function onClearanceApproved(int $companyId, HrFormRequest $form, User $actor): void
    {
        $case = $this->caseOfForm($companyId, $form->id, 'clearance_form_request_id');
        if (!$case || $case->status === 'settlement' || !$case->isOpen()) {
            return;
        }
        HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('kind', 'clearance_section')->where('status', 'open')
            ->update(['status' => 'done', 'completed_at' => now(), 'completed_by' => $actor->id, 'updated_at' => now()]);
        $case->forceFill(['status' => 'settlement'])->save();
        ExitEventLogger::log($case, 'clearance_approved', $actor, $form->number);
        // The settlement is calculated as soon as everything is returned. A calculation problem must not undo the approval.
        try {
            app(\Workdo\HrAdvanced\Services\Settlement\SettlementService::class)->calculate($case->fresh(), $actor);
        } catch (\Throwable $e) {
            report($e);
            ExitEventLogger::log($case, 'settlement_calc_failed', $actor, __('The settlement could not be calculated automatically. Use Recalculate.'));
        }
    }

    /** Clearance form rejected / cancelled / returned. A returned form voids the signatures, so the department tasks open again. */
    public function onClearanceWithdrawn(int $companyId, HrFormRequest $form, string $reason): void
    {
        $case = $this->caseOfForm($companyId, $form->id, 'clearance_form_request_id');
        if (!$case) {
            return;
        }
        if (str_starts_with($reason, 'Returned')) {
            HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('kind', 'clearance_section')->where('status', 'done')
                ->update(['status' => 'open', 'completed_at' => null, 'completed_by' => null, 'updated_at' => now()]);
        }
        ExitEventLogger::log($case, 'clearance_' . (str_starts_with($reason, 'Returned') ? 'returned' : 'withdrawn'), null, $form->number);
    }

    private function caseOfForm(int $companyId, int $formId, string $column): ?HrExitCase
    {
        return HrExitCase::forCompany($companyId)->where($column, $formId)->open()->lockForUpdate()->first();
    }

    // ------------------------------------------------------------ clearance

    /**
     * Opens the exit clearance form (parallel department checklists) and the department tasks (due = today + clearance_sla_days).
     * With $signature the form is also submitted (approval chain starts). Without one (the daily command) the form stays a draft until HR submits it.
     */
    public function openClearance(int $companyId, User $actor, HrExitCase $case, ?array $signature = null, bool $auto = false): HrExitCase
    {
        return DB::transaction(function () use ($companyId, $actor, $case, $signature, $auto) {
            $case = $this->lock($companyId, $case->id);
            if (!in_array($case->status, ['draft', 'in_approval', 'clearance'], true)) {
                throw ValidationException::withMessages(['status' => __('The clearance cannot be opened for this case.')]);
            }
            $form = $this->liveForm($companyId, $case->clearance_form_request_id);
            if ($form && $form->status !== 'draft') {
                throw ValidationException::withMessages(['form' => __('The clearance form is already open.')]);
            }
            $template = HrFormTemplate::forCompany($companyId)->where('code', 'exit_clearance')->first();
            if (!$form) {
                if (!$template) {
                    throw ValidationException::withMessages(['form' => __('This form is not available.')]);
                }
                $employee = Employee::where('created_by', $companyId)->findOrFail($case->employee_id);
                $form = $this->forms->create($companyId, $actor, $template, $employee, [
                    'last_working_day' => $case->last_working_day->toDateString(), 'employment_status' => $case->exit_type,
                ]);
                $case->forceFill(['clearance_form_request_id' => $form->id, 'clearance_opens_on' => $case->clearance_opens_on ?? now()->toDateString()])->save();
            }
            $sla = (int) (MoneySettings::number($companyId, 'clearance_sla_days') ?? 3);
            $due = now()->addDays(max(0, $sla))->toDateString();
            foreach ($this->clearanceSections($companyId) as $section => $title) {
                $this->ensureTask($case, $actor, 'clearance_section', 'clearance:' . $section, $title, $due, $section);
            }
            ExitEventLogger::log($case, $auto ? 'clearance_opened_auto' : 'clearance_opened', $actor, $form->number, ['form_request_id' => $form->id]);
            if ($signature !== null && $form->status === 'draft') {
                $this->forms->submit($companyId, $actor, $form, $signature, null);
            }

            return $case->fresh();
        });
    }

    /** Cases whose clearance should open today and has not: status clearance, no live clearance form, today >= last working day - N. */
    public function dueForClearance(int $companyId, ?Carbon $today = null): Collection
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $days = max(0, (int) (MoneySettings::number($companyId, 'clearance_open_days_before') ?? 7));

        return HrExitCase::forCompany($companyId)->where('status', 'clearance')->orderBy('id')->get()
            ->filter(fn (HrExitCase $c) => !$this->liveForm($companyId, $c->clearance_form_request_id)
                && $today->gte($c->last_working_day->copy()->subDays($days)->startOfDay()))
            ->values();
    }

    /** section key => title of the exit clearance form's checklist sections (current revision). */
    public function clearanceSections(int $companyId): array
    {
        $template = HrFormTemplate::forCompany($companyId)->where('code', 'exit_clearance')->first();
        $version = $template?->current_version_id ? HrFormTemplateVersion::forCompany($companyId)->find($template->current_version_id) : null;
        $out = [];
        foreach ($version ? FormSchema::sections($version->schema) : [] as $section) {
            if (($section['type'] ?? '') === 'checklist') {
                $out[$section['key']] = (string) ($section['title_en'] ?? $section['key']);
            }
        }

        return $out;
    }

    /** Open tasks past their due date, of cases that are still open (alerts and reports). */
    public function overdueTasks(int $companyId): Collection
    {
        return HrExitTask::forCompany($companyId)->where('status', 'open')->whereDate('due_date', '<', now()->toDateString())
            ->whereHas('exitCase', fn ($q) => $q->open())->with('exitCase')->orderBy('due_date')->orderBy('id')->get();
    }

    // ------------------------------------------------------------ tasks and handover note

    public function ensureTask(HrExitCase $case, ?User $actor, string $kind, string $key, string $title, ?string $due, ?string $section = null): HrExitTask
    {
        $companyId = (int) $case->created_by;
        $task = HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('task_key', $key)->first();
        if ($task) {
            if ($task->status === 'cancelled') {
                $task->forceFill(['status' => 'open', 'due_date' => $due, 'completed_at' => null, 'completed_by' => null])->save();
            }

            return $task;
        }

        return HrExitTask::createForCompany($companyId, [
            'exit_case_id' => $case->id, 'kind' => $kind, 'task_key' => $key, 'section' => $section, 'title' => mb_substr($title, 0, 190),
            'due_date' => $due, 'status' => 'open',
        ], $actor?->id);
    }

    /** HR adds a free task ("collect the work permit card"). */
    public function addManualTask(int $companyId, User $actor, HrExitCase $case, string $title, ?string $due): HrExitTask
    {
        $case = $this->lock($companyId, $case->id);
        $this->assertOpen($case);
        $data = Validator::make(['title' => $title, 'due' => $due], ['title' => ['required', 'string', 'max:190'], 'due' => ['nullable', 'date']])->validate();
        $task = $this->ensureTask($case, $actor, 'manual', 'manual:' . Str::random(10), $data['title'], $data['due'] ? Carbon::parse($data['due'])->toDateString() : null);
        ExitEventLogger::log($case, 'task_added', $actor, $task->title);

        return $task;
    }

    /** Clearance department tasks are completed by signing their form section; everything else by HR here. */
    public function completeTask(int $companyId, User $actor, HrExitCase $case, HrExitTask $task, ?string $note): HrExitTask
    {
        return DB::transaction(function () use ($companyId, $actor, $case, $task, $note) {
            $case = $this->lock($companyId, $case->id);
            $task = HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->lockForUpdate()->findOrFail($task->id);
            $this->assertOpen($case);
            if ($task->kind === 'clearance_section') {
                throw ValidationException::withMessages(['task' => __('A department clears the employee by signing its section of the clearance form.')]);
            }
            if ($task->kind === 'handover_note') {
                throw ValidationException::withMessages(['task' => __('Confirm the handover note with the "Handover note signed" action.')]);
            }
            if ($task->status !== 'open') {
                throw ValidationException::withMessages(['task' => __('This task is already closed.')]);
            }
            $note = $note !== null ? trim($note) : null;
            if ($task->kind === 'authority_report' && ($note === null || $note === '')) {
                throw ValidationException::withMessages(['note' => __('Write the report reference or what was reported.')]);
            }
            $task->forceFill(['status' => 'done', 'completed_at' => now(), 'completed_by' => $actor->id, 'completed_note' => $note !== null ? mb_substr($note, 0, 2000) : null])->save();
            ExitEventLogger::log($case, 'task_done', $actor, $task->title, ['task_id' => $task->id]);

            return $task;
        });
    }

    /** HR confirms the paper handover note is signed (note required), optionally keeping the scan on the private disk. */
    public function confirmHandoverNote(int $companyId, User $actor, HrExitCase $case, string $note, ?UploadedFile $file = null): HrExitCase
    {
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('Write a note: who signed it and where the paper is kept.')]);
        }
        $stored = null;
        try {
            return DB::transaction(function () use ($companyId, $actor, $case, $note, $file, &$stored) {
                $case = $this->lock($companyId, $case->id);
                $this->assertOpen($case);
                $attributes = ['handover_note_text' => mb_substr($note, 0, 2000), 'handover_note_signed_at' => now(), 'handover_note_signed_by' => $actor->id];
                if ($file) {
                    [$path, $name] = $this->storeHandoverFile($companyId, $case, $file);
                    $stored = $path;
                    $old = $case->handover_note_path;
                    $attributes += ['handover_note_path' => $path, 'handover_note_name' => $name];
                }
                $case->forceFill($attributes)->save();
                if (!empty($old)) {
                    Storage::disk('local')->delete($old);
                }
                $task = $this->ensureTask($case, $actor, 'handover_note', 'handover_note', __('Work handover note signed'), $case->last_working_day);
                if ($task->status === 'open') {
                    $task->forceFill(['status' => 'done', 'completed_at' => now(), 'completed_by' => $actor->id, 'completed_note' => mb_substr($note, 0, 2000)])->save();
                }
                ExitEventLogger::log($case, 'handover_note_confirmed', $actor, $note, ['has_file' => $file !== null]);

                return $case->fresh();
            });
        } catch (\Throwable $e) {
            if ($stored) {
                Storage::disk('local')->delete($stored);
            }
            throw $e;
        }
    }

    /** @return array{0: string, 1: string} path on the private disk and a safe display name */
    private function storeHandoverFile(int $companyId, HrExitCase $case, UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();
        if (!isset(self::HANDOVER_TYPES[$ext]) || self::HANDOVER_TYPES[$ext] !== $mime) {
            throw ValidationException::withMessages(['file' => __('Upload a PDF, JPG or PNG file.')]);
        }
        if ($file->getSize() > self::HANDOVER_MAX_KB * 1024) {
            throw ValidationException::withMessages(['file' => __('The file is too large (5 MB at most).')]);
        }
        $path = app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->store($file, 'hr-advanced/' . $companyId . '/exits/' . $case->id, 'handover-' . Str::random(16) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext));
        $name = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'file', 0, 150);

        return [$path, $name];
    }

    // ------------------------------------------------------------ cancel / close

    /** Stops an exit that has not been closed (the employee stays). Forms in flight are cancelled, a settlement that was not posted is voided. */
    public function cancel(int $companyId, User $actor, HrExitCase $case, string $reason): HrExitCase
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $case, $reason) {
            $case = $this->lock($companyId, $case->id);
            $this->assertOpen($case);
            $settlement = HrSettlement::forCompany($companyId)->where('exit_case_id', $case->id)->lockForUpdate()->first();
            if ($settlement && $settlement->status === 'posted') {
                throw ValidationException::withMessages(['status' => __('The settlement has been posted: the case can no longer be cancelled.')]);
            }
            // Mark the case first: the form hooks then see no open case and do nothing.
            $case->forceFill(['status' => 'cancelled', 'cancelled_reason' => mb_substr($reason, 0, 2000)])->save();

            foreach ([$case->cancellation_form_request_id, $case->clearance_form_request_id] as $formId) {
                $form = $formId ? HrFormRequest::forCompany($companyId)->find($formId) : null;
                if ($form && in_array($form->status, ['draft', 'submitted', 'in_approval', 'returned'], true)) {
                    $this->forms->cancel($companyId, $actor, $form, 'Exit case cancelled: ' . $reason);
                }
            }
            if ($settlement && $settlement->status !== 'void') {
                if ($settlement->status === 'in_approval' && $settlement->approval_request_id) {
                    app(ApprovalEngine::class)->cancel($companyId, $actor, (int) $settlement->approval_request_id, 'Exit case cancelled: ' . $reason);
                    $settlement->refresh();
                }
                $settlement->forceFill(['status' => 'void'])->save();
            }
            HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('status', 'open')->update(['status' => 'cancelled', 'updated_at' => now()]);

            $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $case->employee_id)->first();
            if ($profile && in_array($profile->status, ['under_cancellation', 'absconded'], true)) {
                $profile->update(['status' => 'working']);
            }
            ExitEventLogger::log($case, 'cancelled', $actor, $reason);

            return $case->fresh();
        });
    }

    /**
     * Closes the case. Needs: status clearance or settlement; the settlement posted, or waived with a reason (and none in approval);
     * every task done, or an override reason; a final status (cancelled | transferred; default from the residence outcome).
     * Then: profile status, passport custody, sign-in disabled. The employee is never deleted.
     *
     * @param array $input final_status?, note?, settlement_waived_reason?, clearance_override_reason?
     */
    public function close(int $companyId, User $actor, HrExitCase $case, array $input): HrExitCase
    {
        return DB::transaction(function () use ($companyId, $actor, $case, $input) {
            $case = $this->lock($companyId, $case->id);
            if (!in_array($case->status, ['clearance', 'settlement'], true)) {
                throw ValidationException::withMessages(['status' => __('The exit must be approved before it can be closed.')]);
            }
            $final = $input['final_status'] ?? ($case->residence_outcome === 'change_employer' ? 'transferred' : 'cancelled');
            if (!in_array($final, HrExitCase::FINAL_STATUSES, true)) {
                throw ValidationException::withMessages(['final_status' => __('Choose cancelled or transferred.')]);
            }
            $settlement = HrSettlement::forCompany($companyId)->where('exit_case_id', $case->id)->lockForUpdate()->first();
            $waived = trim((string) ($input['settlement_waived_reason'] ?? ''));
            if ($settlement && $settlement->status === 'in_approval') {
                throw ValidationException::withMessages(['settlement' => __('The settlement is waiting for approval. Finish or cancel the approval first.')]);
            }
            $posted = $settlement && $settlement->status === 'posted';
            if (!$posted && $waived === '') {
                throw ValidationException::withMessages(['settlement_waived_reason' => __('Post the final settlement, or write why it is waived.')]);
            }
            // Closing without a posted settlement, or over open clearance tasks, is an exception only a user with the override permission may make.
            if (!$posted && !$actor->can('override-hra-exit-close')) {
                throw ValidationException::withMessages(['settlement_waived_reason' => __('Only a user with the exit close override permission can close an exit without a posted settlement. Post the settlement first.')]);
            }
            $open = HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('status', 'open')->get();
            $override = trim((string) ($input['clearance_override_reason'] ?? ''));
            if ($open->isNotEmpty() && $override === '') {
                throw ValidationException::withMessages(['clearance_override_reason' => __('Some clearance tasks are still open. Complete them, or write why the exit is closed anyway.')]);
            }
            if ($open->isNotEmpty() && !$actor->can('override-hra-exit-close')) {
                throw ValidationException::withMessages(['clearance_override_reason' => __('Some clearance tasks are still open. Only a user with the exit close override permission can close the exit anyway.')]);
            }
            if ($open->isNotEmpty()) {
                HrExitTask::forCompany($companyId)->where('exit_case_id', $case->id)->where('status', 'open')->update(['status' => 'cancelled', 'updated_at' => now()]);
            }
            $employee = Employee::where('created_by', $companyId)->findOrFail($case->employee_id);

            $case->forceFill([
                'status' => 'closed', 'final_status' => $final, 'closed_at' => now(), 'closed_by' => $actor->id,
                'closed_note' => isset($input['note']) ? mb_substr(trim((string) $input['note']), 0, 2000) : null,
                'settlement_waived_reason' => $waived !== '' && !($settlement && $settlement->status === 'posted') ? mb_substr($waived, 0, 2000) : null,
                'clearance_override_reason' => $override !== '' && $open->isNotEmpty() ? mb_substr($override, 0, 2000) : null,
            ])->save();

            $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->first();
            $statusBefore = $profile?->status ?? 'working';
            if ($profile) {
                $profile->update(['status' => $final]);
            } else {
                HrEmployeeProfile::createForCompany($companyId, ['employee_id' => $employee->id, 'status' => $final], $actor->id);
            }
            $this->closePassportCustody($companyId, $actor, $employee);
            $loginDisabled = $employee->user_id ? self::revokeAccess($companyId, (int) $employee->user_id) : false;
            AuditLogger::record('hra_exit_case', (int) $case->id, $companyId, (int) $employee->id, [
                'exit_status' => ['open', 'closed'], 'employee_status' => [$statusBefore, $final],
                'login_disabled' => [null, $loginDisabled ? 'yes (sessions and tokens revoked)' : 'no (no sign-in account)'],
                'settlement_waived' => [null, $posted ? null : 'yes'], 'clearance_tasks_overridden' => [null, $open->isNotEmpty() ? (string) $open->count() : null],
            ]);
            ExitEventLogger::log($case, 'closed', $actor, $input['note'] ?? null, [
                'final_status' => $final, 'settlement' => $settlement?->status, 'waived' => $waived !== '', 'tasks_overridden' => $open->count(),
            ]);

            return $case->fresh();
        });
    }

    /**
     * Turns sign-in off for the account of a leaver AND ends what is already signed in: the security version moves (web sessions and API
     * tokens are checked against it), the user's session rows and Sanctum tokens are deleted. A company owner account is never touched.
     */
    public static function revokeAccess(int $companyId, int $userId): bool
    {
        $user = User::where('id', $userId)->where('created_by', $companyId)->where('type', '!=', 'company')->first();
        if (!$user) {
            return false;
        }
        $user->forceFill(['is_enable_login' => 0])->save();
        app(AuthSessionService::class)->revokeAllDevices($user, 'EXIT_CLOSED');

        return true;
    }

    /** A passport kept by the company, a PRO, an embassy or a sponsor goes back to the employee (an `out` movement). */
    private function closePassportCustody(int $companyId, User $actor, Employee $employee): void
    {
        $current = HrPassportMovement::currentFor($employee->id, $companyId);
        if (!$current || !in_array($current->holder, self::PASSPORT_AWAY, true)) {
            return;
        }
        $typeId = HrDocumentType::forCompany($companyId)->where('code', 'passport')->value('id');
        $documentId = $typeId ? HrDocument::forCompany($companyId)->current()->where('employee_id', $employee->id)->where('document_type_id', $typeId)->value('id') : null;
        HrPassportMovement::createForCompany($companyId, [
            'employee_id' => $employee->id, 'document_id' => $documentId ?: $current->document_id, 'action' => 'out', 'holder' => 'employee',
            'moved_at' => now(), 'handled_by' => $actor->id, 'reason' => 'Exit closed', 'notes' => 'Returned to the employee when the exit case was closed.',
        ], $actor->id);
    }

    // ------------------------------------------------------------ helpers

    private function lock(int $companyId, int $id): HrExitCase
    {
        return HrExitCase::forCompany($companyId)->lockForUpdate()->findOrFail($id);
    }

    private function assertOpen(HrExitCase $case): void
    {
        if (!$case->isOpen()) {
            throw ValidationException::withMessages(['status' => __('This exit case is closed.')]);
        }
    }

    private function liveForm(int $companyId, ?int $formId): ?HrFormRequest
    {
        return $formId ? HrFormRequest::forCompany($companyId)->whereIn('status', self::LIVE_FORM)->find($formId) : null;
    }
}
