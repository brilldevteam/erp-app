<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrApprovalStepAssignee;
use Workdo\HrAdvanced\Models\HrFormAttachment;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;

/**
 * The life of one form request: draft -> submit (employee signs, leave created, approval chain starts) -> approvers act
 * (each fills and signs their own section) -> approved / rejected / returned / cancelled.
 *
 * Every state change runs in one DB transaction with the form row locked; the approval engine's own transaction nests inside it,
 * so the section data, the signature and the engine step change together or not at all. Signature image files written during a
 * failed action are removed again.
 *
 * Validation errors use these keys: data.request.<field> (request section), data.<field> / data.items.<item> (the approver's section),
 * attachments, signature_data, comment, form (state problems).
 */
class FormRequestService
{
    public const ATTACHMENT_SECTIONS = ['medical_certificate', 'scan'];
    public const ATTACHMENT_MAX_KB = 5120;

    public function __construct(
        private FormNumberService $numbers,
        private FormLookupService $lookups,
        private FormPostingService $posting,
        private SignatureService $signatures,
        private ApprovalEngine $engine,
    ) {
    }

    // ------------------------------------------------------------ create / edit

    public function create(int $companyId, User $actor, HrFormTemplate $template, Employee $employee, array $requestInput = []): HrFormRequest
    {
        if ((int) $template->created_by !== $companyId || (int) $employee->created_by !== $companyId) {
            abort(404);
        }
        $version = $template->current_version_id ? HrFormTemplateVersion::forCompany($companyId)->where('status', 'published')->find($template->current_version_id) : null;
        if (!$template->is_active || !$version) {
            throw ValidationException::withMessages(['form' => __('This form is not available.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $template, $employee, $version, $requestInput) {
            $section = FormSchema::section($version->schema, FormSchema::REQUEST);
            [$values, $errors] = $section ? FormSchema::clean($section, $requestInput, false) : [[], []];
            $this->throwSectionErrors($errors, 'data.request.');
            $form = HrFormRequest::createForCompany($companyId, [
                'template_id' => $template->id, 'template_version_id' => $version->id,
                'number' => $this->numbers->next($companyId, $template->number_prefix),
                'employee_id' => $employee->id, 'status' => 'draft', 'data' => ['request' => $values],
                'requested_by_user_id' => $actor->id,
            ], $actor->id);
            FormEventLogger::log($companyId, $form, 'create', $actor, ['number' => $form->number]);

            return $form;
        });
    }

    /** Saves the request section of a draft or returned form (not while the employee's signature locks it). */
    public function updateRequest(int $companyId, User $actor, HrFormRequest $form, array $requestInput): HrFormRequest
    {
        return DB::transaction(function () use ($companyId, $actor, $form, $requestInput) {
            $form = $this->lock($companyId, $form->id);
            $this->assertRequestEditable($form);
            $version = $this->version($form);
            $section = FormSchema::section($version->schema, FormSchema::REQUEST) ?? throw ValidationException::withMessages(['form' => __('This form has no request section.')]);
            [$values, $errors] = FormSchema::clean($section, $requestInput, false, $form->data['request'] ?? []);
            $this->throwSectionErrors($errors, 'data.request.');
            $data = $form->data ?? [];
            $data['request'] = $values;
            $form->forceFill(['data' => $data])->save();
            FormEventLogger::log($companyId, $form, 'edit', $actor, ['section' => 'request']);

            return $form->fresh();
        });
    }

    // ------------------------------------------------------------ submit

    /**
     * Employee signs the request section and the approval starts (or restarts, for a returned form).
     * Leave forms create the pending leave here; its rule failures come back as data.request.<field> errors.
     *
     * @param array $signature signature_data? (PNG data URL) or use_stored_signature? (bool)
     * @param array|null $requestInput request section values to save first (null = submit what is saved)
     */
    public function submit(int $companyId, User $actor, HrFormRequest $form, array $signature, ?array $requestInput = null): HrFormRequest
    {
        $written = [];
        try {
            return DB::transaction(function () use ($companyId, $actor, $form, $signature, $requestInput, &$written) {
                $form = $this->lock($companyId, $form->id);
                if (!in_array($form->status, HrFormRequest::EDITABLE, true)) {
                    throw ValidationException::withMessages(['form' => __('This form has already been submitted.')]);
                }
                $template = HrFormTemplate::forCompany($companyId)->findOrFail($form->template_id);
                $version = $this->version($form);
                $section = FormSchema::section($version->schema, FormSchema::REQUEST) ?? throw ValidationException::withMessages(['form' => __('This form has no request section.')]);
                $this->assertRequestEditable($form);
                $this->signatures->assertUsable($actor, $companyId, $signature);

                [$values, $errors] = FormSchema::clean($section, $requestInput ?? [], true, $form->data['request'] ?? []);
                $errors += $this->posting->checkRequest($companyId, $form, $template->code, $values, $section);
                $this->throwSectionErrors($errors, 'data.request.');

                $data = $form->data ?? [];
                $data['request'] = $values;
                $form->data = $data;

                $detail = $this->posting->onSubmit($companyId, $form, $actor, $template->code, $values);
                $context = $this->posting->approvalContext($template->code, $values, $detail);
                $employee = Employee::where('created_by', $companyId)->findOrFail($form->employee_id);
                $leaveContext = ['leave' => $detail, 'actual_return_date' => $values['actual_return_date'] ?? null];
                $snapshot = $form->lookup_snapshot ?? [];
                $snapshot['submitted'] = $this->lookups->forEmployee($companyId, $employee, $leaveContext);

                if ($form->approval_request_id) {
                    $approval = $this->engine->resubmit($companyId, $actor, $form->approval_request_id, $context);
                } else {
                    $approval = $this->engine->start($companyId, $template->chain_code, HrFormRequest::SUBJECT, $form->id, $form->employee_id, $actor, $context);
                }
                $signed = $this->signatures->sign($form, FormSchema::REQUEST, $actor, $employee->user_id && (int) $employee->user_id === (int) $actor->id ? 'Employee' : 'Submitted on behalf of the employee', $signature, $values, (int) $approval->round);
                $written[] = $signed->image_path;

                $form->forceFill([
                    'status' => 'submitted', 'lookup_snapshot' => $snapshot, 'approval_request_id' => $approval->id,
                    'submitted_at' => now(), 'requested_by_user_id' => $form->requested_by_user_id ?: $actor->id,
                ])->save();
                FormEventLogger::log($companyId, $form, 'sign', $actor, ['section' => 'request', 'round' => $approval->round]);
                FormEventLogger::log($companyId, $form, 'submit', $actor, ['round' => $approval->round, 'leave_application_id' => $form->leave_application_id]);

                return $form->fresh();
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($written);
            throw $e;
        }
    }

    // ------------------------------------------------------------ approvers

    /**
     * An approver acts on a pending step of this form.
     * approve: the section data is validated (required fields, checklist statuses), saved, signed and locked, then the engine step is approved.
     * reject / return: a comment is required; the form moves to rejected / returned.
     *
     * @param array $input data? (the step section's values; checklist: data.items.<item> = {status, remarks, value}), comment?,
     *   signature_data? | use_stored_signature?, override_reason? (approving leave over a document expiry; needs override-hra-leave-expiry)
     */
    public function act(int $companyId, User $actor, HrFormRequest $form, int $requestStepId, string $action, array $input): HrFormRequest
    {
        if (!in_array($action, ['approve', 'reject', 'return'], true)) {
            throw ValidationException::withMessages(['action' => __('Unknown action.')]);
        }
        $written = [];
        try {
            return DB::transaction(function () use ($companyId, $actor, $form, $requestStepId, $action, $input, &$written) {
                $form = $this->lock($companyId, $form->id);
                if (!in_array($form->status, HrFormRequest::OPEN, true) || !$form->approval_request_id) {
                    throw ValidationException::withMessages(['form' => __('This form is not waiting for approval.')]);
                }
                $approval = HrApprovalRequest::forCompany($companyId)->findOrFail($form->approval_request_id);
                $step = HrApprovalRequestStep::forCompany($companyId)->where('approval_request_id', $approval->id)->where('round', $approval->round)->where('status', 'pending')->find($requestStepId);
                if (!$step) {
                    throw ValidationException::withMessages(['form' => __('This step is no longer waiting for action.')]);
                }
                if (!$this->engine->canAct($actor, $step)) {
                    throw new AuthorizationException(__('You are not an approver of this step.'));
                }
                $comment = isset($input['comment']) ? trim((string) $input['comment']) : null;
                $template = HrFormTemplate::forCompany($companyId)->findOrFail($form->template_id);
                $payload = ['form_request_id' => $form->id, 'override_reason' => isset($input['override_reason']) ? mb_substr(trim((string) $input['override_reason']), 0, 2000) : null];

                if ($action !== 'approve') {
                    if ($comment === null || $comment === '') {
                        throw ValidationException::withMessages(['comment' => __('A comment is required.')]);
                    }
                    $this->engine->act($companyId, $actor, $step->id, $action, $comment, $payload);
                    FormEventLogger::log($companyId, $form, $action, $actor, ['step' => $step->name_en, 'round' => $approval->round]);

                    return $form->fresh();
                }

                $sectionKey = $step->form_section ?: 'step_' . $step->id;
                $schemaSection = $step->form_section ? FormSchema::section($this->version($form)->schema, $step->form_section) : null;
                if ($this->signatures->isLocked($form, $sectionKey)) {
                    throw ValidationException::withMessages(['form' => __('This section is already signed and locked.')]);
                }
                $this->signatures->assertUsable($actor, $companyId, $input);

                $values = [];
                if ($schemaSection && FormSchema::isEditable($schemaSection)) {
                    [$values, $errors] = FormSchema::clean($schemaSection, (array) ($input['data'] ?? []), true, $form->data[$sectionKey] ?? []);
                    $errors += $this->posting->checkSection($companyId, $form, $template->code, $sectionKey, $values);
                    $this->throwSectionErrors($errors, 'data.');
                    $data = $form->data ?? [];
                    $data[$sectionKey] = $values;
                    $form->forceFill(['data' => $data])->save();
                }

                $signed = $this->signatures->sign(
                    $form, $sectionKey, $actor, (string) $step->name_en, $input, $values, (int) $approval->round, $step->id, $this->onBehalfOf($companyId, $step, $actor)
                );
                $written[] = $signed->image_path;
                FormEventLogger::log($companyId, $form, 'sign', $actor, ['section' => $sectionKey, 'round' => $approval->round, 'on_behalf_of' => $signed->on_behalf_of_user_id]);

                $this->engine->act($companyId, $actor, $step->id, 'approve', $comment, $payload);
                FormEventLogger::log($companyId, $form, 'approve', $actor, ['step' => $step->name_en, 'round' => $approval->round]);

                return $form->fresh();
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($written);
            if ($e instanceof FormIntegrityException) {
                // The transaction is rolled back: the evidence of the failed attempt is written now, outside it.
                try {
                    FormEventLogger::log($companyId, $form, 'integrity_failed', $actor, ['sections' => array_column($e->broken, 'section'), 'reasons' => array_column($e->broken, 'reason'), 'step_id' => $requestStepId]);
                } catch (\Throwable $logError) {
                    report($logError);
                }
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------ cancel / attachments

    /** The requester (before the final decision) or HR cancels a form. A form in approval is cancelled through the engine. */
    public function cancel(int $companyId, User $actor, HrFormRequest $form, string $reason): HrFormRequest
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required to cancel.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $form, $reason) {
            $form = $this->lock($companyId, $form->id);
            if (!in_array($form->status, ['draft', 'submitted', 'in_approval', 'returned'], true)) {
                throw ValidationException::withMessages(['form' => __('This form can no longer be cancelled.')]);
            }
            if ($form->approval_request_id) {
                // The engine calls the subject handler, which marks the form cancelled and withdraws the leave.
                $this->engine->cancel($companyId, $actor, $form->approval_request_id, $reason);
            } else {
                $form->forceFill(['status' => 'cancelled', 'cancelled_reason' => mb_substr($reason, 0, 2000), 'final_at' => now()])->save();
                FormEventLogger::log($companyId, $form, 'cancel', $actor, ['reason' => $reason]);
            }

            return $form->fresh();
        });
    }

    public function attach(int $companyId, User $actor, HrFormRequest $form, string $section, UploadedFile $file): HrFormAttachment
    {
        if (!in_array($section, self::ATTACHMENT_SECTIONS, true)) {
            throw ValidationException::withMessages(['section' => __('Choose where to attach the file.')]);
        }
        if ($form->isFinal() && $section === 'medical_certificate') {
            throw ValidationException::withMessages(['attachments' => __('This form is closed.')]);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) || !in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['file' => __('Upload a PDF, JPG or PNG file.')]);
        }
        if ($file->getSize() > self::ATTACHMENT_MAX_KB * 1024) {
            throw ValidationException::withMessages(['file' => __('The file is too large (5 MB at most).')]);
        }
        $path = app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->store($file, 'hr-advanced/' . $companyId . '/forms/' . $form->id, 'att-' . Str::random(16) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext));
        try {
            $attachment = HrFormAttachment::createForCompany($companyId, [
                'form_request_id' => $form->id, 'section' => $section, 'path' => $path,
                'original_name' => mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'file', 0, 150),
                'mime' => $mime, 'size' => (int) $file->getSize(), 'uploaded_by' => $actor->id,
            ], $actor->id);
            FormEventLogger::log($companyId, $form, 'attach', $actor, ['section' => $section, 'name' => $attachment->original_name]);

            return $attachment;
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    // ------------------------------------------------------------ read helpers used by controllers

    public function version(HrFormRequest $form): HrFormTemplateVersion
    {
        return HrFormTemplateVersion::forCompany((int) $form->created_by)->findOrFail($form->template_version_id);
    }

    /** Pending steps of the current round this user may act on, with whether their section is still open. */
    public function actionableSteps(HrFormRequest $form, User $viewer): array
    {
        if (!in_array($form->status, HrFormRequest::OPEN, true) || !$form->approval_request_id) {
            return [];
        }
        $approval = HrApprovalRequest::forCompany((int) $form->created_by)->find($form->approval_request_id);
        if (!$approval) {
            return [];
        }

        return $this->engine->actionableStepsFor($viewer, $approval)->map(function (HrApprovalRequestStep $s) use ($form) {
            $section = $s->form_section ?: 'step_' . $s->id;

            return [
                'id' => $s->id, 'name_en' => $s->name_en, 'name_ar' => $s->name_ar, 'kind' => $s->kind, 'form_section' => $s->form_section,
                'section_locked' => $this->signatures->isLocked($form, $section), 'requires_signature' => true,
            ];
        })->values()->all();
    }

    // ------------------------------------------------------------ internals

    private function lock(int $companyId, int $id): HrFormRequest
    {
        return HrFormRequest::forCompany($companyId)->lockForUpdate()->findOrFail($id);
    }

    private function assertRequestEditable(HrFormRequest $form): void
    {
        if (!in_array($form->status, HrFormRequest::EDITABLE, true)) {
            throw ValidationException::withMessages(['form' => __('This form can no longer be edited.')]);
        }
        if ($this->signatures->isLocked($form, FormSchema::REQUEST)) {
            throw ValidationException::withMessages(['form' => __('This section is already signed and locked.')]);
        }
    }

    /** The user this action is on behalf of when the actor is a delegate (not himself an assignee). */
    private function onBehalfOf(int $companyId, HrApprovalRequestStep $step, User $actor): ?int
    {
        $assignees = HrApprovalStepAssignee::forCompany($companyId)->where('request_step_id', $step->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if (in_array((int) $actor->id, $assignees, true)) {
            return null;
        }
        foreach ($this->engine->delegatorIds($actor) as $delegator) {
            if (in_array($delegator, $assignees, true)) {
                return $delegator;
            }
        }

        return null;
    }

    private function throwSectionErrors(array $errors, string $prefix): void
    {
        if ($errors) {
            $mapped = [];
            foreach ($errors as $key => $message) {
                // Errors that already carry a full key (data.request.x, attachments, ...) stay as they are.
                $mapped[Str::startsWith($key, ['data.', 'attachments']) ? $key : $prefix . $key] = $message;
            }
            throw ValidationException::withMessages($mapped);
        }
    }

    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }
    }
}
