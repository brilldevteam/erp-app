<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrFormAttachment;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeaveReturnItem;
use Workdo\HrAdvanced\Services\Exit\ExitCaseService;
use Workdo\HrAdvanced\Services\Leave\LeaveApprovalService;
use Workdo\HrAdvanced\Services\Leave\LeaveRequestService;
use Workdo\HrAdvanced\Services\Leave\RejoinService;
use Workdo\HrAdvanced\Services\Money\LoanService;

/**
 * What each form does to the rest of HR Advanced. Everything runs inside the caller's database transaction
 * (the submit, or the approval engine's action), and leave is always changed through the Release 2 services,
 * never by writing leave tables directly.
 *
 *  joining               final: profile status Working, employees.date_of_joining = the HR officer's joining date
 *  annual/emergency/short/special leave
 *                        submit: the leave is created (pending) with LeaveRequestService; HR section steps save the HR figures
 *                        (eligible / paid / unpaid) on the leave; final: LeaveApprovalService::approve (ledger, payroll items, status);
 *                        reject: leave rejected; return or cancel: leave cancelled
 *  handover              final: the linked leave's handover is confirmed
 *  rejoin_annual / rejoin_short
 *                        final: the leave's return checklist is filled from the form, then RejoinService::record
 *                        (delay days -> payroll item or annual balance, profile status Working)
 *  loan                  submit: LoanPolicyService limits become field errors; final: LoanService::createFromForm creates the loan record, its
 *                        schedule and the payroll deductions from the approved amount (general manager's, else the HR manager's), and keeps
 *                        the amount and the loan id on the form's result
 *  contract_cancellation final: profile status Under cancellation; the linked exit case (Release 4) moves on (submit: in approval, final: clearance)
 *  exit_clearance        each signed section completes the department task of the exit case; final: the exit case moves to settlement (calculated)
 */
class FormPostingService
{
    /** template code => posting behaviour */
    public const BEHAVIOR = [
        'joining' => 'joining', 'annual_leave' => 'leave', 'emergency_leave' => 'leave', 'short_leave' => 'leave', 'special_leave' => 'leave',
        'handover' => 'handover', 'rejoin_annual' => 'rejoin', 'rejoin_short' => 'rejoin', 'loan' => 'loan',
        'contract_cancellation' => 'cancellation', 'exit_clearance' => 'clearance',
    ];

    /** Checklist item keys the posting rules read: the designer cannot remove them. template code => section => keys */
    public const PROTECTED_ITEMS = [
        'rejoin_annual' => ['dept_head' => ['equipment', 'keys'], 'it_vehicle' => ['laptop', 'sim'], 'hr_officer' => ['passport', 'vehicle', 'accommodation_keys']],
        'rejoin_short' => ['dept_head' => ['equipment', 'keys'], 'it_vehicle' => ['laptop', 'sim'], 'hr_officer' => ['passport', 'vehicle', 'accommodation_keys']],
    ];

    /** Form checklist item (section.item) => Release 2 return checklist item. */
    private const REJOIN_MAP = [
        'dept_head.equipment' => 'equipment', 'dept_head.keys' => 'keys', 'it_vehicle.laptop' => 'laptop', 'it_vehicle.sim' => 'sim',
        'hr_officer.passport' => 'passport', 'hr_officer.vehicle' => 'vehicle', 'hr_officer.accommodation_keys' => 'accommodation_keys',
    ];

    /** Request fields handed to LeaveRequestService (same names on purpose). */
    private const LEAVE_FIELDS = [
        'kind', 'start_date', 'end_date', 'is_half_day', 'half_day_type', 'reason', 'handover_to_employee_id', 'last_working_day', 'destination_country',
        'destination_airport_id', 'address_abroad', 'phone_abroad', 'address_local', 'phone_local', 'ticket_option', 'ticket_allowance_amount',
        'conditions_accepted', 'undertime_hours', 'with_permission',
    ];

    public function __construct(
        private LeaveRequestService $leaveRequests,
        private LeaveApprovalService $leaveApprovals,
        private RejoinService $rejoin,
        private FormLookupService $lookups,
    ) {
    }

    public function behavior(string $templateCode): ?string
    {
        return self::BEHAVIOR[$templateCode] ?? null;
    }

    public function createsLeave(string $templateCode): bool
    {
        return $this->behavior($templateCode) === 'leave';
    }

    /** True when the form needs an existing leave picked in its request section. */
    public function linksLeave(string $templateCode): bool
    {
        return in_array($this->behavior($templateCode), ['handover', 'rejoin'], true);
    }

    // ------------------------------------------------------------ submit

    /**
     * Checks that cannot be done field by field (the linked leave, dates against the leave).
     * @return array<string,string> errors keyed by request field
     */
    public function checkRequest(int $companyId, HrFormRequest $form, string $templateCode, array $request, array $schemaRequestSection): array
    {
        $errors = [];
        $behavior = $this->behavior($templateCode);
        if ($behavior === 'handover' || $behavior === 'rejoin') {
            $detail = $this->linkedLeave($companyId, $form->employee_id, (int) ($request['leave_application_id'] ?? 0));
            $field = collect($schemaRequestSection['fields'] ?? [])->firstWhere('key', 'leave_application_id');
            $kinds = $field['leave_kinds'] ?? [];
            if (!$detail) {
                $errors['leave_application_id'] = __('Choose one of this employee\'s leaves.');
            } elseif ($kinds && !in_array($detail->kind, $kinds, true)) {
                $errors['leave_application_id'] = __('This form is not used for this type of leave.');
            } elseif ($behavior === 'rejoin' && ($detail->state !== 'approved' || $detail->returned_at !== null)) {
                $errors['leave_application_id'] = __('Only an approved leave that has not been closed can be re-joined.');
            } elseif ($behavior === 'handover' && !in_array($detail->state, ['requested', 'approved'], true)) {
                $errors['leave_application_id'] = __('This leave is no longer open.');
            } elseif ($this->leaveUsedByOtherForm($companyId, $form, $detail->leave_application_id)) {
                $errors['leave_application_id'] = __('Another form of this type is already open for this leave.');
            }
            if ($detail && $behavior === 'rejoin' && !empty($request['actual_return_date']) && !isset($errors['actual_return_date'])) {
                $back = (string) $request['actual_return_date'];
                if ($back < $detail->application->start_date->format('Y-m-d')) {
                    $errors['actual_return_date'] = __('The return date cannot be before the leave started.');
                } elseif ($back > now()->toDateString()) {
                    $errors['actual_return_date'] = __('The return date cannot be in the future.');
                }
            }
            if ($behavior === 'handover' && !empty($request['handed_over_to_employee_id'])) {
                $other = Employee::where('created_by', $companyId)->where('id', (int) $request['handed_over_to_employee_id'])->first();
                if (!$other || (int) $other->id === (int) $form->employee_id) {
                    $errors['handed_over_to_employee_id'] = __('Choose another employee of this company to hand over to.');
                }
            }
        }
        if ($behavior === 'loan') {
            $errors += app(LoanService::class)->requestErrors($companyId, (int) $form->employee_id, $request);
        }

        return $errors;
    }

    public function linkedLeave(int $companyId, int $employeeId, int $applicationId): ?HrLeaveDetail
    {
        if ($applicationId <= 0) {
            return null;
        }

        return HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $applicationId)->where('employee_id', $employeeId)->with('application')->first();
    }

    private function leaveUsedByOtherForm(int $companyId, HrFormRequest $form, int $applicationId): bool
    {
        return HrFormRequest::forCompany($companyId)->where('template_id', $form->template_id)->where('leave_application_id', $applicationId)
            ->where('id', '!=', $form->id)->whereIn('status', ['draft', 'submitted', 'in_approval', 'returned', 'approved'])->exists();
    }

    /**
     * Leave forms: creates the pending leave from the request section. Leave rule failures come back as field errors on the request.
     * Handover / rejoin forms: links the chosen leave. Returns the leave detail, or null for other forms.
     */
    public function onSubmit(int $companyId, HrFormRequest $form, User $actor, string $templateCode, array $request): ?HrLeaveDetail
    {
        $behavior = $this->behavior($templateCode);
        if ($behavior === 'handover' || $behavior === 'rejoin') {
            $detail = $this->linkedLeave($companyId, $form->employee_id, (int) $request['leave_application_id']);
            $form->leave_application_id = $detail?->leave_application_id;

            return $detail;
        }
        if ($behavior === 'cancellation' && $this->exitHooks()) {
            app(ExitCaseService::class)->onCancellationSubmitted($companyId, $form);
        }
        if ($behavior !== 'leave') {
            return null;
        }
        $data = ['employee_id' => $form->employee_id];
        foreach (self::LEAVE_FIELDS as $key) {
            if (array_key_exists($key, $request) && $request[$key] !== null && $request[$key] !== '') {
                $data[$key] = $request[$key];
            }
        }
        foreach (['is_half_day', 'conditions_accepted'] as $flag) {
            $data[$flag] = !empty($request[$flag]);
        }
        if (isset($data['with_permission'])) {
            $data['with_permission'] = (string) $data['with_permission'] === '1';
        }
        try {
            $result = $this->leaveRequests->create($companyId, $actor, $data, $this->certificateFor($form));
        } catch (ValidationException $e) {
            $mapped = [];
            foreach ($e->errors() as $field => $messages) {
                $key = $field === 'medical_certificate' ? 'attachments' : (in_array($field, self::LEAVE_FIELDS, true) ? 'data.request.' . $field : $field);
                $mapped[$key] = $messages;
            }
            throw ValidationException::withMessages($mapped);
        }
        $form->leave_application_id = $result['detail']->leave_application_id;

        return $result['detail'];
    }

    /** The medical certificate attached to a sick-leave form (as an upload object the leave service can store). */
    private function certificateFor(HrFormRequest $form): ?UploadedFile
    {
        $attachment = HrFormAttachment::forCompany((int) $form->created_by)->where('form_request_id', $form->id)->where('section', 'medical_certificate')->orderByDesc('id')->first();
        if (!$attachment || !Storage::disk('local')->exists($attachment->path)) {
            return null;
        }

        return app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->plainUpload($attachment->path, $attachment->original_name, $attachment->mime);
    }

    /** Values the approval chain conditions read: leave days (leave forms) and amount (loan). */
    public function approvalContext(string $templateCode, array $request, ?HrLeaveDetail $detail): array
    {
        $behavior = $this->behavior($templateCode);
        if ($behavior === 'leave' && $detail) {
            return ['days' => (float) $detail->days, 'kind' => $detail->kind];
        }
        if ($behavior === 'loan') {
            return ['amount' => (float) ($request['loan_amount'] ?? 0)];
        }

        return [];
    }

    /** Extra rules for an approver's section before it is signed. @return array<string,string> */
    public function checkSection(int $companyId, HrFormRequest $form, string $templateCode, string $section, array $values): array
    {
        $errors = [];
        if ($this->behavior($templateCode) === 'rejoin' && $section === 'hr_supervisor' && empty($values['delay_treatment'])) {
            $request = $form->data['request'] ?? [];
            $detail = $this->linkedLeave($companyId, $form->employee_id, (int) ($request['leave_application_id'] ?? 0));
            if ($detail && !empty($request['actual_return_date'])) {
                $delay = $this->rejoin->delayDays($companyId, $detail, $detail->application->end_date->format('Y-m-d'), (string) $request['actual_return_date']);
                if ($delay > 0) {
                    $errors['delay_treatment'] = __('Choose how the :n delay day(s) are treated.', ['n' => $delay]);
                }
            }
        }
        if ($this->behavior($templateCode) === 'loan' && in_array($section, ['hr_manager', 'gm'], true) && isset($values['approved_amount']) && $values['approved_amount'] !== null) {
            $asked = (float) ($form->data['request']['loan_amount'] ?? 0);
            if ($asked > 0 && (float) $values['approved_amount'] > $asked) {
                $errors['approved_amount'] = __('The approved amount cannot be more than the amount asked for.');
            }
        }

        return $errors;
    }

    // ------------------------------------------------------------ approval events

    /** One step approved: HR figures typed in an approver section go onto the leave (the leave service validates them). */
    public function onStepApproved(int $companyId, HrFormRequest $form, string $templateCode, HrApprovalRequestStep $step, User $actor): void
    {
        if ($this->behavior($templateCode) === 'clearance') {
            // A signed department section completes that department's exit task.
            $this->exitHooks() && app(ExitCaseService::class)->onClearanceStepApproved($companyId, $form, $step, $actor);

            return;
        }
        if ($this->behavior($templateCode) !== 'leave' || !$form->leave_application_id || !$step->form_section) {
            return;
        }
        $section = $form->data[$step->form_section] ?? [];
        $hr = [];
        if (isset($section['eligible_paid_days']) && $section['eligible_paid_days'] !== null) {
            $hr['hr_eligible_paid_days'] = $section['eligible_paid_days'];
        }
        foreach (['hr_paid_days', 'hr_unpaid_days', 'hr_unpaid_hours'] as $key) {
            if (isset($section[$key]) && $section[$key] !== null) {
                $hr[$key] = $section[$key];
            }
        }
        if ($hr) {
            $this->leaveApprovals->updateHr($companyId, $actor, $form->leave_application_id, $hr);
        }
    }

    /** Final approval: posts the result. Returns the data additions to store on the form (e.g. the loan result). */
    public function onApproved(int $companyId, HrFormRequest $form, string $templateCode, User $actor, array $payload): array
    {
        // Money and exit status are posted only when every signed section still matches its signature hash.
        if (in_array($this->behavior($templateCode), ['loan', 'cancellation', 'clearance'], true)) {
            $integrity = app(SignatureService::class)->integrity($form);
            if (!$integrity['ok']) {
                throw FormIntegrityException::for($integrity['broken']);
            }
        }
        $data = $form->data ?? [];
        $request = $data['request'] ?? [];
        switch ($this->behavior($templateCode)) {
            case 'joining':
                $joined = $data['hr_officer']['joining_date'] ?? null;
                $employee = Employee::where('created_by', $companyId)->where('id', $form->employee_id)->first();
                if ($employee && $joined) {
                    $employee->date_of_joining = $joined;
                    $employee->save();
                }
                $this->profile($companyId, $form->employee_id)?->update(['status' => 'working']);
                break;

            case 'leave':
                if ($form->leave_application_id) {
                    $this->leaveApprovals->approve($companyId, $actor, $form->leave_application_id, [], [
                        'comment' => $this->lastComment($data), 'override_reason' => $payload['override_reason'] ?? null,
                        'can_override' => $actor->can('override-hra-leave-expiry'), 'via_chain' => true,
                    ]);
                }
                break;

            case 'handover':
                $this->postHandover($companyId, $form, $actor, $request);
                break;

            case 'rejoin':
                $this->postRejoin($companyId, $form, $actor, $data);
                break;

            case 'loan':
                $amount = $data['gm']['approved_amount'] ?? null;
                $amount = $amount !== null && $amount !== '' ? $amount : ($data['hr_manager']['approved_amount'] ?? null);
                // The loan record, its instalments and the payroll deductions (refuses the approval when the limits are violated).
                $loan = app(LoanService::class)->createFromForm($form, $actor, $payload);

                return ['result' => ['approved_amount' => $amount, 'loan_id' => $loan->id]];

            case 'cancellation':
                $profile = $this->profile($companyId, $form->employee_id);
                if ($profile) {
                    $profile->update(['status' => 'under_cancellation']);
                } else {
                    HrEmployeeProfile::createForCompany($companyId, ['employee_id' => $form->employee_id, 'status' => 'under_cancellation'], $actor->id);
                }
                $this->exitHooks() && app(ExitCaseService::class)->onCancellationApproved($companyId, $form, $actor);
                break;

            case 'clearance':
                $this->exitHooks() && app(ExitCaseService::class)->onClearanceApproved($companyId, $form, $actor);
                break;
        }

        return [];
    }

    public function onRejected(int $companyId, HrFormRequest $form, string $templateCode, User $actor, string $comment): void
    {
        $this->exitFormClosed($companyId, $form, $templateCode, 'rejected');
        if ($this->createsLeave($templateCode) && $form->leave_application_id) {
            $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $form->leave_application_id)->first();
            if ($detail && $detail->state === 'requested') {
                $this->leaveApprovals->reject($companyId, $actor, $form->leave_application_id, $comment, ['via_chain' => true]);
            }
        }
    }

    /** Return and cancel: the leave this form created is cancelled (a resubmit creates a new one). Linked leaves are never touched. */
    public function onWithdrawn(int $companyId, HrFormRequest $form, string $templateCode, User $actor, string $reason): void
    {
        $this->exitFormClosed($companyId, $form, $templateCode, $reason);
        if ($this->createsLeave($templateCode) && $form->leave_application_id) {
            $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $form->leave_application_id)->first();
            if ($detail && in_array($detail->state, ['requested', 'approved'], true) && $detail->returned_at === null) {
                $this->leaveApprovals->cancel($companyId, $actor, $form->leave_application_id, $reason, ['via_chain' => true]);
            }
        }
    }

    // ------------------------------------------------------------ helpers

    /** Release 4 exit hooks exist (the exit tables are installed). */
    private function exitHooks(): bool
    {
        static $available = null;

        return $available ??= class_exists(ExitCaseService::class) && \Illuminate\Support\Facades\Schema::hasTable('hra_exit_cases');
    }

    /** A cancellation or clearance form was rejected, cancelled or returned: the exit case follows. $why: rejected | a withdraw reason text. */
    private function exitFormClosed(int $companyId, HrFormRequest $form, string $templateCode, string $why): void
    {
        $behavior = $this->behavior($templateCode);
        if (!$this->exitHooks() || !in_array($behavior, ['cancellation', 'clearance'], true)) {
            return;
        }
        $service = app(ExitCaseService::class);
        if ($behavior === 'cancellation') {
            $service->onCancellationClosed($companyId, $form, $why === 'rejected' ? 'rejected' : (str_starts_with($why, 'Returned') ? 'returned' : 'cancelled'));
        } else {
            $service->onClearanceWithdrawn($companyId, $form, $why === 'rejected' ? 'Rejected' : $why);
        }
    }

    private function profile(int $companyId, int $employeeId): ?HrEmployeeProfile
    {
        return HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employeeId)->first();
    }

    private function lastComment(array $data): ?string
    {
        foreach (['gm', 'hr_manager', 'hr_officer'] as $section) {
            if (!empty($data[$section]['comments'])) {
                return mb_substr((string) $data[$section]['comments'], 0, 2000);
            }
        }

        return null;
    }

    private function postHandover(int $companyId, HrFormRequest $form, User $actor, array $request): void
    {
        $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $form->leave_application_id)->lockForUpdate()->first();
        if (!$detail || !in_array($detail->state, ['requested', 'approved'], true)) {
            return; // the leave closed meanwhile: the form is still filed, nothing to confirm
        }
        if (!$detail->handover_to_employee_id && !empty($request['handed_over_to_employee_id'])) {
            $detail->forceFill(['handover_to_employee_id' => (int) $request['handed_over_to_employee_id']])->save();
            $detail->load('handoverTo');
        }
        if ($detail->handover_to_employee_id) {
            $this->leaveRequests->confirmHandover($detail, $actor, true);
        }
    }

    private function postRejoin(int $companyId, HrFormRequest $form, User $actor, array $data): void
    {
        $request = $data['request'] ?? [];
        $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $form->leave_application_id)->lockForUpdate()->firstOrFail();
        foreach ($this->rejoin->checklist($companyId, $detail) as $row) {
            $formKey = array_search($row->item, self::REJOIN_MAP, true);
            $status = 'not_applicable';
            $notes = null;
            if ($formKey !== false) {
                [$section, $item] = explode('.', $formKey);
                $entry = $data[$section]['items'][$item] ?? [];
                $status = match ($entry['status'] ?? null) {
                    'yes' => 'returned', 'na' => 'not_applicable', default => 'outstanding',
                };
                $notes = $entry['remarks'] ?? null;
            }
            $this->rejoin->updateItem($companyId, $actor, $detail, $row->item, $status, $notes);
        }
        $outstanding = HrLeaveReturnItem::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->where('status', 'outstanding')->exists();
        $input = [
            'actual_return_date' => $request['actual_return_date'] ?? null,
            'delay_treatment' => $data['hr_supervisor']['delay_treatment'] ?? null,
            'notes' => trim(($request['notes'] ?? '') . ' [' . $form->number . ']'),
        ];
        if ($outstanding) {
            $input['confirm_outstanding'] = true;
            $input['override_reason'] = 'Closed through re-joining form ' . $form->number . ' with items not received';
        }
        $this->rejoin->record($companyId, $actor, $detail->leave_application_id, $input, true);
    }
}
