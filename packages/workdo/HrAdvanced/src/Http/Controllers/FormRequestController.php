<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Http\Requests\FormActRequest;
use Workdo\HrAdvanced\Http\Requests\FormAttachRequest;
use Workdo\HrAdvanced\Http\Requests\FormBulkRequest;
use Workdo\HrAdvanced\Http\Requests\FormStoreRequest;
use Workdo\HrAdvanced\Http\Requests\FormUpdateRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrFormAttachment;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;
use Workdo\HrAdvanced\Models\HrSignature;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Forms\FormEventLogger;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;
use Workdo\HrAdvanced\Services\Forms\FormPdfService;
use Workdo\HrAdvanced\Services\Forms\FormPostingService;
use Workdo\HrAdvanced\Services\Forms\FormRequestService;
use Workdo\HrAdvanced\Services\Forms\FormSchema;
use Workdo\HrAdvanced\Services\Forms\SignatureService;

/**
 * HR forms: one request record per form (11 bilingual templates, see FormTemplateController). {form} is hra_form_requests.id.
 * Status: draft | submitted | in_approval | returned | approved | rejected | cancelled. Validation failures are normal Laravel errors
 * (422 JSON / redirect back with errors), never 500. Error keys: data.request.<field> (request section), data.<field> and
 * data.items.<item> (the approver's section), attachments, signature_data, comment, form (state problems).
 *
 * WHO MAY SEE A FORM: users with view-hra-forms (inside their establishment scope), the requester, the employee themself, and
 * anyone who is or was an assignee, delegate or actor on its approval. Everyone else gets 404.
 * WHO MAY CREATE: create-hra-forms (any employee in scope) or request-own-hra-forms (only the user's own employee record).
 *
 * Schema (version.schema): {sections: Section[]}. Section: {key, title_en, title_ar, type: lookup|input|checklist|approval|result,
 *   signed_by: 'employee'|<key>, fields: Field[], items?: Item[], item_statuses?: Array<{value,label_en,label_ar}>, item_value?: bool}.
 *   Field: {key, label_en, label_ar, type: text|textarea|date|number|money|select|yes_no_na|returned_status|checkbox|employee|leave,
 *   source?: lookup key (then read-only, filled from lookup, never sent back), required?: bool, options?: Array<{value,label_en,label_ar}>,
 *   options_source?: 'airport' (options come from options.airports), leave_kinds?: string[] (type leave: which leaves of the employee to offer)}.
 *   Item: {key, label_en, label_ar}.
 *   Section key `employee` = read-only lookup block. `request` = what the requester fills (signed by the employee at submit).
 *   Every other section key (superior, dept_head, it_vehicle, hr_officer, accounts, hr_supervisor, hr_manager, gm) is filled and signed by the
 *   approval step whose form_section has that key. `result` = values the system writes at the end (loan approved amount).
 * Data (form.data): {sectionKey: {fieldKey: value, items?: {itemKey: {status: string|null, remarks: string|null, value: number|null}}}}.
 *   Values: text/textarea string, date 'Y-m-d', number/money float, checkbox bool, select the option value (airport: id), employee/leave: id.
 *   `with_permission` is the select value '1' (with) or '0' (without).
 * A signed section is LOCKED: the server refuses edits (errors.form). A return voids all signatures of the round so everything unlocks.
 *
 * FormRow: {id, number, template_code, template_name_en, template_name_ar, employee_id, employee_no, employee_name, status, submitted_at|null 'Y-m-d H:i',
 *           final_at|null, has_final_pdf: bool, created_at}
 * Opt: {id, name_en, name_ar}   EmployeeOpt: {id, employee_no, name}
 *
 * index GET hra.forms.index -> 'HrAdvanced/Forms/Index'   any signed-in company user (sees only the forms they may see)
 *   props: rows: paginator<FormRow>, filters: {status, template, employee_id, q (number or employee), date_from, date_to, mine: bool, per_page},
 *          counts: {draft, open (submitted+in_approval), returned, approved, rejected, cancelled} (same visibility scope),
 *          options: {templates: Array<{code,name_en,name_ar}>, statuses: string[], employees: EmployeeOpt[] (only with view-hra-forms, else [])},
 *          permissions: {create, create_own, download, manage, manage_templates, view_all}
 *   sort: sort=created_at|number|status|submitted_at, direction=asc|desc (default newest first). With filters.employee_id set this is the
 *   employee's "filed forms" list (final forms have has_final_pdf).
 * create GET hra.forms.create -> 'HrAdvanced/Forms/Create'   needs create-hra-forms or request-own-hra-forms
 *   props: templates: Array<{code,name_en,name_ar,number_prefix,request_section: Section|null,conditions_en,conditions_ar,
 *            format: {format_no,issue_date,revision,revision_date,is_placeholder}, links_leave: bool, creates_leave: bool}>,
 *          options: {employees: EmployeeOpt[] (create-hra-forms: all in scope; own only: just the user's own record), airports: Opt[],
 *            handover_candidates: EmployeeOpt[] (all in scope with view-hra-forms or create-hra-forms; with only request-own-hra-forms: the employees of the
 *            user's own department, at most 200; [] when the user has no employee record or no department)},
 *          defaults: {template: code|null, employee_id: int|null (own employee when the user is one)},
 *          has_stored_signature: bool, permissions: {create, create_own}
 *   When the chosen employee changes call lookup (below) for the employee block and, for types handover/rejoin, the leaves to pick.
 * lookup GET hra.forms.lookup?template=code&employee_id=&leave_application_id=&actual_return_date= -> JSON (same permission as create)
 *   {lookup: {key: value|null} (masked without view-hra-sensitive-data; missing = null: show "-"),
 *    leaves: Array<{id, kind, state, start_date, end_date, days, label}> (only for forms with a leave-type field; filtered by that field's leave_kinds
 *      and the form's rules; empty otherwise)}
 * store POST hra.forms.store (JSON or form) needs create rights. Body: template (code), employee_id? (omit for own), data: {request: {field: value}},
 *   submit? (bool: also submit in the same call; a failed submit leaves NO draft), signature_data? | use_stored_signature? (needed when submit).
 *   Redirects to hra.forms.show with flash success (JSON: {id, number, status}).
 * update PUT hra.forms.update ({form}) body data.request. Draft or returned forms only, request section not yet signed. Saves without submitting.
 * submit POST hra.forms.submit ({form}) body: data.request? (saved first), signature_data (PNG data URL, 300 KB max) | use_stored_signature=1.
 *   Server checks required fields, creates the leave (leave forms: the leave service's rule errors come back as data.request.<field>), starts the
 *   approval chain, stores the employee signature. Returned forms are resubmitted the same way (new round, new leave).
 * show GET hra.forms.show ({form}) -> 'HrAdvanced/Forms/Show'   (logs a view event)
 *   props: form: {id, number, status, round, template: {code,name_en,name_ar}, employee: {id, employee_no, name}, requested_by_name|null, submitted_at|null,
 *            final_at|null, cancelled_reason|null, leave_application_id|null, leave_url|null (hra.leave.show; only with view-hra-leave), has_final_pdf},
 *          version: {id, revision, format_no, issue_date|null, revision_date|null, format_is_placeholder, conditions_en|null, conditions_ar|null,
 *            distribution: {to: Array<{en,ar}>, cc: Array<{en,ar}>}},
 *          schema: {sections: Section[]},
 *          data: object (form.data; a sick-leave request.reason is null when reason_hidden),
 *          reason_hidden: bool (show "Hidden" for the reason),
 *          lookup: {key: value|null} (masked without view-hra-sensitive-data),
 *          leave: {id, kind, state, start_date, end_date, days}|null,
 *          signatures: Array<{id, section, round, signer_name, signer_role, signed_at 'Y-m-d H:i', on_behalf_of_name|null, method: drawn|stored, image_url}> (active only),
 *          locked_sections: string[] (sections with an active signature; employee-signed sections use key 'request'),
 *          attachments: Array<{id, section, original_name, size, mime, uploaded_at, can_download}>,
 *          timeline: ApprovalEngine timeline ({request, rounds: [{round, steps: [...]}], actions: [...]}) | null (draft),
 *          viewer: {is_requester, is_employee, can_edit_request: bool (draft/returned, section unlocked, may request), can_submit: bool, can_cancel: bool,
 *            can_attach: bool (certificate for the requester while editable; scans for manage-hra-forms), can_print: true, can_download: bool,
 *            has_stored_signature: bool,
 *            actionable_steps: Array<{id, name_en, name_ar, kind: approve|checklist, form_section|null, section_locked: bool, requires_signature: true}>,
 *            editable_sections: string[] (request section if can_edit_request + the form_section of each actionable step whose section is open)},
 *          options: {employees: EmployeeOpt[] (all in scope with view-hra-forms or create-hra-forms; otherwise only the employees of the form's employee's department,
 *            at most 200, [] when that employee has no department), airports: Opt[], leaves: Array<same as lookup.leaves>} (to edit the request section)
 * act POST hra.forms.act ({form}) body: request_step_id, action (approve|reject|return), comment? (REQUIRED for reject and return),
 *   data? ({field: value, items: {item: {status, remarks, value}}} for the step's section; approve checks the required fields),
 *   signature_data (PNG data URL) | use_stored_signature=1 (approve needs one of them), override_reason? (final leave approval over a QID/passport expiry,
 *   needs override-hra-leave-expiry). ONE-TAP FROM THE INBOX: POST {request_step_id, action: 'approve', use_stored_signature: 1} - works when the user has a
 *   stored signature and the step's section has no required input (summary.input_required_sections lists the sections that need the form opened).
 *   JSON clients (Accept: application/json) get {ok: true, status, form_status}; others are redirected back with a flash. Errors as above (422);
 *   a user who may not act on the step gets 403.
 * cancel POST hra.forms.cancel ({form}) body: reason (required). The requester (before the final decision) or manage-hra-forms. Withdraws the linked leave.
 * attach POST hra.forms.attach ({form}) multipart: section (medical_certificate|scan), file (pdf/jpg/png, 5 MB). A medical certificate is needed
 *   before submitting a sick leave when the leave policy requires it. Scans need manage-hra-forms.
 * attachment GET hra.forms.attachment ({form}/{attachment}) -> file download (private disk, nosniff). Medical certificates need view-hra-sensitive-data.
 * signatureImage GET hra.forms.signatures.image ({form}/{signature}) -> the signature image (viewers of the form; private, no-store)
 * print GET hra.forms.print ({form}?blank=1) -> 'HrAdvanced/Forms/Print'   (logs print / blank_print)
 *   props: print: PrintData, blank: bool, form_id: int, pdf_url: string
 *   PrintData: {blank, template: {code,name_en,name_ar}, number|null, status|null, format: {format_no,issue_date,revision,revision_date,is_placeholder},
 *     company: {name_en,name_ar,logo (data URI)|null}, sections: Array<{key,type,title_en,title_ar,fields: Array<{key,label_en,label_ar,type,is_lookup,value_en,
 *     value_ar,hidden,checked}>, items: Array<{key,label_en,label_ar,status,status_en,status_ar,remarks,value}>, item_value, signature: {signer_name,signer_role,
 *     signed_at,on_behalf_of,method,image (data URI)}|null, is_signable}>, conditions: {en,ar}, distribution, decisions: Array<{round,step_en,step_ar,status,by,at,comment}>,
 *     qr_url|null, generated_at}. Blank mode has no values and no signatures. Print on A4; the conditions go on page 2.
 * blankPrint GET hra.forms.blank.print ({template code}) -> 'HrAdvanced/Forms/Print' (blank form of the template's current revision, no record)
 * pdf GET hra.forms.pdf ({form}) -> application/pdf attachment (any viewer). With ?blank=1 the blank layout. Finished forms serve the archived copy to users with
 *   view-hra-sensitive-data, a masked copy to everyone else. A4, QR code to the record, "Page x of y".
 * blankPdf GET hra.forms.blank.pdf ({template code}) -> blank PDF
 * bulk POST hra.forms.bulk needs download-hra-forms (throttled). Body: format (pdf = one merged PDF | zip), employee_id? date_from? date_to? template? status?
 *   or ids? (at most 50). Only forms the user may see. Returns the file (422 when nothing matches or more than 50).
 */
class FormRequestController extends HrAdvancedController
{
    public function __construct(
        private FormRequestService $forms,
        private FormLookupService $lookups,
        private FormPostingService $posting,
        private SignatureService $signatures,
        private FormPdfService $pdf,
        private ApprovalEngine $engine,
    ) {
    }

    // ------------------------------------------------------------ list

    public function index()
    {
        $cid = $this->cid();
        $filters = [
            'status' => in_array(request('status'), HrFormRequest::STATUSES, true) ? request('status') : '',
            'template' => is_string(request('template')) ? mb_substr(request('template'), 0, 40) : '',
            'employee_id' => is_numeric(request('employee_id')) ? (int) request('employee_id') : null,
            'q' => trim((string) request('q', '')) ?: null,
            'date_from' => $this->dateOrNull(request('date_from')), 'date_to' => $this->dateOrNull(request('date_to')),
            'mine' => request()->boolean('mine'), 'per_page' => $this->paginationSize(),
        ];
        $query = $this->listQuery($filters);
        $columns = ['created_at' => 'f.created_at', 'number' => 'f.number', 'status' => 'f.status', 'submitted_at' => 'f.submitted_at'];
        [$sort, $direction] = $this->sortBy(array_keys($columns), 'created_at');
        $rows = $query->orderBy($columns[$sort], request('sort') ? $direction : 'desc')->orderByDesc('f.id')
            ->select('f.id', 'f.number', 't.code as template_code', 't.name_en as template_name_en', 't.name_ar as template_name_ar', 'f.employee_id',
                'e.employee_id as employee_no', 'u.name as employee_name', 'f.status', 'f.submitted_at', 'f.final_at', 'f.final_pdf_path', 'f.created_at')
            ->paginate($this->paginationSize())->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($r) => [
            'id' => $r->id, 'number' => $r->number, 'template_code' => $r->template_code, 'template_name_en' => $r->template_name_en, 'template_name_ar' => $r->template_name_ar,
            'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'employee_name' => $r->employee_name, 'status' => $r->status,
            'submitted_at' => $r->submitted_at ? substr((string) $r->submitted_at, 0, 16) : null, 'final_at' => $r->final_at ? substr((string) $r->final_at, 0, 16) : null,
            'has_final_pdf' => (bool) $r->final_pdf_path, 'created_at' => substr((string) $r->created_at, 0, 16),
        ]));

        $count = fn (array $statuses) => $this->listQuery(['status' => '', 'template' => '', 'employee_id' => null, 'q' => null, 'date_from' => null, 'date_to' => null, 'mine' => false])
            ->whereIn('f.status', $statuses)->count();

        return Inertia::render('HrAdvanced/Forms/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'counts' => [
                'draft' => $count(['draft']), 'open' => $count(['submitted', 'in_approval']), 'returned' => $count(['returned']),
                'approved' => $count(['approved']), 'rejected' => $count(['rejected']), 'cancelled' => $count(['cancelled']),
            ],
            'options' => [
                'templates' => HrFormTemplate::forCompany($cid)->where('is_active', true)->orderBy('id')->get(['code', 'name_en', 'name_ar'])->all(),
                'statuses' => HrFormRequest::STATUSES,
                'employees' => $this->can('view-hra-forms') ? $this->employeeOptions() : [],
            ],
            'permissions' => $this->permissionFlags(),
        ]);
    }

    // ------------------------------------------------------------ create

    public function create()
    {
        if (!$this->canCreateAny()) {
            return $this->denied();
        }
        $cid = $this->cid();
        $own = $this->ownEmployee();
        $employees = $this->can('create-hra-forms') ? $this->employeeOptions() : ($own ? [$this->employeeOption($own)] : []);
        $templates = HrFormTemplate::forCompany($cid)->where('is_active', true)->whereNotNull('current_version_id')->orderBy('id')->get();
        $versions = HrFormTemplateVersion::forCompany($cid)->whereIn('id', $templates->pluck('current_version_id'))->get()->keyBy('id');
        $default = is_string(request('template')) ? request('template') : null;

        return Inertia::render('HrAdvanced/Forms/Create', [
            'templates' => $templates->map(function (HrFormTemplate $t) use ($versions) {
                $v = $versions[$t->current_version_id] ?? null;

                return [
                    'code' => $t->code, 'name_en' => $t->name_en, 'name_ar' => $t->name_ar, 'number_prefix' => $t->number_prefix,
                    'request_section' => $v ? FormSchema::section($v->schema, FormSchema::REQUEST) : null,
                    'conditions_en' => $v?->conditions_en, 'conditions_ar' => $v?->conditions_ar,
                    'format' => $v ? $this->formatBox($v) : null,
                    'links_leave' => $this->posting->linksLeave($t->code), 'creates_leave' => $this->posting->createsLeave($t->code),
                ];
            })->values(),
            'options' => [
                'employees' => $employees, 'airports' => $this->masterOptions(['airport'])['airport'],
                'handover_candidates' => $this->employeeOptions($own),
            ],
            'defaults' => [
                'template' => $templates->contains('code', $default) ? $default : null,
                'employee_id' => is_numeric(request('employee_id')) ? (int) request('employee_id') : ($own?->id),
            ],
            'has_stored_signature' => $this->hasStoredSignature(),
            'permissions' => ['create' => $this->can('create-hra-forms'), 'create_own' => $this->can('request-own-hra-forms') && $own !== null],
        ]);
    }

    public function lookup()
    {
        if (!$this->canCreateAny()) {
            return response()->json(['message' => __('Permission denied')], 403);
        }
        $cid = $this->cid();
        $employee = $this->employee((int) request('employee_id'));
        $this->assertMayRequestFor($employee);
        $template = HrFormTemplate::forCompany($cid)->where('code', (string) request('template'))->first();
        $detail = is_numeric(request('leave_application_id')) ? $this->posting->linkedLeave($cid, $employee->id, (int) request('leave_application_id')) : null;
        $values = $this->lookups->forEmployee($cid, $employee, ['leave' => $detail, 'actual_return_date' => $this->dateOrNull(request('actual_return_date'))]);

        return response()->json([
            'lookup' => $this->lookups->maskFor($values, Auth::user()),
            'leaves' => $template ? $this->leaveOptions($template, $employee) : [],
        ]);
    }

    // ------------------------------------------------------------ store / update / submit

    public function store(FormStoreRequest $request)
    {
        if (!$this->canCreateAny()) {
            return $this->denied();
        }
        $cid = $this->cid();
        $employee = $request->filled('employee_id') ? $this->employee($request->integer('employee_id')) : $this->ownEmployee();
        abort_unless($employee, 404);
        $this->assertMayRequestFor($employee);
        $template = HrFormTemplate::forCompany($cid)->where('code', $request->input('template'))->firstOrFail();
        $submit = $request->boolean('submit');

        // Create + submit in one transaction: when the submit fails no draft is left behind.
        $form = DB::transaction(function () use ($cid, $request, $employee, $template, $submit) {
            $form = $this->forms->create($cid, Auth::user(), $template, $employee, (array) $request->input('data.request', []));
            if ($submit) {
                $form = $this->forms->submit($cid, Auth::user(), $form, $request->only(['signature_data', 'use_stored_signature']));
            }

            return $form;
        });

        if ($request->expectsJson()) {
            return response()->json(['id' => $form->id, 'number' => $form->number, 'status' => $form->status], 201);
        }

        return redirect()->route('hra.forms.show', $form->id)->with('success', $submit ? __('The form has been submitted.') : __('The draft has been saved.'));
    }

    public function update(FormUpdateRequest $request, int $form)
    {
        $model = $this->formOrFail($form);
        if (!$this->mayRequest($model)) {
            return $this->denied();
        }
        $this->forms->updateRequest($this->cid(), Auth::user(), $model, (array) $request->input('data.request', []));

        return back()->with('success', __('Saved.'));
    }

    public function submit(FormUpdateRequest $request, int $form)
    {
        $model = $this->formOrFail($form);
        if (!$this->mayRequest($model)) {
            return $this->denied();
        }
        $this->forms->submit(
            $this->cid(), Auth::user(), $model, $request->only(['signature_data', 'use_stored_signature']),
            $request->has('data.request') ? (array) $request->input('data.request') : null
        );

        return back()->with('success', __('The form has been submitted.'));
    }

    // ------------------------------------------------------------ show

    public function show(int $form)
    {
        $model = $this->formOrFail($form);
        $cid = $this->cid();
        $user = Auth::user();
        $version = $this->forms->version($model);
        $template = HrFormTemplate::forCompany($cid)->findOrFail($model->template_id);
        $employee = Employee::with('user:id,name')->where('created_by', $cid)->findOrFail($model->employee_id);
        FormEventLogger::log($cid, $model, 'view', $user);

        $data = $model->data ?? [];
        $reasonHidden = ($data['request']['kind'] ?? null) === 'sick' && !$this->canSeeSensitive() && !empty($data['request']['reason']);
        if ($reasonHidden) {
            $data['request']['reason'] = null;
        }
        $snapshot = $model->lookup_snapshot ?? [];
        $detail = $model->leave_application_id ? $this->posting->linkedLeave($cid, $model->employee_id, (int) $model->leave_application_id) : null;
        $linkedId = $data['request']['leave_application_id'] ?? null;
        $linked = $detail ?: ($linkedId ? $this->posting->linkedLeave($cid, $model->employee_id, (int) $linkedId) : null);
        $lookupRaw = !empty($snapshot['final']) ? $snapshot['final']
            : (!empty($snapshot['submitted']) && $model->status !== 'draft' ? $snapshot['submitted']
                : $this->lookups->forEmployee($cid, $employee, ['leave' => $linked, 'actual_return_date' => $data['request']['actual_return_date'] ?? null]));
        $signatures = HrSignature::forCompany($cid)->active()->where('form_request_id', $model->id)->orderBy('id')->get();
        $names = fn (?int $id) => $id ? DB::table('users')->where('id', $id)->value('name') : null;
        $approval = $model->approval_request_id ? HrApprovalRequest::forCompany($cid)->find($model->approval_request_id) : null;
        $steps = $this->forms->actionableSteps($model, $user);
        $locked = $signatures->pluck('section')->unique()->values()->all();
        $canEditRequest = $this->mayRequest($model) && in_array($model->status, HrFormRequest::EDITABLE, true) && !in_array(FormSchema::REQUEST, $locked, true);
        $editable = $canEditRequest ? [FormSchema::REQUEST] : [];
        foreach ($steps as $s) {
            if ($s['form_section'] && !$s['section_locked']) {
                $editable[] = $s['form_section'];
            }
        }

        $integrity = $signatures->isEmpty() ? ['ok' => true, 'broken' => []] : $this->signatures->integrity($model);
        if (!$integrity['ok']) {
            FormEventLogger::log($cid, $model, 'integrity_failed', $user, ['broken' => $integrity['broken']]);
        }

        return Inertia::render('HrAdvanced/Forms/Show', [
            'signature_integrity' => $integrity,
            'form' => [
                'id' => $model->id, 'number' => $model->number, 'status' => $model->status, 'round' => $approval?->round ?? 1,
                'template' => ['code' => $template->code, 'name_en' => $template->name_en, 'name_ar' => $template->name_ar],
                'employee' => ['id' => $employee->id, 'employee_no' => $employee->employee_id, 'name' => $employee->user?->name],
                'requested_by_name' => $names($model->requested_by_user_id),
                'submitted_at' => $model->submitted_at?->format('Y-m-d H:i'), 'final_at' => $model->final_at?->format('Y-m-d H:i'),
                'cancelled_reason' => $model->cancelled_reason, 'leave_application_id' => $model->leave_application_id,
                'leave_url' => $model->leave_application_id && $this->can('view-hra-leave') ? route('hra.leave.show', $model->leave_application_id) : null,
                'has_final_pdf' => (bool) $model->final_pdf_path,
            ],
            'version' => $this->versionPayload($version),
            'schema' => $this->markTicketRequired($version->schema ?? [], $cid, (int) $model->employee_id, $data['request']['kind'] ?? null),
            'data' => (object) $data,
            'reason_hidden' => $reasonHidden,
            'lookup' => $this->lookups->maskFor($lookupRaw, $user),
            'leave' => $linked ? [
                'id' => $linked->leave_application_id, 'kind' => $linked->kind, 'state' => $linked->state,
                'start_date' => $linked->application->start_date->format('Y-m-d'), 'end_date' => $linked->application->end_date->format('Y-m-d'), 'days' => (float) $linked->days,
            ] : null,
            'signatures' => $signatures->map(fn (HrSignature $s) => [
                'id' => $s->id, 'section' => $s->section, 'round' => $s->round, 'signer_name' => $s->signer_name, 'signer_role' => $s->signer_role,
                'signed_at' => $s->signed_at?->format('Y-m-d H:i'), 'on_behalf_of_name' => $names($s->on_behalf_of_user_id), 'method' => $s->method,
                'image_url' => route('hra.forms.signatures.image', [$model->id, $s->id]),
            ])->values(),
            'locked_sections' => $locked,
            'attachments' => HrFormAttachment::forCompany($cid)->where('form_request_id', $model->id)->orderBy('id')->get()->map(fn (HrFormAttachment $a) => [
                'id' => $a->id, 'section' => $a->section, 'original_name' => $a->original_name, 'size' => (int) $a->size, 'mime' => $a->mime,
                'uploaded_at' => $a->created_at?->format('Y-m-d H:i'), 'can_download' => $a->section !== 'medical_certificate' || $this->canSeeSensitive(),
            ])->values(),
            'timeline' => $approval ? $this->timelineFor($model, $approval) : null,
            'viewer' => [
                'is_requester' => (int) $model->requested_by_user_id === (int) $user->id,
                'is_employee' => (int) $employee->user_id === (int) $user->id,
                'can_edit_request' => $canEditRequest,
                'can_submit' => $canEditRequest,
                'can_cancel' => $this->mayCancel($model),
                'can_attach' => $this->mayAttach($model, 'medical_certificate') || $this->mayAttach($model, 'scan'),
                'can_attach_certificate' => $this->mayAttach($model, 'medical_certificate'),
                'can_attach_scan' => $this->mayAttach($model, 'scan'),
                'can_print' => true,
                'can_download' => true,
                'has_stored_signature' => $this->hasStoredSignature(),
                'actionable_steps' => $steps,
                'editable_sections' => array_values(array_unique($editable)),
            ],
            'options' => [
                'employees' => $this->employeeOptions($employee), 'airports' => $this->masterOptions(['airport'])['airport'],
                'leaves' => $canEditRequest ? $this->leaveOptions($template, $employee) : [],
            ],
        ]);
    }

    // ------------------------------------------------------------ act / cancel / attach

    public function act(FormActRequest $request, int $form)
    {
        $model = $this->formOrFail($form);
        $this->forms->act(
            $this->cid(), Auth::user(), $model, $request->integer('request_step_id'), $request->input('action'),
            $request->only(['comment', 'data', 'signature_data', 'use_stored_signature', 'override_reason'])
        );
        $fresh = $model->fresh();
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $request->input('action'), 'form_status' => $fresh->status]);
        }
        $message = ['approve' => __('Approved.'), 'reject' => __('The form has been rejected.'), 'return' => __('The form has been returned for changes.')][$request->input('action')];

        return back()->with('success', $message);
    }

    public function cancel(Request $request, int $form)
    {
        $model = $this->formOrFail($form);
        if (!$this->mayCancel($model)) {
            return $this->denied();
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->forms->cancel($this->cid(), Auth::user(), $model, $data['reason']);

        return back()->with('success', __('The form has been cancelled.'));
    }

    public function attach(FormAttachRequest $request, int $form)
    {
        $model = $this->formOrFail($form);
        if (!$this->mayAttach($model, $request->input('section'))) {
            return $this->denied();
        }
        $this->forms->attach($this->cid(), Auth::user(), $model, $request->input('section'), $request->file('file'));

        return back()->with('success', __('The file has been attached.'));
    }

    public function attachment(int $form, int $attachment)
    {
        $model = $this->formOrFail($form);
        $row = HrFormAttachment::forCompany($this->cid())->where('form_request_id', $model->id)->findOrFail($attachment);
        if ($row->section === 'medical_certificate' && !$this->canSeeSensitive()) {
            return $this->denied();
        }
        abort_unless(Storage::disk('local')->exists($row->path), 404);
        FormEventLogger::log($this->cid(), $model, 'download', Auth::user(), ['attachment' => $row->id]);

        return $this->scanDownload($row->path, $row->original_name, $model->number ?: ('Form #' . $model->id), \Workdo\HrAdvanced\Models\HrFormAttachment::class, $row->id, $model->employee_id ?? null);
    }

    public function signatureImage(int $form, int $signature)
    {
        $model = $this->formOrFail($form);
        $row = HrSignature::forCompany($this->cid())->where('form_request_id', $model->id)->findOrFail($signature);
        $binary = $this->signatures->binary($row);
        abort_unless($binary !== null, 404);
        $info = @getimagesizefromstring($binary);

        return response($binary, 200, ['Content-Type' => $info['mime'] ?? 'image/png', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    // ------------------------------------------------------------ print / pdf / bulk

    public function print(int $form)
    {
        $model = $this->formOrFail($form);
        $cid = $this->cid();
        $blank = request()->boolean('blank');
        [$template, $version] = $this->templateOf($model);
        FormEventLogger::log($cid, $model, $blank ? 'blank_print' : 'print', Auth::user());

        return Inertia::render('HrAdvanced/Forms/Print', [
            'print' => $this->pdf->viewData($cid, $model, $template, $version, !$this->canSeeSensitive(), $blank, true),
            'blank' => $blank, 'form_id' => $model->id,
            'pdf_url' => route('hra.forms.pdf', $model->id) . ($blank ? '?blank=1' : ''),
        ]);
    }

    public function blankPrint(string $template)
    {
        if (!$this->canViewTemplates()) {
            return $this->denied();
        }
        $cid = $this->cid();
        [$tpl, $version] = $this->currentTemplate($template);
        FormEventLogger::log($cid, null, 'blank_print', Auth::user(), ['template' => $tpl->code]);

        return Inertia::render('HrAdvanced/Forms/Print', [
            'print' => $this->pdf->viewData($cid, null, $tpl, $version, !$this->canSeeSensitive(), true, true),
            'blank' => true, 'form_id' => null, 'pdf_url' => route('hra.forms.blank.pdf', $tpl->code),
        ]);
    }

    public function pdf(int $form)
    {
        $model = $this->formOrFail($form);
        $cid = $this->cid();
        $blank = request()->boolean('blank');
        [$template, $version] = $this->templateOf($model);
        $mask = !$this->canSeeSensitive();
        FormEventLogger::log($cid, $model, $blank ? 'blank_print' : 'download', Auth::user());
        $name = preg_replace('/[^A-Za-z0-9-]/', '', $model->number) . ($blank ? '-blank' : '') . '.pdf';
        if (!$blank && !$mask && $model->final_pdf_path && Storage::disk('local')->exists($model->final_pdf_path)) {
            $bytes = app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->get($model->final_pdf_path);
        } else {
            $bytes = $this->pdf->pdf($cid, $model, $template, $version, $mask, $blank);
        }

        return response($bytes, 200, $this->pdfHeaders($name));
    }

    public function blankPdf(string $template)
    {
        if (!$this->canViewTemplates()) {
            return $this->denied();
        }
        $cid = $this->cid();
        [$tpl, $version] = $this->currentTemplate($template);
        FormEventLogger::log($cid, null, 'blank_print', Auth::user(), ['template' => $tpl->code, 'format' => 'pdf']);

        return response($this->pdf->pdf($cid, null, $tpl, $version, !$this->canSeeSensitive(), true), 200, $this->pdfHeaders($tpl->code . '-blank.pdf'));
    }

    public function bulk(FormBulkRequest $request)
    {
        if (!$this->can('download-hra-forms')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $query = HrFormRequest::forCompany($cid)->whereIn('hra_form_requests.id', $this->visibleIds())
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->filled('template'), fn ($q) => $q->whereIn('template_id', HrFormTemplate::forCompany($cid)->where('code', $request->input('template'))->select('id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->input('date_to')))
            ->when($request->filled('ids'), fn ($q) => $q->whereIn('id', array_map('intval', (array) $request->input('ids'))))
            ->where('status', '!=', 'draft')
            ->orderBy('id');
        $count = (clone $query)->count();
        if ($count === 0) {
            throw ValidationException::withMessages(['forms' => __('No forms match your choice.')]);
        }
        if ($count > FormPdfService::BULK_MAX) {
            throw ValidationException::withMessages(['forms' => __('Select at most :n forms at a time.', ['n' => FormPdfService::BULK_MAX])]);
        }
        $forms = $query->get();
        @set_time_limit(300);
        $file = $this->pdf->bulk($cid, $forms, !$this->canSeeSensitive(), $request->input('format', 'pdf'));
        $sent = false;
        try {
            FormEventLogger::log($cid, null, 'bulk_download', Auth::user(), ['count' => $forms->count(), 'format' => $request->input('format', 'pdf'), 'ids' => $forms->pluck('id')->all()]);
            $sent = true;
        } finally {
            if (!$sent) {
                @unlink($file['path']);
            }
        }

        return response()->download($file['path'], $file['name'], ['Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }

    // ------------------------------------------------------------ access

    /** Ids of the forms the current user may see (a subquery; see the class docblock for the rule). */
    private function visibleIds()
    {
        return $this->visibleQuery()->select('hra_form_requests.id');
    }

    private function visibleQuery()
    {
        $cid = $this->cid();
        $user = Auth::user();
        $ids = array_values(array_unique(array_merge([$user->id], $this->engine->delegatorIds($user))));

        return HrFormRequest::forCompany($cid)->where(function ($w) use ($cid, $user, $ids) {
            $w->where('hra_form_requests.requested_by_user_id', $user->id)
                ->orWhereIn('hra_form_requests.employee_id', Employee::where('created_by', $cid)->where('user_id', $user->id)->select('id'))
                ->orWhereExists(function ($q) use ($ids) {
                    $q->select(DB::raw(1))->from('hra_approval_step_assignees as a')->join('hra_approval_request_steps as s', 's.id', '=', 'a.request_step_id')
                        ->whereColumn('s.approval_request_id', 'hra_form_requests.approval_request_id')->whereIn('a.user_id', $ids);
                })
                ->orWhereExists(function ($q) use ($user) {
                    $q->select(DB::raw(1))->from('hra_approval_request_steps as s2')->whereColumn('s2.approval_request_id', 'hra_form_requests.approval_request_id')
                        ->where(fn ($x) => $x->where('s2.acted_by_user_id', $user->id)->orWhere('s2.on_behalf_of_user_id', $user->id));
                });
            if ($this->can('view-hra-forms')) {
                $w->orWhereIn('hra_form_requests.employee_id', $this->employeesQuery()->select('employees.id'));
            }
        });
    }

    private function formOrFail(int $id): HrFormRequest
    {
        return $this->visibleQuery()->where('hra_form_requests.id', $id)->firstOrFail();
    }

    private function listQuery(array $filters)
    {
        $cid = $this->cid();
        $query = DB::table('hra_form_requests as f')->join('hra_form_templates as t', 't.id', '=', 'f.template_id')
            ->join('employees as e', 'e.id', '=', 'f.employee_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('f.created_by', $cid)->whereIn('f.id', $this->visibleIds());

        return $query
            ->when(($filters['status'] ?? '') !== '', fn ($q) => $q->where('f.status', $filters['status']))
            ->when(($filters['template'] ?? '') !== '', fn ($q) => $q->where('t.code', $filters['template']))
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('f.employee_id', $id))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->whereDate('f.created_at', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->whereDate('f.created_at', '<=', $d))
            ->when(!empty($filters['mine']), fn ($q) => $q->where(fn ($w) => $w->where('f.requested_by_user_id', Auth::id())->orWhere('e.user_id', Auth::id())))
            ->when($filters['q'] ?? null, function ($q, $text) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text) . '%';
                $q->where(fn ($w) => $w->where('f.number', 'like', $like)->orWhere('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            });
    }

    private function canCreateAny(): bool
    {
        return $this->can('create-hra-forms') || ($this->can('request-own-hra-forms') && $this->ownEmployee() !== null);
    }

    private function ownEmployee(): ?Employee
    {
        return Employee::where('created_by', $this->cid())->where('user_id', Auth::id())->first();
    }

    /** create-hra-forms: any employee in scope (employee() already scopes). request-own-hra-forms: only the user's own record. */
    private function assertMayRequestFor(Employee $employee): void
    {
        if ($this->can('create-hra-forms')) {
            return;
        }
        abort_unless($this->can('request-own-hra-forms') && (int) $employee->user_id === (int) Auth::id(), 403);
    }

    /** May this user edit / submit the form's request section (as the requester)? */
    private function mayRequest(HrFormRequest $form): bool
    {
        $employee = Employee::where('created_by', $this->cid())->find($form->employee_id);
        $isEmployee = $employee && (int) $employee->user_id === (int) Auth::id();

        return $this->can('create-hra-forms') || (int) $form->requested_by_user_id === (int) Auth::id() || ($isEmployee && $this->can('request-own-hra-forms'));
    }

    private function mayCancel(HrFormRequest $form): bool
    {
        return in_array($form->status, ['draft', 'submitted', 'in_approval', 'returned'], true) && ($this->mayRequest($form) || $this->can('manage-hra-forms'));
    }

    private function mayAttach(HrFormRequest $form, string $section): bool
    {
        if ($section === 'scan') {
            return $this->can('manage-hra-forms');
        }

        return in_array($form->status, HrFormRequest::EDITABLE, true) && $this->mayRequest($form);
    }

    private function canViewTemplates(): bool
    {
        return $this->can('view-hra-forms') || $this->canCreateAny();
    }

    private function hasStoredSignature(): bool
    {
        return $this->signatures->stored(Auth::user(), $this->cid()) !== null;
    }

    private function permissionFlags(): array
    {
        return [
            'create' => $this->can('create-hra-forms'), 'create_own' => $this->can('request-own-hra-forms') && $this->ownEmployee() !== null,
            'download' => $this->can('download-hra-forms'), 'manage' => $this->can('manage-hra-forms'),
            'manage_templates' => $this->can('manage-hra-form-templates'), 'view_all' => $this->can('view-hra-forms'),
        ];
    }

    // ------------------------------------------------------------ helpers

    /** @return array{0: HrFormTemplate, 1: HrFormTemplateVersion} */
    private function templateOf(HrFormRequest $form): array
    {
        $cid = $this->cid();

        return [HrFormTemplate::forCompany($cid)->findOrFail($form->template_id), HrFormTemplateVersion::forCompany($cid)->findOrFail($form->template_version_id)];
    }

    /** @return array{0: HrFormTemplate, 1: HrFormTemplateVersion} */
    private function currentTemplate(string $code): array
    {
        $template = HrFormTemplate::forCompany($this->cid())->where('code', $code)->firstOrFail();
        abort_unless($template->current_version_id, 404);

        return [$template, HrFormTemplateVersion::forCompany($this->cid())->findOrFail($template->current_version_id)];
    }

    /** Approval timeline; approver comments of a sick-leave form are hidden from users without view-hra-sensitive-data. */
    private function timelineFor(HrFormRequest $model, \Workdo\HrAdvanced\Models\HrApprovalRequest $approval): array
    {
        $timeline = $this->engine->timeline($approval);

        return !$this->canSeeSensitive() && \Workdo\HrAdvanced\Services\SensitiveDataMasker::isSickForm((int) $model->created_by, $model->data)
            ? \Workdo\HrAdvanced\Services\SensitiveDataMasker::hideTimelineComments($timeline)
            : $timeline;
    }

    private function versionPayload(HrFormTemplateVersion $v): array
    {
        return [
            'id' => $v->id, 'revision' => $v->revision, 'format_no' => $v->format_no, 'issue_date' => $v->issue_date?->format('Y-m-d'),
            'revision_date' => $v->revision_date?->format('Y-m-d'), 'format_is_placeholder' => (bool) $v->format_is_placeholder,
            'conditions_en' => $v->conditions_en, 'conditions_ar' => $v->conditions_ar, 'distribution' => $v->distribution ?? ['to' => [], 'cc' => []],
        ];
    }

    private function formatBox(HrFormTemplateVersion $v): array
    {
        return [
            'format_no' => $v->format_no, 'issue_date' => $v->issue_date?->format('Y-m-d'), 'revision' => $v->revision,
            'revision_date' => $v->revision_date?->format('Y-m-d'), 'is_placeholder' => (bool) $v->format_is_placeholder,
        ];
    }

    /** The employee's leaves a leave-type field may offer (filtered by the field's leave_kinds and the form's rules). */
    private function leaveOptions(HrFormTemplate $template, Employee $employee): array
    {
        $behavior = $this->posting->behavior($template->code);
        if (!in_array($behavior, ['handover', 'rejoin'], true)) {
            return [];
        }
        $version = $template->current_version_id ? HrFormTemplateVersion::forCompany($this->cid())->find($template->current_version_id) : null;
        $field = $version ? collect(FormSchema::section($version->schema, FormSchema::REQUEST)['fields'] ?? [])->firstWhere('key', 'leave_application_id') : null;
        $kinds = $field['leave_kinds'] ?? [];
        $query = HrLeaveDetail::forCompany($this->cid())->where('employee_id', $employee->id)->with('application')
            ->when($kinds, fn ($q) => $q->whereIn('kind', $kinds))
            ->when($behavior === 'rejoin', fn ($q) => $q->where('state', 'approved')->whereNull('returned_at'))
            ->when($behavior === 'handover', fn ($q) => $q->whereIn('state', ['requested', 'approved']));

        return $query->orderByDesc('leave_application_id')->limit(50)->get()->filter(fn ($d) => $d->application)->map(fn (HrLeaveDetail $d) => [
            'id' => $d->leave_application_id, 'kind' => $d->kind, 'state' => $d->state,
            'start_date' => $d->application->start_date->format('Y-m-d'), 'end_date' => $d->application->end_date->format('Y-m-d'), 'days' => (float) $d->days,
            'label' => ucfirst($d->kind) . ' ' . $d->application->start_date->format('Y-m-d') . ' - ' . $d->application->end_date->format('Y-m-d'),
        ])->values()->all();
    }

    /**
     * Employee pick list. Users with view-hra-forms or create-hra-forms get everyone in their establishment scope (max 3000).
     * Everybody else (own-request users, approvers) only gets the colleagues of $scopeTo's department (max 200), or [] without one.
     */
    private function employeeOptions(?Employee $scopeTo = null): array
    {
        $query = $this->employeesQuery();
        $limit = 3000;
        if (!$this->can('view-hra-forms') && !$this->can('create-hra-forms')) {
            if (!$scopeTo || !$scopeTo->department_id) {
                return [];
            }
            $query->where('employees.department_id', $scopeTo->department_id);
            $limit = 200;
        }

        return $query->leftJoin('users as u', 'u.id', '=', 'employees.user_id')->whereNotNull('employees.user_id')
            ->orderBy('employees.employee_id')->limit($limit)->get(['employees.id', 'employees.employee_id as employee_no', 'u.name'])
            ->map(fn ($e) => ['id' => $e->id, 'employee_no' => $e->employee_no, 'name' => $e->name])->all();
    }

    private function employeeOption(Employee $e): array
    {
        return ['id' => $e->id, 'employee_no' => $e->employee_id, 'name' => $e->user?->name ?? Auth::user()->name];
    }

    /**
     * Shows the required mark on the leave forms' "Flight tickets" field when the employee's leave policy needs a ticket choice
     * (LeaveRequestService refuses the submit without one unless the policy ticket mode is "none"). Display only: the stored
     * template is not changed and validation stays in LeaveRequestService.
     */
    private function markTicketRequired(array $schema, int $companyId, int $employeeId, ?string $kind): array
    {
        $kind = in_array($kind, HrLeavePolicy::KINDS, true) ? $kind : 'annual';
        $policy = app(LeavePolicyResolver::class)->forEmployee($companyId, $employeeId, $kind);
        if (!$policy || $policy->ticket_mode === 'none') {
            return $schema;
        }
        foreach ($schema['sections'] ?? [] as $s => $section) {
            foreach ($section['fields'] ?? [] as $f => $field) {
                if (($field['key'] ?? null) === 'ticket_option') {
                    $schema['sections'][$s]['fields'][$f]['required'] = true;
                }
            }
        }

        return $schema;
    }

    private function pdfHeaders(string $name): array
    {
        return [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $this->safeFileName($name) . '"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ];
    }

    private function dateOrNull($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
