<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Http\Requests\LeaveRequestStoreRequest;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeaveHandoverItem;
use Workdo\HrAdvanced\Models\HrLeaveLedger;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\Leave\LeaveApprovalService;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;
use Workdo\HrAdvanced\Services\Leave\LeaveRequestService;
use Workdo\HrAdvanced\Services\Leave\RejoinService;

/**
 * Leave requests (one ledger, 10 kinds). {leave} in every URL is the Hrm leave_applications.id; employee_id everywhere is employees.id.
 * Kinds: annual business emergency unpaid local sick undertime maternity hajj omrah.
 * State (details): requested | approved | rejected | cancelled | ended. Hrm's own status only knows pending/approved/rejected
 * (cancelled shows there as rejected).  Validation failures come back as the normal Laravel errors (field => message), never as 500.
 *
 * LeaveRow: {id (= leave id), employee_id, employee_no, name, establishment: {name_en,name_ar}|null, kind, state, hrm_status, start_date, end_date,
 *            days (exact, halves), is_half_day, destination_country|null, ticket_option, created_at}
 * Opt: {id, name_en, name_ar}
 * PolicyRow: see LeavePolicyController
 *
 * index GET hra.leave.index -> Inertia 'HrAdvanced/Leave/Index'   needs view-hra-leave
 *   props: rows: paginator<LeaveRow>, filters: {state, kind, employee_id, establishment_id, date_from, date_to, q, per_page},
 *          summary: {requested: int, on_leave_now: int, due_back_14: int, overdue: int, approved_this_year: int},
 *          options: {kinds: string[], states: string[], establishments: Opt[], employees: Array<{id, employee_no, name}>},
 *          permissions: {create, approve, manage, view_calendar, view_on_leave, view_ledger, manage_policies}
 *   sort: sort=start_date|end_date|created_at|days, direction=asc|desc (default newest first)
 * create GET hra.leave.create -> 'HrAdvanced/Leave/Create'   needs create-hra-leave
 *   props: options: {kinds: string[], employees: Array<{id, employee_no, name, gender}>, airports: Opt[],
 *            ticket_options: string[], policies: PolicyRow[] (company defaults, to explain rules), conditions_required_kinds: string[],
 *            handover_required_kinds: string[]}, defaults: {employee_id|null}, permissions: {create}
 *   The form calls preview (below) whenever employee/kind/dates change.
 * preview GET hra.leave.preview?employee_id&kind&start_date&end_date&is_half_day&undertime_hours -> JSON (needs create-hra-leave)
 *   {ok: bool, errors: {field: message}, policy: PolicyRow|null, days: number, excess_annual_days: number, available: number|null,
 *    annual_available: number|null, balance: {opening, accrued, taken, adjusted, closing}|null, warnings: string[],
 *    handover_candidates: Array<{id, employee_no, name}>}
 *   warnings codes: policy_not_set (HR has not confirmed the entitlement: show "policy values not confirmed"), excess_from_annual,
 *   expiry_overlap:qid | expiry_overlap:passport. The preview ignores fields the form has not reached (handover, conditions, ticket, attachment, reason).
 * store POST hra.leave.store (multipart) needs create-hra-leave. Body: see LeaveRequestStoreRequest (employee_id, kind, start_date, end_date?,
 *   is_half_day?, half_day_type?, reason?, handover_to_employee_id? (required for annual and business), handover_items?[{label, department?}],
 *   last_working_day?, destination_country?, destination_airport_id?, address_abroad?, phone_abroad?, address_local?, phone_local?,
 *   ticket_option? (none|company|allowance|not_required; follows the policy ticket_mode), ticket_allowance_amount?,
 *   conditions_accepted? (required true for annual), undertime_hours? (undertime), with_permission? (local), medical_certificate? file (required when the policy says so)).
 *   Redirects to hra.leave.show of the new leave with flash success.
 * show GET hra.leave.show ({leave}) -> 'HrAdvanced/Leave/Show'   needs view-hra-leave
 *   props: leave: {id, kind, state, hrm_status, start_date, end_date, days, is_half_day, half_day_type, reason (null for sick leave without
 *            view-hra-sensitive-data), reason_hidden (bool: show "Hidden"), approver_comment, approved_at|null,
 *            approved_by_name|null, last_working_day, destination_country, destination_airport: Opt|null, address_abroad, phone_abroad, address_local,
 *            phone_local, ticket_option, ticket_allowance_amount|null, conditions_accepted_at|null, has_medical_certificate, undertime_hours|null,
 *            with_permission|null, excess_annual_days, hr: {paid_days, unpaid_days, unpaid_hours, eligible_paid_days},
 *            override: {reason, by_name, at}|null, expiry_snapshot: {qid|passport: {document_id, number (masked), expiry_date}|null}, is_imported,
 *            return: {actual_return_date, delay_days, delay_treatment, returned_at, recorded_by_name, notes, override_reason}|null,
 *            cancelled: {at, by_name, reason}|null},
 *          employee: {id, employee_no, name, establishment: Opt|null}, policy: PolicyRow|null,
 *          handover: {employee: {id, employee_no, name}|null, confirmed_at|null, items: Array<{id, label, department, confirmed_at|null, notes}>},
 *          checklist: Array<{item, status, confirmed_at|null, notes}> (empty for kinds without a checklist),
 *          ledger: Array<{id, bucket, entry_type, source, days (signed), effective_date, reason}>,
 *          payroll_items: Array<{id, kind, quantity, amount|null (money items; null without view-hra-sensitive-data), period_date, status}>,
 *          balance: {opening, accrued, taken, adjusted, closing}|null (the kind's bucket, start year),
 *          warnings: string[] (policy_not_set, handover_not_confirmed, expiry_overlap:qid|passport, on_leave_overdue),
 *          expiry_conflicts: Array<{code: qid|passport, expiry_date}> (what blocks approval),
 *          permissions: {approve, reject, cancel, edit_hr, override_expiry, record_rejoin, confirm_handover, download_certificate}
 * approve POST hra.leave.approve ({leave}) needs approve-hra-leave. Body: hr_paid_days?, hr_unpaid_days?, hr_unpaid_hours?, hr_eligible_paid_days?,
 *   comment?, override_reason? (only honoured with override-hra-leave-expiry). Blocked with errors.expiry when QID/passport expires on/before the end date.
 * reject POST hra.leave.reject ({leave}) needs approve-hra-leave. Body: comment (required).
 * cancel POST hra.leave.cancel ({leave}) needs manage-hra-leave. Body: reason (required). Reverses the ledger; refused once payroll used the leave.
 * hr PUT hra.leave.hr.update ({leave}) needs edit-hra-leave. Body: hr_paid_days?, hr_unpaid_days?, hr_unpaid_hours?, hr_eligible_paid_days?
 * handover confirm POST hra.leave.handover.confirm ({leave}) (the named handover person, or edit-hra-leave)
 * handover item POST hra.leave.handover-items.confirm ({leave}/{item}) needs edit-hra-leave or the handover person. Body: notes?, confirmed? (bool, default true)
 * certificate GET hra.leave.certificate ({leave}) needs view-hra-leave + view-hra-sensitive-data (private disk, nosniff, no-store)
 */
class LeaveRequestController extends HrAdvancedController
{
    public function __construct(
        private LeaveRequestService $requests,
        private LeaveApprovalService $approvals,
        private LeaveBalanceService $balances,
        private LeavePolicyResolver $policies,
        private RejoinService $rejoin,
    ) {
    }

    public function index()
    {
        if (!$this->can('view-hra-leave')) {
            return $this->denied();
        }
        $state = in_array(request('state'), HrLeaveDetail::STATES, true) ? request('state') : '';
        $kind = in_array(request('kind'), HrLeavePolicy::KINDS, true) ? request('kind') : '';
        $employeeId = is_numeric(request('employee_id')) ? (int) request('employee_id') : null;
        $estId = is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null;
        $from = $this->dateOrNull(request('date_from'));
        $to = $this->dateOrNull(request('date_to'));
        $q = trim((string) request('q', '')) ?: null;

        $query = $this->baseQuery()
            ->when($state, fn ($w) => $w->where('d.state', $state))
            ->when($kind, fn ($w) => $w->where('d.kind', $kind))
            ->when($employeeId, fn ($w) => $w->where('d.employee_id', $employeeId))
            ->when($estId, fn ($w) => $w->where('hp.establishment_id', $estId))
            ->when($from, fn ($w) => $w->whereDate('a.end_date', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('a.start_date', '<=', $to))
            ->when($q, function ($w) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $w->where(fn ($x) => $x->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            });
        $columns = ['start_date' => 'a.start_date', 'end_date' => 'a.end_date', 'created_at' => 'd.created_at', 'days' => 'd.days'];
        [$sort, $direction] = $this->sortBy(array_keys($columns), 'created_at');
        $rows = $query->orderBy($columns[$sort], request('sort') ? $direction : 'desc')->orderByDesc('d.id')
            ->select('d.leave_application_id as id', 'd.employee_id', 'e.employee_id as employee_no', 'u.name', 'es.name_en as est_en', 'es.name_ar as est_ar',
                'd.kind', 'd.state', 'a.status as hrm_status', 'a.start_date', 'a.end_date', 'd.days', 'a.is_half_day', 'd.destination_country', 'd.ticket_option', 'd.created_at')
            ->paginate($this->paginationSize())->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($r) => [
            'id' => $r->id, 'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'name' => $r->name,
            'establishment' => $r->est_en ? ['name_en' => $r->est_en, 'name_ar' => $r->est_ar] : null,
            'kind' => $r->kind, 'state' => $r->state, 'hrm_status' => $r->hrm_status,
            'start_date' => substr((string) $r->start_date, 0, 10), 'end_date' => substr((string) $r->end_date, 0, 10),
            'days' => (float) $r->days, 'is_half_day' => (bool) $r->is_half_day, 'destination_country' => $r->destination_country,
            'ticket_option' => $r->ticket_option, 'created_at' => substr((string) $r->created_at, 0, 19),
        ]));

        $today = now()->toDateString();
        $open = fn () => $this->baseQuery()->where('d.state', 'approved')->whereNull('d.returned_at')->whereNotIn('d.kind', LeaveRequestService::NO_REJOIN);
        $summary = [
            'requested' => $this->baseQuery()->where('d.state', 'requested')->count(),
            'on_leave_now' => $open()->whereDate('a.start_date', '<=', $today)->count(),
            'due_back_14' => $open()->whereDate('a.end_date', '>=', $today)->whereDate('a.end_date', '<=', now()->addDays(14)->toDateString())->count(),
            'overdue' => $open()->whereDate('a.end_date', '<', $today)->count(),
            'approved_this_year' => $this->baseQuery()->whereIn('d.state', ['approved', 'ended'])->whereYear('a.start_date', now()->year)->count(),
        ];

        return Inertia::render('HrAdvanced/Leave/Index', [
            'rows' => $rows,
            'filters' => ['state' => $state, 'kind' => $kind, 'employee_id' => $employeeId, 'establishment_id' => $estId, 'date_from' => $from, 'date_to' => $to, 'q' => $q, 'per_page' => $this->paginationSize()],
            'summary' => $summary,
            'options' => [
                'kinds' => HrLeavePolicy::KINDS, 'states' => HrLeaveDetail::STATES, 'establishments' => $this->establishmentOptions(),
                'employees' => $this->employeeOptions(),
            ],
            'permissions' => $this->permissionFlags(),
        ]);
    }

    public function create()
    {
        if (!$this->can('create-hra-leave')) {
            return $this->denied();
        }
        $this->policies->ensureDefaults($this->cid());

        return Inertia::render('HrAdvanced/Leave/Create', [
            'options' => [
                'kinds' => HrLeavePolicy::KINDS,
                'employees' => $this->employeeOptions(true),
                'airports' => $this->masterOptions(['airport'])['airport'],
                'ticket_options' => HrLeaveDetail::TICKET_OPTIONS,
                'policies' => $this->policies->all($this->cid())->filter(fn ($p) => $p->grade_id === null && $p->establishment_id === null)
                    ->map(fn ($p) => LeavePolicyController::row($p))->values(),
                'conditions_required_kinds' => LeaveRequestService::CONDITIONS_REQUIRED,
                'handover_required_kinds' => LeaveRequestService::HANDOVER_REQUIRED,
            ],
            'defaults' => ['employee_id' => is_numeric(request('employee_id')) ? (int) request('employee_id') : null],
            'permissions' => ['create' => true],
        ]);
    }

    public function preview()
    {
        if (!$this->can('create-hra-leave')) {
            return response()->json(['message' => __('Permission denied')], 403);
        }
        $cid = $this->cid();
        $employee = $this->employee((int) request('employee_id'));
        $data = request()->only(['kind', 'start_date', 'end_date', 'is_half_day', 'undertime_hours']);
        $data['is_half_day'] = filter_var($data['is_half_day'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $out = [
            'ok' => true, 'errors' => (object) [], 'policy' => null, 'days' => 0, 'excess_annual_days' => 0, 'available' => null, 'annual_available' => null,
            'balance' => null, 'warnings' => [], 'handover_candidates' => $this->handoverCandidates($employee),
        ];
        $kind = (string) ($data['kind'] ?? '');
        if (!in_array($kind, HrLeavePolicy::KINDS, true)) {
            return response()->json($out);
        }
        $this->policies->ensureDefaults($cid);
        $policy = $this->policies->forEmployee($cid, $employee->id, $kind);
        $out['policy'] = $policy ? LeavePolicyController::row($policy) : null;
        $year = (int) (substr((string) ($data['start_date'] ?? ''), 0, 4) ?: now()->year);
        $out['balance'] = $this->balances->summary($cid, $employee->id, $kind, $year);
        if (empty($data['start_date'])) {
            return response()->json($out);
        }
        try {
            $plan = $this->requests->plan($cid, $employee, $data, null, true, true);
            $out['days'] = $plan['days'];
            $out['excess_annual_days'] = $plan['excess'];
            $out['available'] = $plan['available'];
            $out['annual_available'] = $plan['annual_available'];
            $out['warnings'] = $plan['warnings'];
        } catch (ValidationException $e) {
            $out['ok'] = false;
            $out['errors'] = collect($e->errors())->map(fn ($m) => $m[0])->all();
        }

        return response()->json($out);
    }

    public function store(LeaveRequestStoreRequest $request)
    {
        if (!$this->can('create-hra-leave')) {
            return $this->denied();
        }
        $employee = $this->employee($request->validated('employee_id'));
        $validated = $request->safe()->except('medical_certificate');
        $validated['employee_id'] = $employee->id;
        $result = $this->requests->create($this->cid(), Auth::user(), $validated, $request->file('medical_certificate'));

        return redirect()->route('hra.leave.show', $result['detail']->leave_application_id)->with('success', __('The leave request has been created.'));
    }

    public function show(int $leave)
    {
        if (!$this->can('view-hra-leave')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $detail = $this->detailOrFail($leave);
        $application = $detail->application;
        $employee = $this->employee($detail->employee_id);
        $employee->load('user:id,name');
        $profile = DB::table('hra_employee_profiles as hp')->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->where('hp.employee_id', $employee->id)->where('hp.created_by', $cid)->first(['es.id as est_id', 'es.name_en', 'es.name_ar']);
        $policy = $detail->policy_id ? HrLeavePolicy::forCompany($cid)->find($detail->policy_id) : null;
        $names = fn (?int $id) => $id ? DB::table('users')->where('id', $id)->value('name') : null;

        $conflicts = $detail->state === 'requested' && $detail->kind !== 'undertime' ? $this->approvals->expiryConflicts($cid, $detail->employee_id, $application->end_date) : [];
        $warnings = [];
        if (!$policy || $policy->entitlement_days_per_year === null) {
            $warnings[] = 'policy_not_set';
        }
        if ($detail->handover_to_employee_id && !$detail->handover_confirmed_at && in_array($detail->state, ['requested', 'approved'], true)) {
            $warnings[] = 'handover_not_confirmed';
        }
        foreach (($detail->expiry_snapshot ?? []) as $code => $info) {
            if ($info && !empty($info['expiry_date']) && $info['expiry_date'] <= $application->end_date->format('Y-m-d') && $detail->kind !== 'undertime') {
                $warnings[] = 'expiry_overlap:' . $code;
            }
        }
        if ($detail->isActive() && $application->end_date->format('Y-m-d') < now()->toDateString()) {
            $warnings[] = 'on_leave_overdue';
        }
        $handoverEmployee = $detail->handover_to_employee_id
            ? DB::table('employees as he')->leftJoin('users as hu', 'hu.id', '=', 'he.user_id')->where('he.id', $detail->handover_to_employee_id)->where('he.created_by', $cid)
                ->first(['he.id', 'he.employee_id as employee_no', 'hu.name'])
            : null;
        $isHandoverPerson = $detail->handoverTo && (int) $detail->handoverTo->user_id === (int) Auth::id();
        $airport = $detail->destination_airport_id ? DB::table('hra_masters')->where('id', $detail->destination_airport_id)->where('created_by', $cid)->first(['id', 'name_en', 'name_ar']) : null;
        $money = fn ($v) => $v !== null ? (float) $v : null;
        $reasonHidden = $detail->kind === 'sick' && !$this->canSeeSensitive() && (string) $application->reason !== '';

        return Inertia::render('HrAdvanced/Leave/Show', [
            'leave' => [
                'id' => $application->id, 'kind' => $detail->kind, 'state' => $detail->state, 'hrm_status' => $application->status,
                'start_date' => $application->start_date->format('Y-m-d'), 'end_date' => $application->end_date->format('Y-m-d'),
                'days' => (float) $detail->days, 'is_half_day' => (bool) $application->is_half_day, 'half_day_type' => $application->half_day_type,
                // A sick-leave reason is medical: only users who may see sensitive HR data get it (others see "Hidden").
                'reason' => $reasonHidden ? null : $application->reason, 'reason_hidden' => $reasonHidden,
                'approver_comment' => $application->approver_comment,
                'approved_at' => $application->approved_at?->format('Y-m-d H:i'), 'approved_by_name' => $names($application->approved_by),
                'last_working_day' => $detail->last_working_day?->format('Y-m-d'), 'destination_country' => $detail->destination_country,
                'destination_airport' => $airport ? (array) $airport : null,
                'address_abroad' => $detail->address_abroad, 'phone_abroad' => $detail->phone_abroad, 'address_local' => $detail->address_local, 'phone_local' => $detail->phone_local,
                'ticket_option' => $detail->ticket_option, 'ticket_allowance_amount' => $money($detail->ticket_allowance_amount),
                'conditions_accepted_at' => $detail->conditions_accepted_at?->format('Y-m-d H:i'),
                'has_medical_certificate' => (bool) $detail->medical_certificate_path, 'undertime_hours' => $money($detail->undertime_hours),
                'with_permission' => $detail->with_permission, 'excess_annual_days' => (float) $detail->excess_annual_days,
                'hr' => [
                    'paid_days' => $money($detail->hr_paid_days), 'unpaid_days' => $money($detail->hr_unpaid_days),
                    'unpaid_hours' => $money($detail->hr_unpaid_hours), 'eligible_paid_days' => $money($detail->hr_eligible_paid_days),
                ],
                'override' => $detail->hr_override_reason ? ['reason' => $detail->hr_override_reason, 'by_name' => $names($detail->hr_override_by), 'at' => $detail->hr_override_at?->format('Y-m-d H:i')] : null,
                'expiry_snapshot' => $detail->expiry_snapshot,
                'is_imported' => (bool) $detail->is_imported,
                'return' => $detail->returned_at ? [
                    'actual_return_date' => $detail->actual_return_date?->format('Y-m-d'), 'delay_days' => (float) $detail->delay_days, 'delay_treatment' => $detail->delay_treatment,
                    'returned_at' => $detail->returned_at->format('Y-m-d H:i'), 'recorded_by_name' => $names($detail->returned_recorded_by), 'notes' => $detail->rejoin_notes,
                    'override_reason' => $detail->rejoin_override_reason,
                ] : null,
                'cancelled' => $detail->cancelled_at ? ['at' => $detail->cancelled_at->format('Y-m-d H:i'), 'by_name' => $names($detail->cancelled_by), 'reason' => $detail->cancel_reason] : null,
            ],
            'employee' => [
                'id' => $employee->id, 'employee_no' => $employee->employee_id, 'name' => $employee->user?->name,
                'establishment' => $profile && $profile->est_id ? ['id' => $profile->est_id, 'name_en' => $profile->name_en, 'name_ar' => $profile->name_ar] : null,
            ],
            'policy' => $policy ? LeavePolicyController::row($policy) : null,
            'handover' => [
                'employee' => $handoverEmployee ? ['id' => $handoverEmployee->id, 'employee_no' => $handoverEmployee->employee_no, 'name' => $handoverEmployee->name] : null,
                'confirmed_at' => $detail->handover_confirmed_at?->format('Y-m-d H:i'),
                'items' => HrLeaveHandoverItem::forCompany($cid)->where('leave_application_id', $application->id)->orderBy('id')->get()->map(fn ($i) => [
                    'id' => $i->id, 'label' => $i->label, 'department' => $i->department, 'confirmed_at' => $i->confirmed_at?->format('Y-m-d H:i'), 'notes' => $i->notes,
                ])->values(),
            ],
            'checklist' => in_array($detail->state, ['approved', 'ended'], true) ? $this->rejoin->checklist($cid, $detail)->map(fn ($i) => [
                'item' => $i->item, 'status' => $i->status, 'confirmed_at' => $i->confirmed_at?->format('Y-m-d H:i'), 'notes' => $i->notes,
            ])->values() : [],
            'ledger' => HrLeaveLedger::forCompany($cid)->where('leave_application_id', $application->id)->orderBy('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'bucket' => $r->bucket, 'entry_type' => $r->entry_type, 'source' => $r->source, 'days' => (float) $r->days,
                'effective_date' => $r->effective_date?->format('Y-m-d'), 'reason' => $r->reason,
            ])->values(),
            'payroll_items' => HrPayrollItem::forCompany($cid)->where('leave_application_id', $application->id)->orderBy('id')->get()->map(fn ($i) => [
                'id' => $i->id, 'kind' => $i->kind, 'quantity' => (float) $i->quantity,
                'amount' => $i->amount !== null && $this->canSeeSensitive() ? (float) $i->amount : null, 'period_date' => $i->period_date?->format('Y-m-d'), 'status' => $i->status,
            ])->values(),
            'balance' => $detail->kind === 'undertime' ? null : $this->balances->summary($cid, $detail->employee_id, $detail->kind, (int) $application->start_date->format('Y')),
            'warnings' => array_values(array_unique($warnings)),
            'expiry_conflicts' => array_map(fn ($c) => ['code' => $c['code'], 'expiry_date' => $c['expiry_date']], $conflicts),
            'permissions' => [
                'approve' => $detail->state === 'requested' && $this->can('approve-hra-leave'),
                'reject' => $detail->state === 'requested' && $this->can('approve-hra-leave'),
                'cancel' => in_array($detail->state, ['requested', 'approved'], true) && $detail->returned_at === null && $this->can('manage-hra-leave'),
                'edit_hr' => in_array($detail->state, ['requested', 'approved', 'ended'], true) && $this->can('edit-hra-leave'),
                'override_expiry' => $this->can('override-hra-leave-expiry'),
                'record_rejoin' => $detail->state === 'approved' && $detail->returned_at === null && !in_array($detail->kind, LeaveRequestService::NO_REJOIN, true) && $this->can('record-hra-rejoin'),
                'confirm_handover' => (bool) $detail->handover_to_employee_id && !$detail->handover_confirmed_at && in_array($detail->state, ['requested', 'approved'], true) && ($this->can('edit-hra-leave') || $isHandoverPerson),
                'download_certificate' => (bool) $detail->medical_certificate_path && $this->canSeeSensitive(),
            ],
        ]);
    }

    public function approve(int $leave)
    {
        if (!$this->can('approve-hra-leave')) {
            return $this->denied();
        }
        $this->detailOrFail($leave);
        $data = request()->validate([
            'hr_paid_days' => ['nullable', 'numeric', 'min:0'], 'hr_unpaid_days' => ['nullable', 'numeric', 'min:0'], 'hr_unpaid_hours' => ['nullable', 'numeric', 'min:0'],
            'hr_eligible_paid_days' => ['nullable', 'numeric', 'min:0'], 'comment' => ['nullable', 'string', 'max:2000'], 'override_reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $hr = array_intersect_key($data, array_flip(['hr_paid_days', 'hr_unpaid_days', 'hr_unpaid_hours', 'hr_eligible_paid_days']));
        $this->approvals->approve($this->cid(), Auth::user(), $leave, $hr, [
            'comment' => $data['comment'] ?? null, 'override_reason' => $data['override_reason'] ?? null, 'can_override' => $this->can('override-hra-leave-expiry'),
        ]);

        return back()->with('success', __('The leave has been approved.'));
    }

    public function reject(int $leave)
    {
        if (!$this->can('approve-hra-leave')) {
            return $this->denied();
        }
        $this->detailOrFail($leave);
        $data = request()->validate(['comment' => ['required', 'string', 'max:2000']]);
        $this->approvals->reject($this->cid(), Auth::user(), $leave, $data['comment']);

        return back()->with('success', __('The leave has been rejected.'));
    }

    public function cancel(int $leave)
    {
        if (!$this->can('manage-hra-leave')) {
            return $this->denied();
        }
        $this->detailOrFail($leave);
        $data = request()->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->approvals->cancel($this->cid(), Auth::user(), $leave, $data['reason']);

        return back()->with('success', __('The leave has been cancelled.'));
    }

    public function updateHr(int $leave)
    {
        if (!$this->can('edit-hra-leave')) {
            return $this->denied();
        }
        $this->detailOrFail($leave);
        $data = request()->validate([
            'hr_paid_days' => ['nullable', 'numeric', 'min:0'], 'hr_unpaid_days' => ['nullable', 'numeric', 'min:0'], 'hr_unpaid_hours' => ['nullable', 'numeric', 'min:0'],
            'hr_eligible_paid_days' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->approvals->updateHr($this->cid(), Auth::user(), $leave, $data);

        return back()->with('success', __('The HR section has been saved.'));
    }

    public function confirmHandover(int $leave)
    {
        $detail = $this->detailOrFail($leave);
        $this->requests->confirmHandover($detail, Auth::user(), $this->can('edit-hra-leave'));

        return back()->with('success', __('The handover has been confirmed.'));
    }

    public function confirmHandoverItem(int $leave, int $item)
    {
        $detail = $this->detailOrFail($leave);
        $isHandoverPerson = $detail->handoverTo && (int) $detail->handoverTo->user_id === (int) Auth::id();
        if (!$this->can('edit-hra-leave') && !$isHandoverPerson) {
            return $this->denied();
        }
        $row = HrLeaveHandoverItem::forCompany($this->cid())->where('leave_application_id', $detail->leave_application_id)->findOrFail($item);
        $data = request()->validate(['notes' => ['nullable', 'string', 'max:1000'], 'confirmed' => ['nullable', 'boolean']]);
        $confirmed = $data['confirmed'] ?? true;
        $row->update([
            'confirmed_by_user_id' => $confirmed ? Auth::id() : null, 'confirmed_at' => $confirmed ? now() : null,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $row->notes,
        ]);

        return back()->with('success', __('Saved.'));
    }

    public function certificate(int $leave)
    {
        if (!$this->can('view-hra-leave') || !$this->canSeeSensitive()) {
            return $this->denied();
        }
        $detail = $this->detailOrFail($leave);
        abort_unless($detail->medical_certificate_path && Storage::disk('local')->exists($detail->medical_certificate_path), 404);

        return $this->scanDownload($detail->medical_certificate_path, $detail->medical_certificate_name, 'Leave #' . $leave, get_class($detail), $detail->id, $detail->employee_id ?? null);
    }

    // ------------------------------------------------------------ helpers

    /** Details row of this company whose employee the user may reach (establishment scope); 404 otherwise. */
    private function detailOrFail(int $leaveId): HrLeaveDetail
    {
        $detail = HrLeaveDetail::forCompany($this->cid())->where('leave_application_id', $leaveId)->with(['application', 'handoverTo'])->firstOrFail();
        $this->employee($detail->employee_id);
        abort_unless($detail->application && (int) $detail->application->created_by === $this->cid(), 404);

        return $detail;
    }

    /** details + application + employee + user + profile + establishment, tenant and establishment scoped. */
    private function baseQuery()
    {
        $cid = $this->cid();
        $query = DB::table('hra_leave_details as d')
            ->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
            ->join('employees as e', 'e.id', '=', 'd.employee_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->where('d.created_by', $cid)->where('a.created_by', $cid)->where('e.created_by', $cid);
        EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');

        return $query;
    }

    private function employeeOptions(bool $withGender = false): array
    {
        return $this->employeesQuery()->leftJoin('users as u', 'u.id', '=', 'employees.user_id')->whereNotNull('employees.user_id')
            ->orderBy('employees.employee_id')->limit(3000)
            ->get(['employees.id', 'employees.employee_id as employee_no', 'u.name', 'employees.gender'])
            ->map(fn ($e) => $withGender
                ? ['id' => $e->id, 'employee_no' => $e->employee_no, 'name' => $e->name, 'gender' => $e->gender]
                : ['id' => $e->id, 'employee_no' => $e->employee_no, 'name' => $e->name])->all();
    }

    private function handoverCandidates(Employee $employee): array
    {
        return $this->employeesQuery()->leftJoin('users as u', 'u.id', '=', 'employees.user_id')->whereNotNull('employees.user_id')->where('u.is_disable', 0)
            ->where('employees.id', '!=', $employee->id)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('hra_employee_profiles as hp')->whereColumn('hp.employee_id', 'employees.id')
                ->whereIn('hp.status', ['cancelled', 'transferred', 'absconded', 'under_cancellation', 'on_leave']))
            ->orderBy('employees.employee_id')->limit(500)->get(['employees.id', 'employees.employee_id as employee_no', 'u.name'])
            ->map(fn ($e) => ['id' => $e->id, 'employee_no' => $e->employee_no, 'name' => $e->name])->all();
    }

    private function permissionFlags(): array
    {
        return [
            'create' => $this->can('create-hra-leave'), 'approve' => $this->can('approve-hra-leave'), 'manage' => $this->can('manage-hra-leave'),
            'view_calendar' => $this->can('view-hra-leave-calendar'), 'view_on_leave' => $this->can('view-hra-leave'), 'view_ledger' => $this->can('view-hra-leave-ledger'),
            'manage_policies' => $this->can('manage-hra-leave-policies'),
        ];
    }

    private function dateOrNull($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
