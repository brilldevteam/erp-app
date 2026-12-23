<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Services\Approval\ApprovalSubjectHandler;

/**
 * Approval subject handler for subject type "form_request" (registered in the service provider).
 * Called by the approval engine INSIDE its transaction: an exception here rolls the whole approval action back.
 */
class FormApprovalHandler implements ApprovalSubjectHandler
{
    public function __construct(
        private FormPostingService $posting,
        private SignatureService $signatures,
        private FormLookupService $lookups,
        private FormPdfService $pdf,
    ) {
    }

    public function onStepApproved(HrApprovalRequest $r, HrApprovalRequestStep $step, User $actor, array $payload): void
    {
        $form = $this->form($r);
        $template = $this->template($form);
        if ($form->status === 'submitted') {
            $form->forceFill(['status' => 'in_approval'])->save();
        }
        $this->posting->onStepApproved((int) $r->created_by, $form, $template->code, $step, $actor);
    }

    public function onApproved(HrApprovalRequest $r, User $actor, array $payload): void
    {
        $companyId = (int) $r->created_by;
        $form = $this->form($r);
        $template = $this->template($form);
        $additions = $this->posting->onApproved($companyId, $form, $template->code, $actor, $payload);

        $data = array_merge($form->data ?? [], $additions);
        $snapshot = $form->lookup_snapshot ?? [];
        $detail = $form->leave_application_id ? $this->posting->linkedLeave($companyId, $form->employee_id, (int) $form->leave_application_id) : null;
        $snapshot['final'] = $this->lookups->forEmployee($companyId, (int) $form->employee_id, ['leave' => $detail, 'actual_return_date' => $data['request']['actual_return_date'] ?? null]);
        $form->forceFill(['status' => 'approved', 'data' => $data, 'lookup_snapshot' => $snapshot, 'final_at' => now()])->save();

        // Archive the finished form (private disk) = the employee's filed copy. A PDF problem must not undo the approval:
        // the form stays approved and the PDF endpoint renders it on demand.
        try {
            $this->pdf->archive($form->fresh());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function onRejected(HrApprovalRequest $r, User $actor, string $comment): void
    {
        $form = $this->form($r);
        $form->forceFill(['status' => 'rejected', 'final_at' => now()])->save();
        $this->posting->onRejected((int) $r->created_by, $form, $this->template($form)->code, $actor, $comment);
    }

    public function onReturned(HrApprovalRequest $r, User $actor, string $comment): void
    {
        $form = $this->form($r);
        $form->forceFill(['status' => 'returned'])->save();
        // Every signature of the round is voided so the requester can edit and sign again.
        $this->signatures->voidAll($form);
        $this->posting->onWithdrawn((int) $r->created_by, $form, $this->template($form)->code, $actor, 'Returned for changes');
    }

    public function onCancelled(HrApprovalRequest $r, User $actor, string $reason): void
    {
        $form = $this->form($r);
        $form->forceFill(['status' => 'cancelled', 'cancelled_reason' => mb_substr($reason, 0, 2000), 'final_at' => now()])->save();
        $this->posting->onWithdrawn((int) $r->created_by, $form, $this->template($form)->code, $actor, 'Form cancelled: ' . $reason);
        FormEventLogger::log((int) $r->created_by, $form, 'cancel', $actor, ['reason' => $reason]);
    }

    public function summary(HrApprovalRequest $r): array
    {
        $form = HrFormRequest::forCompany((int) $r->created_by)->find($r->subject_id);
        if (!$form) {
            return ['title_en' => 'HR form', 'title_ar' => 'نموذج موارد بشرية', 'number' => null, 'employee_name' => null, 'employee_no' => null, 'url' => null, 'act_url' => null, 'requires_signature' => true];
        }
        $template = HrFormTemplate::forCompany((int) $r->created_by)->find($form->template_id);
        $employee = \Workdo\Hrm\Models\Employee::with('user:id,name')->find($form->employee_id);
        $version = \Workdo\HrAdvanced\Models\HrFormTemplateVersion::forCompany((int) $r->created_by)->find($form->template_version_id);
        $needs = $version ? FormSchema::sectionsNeedingInput($version->schema) : [];

        return [
            'title_en' => $template?->name_en ?? 'HR form', 'title_ar' => $template?->name_ar ?? $template?->name_en ?? 'نموذج',
            'number' => $form->number, 'employee_name' => $employee?->user?->name, 'employee_no' => $employee?->employee_id,
            'url' => route('hra.forms.show', $form->id),
            // POST here with request_step_id, action=approve, use_stored_signature=1 for a one-tap approval.
            'act_url' => route('hra.forms.act', $form->id),
            'requires_signature' => true,
            // Sections with required inputs: a step on one of them cannot be approved with one tap (open the form).
            'input_required_sections' => $needs,
        ];
    }

    private function form(HrApprovalRequest $r): HrFormRequest
    {
        return HrFormRequest::forCompany((int) $r->created_by)->lockForUpdate()->findOrFail((int) $r->subject_id);
    }

    private function template(HrFormRequest $form): HrFormTemplate
    {
        return HrFormTemplate::forCompany((int) $form->created_by)->findOrFail($form->template_id);
    }
}
