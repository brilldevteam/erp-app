<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Http\Requests\SettlementLineRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Exit\ExitEventLogger;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;
use Workdo\HrAdvanced\Services\Settlement\SettlementPdfService;
use Workdo\HrAdvanced\Services\Settlement\SettlementService;

/**
 * Final settlement of an exit case. {settlement} is hra_settlements.id, {case} hra_exit_cases.id. Status: draft | calculated | in_approval | approved |
 * posted | void. Lines can be changed only in draft / calculated; after submit everything is locked (return = unlocked again, reject = void).
 * Totals are always recomputed on the server from the lines; nothing money-related is taken from the browser except a manual line's label and amount.
 * Validation failures are normal Laravel errors (422 JSON / redirect back with errors), never 500. Another company's id, or an employee outside the
 * user's establishments, is 404. A user without the permission is sent back with the flash `error` "Permission denied".
 *
 * Permissions: view-hra-settlements (show, print, pdf), manage-hra-settlements (calculate, lines, submit, post), override-hra-settlement-eos (EOS amount),
 * approve-hra-settlements (act). Without view-hra-sensitive-data every money figure is null and `masked` is true (screen, print and PDF).
 *
 * SettlementView: {id, number 'FS-2026-0012', exit_case_id, employee_id, status, as_of_date, masked: bool, years_of_service|null, unpaid_days|null,
 *   leave_balance_days|null, basic_salary|null, salary_amount|null, leave_amount|null, eos_amount|null, eos_override_amount|null, eos_override_reason|null,
 *   eos_is_overridden: bool, ticket_amount|null, additions_total|null, loan_balance|null, charges_total|null, deductions_total|null, net_amount|null,
 *   employee_owes: bool (net below zero), calculated_at|null, submitted_at|null, approved_at|null, posted_at|null, has_pdf: bool, approval_request_id|null,
 *   lines: Array<{id, kind: salary|leave|eos|ticket|addition|loan|charge|deduction, label, direction: payment|deduction, amount|null,
 *     post_to_payroll: bool (false = information only, the salary line), is_manual: bool, notes|null}>,
 *   unpriced_items: Array<{label, status: damaged|missing}> (clearance items with no value: HR types a charge),
 *   notes: {leave_clamped: bool (negative leave balance counted as 0), eos_eligible: bool|null, eos_days_per_year: number|null}}
 *   net = leave + eos + ticket + additions - loan - charges - deductions. Salary is information: payroll pays it.
 *
 * calculate POST hra.settlements.calculate ({case}) needs manage-hra-settlements. Creates or rebuilds the draft settlement (manual lines and the EOS
 *   override are kept). The case must be in status clearance or settlement. Redirects to hra.settlements.show.
 * show GET hra.settlements.show ({settlement}) -> 'HrAdvanced/Settlements/Show' (the SETTLEMENT SUMMARY page)  needs view-hra-settlements
 *   props: settlement: SettlementView,
 *          case: {id, status, exit_type, last_working_day, url (hra.exits.show)},
 *          employee: {id, employee_no, name, job_title|null, department|null, joining_date|null},
 *          approval: ApprovalEngine timeline ({request, rounds, actions}) | null,
 *          viewer: {can_manage: bool (draft/calculated + manage-hra-settlements), can_override_eos: bool, can_override_close: bool (may submit before the clearance form is approved, with a reason), can_submit: bool, can_post: bool (approved, not posted),
 *            can_approve: bool, actionable_steps: Array<{id, name_en, name_ar, kind}>, can_print: bool, can_download: bool},
 *          options: {manual_kinds: ['ticket','addition','charge','deduction']},
 *          urls: {print, pdf}
 * addLine POST hra.settlements.lines.store ({settlement}) body: kind (ticket|addition|charge|deduction), label, amount (> 0), notes?
 * updateLine PUT hra.settlements.lines.update ({settlement}/{line}) body: label, amount, notes?   (manual lines only)
 * removeLine DELETE hra.settlements.lines.destroy ({settlement}/{line})   (manual lines only)
 * overrideEos POST hra.settlements.eos-override ({settlement}) needs override-hra-settlement-eos. Body: amount (number >= 0; empty clears the override),
 *   reason (required when an amount is given). The calculated amount stays in the snapshot.
 * submit POST hra.settlements.submit ({settlement}) needs manage-hra-settlements. Starts the approval chain `final_settlement` (HR manager -> accounts -> GM
 *   by default; approvers are company data). Locks the settlement. The exit clearance form must be approved first (case status settlement);
 *   a user with override-hra-exit-close may submit earlier with `override_reason` (stored on the case events). A loan line that no longer matches
 *   the loan (written off, paid, balance changed) is refused with errors.loan: recalculate first.
 * act POST hra.settlements.act ({settlement}) needs approve-hra-settlements. Body: request_step_id, action (approve|reject|return), comment (required for
 *   reject and return). No signature. JSON clients get {ok: true, status, settlement_status}; the final approval posts the settlement at once.
 *   The approval inbox uses this URL as `act_url` for subject type `settlement`.
 * post POST hra.settlements.post ({settlement}) needs manage-hra-settlements. Fallback for an approved settlement that was not posted; idempotent.
 * print GET hra.settlements.print ({settlement}) -> 'HrAdvanced/Settlements/Print'   props: print: PrintData, pdf_url
 *   PrintData: {number, status, mask, company: {name_en, name_ar, logo (data URI)|null}, employee: {name, employee_no, job_title, department, nationality,
 *   joining_date, qid_number}, case: {exit_type, last_working_day, reason, residence_outcome}, settlement: SettlementView, kind_labels: {kind: [en, ar]},
 *   decisions: Array<{step_en, step_ar, status, by, at, comment}>, qr_svg (data URI)|null, generated_at}. Print on A4.
 * pdf GET hra.settlements.pdf ({settlement}) -> application/pdf attachment. Posted + view-hra-sensitive-data: the archived copy; everyone else a masked copy
 *   made now (throttled).
 */
class SettlementController extends HrAdvancedController
{
    public function __construct(
        private SettlementService $settlements,
        private SettlementPdfService $pdf,
        private ApprovalEngine $engine,
        private FormLookupService $lookups,
    ) {
    }

    // ------------------------------------------------------------ calculate / show

    public function calculate(int $case)
    {
        $this->mustManage();
        $model = HrExitCase::forCompany($this->cid())->whereIn('employee_id', $this->employeesQuery()->select('employees.id'))->findOrFail($case);
        $settlement = $this->settlements->calculate($model, Auth::user());

        return redirect()->route('hra.settlements.show', $settlement->id)->with('success', __('The settlement has been calculated.'));
    }

    public function show(int $settlement)
    {
        $this->mustView();
        $model = $this->settlementOrFail($settlement);
        $cid = $this->cid();
        $case = HrExitCase::forCompany($cid)->findOrFail($model->exit_case_id);
        $employee = Employee::with('user:id,name')->where('created_by', $cid)->findOrFail($model->employee_id);
        $lookup = $this->lookups->forEmployee($cid, $employee);
        $approval = $model->approval_request_id ? HrApprovalRequest::forCompany($cid)->find($model->approval_request_id) : null;
        $steps = $approval ? $this->engine->actionableStepsFor(Auth::user(), $approval)->map(fn (HrApprovalRequestStep $s) => [
            'id' => $s->id, 'name_en' => $s->name_en, 'name_ar' => $s->name_ar, 'kind' => $s->kind,
        ])->values()->all() : [];
        $canApprove = $this->can('approve-hra-settlements') && $steps !== [];
        $manage = $this->can('manage-hra-settlements');

        return Inertia::render('HrAdvanced/Settlements/Show', [
            'settlement' => $this->settlements->present($model, !$this->canSeeSensitive()),
            'case' => ['id' => $case->id, 'status' => $case->status, 'exit_type' => $case->exit_type, 'last_working_day' => $case->last_working_day?->toDateString(), 'url' => route('hra.exits.show', $case->id)],
            'employee' => ['id' => $employee->id, 'employee_no' => $employee->employee_id, 'name' => $employee->user?->name, 'job_title' => $lookup['job_title'], 'department' => $lookup['department'], 'joining_date' => $lookup['joining_date']],
            'approval' => $approval ? $this->engine->timeline($approval) : null,
            'viewer' => [
                'can_manage' => $manage && $model->isEditable(),
                'can_override_eos' => $this->can('override-hra-settlement-eos') && $model->isEditable(),
                'can_override_close' => $this->can('override-hra-exit-close'),
                'can_submit' => $manage && $model->isEditable() && $model->calculated_at !== null,
                'can_post' => $manage && $model->status === 'approved',
                'can_approve' => $canApprove, 'actionable_steps' => $canApprove ? $steps : [],
                'can_print' => true, 'can_download' => true,
            ],
            'options' => ['manual_kinds' => \Workdo\HrAdvanced\Models\HrSettlementLine::MANUAL_KINDS],
            'urls' => ['print' => route('hra.settlements.print', $model->id), 'pdf' => route('hra.settlements.pdf', $model->id)],
        ]);
    }

    // ------------------------------------------------------------ lines / override / submit

    public function addLine(SettlementLineRequest $request, int $settlement)
    {
        $this->mustManage();
        $this->settlements->addLine($this->cid(), Auth::user(), $this->settlementOrFail($settlement), $request->validated());

        return back()->with('success', __('The line has been added.'));
    }

    public function updateLine(SettlementLineRequest $request, int $settlement, int $line)
    {
        $this->mustManage();
        $this->settlements->updateLine($this->cid(), Auth::user(), $this->settlementOrFail($settlement), $line, $request->safe()->only(['label', 'amount', 'notes']));

        return back()->with('success', __('The line has been saved.'));
    }

    public function removeLine(int $settlement, int $line)
    {
        $this->mustManage();
        $this->settlements->removeLine($this->cid(), Auth::user(), $this->settlementOrFail($settlement), $line);

        return back()->with('success', __('The line has been removed.'));
    }

    public function overrideEos(Request $request, int $settlement)
    {
        abort_unless($this->can('override-hra-settlement-eos'), 403);
        $data = $request->validate(['amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'], 'reason' => ['nullable', 'string', 'max:2000']]);
        $amount = isset($data['amount']) && $data['amount'] !== '' ? (float) $data['amount'] : null;
        $this->settlements->overrideEos($this->cid(), Auth::user(), $this->settlementOrFail($settlement), $amount, $data['reason'] ?? null);

        return back()->with('success', __('The end-of-service amount has been saved.'));
    }

    public function submit(Request $request, int $settlement)
    {
        $this->mustManage();
        $data = $request->validate(['override_reason' => ['nullable', 'string', 'max:2000']]);
        $this->settlements->submit($this->cid(), Auth::user(), $this->settlementOrFail($settlement), $data['override_reason'] ?? null);

        return back()->with('success', __('The settlement has been submitted for approval.'));
    }

    public function act(Request $request, int $settlement)
    {
        abort_unless($this->can('approve-hra-settlements'), 403);
        $data = $request->validate(['request_step_id' => ['required', 'integer'], 'action' => ['required', 'in:approve,reject,return'], 'comment' => ['nullable', 'string', 'max:2000']]);
        $model = $this->settlementOrFail($settlement);
        $cid = $this->cid();
        // The step must belong to THIS settlement's approval (an id of another request is refused).
        $belongs = $model->approval_request_id && HrApprovalRequestStep::forCompany($cid)->where('approval_request_id', $model->approval_request_id)->whereKey($data['request_step_id'])->exists();
        abort_unless($belongs, 404);
        $this->engine->act($cid, Auth::user(), (int) $data['request_step_id'], $data['action'], $data['comment'] ?? null);
        $fresh = $model->fresh();
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $data['action'], 'settlement_status' => $fresh->status]);
        }
        $message = ['approve' => __('Approved.'), 'reject' => __('The settlement has been rejected.'), 'return' => __('The settlement has been returned for changes.')][$data['action']];

        return back()->with('success', $message);
    }

    public function post(int $settlement)
    {
        $this->mustManage();
        $model = $this->settlementOrFail($settlement);
        $this->settlements->post($model, Auth::user());

        return back()->with('success', __('The settlement has been posted.'));
    }

    // ------------------------------------------------------------ print / pdf

    public function print(int $settlement)
    {
        $this->mustView();
        $model = $this->settlementOrFail($settlement);
        $this->logCase($model, 'settlement_printed');

        return Inertia::render('HrAdvanced/Settlements/Print', [
            'print' => $this->pdf->viewData($model, !$this->canSeeSensitive(), true),
            'pdf_url' => route('hra.settlements.pdf', $model->id),
        ]);
    }

    public function pdf(int $settlement)
    {
        $this->mustView();
        $model = $this->settlementOrFail($settlement);
        $mask = !$this->canSeeSensitive();
        $this->logCase($model, 'settlement_downloaded');
        $bytes = $model->status === 'posted' ? $this->pdf->forViewer($model, $mask) : $this->pdf->render($model, $mask);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . SettlementService::numberOf($model) . ($mask ? '-masked' : '') . '.pdf"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    // ------------------------------------------------------------ helpers

    private function mustView(): void
    {
        abort_unless($this->can('view-hra-settlements'), 403);
    }

    private function mustManage(): void
    {
        abort_unless($this->can('manage-hra-settlements'), 403);
    }

    private function settlementOrFail(int $id): HrSettlement
    {
        return HrSettlement::forCompany($this->cid())->whereIn('employee_id', $this->employeesQuery()->select('employees.id'))->findOrFail($id);
    }

    private function logCase(HrSettlement $settlement, string $action): void
    {
        $case = HrExitCase::forCompany($this->cid())->find($settlement->exit_case_id);
        if ($case) {
            ExitEventLogger::log($case, $action, Auth::user(), null, ['settlement_id' => $settlement->id]);
        }
    }
}
