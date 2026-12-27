<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Resignation;
use Workdo\Hrm\Models\Termination;
use Workdo\HrAdvanced\Http\Requests\ExitImportRequest;
use Workdo\HrAdvanced\Http\Requests\ExitStoreRequest;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitEvent;
use Workdo\HrAdvanced\Models\HrExitTask;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Exit\AbscondedService;
use Workdo\HrAdvanced\Services\Exit\ExitCaseService;
use Workdo\HrAdvanced\Services\Exit\OpenCustomerOrdersService;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;
use Workdo\HrAdvanced\Services\Forms\SignatureService;
use Workdo\HrAdvanced\Services\Import\ExitImportService;
use Workdo\HrAdvanced\Services\Settlement\SettlementService;

/**
 * Exit cases (an employee leaving). {case} is hra_exit_cases.id. Status: draft | in_approval | clearance | settlement | closed | cancelled.
 * Exit types: resignation | termination | illness | contract_end_1y | contract_end_2y | absconded | death.
 * Residence outcome: change_employer | cancel_and_leave. Final status (after close): cancelled | transferred.
 * Validation failures are normal Laravel errors (422 JSON / redirect back with errors keyed by field name), never 500. A user who may not do an
 * action is sent back with the flash `error` "Permission denied". Another company's id (or an employee outside the user's establishments) is 404.
 * Employees are never deleted: closing a case sets the profile status, closes the passport custody and disables sign-in.
 *
 * Permissions: view-hra-exit (index, show, export), manage-hra-exit (everything that changes a case, the import), plus view-hra-settlements to see
 * the settlement block and view-hra-sensitive-data to see its money figures (otherwise they are null and `masked` is true).
 *
 * CaseRow: {id, employee_id, employee_no, employee_name, exit_type, status, final_status|null, residence_outcome|null, request_date, last_working_day,
 *           establishment_id|null, establishment_name|null, open_tasks: int, total_tasks: int (tasks not cancelled), overdue_tasks: int, settlement_status|null, is_absconded: bool}
 * TaskRow: {id, kind: clearance_section|authority_report|handover_note|manual, section|null, title, due_date|null, status: open|done|cancelled,
 *           overdue: bool, completed_at|null 'Y-m-d H:i', completed_by_name|null, completed_note|null}
 * EmployeeOpt: {id, employee_no, name}   Opt: {id, name_en, name_ar}
 *
 * index GET hra.exits.index (/hr-advanced/exits) -> 'HrAdvanced/Exits/Index'   needs view-hra-exit
 *   query: status, type, establishment_id, overdue=1 (cases with an open task past its due date), q (employee name or number), date_from, date_to
 *          (last working day), sort=last_working_day|request_date|status|exit_type|id, direction, per_page
 *   props: rows: paginator<CaseRow>, filters: {status, type, establishment_id, overdue: bool, q, date_from, date_to, per_page},
 *          counts: {open, draft, in_approval, clearance, settlement, closed, cancelled, overdue_tasks: int (open tasks past due, open cases)},
 *          options: {statuses: string[], types: string[], establishments: Opt[], employees: EmployeeOpt[] (only with manage-hra-exit: active employees
 *            with no open case, for the "mark absconded" box)},
 *          import_report: object|null (flashed once after an import, see import below),
 *          permissions: {manage: bool, view_settlements: bool, export: bool, import: bool}
 * create GET hra.exits.create -> 'HrAdvanced/Exits/Create'   needs manage-hra-exit. Optional query resignation_id or termination_id prefills the form.
 *   props: options: {employees: EmployeeOpt[] (active, no open case), airports: Opt[], types: string[], outcomes: string[],
 *            resignations: Array<{id, employee_id, employee_no, employee_name, last_working_date, reason}> (old-module records without a case),
 *            terminations: Array<{id, employee_id, employee_no, employee_name, termination_date, reason}>},
 *          defaults: {employee_id|null, exit_type|null, request_date, last_working_day|null, reason|null, resignation_id|null, termination_id|null},
 *          has_stored_signature: bool, settings: {clearance_open_days_before: number|null, clearance_sla_days: number|null}
 * store POST hra.exits.store (ExitStoreRequest) needs manage-hra-exit. Body: employee_id (or resignation_id / termination_id, then the employee comes from
 *   that record), exit_type, residence_outcome?, request_date?, last_working_day, reason?, destination?, airport_id?, hr_notes?,
 *   create_form? (default true: also create the contract-cancellation form draft), submit? (bool: also submit that form for the employee;
 *   needs signature_data (PNG data URL) | use_stored_signature=1).
 *   Redirects to hra.exits.show with flash success (JSON: {id, status}). One OPEN case per employee; an employee who has left is refused.
 * show GET hra.exits.show ({case}) -> 'HrAdvanced/Exits/Show'   needs view-hra-exit
 *   props: case: {id, status, exit_type, residence_outcome|null, request_date, last_working_day, reason|null, destination|null,
 *            airport: Opt|null, hr_notes|null, clearance_opens_on|null, absconded_on|null, absconded_reason|null, final_status|null,
 *            closed_at|null, closed_by_name|null, closed_note|null, cancelled_reason|null, settlement_waived_reason|null,
 *            clearance_override_reason|null, resignation_id|null, termination_id|null,
 *            handover: {text|null, signed_at|null, signed_by_name|null, file_name|null, has_file: bool}},
 *          employee: {id, employee_no, name, profile_status, establishment_name|null, job_title|null, department|null, joining_date|null, profile_url|null},
 *          forms: {cancellation: FormRef|null, clearance: FormRef|null}   FormRef: {id, number, status, url|null (hra.forms.show, only with view-hra-forms)}
 *          tasks: TaskRow[], overdue_tasks: int,
 *          timeline: Array<{id, action, actor_name|null, note|null, created_at 'Y-m-d H:i'}> (newest first, append-only),
 *          settlement: SettlementView|null (see SettlementController; only with view-hra-settlements; money figures masked without view-hra-sensitive-data),
 *          settlement_url|null (hra.settlements.show),
 *          actions: {can_edit, can_submit_cancellation, can_open_clearance, can_mark_absconded, can_found, can_close, can_override_close, can_cancel,
 *            can_confirm_handover, can_add_task, can_complete_tasks, can_calculate_settlement, can_download_handover: bool}
 *            (can_override_close = override-hra-exit-close: only then may a case be closed without a posted settlement (settlement_waived_reason) or over
 *            open clearance tasks (clearance_override_reason); without it those reasons are refused with an error on the same field),
 *          options: {final_statuses: ['cancelled','transferred'], default_final_status, airports: Opt[]},
 *          has_stored_signature: bool, permissions: {manage, view_settlements, manage_settlements}
 * update PUT hra.exits.update ({case}) body as store (draft cases only; the draft cancellation form follows).
 * submitCancellation POST hra.exits.submit-cancellation ({case}) body: signature_data | use_stored_signature=1. The employee's cancellation form is
 *   submitted by HR on behalf of the employee: the chain department head -> HR supervisor -> HR manager -> GM starts. When it is approved the case
 *   becomes `clearance` and the employee `under_cancellation`.
 * openClearance POST hra.exits.open-clearance ({case}) body: submit? (bool, with signature_data | use_stored_signature=1). Opens the exit clearance
 *   form (parallel department checklists) and the department tasks now. The daily command opens it by itself N days before the last working day.
 * markAbsconded POST hra.exits.absconded body: employee_id, date (not in the future), reason. Needs manage-hra-exit. Profile status Absconded (pay is
 *   frozen), a case of type absconded stays open with the task "Report to the authorities". Redirects to the case.
 * found POST hra.exits.found ({case}) body: reason (required). The employee was found: previous status restored, the absconded case is cancelled.
 * close POST hra.exits.close ({case}) body: final_status? (cancelled|transferred; default from the residence outcome), note?,
 *   settlement_waived_reason (required unless the settlement is posted), clearance_override_reason (required while tasks are open).
 * cancel POST hra.exits.cancel ({case}) body: reason (required). Stops the exit; forms in flight are cancelled, an unposted settlement is voided.
 * addTask POST hra.exits.tasks.store ({case}) body: title, due_date?. completeTask POST hra.exits.tasks.complete ({case}/{task}) body: note?
 *   (required for the authority report). Department clearance tasks are completed by signing the clearance form section, not here.
 * confirmHandover POST hra.exits.handover ({case}) multipart: note (required: who signed, where the paper is), file? (pdf/jpg/png, 5 MB).
 * handoverFile GET hra.exits.handover.file ({case}) -> the scan (private disk, nosniff). Needs view-hra-exit and view-hra-sensitive-data.
 * export GET hra.exits.export?format=csv|xlsx (same filters as index; needs view-hra-exit and export-hra-employees; throttled).
 * import POST hra.exits.import (multipart: file .xlsx max 5 MB, commit? (0 = dry run, nothing saved; 1 = save, only when there are no errors)). Needs
 *   manage-hra-exit, import-hra-data, view-hra-sensitive-data, not for establishment-limited users. Reads the sheet "Cancelled" as closed exit cases.
 *   JSON (Accept: application/json): {mode: 'dry_run'|'import', report}; otherwise redirects to index with `import_report` (one time).
 *   Report: {ok, committed, type: 'exit', sheets, summary: {rows, cases_new, duplicates_skipped, by_final_status, by_exit_type}, issues: Array<{sheet,row,severity,type,
 *   field|null,message}>, issue_counts, issues_truncated, error_types, warning_types}. Errors: unreadable_file, missing_column, too_many_rows, unknown_employee,
 *   unknown_status, bad_date. Warnings: duplicate, exit_type_assumed, open_case.
 */
class ExitCaseController extends HrAdvancedController
{
    public function __construct(
        private ExitCaseService $exits,
        private AbscondedService $absconded,
        private SettlementService $settlements,
        private FormLookupService $lookups,
        private SignatureService $signatures,
        private OpenCustomerOrdersService $openOrders,
    ) {
    }

    // ------------------------------------------------------------ list

    public function index()
    {
        if (!$this->can('view-hra-exit')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $filters = $this->filters();
        $columns = ['last_working_day' => 'c.last_working_day', 'request_date' => 'c.request_date', 'status' => 'c.status', 'exit_type' => 'c.exit_type', 'id' => 'c.id'];
        [$sort, $direction] = $this->sortBy(array_keys($columns), 'last_working_day');
        $page = $this->listQuery($filters)->orderBy($columns[$sort], request('sort') ? $direction : 'desc')->orderByDesc('c.id')
            ->paginate($this->paginationSize())->withQueryString();
        $page->setCollection($page->getCollection()->map(fn ($r) => $this->row($r)));

        $count = fn (array $statuses) => $this->listQuery([])->whereIn('c.status', $statuses)->count();
        $overdueTasks = HrExitTask::forCompany($cid)->where('status', 'open')->whereDate('due_date', '<', now()->toDateString())
            ->whereHas('exitCase', fn ($q) => $q->open()->whereIn('employee_id', $this->employeesQuery()->select('employees.id')))->count();

        return Inertia::render('HrAdvanced/Exits/Index', [
            'rows' => $page,
            'filters' => $filters + ['per_page' => $this->paginationSize()],
            'counts' => [
                'open' => $count(HrExitCase::OPEN_STATUSES), 'draft' => $count(['draft']), 'in_approval' => $count(['in_approval']), 'clearance' => $count(['clearance']),
                'settlement' => $count(['settlement']), 'closed' => $count(['closed']), 'cancelled' => $count(['cancelled']), 'overdue_tasks' => $overdueTasks,
            ],
            'options' => [
                'statuses' => HrExitCase::STATUSES, 'types' => HrExitCase::TYPES, 'establishments' => $this->establishmentOptions(),
                'employees' => $this->can('manage-hra-exit') ? $this->employeeOptions() : [],
            ],
            'import_report' => session()->pull('hra_exit_import_report'),
            'permissions' => [
                'manage' => $this->can('manage-hra-exit'), 'view_settlements' => $this->can('view-hra-settlements'),
                'export' => $this->can('export-hra-employees'), 'import' => $this->mayImport(),
            ],
        ]);
    }

    private function filters(): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return [
            'status' => in_array(request('status'), HrExitCase::STATUSES, true) ? request('status') : '',
            'type' => in_array(request('type'), HrExitCase::TYPES, true) ? request('type') : '',
            'establishment_id' => is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null,
            'overdue' => request()->boolean('overdue'),
            'q' => trim((string) request('q', '')) ?: null,
            'date_from' => $date(request('date_from')), 'date_to' => $date(request('date_to')),
        ];
    }

    private function listQuery(array $filters)
    {
        $cid = $this->cid();
        $today = now()->toDateString();
        $query = DB::table('hra_exit_cases as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->leftJoin('hra_settlements as st', 'st.exit_case_id', '=', 'c.id')
            ->where('c.created_by', $cid)->whereIn('c.employee_id', $this->employeesQuery()->select('employees.id'))
            ->select('c.id', 'c.employee_id', 'e.employee_id as employee_no', 'u.name as employee_name', 'c.exit_type', 'c.status', 'c.final_status', 'c.residence_outcome',
                'c.request_date', 'c.last_working_day', 'hp.establishment_id', 'es.name_en as establishment_name', 'hp.status as profile_status', 'st.status as settlement_status')
            ->selectSub(DB::table('hra_exit_tasks as t')->selectRaw('count(*)')->whereColumn('t.exit_case_id', 'c.id')->where('t.status', 'open'), 'open_tasks')
            ->selectSub(DB::table('hra_exit_tasks as t3')->selectRaw('count(*)')->whereColumn('t3.exit_case_id', 'c.id')->where('t3.status', '!=', 'cancelled'), 'total_tasks')
            ->selectSub(DB::table('hra_exit_tasks as t2')->selectRaw('count(*)')->whereColumn('t2.exit_case_id', 'c.id')->where('t2.status', 'open')->where('t2.due_date', '<', $today), 'overdue_tasks');

        return $query
            ->when(($filters['status'] ?? '') !== '', fn ($q) => $q->where('c.status', $filters['status']))
            ->when(($filters['type'] ?? '') !== '', fn ($q) => $q->where('c.exit_type', $filters['type']))
            ->when($filters['establishment_id'] ?? null, fn ($q, $id) => $q->where('hp.establishment_id', $id))
            ->when(!empty($filters['overdue']), fn ($q) => $q->whereIn('c.status', HrExitCase::OPEN_STATUSES)->whereExists(function ($w) use ($today) {
                $w->select(DB::raw(1))->from('hra_exit_tasks as t3')->whereColumn('t3.exit_case_id', 'c.id')->where('t3.status', 'open')->whereDate('t3.due_date', '<', $today);
            }))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->whereDate('c.last_working_day', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->whereDate('c.last_working_day', '<=', $d))
            ->when($filters['q'] ?? null, function ($q, $text) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text) . '%';
                $q->where(fn ($w) => $w->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            });
    }

    private function row(object $r): array
    {
        return [
            'id' => (int) $r->id, 'employee_id' => (int) $r->employee_id, 'employee_no' => $r->employee_no, 'employee_name' => $r->employee_name,
            'exit_type' => $r->exit_type, 'status' => $r->status, 'final_status' => $r->final_status, 'residence_outcome' => $r->residence_outcome,
            'request_date' => substr((string) $r->request_date, 0, 10), 'last_working_day' => substr((string) $r->last_working_day, 0, 10),
            'establishment_id' => $r->establishment_id ? (int) $r->establishment_id : null, 'establishment_name' => $r->establishment_name,
            'open_tasks' => (int) $r->open_tasks, 'total_tasks' => (int) $r->total_tasks, 'overdue_tasks' => (int) $r->overdue_tasks, 'settlement_status' => $this->can('view-hra-settlements') ? $r->settlement_status : null,
            'is_absconded' => $r->profile_status === 'absconded',
        ];
    }

    // ------------------------------------------------------------ export / import

    public function export()
    {
        if (!$this->can('view-hra-exit') || !$this->can('export-hra-employees')) {
            return $this->denied();
        }
        $format = request('format') === 'xlsx' ? 'xlsx' : 'csv';
        $rows = $this->listQuery($this->filters())->orderByDesc('c.last_working_day')->orderByDesc('c.id')->limit(20000)->get()->map(fn ($r) => $this->row($r));
        $head = ['Employee No', 'Name', 'Exit type', 'Status', 'Final status', 'Residence outcome', 'Request date', 'Last working day', 'Establishment', 'Open tasks', 'Overdue tasks'];
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
        $lines = $rows->map(fn ($r) => array_map($safe, [
            $r['employee_no'], $r['employee_name'], $r['exit_type'], $r['status'], $r['final_status'], $r['residence_outcome'], $r['request_date'],
            $r['last_working_day'], $r['establishment_name'], $r['open_tasks'], $r['overdue_tasks'],
        ]))->all();
        AuditLogger::record('hra_exit_export', 0, $this->cid(), null, ['export' => [null, count($lines) . ' rows']]);

        $name = 'hr-exits-' . now()->format('Ymd-His') . '.' . $format;
        if ($format === 'xlsx') {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet();
            foreach ([$head, ...$lines] as $r => $line) {
                foreach (array_values($line) as $c => $value) {
                    $sheet->setCellValueExplicit([$c + 1, $r + 1], (string) ($value ?? ''), DataType::TYPE_STRING);
                }
            }
            $tmp = tempnam(sys_get_temp_dir(), 'hra-exit-');
            (new Xlsx($book))->save($tmp);

            return response()->download($tmp, $name)->deleteFileAfterSend(true);
        }

        return response()->streamDownload(function () use ($head, $lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($lines as $line) {
                fputcsv($out, $line);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function mayImport(): bool
    {
        return $this->can('manage-hra-exit') && $this->can('import-hra-data') && $this->canSeeSensitive() && !$this->restricted();
    }

    public function import(ExitImportRequest $request, ExitImportService $service)
    {
        if (!$this->mayImport()) {
            return $this->denied();
        }
        $commit = $request->boolean('commit');
        try {
            $report = $service->run($request->file('file')->getRealPath(), $this->cid(), Auth::user(), $commit);
        } catch (\Throwable $e) {
            Log::error('HR exit import failed and was rolled back', ['exception' => get_class($e), 'company' => $this->cid()]);
            $message = __('The import failed and nothing was saved.');

            return $request->expectsJson() && !$request->header('X-Inertia') ? response()->json(['message' => $message], 500) : redirect()->route('hra.exits.index')->with('error', $message);
        }
        $mode = $commit ? 'import' : 'dry_run';
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['mode' => $mode, 'report' => $report]);
        }

        return redirect()->route('hra.exits.index')->with('hra_exit_import_report', ['mode' => $mode, 'report' => $report]);
    }

    // ------------------------------------------------------------ create / store / update

    public function create()
    {
        if (!$this->can('manage-hra-exit')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $linked = fn (string $column) => HrExitCase::forCompany($cid)->whereNotNull($column)->where('status', '!=', 'cancelled')->pluck($column)->all();
        $resignations = Resignation::where('created_by', $cid)->whereNotIn('id', $linked('resignation_id'))->orderByDesc('id')->limit(200)->get();
        $terminations = Termination::where('created_by', $cid)->whereNotIn('id', $linked('termination_id'))->orderByDesc('id')->limit(200)->get();
        $byUser = Employee::where('created_by', $cid)->whereIn('user_id', $resignations->pluck('employee_id')->merge($terminations->pluck('employee_id'))->unique())
            ->whereIn('id', $this->employeesQuery()->select('employees.id'))->with('user:id,name')->get()->keyBy('user_id');
        $defaults = ['employee_id' => null, 'exit_type' => null, 'request_date' => now()->toDateString(), 'last_working_day' => null, 'reason' => null, 'resignation_id' => null, 'termination_id' => null];
        foreach ([['resignation_id', $resignations, 'resignation', fn ($r) => $r->last_working_date?->toDateString()], ['termination_id', $terminations, 'termination', fn ($r) => $r->termination_date?->toDateString()]] as [$key, $set, $type, $day]) {
            $row = is_numeric(request($key)) ? $set->firstWhere('id', (int) request($key)) : null;
            if ($row && $byUser->has($row->employee_id)) {
                $defaults = [$key => $row->id, 'employee_id' => $byUser[$row->employee_id]->id, 'exit_type' => $type, 'last_working_day' => $day($row), 'reason' => $row->reason] + $defaults;
            }
        }

        return Inertia::render('HrAdvanced/Exits/Create', [
            'options' => [
                'employees' => $this->employeeOptions(), 'airports' => $this->masterOptions(['airport'])['airport'],
                'types' => HrExitCase::TYPES, 'outcomes' => HrExitCase::OUTCOMES,
                'resignations' => $resignations->filter(fn ($r) => $byUser->has($r->employee_id))->map(fn ($r) => [
                    'id' => $r->id, 'employee_id' => $byUser[$r->employee_id]->id, 'employee_no' => $byUser[$r->employee_id]->employee_id,
                    'employee_name' => $byUser[$r->employee_id]->user?->name, 'last_working_date' => $r->last_working_date?->toDateString(), 'reason' => $r->reason,
                ])->values(),
                'terminations' => $terminations->filter(fn ($r) => $byUser->has($r->employee_id))->map(fn ($r) => [
                    'id' => $r->id, 'employee_id' => $byUser[$r->employee_id]->id, 'employee_no' => $byUser[$r->employee_id]->employee_id,
                    'employee_name' => $byUser[$r->employee_id]->user?->name, 'termination_date' => $r->termination_date?->toDateString(), 'reason' => $r->reason,
                ])->values(),
            ],
            'defaults' => $defaults,
            'has_stored_signature' => $this->hasStoredSignature(),
            'settings' => [
                'clearance_open_days_before' => \Workdo\HrAdvanced\Services\Money\MoneySettings::number($cid, 'clearance_open_days_before'),
                'clearance_sla_days' => \Workdo\HrAdvanced\Services\Money\MoneySettings::number($cid, 'clearance_sla_days'),
            ],
        ]);
    }

    public function store(ExitStoreRequest $request)
    {
        if (!$this->can('manage-hra-exit')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $input = $request->safe()->except(['create_form', 'submit', 'signature_data', 'use_stored_signature']);
        $source = $request->filled('resignation_id') ? 'resignation' : ($request->filled('termination_id') ? 'termination' : null);
        if ($source) {
            // The employee comes from the old-module record; an explicit employee_id must be the same person (checked in the service).
            $recordId = $request->integer($source . '_id');
            $employee = $request->filled('employee_id') ? $this->employee($request->integer('employee_id')) : null;
            if (!$employee) {
                $row = $source === 'resignation' ? Resignation::where('created_by', $cid)->findOrFail($recordId) : Termination::where('created_by', $cid)->findOrFail($recordId);
                $employee = $this->employee(Employee::where('created_by', $cid)->where('user_id', $row->employee_id)->firstOrFail()->id);
            }
        } else {
            if (!$request->filled('employee_id')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['employee_id' => __('Choose an employee.')]);
            }
            $employee = $this->employee($request->integer('employee_id'));
        }
        $signature = $request->only(['signature_data', 'use_stored_signature']);
        if ($request->boolean('submit')) {
            $this->signatures->assertUsable(Auth::user(), $cid, $signature);
        }
        $case = DB::transaction(function () use ($cid, $employee, $input, $request, $signature) {
            $case = $this->exits->create($cid, Auth::user(), $employee, $input, $request->has('create_form') ? $request->boolean('create_form') : true);
            if ($request->boolean('submit')) {
                $this->exits->submitCancellation($cid, Auth::user(), $case, $signature);
            }

            return $case->fresh();
        });
        if ($request->expectsJson()) {
            return response()->json(['id' => $case->id, 'status' => $case->status], 201);
        }

        return redirect()->route('hra.exits.show', $case->id)->with('success', __('The exit case has been created.'));
    }

    public function update(ExitStoreRequest $request, int $case)
    {
        if (!$this->can('manage-hra-exit')) {
            return $this->denied();
        }
        $model = $this->caseOrFail($case);
        $this->exits->update($this->cid(), Auth::user(), $model, $request->safe()->only(['exit_type', 'residence_outcome', 'request_date', 'last_working_day', 'reason', 'destination', 'airport_id', 'hr_notes']));

        return back()->with('success', __('Saved.'));
    }

    // ------------------------------------------------------------ show

    public function show(int $case)
    {
        if (!$this->can('view-hra-exit')) {
            return $this->denied();
        }
        $model = $this->caseOrFail($case);
        $cid = $this->cid();
        $employee = Employee::with('user:id,name')->where('created_by', $cid)->findOrFail($model->employee_id);
        $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $employee->id)->first();
        $lookup = $this->lookups->forEmployee($cid, $employee);
        $names = fn (?int $id) => $id ? DB::table('users')->where('id', $id)->value('name') : null;
        $airport = $model->airport_id ? DB::table('hra_masters')->where('id', $model->airport_id)->where('created_by', $cid)->first(['id', 'name_en', 'name_ar']) : null;
        $formRef = function (?int $id) use ($cid) {
            $form = $id ? HrFormRequest::forCompany($cid)->find($id) : null;

            return $form ? ['id' => $form->id, 'number' => $form->number, 'status' => $form->status, 'url' => $this->can('view-hra-forms') ? route('hra.forms.show', $form->id) : null] : null;
        };
        $tasks = HrExitTask::forCompany($cid)->where('exit_case_id', $model->id)->orderByRaw("case status when 'open' then 0 else 1 end")->orderBy('due_date')->orderBy('id')->get();
        $events = HrExitEvent::forCompany($cid)->where('exit_case_id', $model->id)->orderByDesc('id')->limit(200)->get();
        $settlement = $this->can('view-hra-settlements') ? HrSettlement::forCompany($cid)->where('exit_case_id', $model->id)->first() : null;
        $open = $model->isOpen();
        $manage = $this->can('manage-hra-exit');
        $clearanceForm = $model->clearance_form_request_id ? HrFormRequest::forCompany($cid)->find($model->clearance_form_request_id) : null;
        $liveClearance = $clearanceForm && in_array($clearanceForm->status, ['submitted', 'in_approval', 'returned', 'approved'], true);
        $posted = $settlement && $settlement->status === 'posted';

        return Inertia::render('HrAdvanced/Exits/Show', [
            'case' => [
                'id' => $model->id, 'status' => $model->status, 'exit_type' => $model->exit_type, 'residence_outcome' => $model->residence_outcome,
                'request_date' => $model->request_date?->toDateString(), 'last_working_day' => $model->last_working_day?->toDateString(), 'reason' => $model->reason,
                'destination' => $model->destination, 'airport' => $airport, 'hr_notes' => $model->hr_notes, 'clearance_opens_on' => $model->clearance_opens_on?->toDateString(),
                'absconded_on' => $model->absconded_on?->toDateString(), 'absconded_reason' => $model->absconded_reason, 'final_status' => $model->final_status,
                'closed_at' => $model->closed_at?->format('Y-m-d H:i'), 'closed_by_name' => $names($model->closed_by), 'closed_note' => $model->closed_note,
                'cancelled_reason' => $model->cancelled_reason, 'settlement_waived_reason' => $model->settlement_waived_reason,
                'clearance_override_reason' => $model->clearance_override_reason, 'resignation_id' => $model->resignation_id, 'termination_id' => $model->termination_id,
                'handover' => [
                    'text' => $model->handover_note_text, 'signed_at' => $model->handover_note_signed_at?->format('Y-m-d H:i'), 'signed_by_name' => $names($model->handover_note_signed_by),
                    'file_name' => $model->handover_note_name, 'has_file' => (bool) $model->handover_note_path,
                ],
            ],
            'employee' => [
                'id' => $employee->id, 'employee_no' => $employee->employee_id, 'name' => $employee->user?->name, 'profile_status' => $profile?->status,
                'establishment_name' => $lookup['establishment'], 'job_title' => $lookup['job_title'], 'department' => $lookup['department'], 'joining_date' => $lookup['joining_date'],
                'profile_url' => $this->can('view-hra-profiles') ? route('hra.employees.show', $employee->id) : null,
            ],
            'forms' => ['cancellation' => $formRef($model->cancellation_form_request_id), 'clearance' => $formRef($model->clearance_form_request_id)],
            'tasks' => $tasks->map(fn (HrExitTask $t) => [
                'id' => $t->id, 'kind' => $t->kind, 'section' => $t->section, 'title' => $t->title, 'due_date' => $t->due_date?->toDateString(), 'status' => $t->status,
                'overdue' => $t->isOverdue(), 'completed_at' => $t->completed_at?->format('Y-m-d H:i'), 'completed_by_name' => $names($t->completed_by), 'completed_note' => $t->completed_note,
            ])->values(),
            'open_orders' => $this->openOrders->forEmployee($cid, $employee),
            'overdue_tasks' => $tasks->filter(fn (HrExitTask $t) => $t->isOverdue())->count(),
            'timeline' => $events->map(fn (HrExitEvent $e) => [
                'id' => $e->id, 'action' => $e->action, 'actor_name' => $names($e->actor_user_id), 'note' => $e->note, 'created_at' => $e->created_at?->format('Y-m-d H:i'),
            ])->values(),
            'settlement' => $settlement ? $this->settlements->present($settlement, !$this->canSeeSensitive()) : null,
            'settlement_url' => $settlement ? route('hra.settlements.show', $settlement->id) : null,
            'actions' => [
                'can_edit' => $manage && $model->status === 'draft',
                'can_submit_cancellation' => $manage && $model->status === 'draft',
                'can_open_clearance' => $manage && in_array($model->status, ['draft', 'in_approval', 'clearance'], true) && !$liveClearance,
                'can_mark_absconded' => $manage && $open && $profile?->status !== 'absconded',
                'can_found' => $manage && $open && $profile?->status === 'absconded' && $model->exit_type === 'absconded',
                'can_close' => $manage && in_array($model->status, ['clearance', 'settlement'], true),
                'can_override_close' => $this->can('override-hra-exit-close'),
                'can_cancel' => $manage && $open && !$posted,
                'can_confirm_handover' => $manage && $open,
                'can_add_task' => $manage && $open,
                'can_complete_tasks' => $manage && $open,
                'can_calculate_settlement' => $this->can('manage-hra-settlements') && in_array($model->status, ['clearance', 'settlement'], true) && (!$settlement || $settlement->isEditable()),
                'can_download_handover' => $model->handover_note_path && $this->canSeeSensitive(),
            ],
            'options' => [
                'final_statuses' => HrExitCase::FINAL_STATUSES, 'default_final_status' => $model->residence_outcome === 'change_employer' ? 'transferred' : 'cancelled',
                'airports' => $this->masterOptions(['airport'])['airport'],
            ],
            'has_stored_signature' => $this->hasStoredSignature(),
            'permissions' => ['manage' => $manage, 'view_settlements' => $this->can('view-hra-settlements'), 'manage_settlements' => $this->can('manage-hra-settlements')],
        ]);
    }

    // ------------------------------------------------------------ actions

    public function submitCancellation(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate(['signature_data' => ['nullable', 'string', 'max:500000'], 'use_stored_signature' => ['nullable', 'boolean']]);
        $this->exits->submitCancellation($this->cid(), Auth::user(), $this->caseOrFail($case), $data);

        return back()->with('success', __('The cancellation request has been submitted.'));
    }

    public function openClearance(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate(['submit' => ['nullable', 'boolean'], 'signature_data' => ['nullable', 'string', 'max:500000'], 'use_stored_signature' => ['nullable', 'boolean']]);
        $signature = $request->boolean('submit') ? ['signature_data' => $data['signature_data'] ?? null, 'use_stored_signature' => $request->boolean('use_stored_signature')] : null;
        $this->exits->openClearance($this->cid(), Auth::user(), $this->caseOrFail($case), $signature);

        return back()->with('success', __('The clearance has been opened.'));
    }

    public function markAbsconded(Request $request)
    {
        $this->mustManage();
        $data = $request->validate(['employee_id' => ['required', 'integer'], 'date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000']]);
        $case = $this->absconded->mark($this->cid(), Auth::user(), $this->employee($data['employee_id']), $data['date'], $data['reason']);

        return redirect()->route('hra.exits.show', $case->id)->with('success', __('The employee has been marked as absconded.'));
    }

    public function found(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $model = $this->caseOrFail($case);
        $this->absconded->unmark($this->cid(), Auth::user(), $this->employee($model->employee_id), $data['reason']);

        return redirect()->route('hra.exits.show', $model->id)->with('success', __('The employee has been marked as found.'));
    }

    public function close(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate([
            'final_status' => ['nullable', 'in:cancelled,transferred'], 'note' => ['nullable', 'string', 'max:2000'],
            'settlement_waived_reason' => ['nullable', 'string', 'max:2000'], 'clearance_override_reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->exits->close($this->cid(), Auth::user(), $this->caseOrFail($case), array_filter($data, fn ($v) => $v !== null));

        return back()->with('success', __('The exit case has been closed.'));
    }

    public function cancel(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->exits->cancel($this->cid(), Auth::user(), $this->caseOrFail($case), $data['reason']);

        return back()->with('success', __('The exit case has been cancelled.'));
    }

    public function addTask(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate(['title' => ['required', 'string', 'max:190'], 'due_date' => ['nullable', 'date']]);
        $this->exits->addManualTask($this->cid(), Auth::user(), $this->caseOrFail($case), $data['title'], $data['due_date'] ?? null);

        return back()->with('success', __('The task has been added.'));
    }

    public function completeTask(Request $request, int $case, int $task)
    {
        $this->mustManage();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $model = $this->caseOrFail($case);
        $row = HrExitTask::forCompany($this->cid())->where('exit_case_id', $model->id)->findOrFail($task);
        $this->exits->completeTask($this->cid(), Auth::user(), $model, $row, $data['note'] ?? null);

        return back()->with('success', __('The task has been completed.'));
    }

    public function confirmHandover(Request $request, int $case)
    {
        $this->mustManage();
        $data = $request->validate(['note' => ['required', 'string', 'max:2000'], 'file' => ['nullable', 'file', 'max:' . ExitCaseService::HANDOVER_MAX_KB]]);
        $this->exits->confirmHandoverNote($this->cid(), Auth::user(), $this->caseOrFail($case), $data['note'], $request->file('file'));

        return back()->with('success', __('The handover note has been confirmed.'));
    }

    public function handoverFile(int $case)
    {
        if (!$this->can('view-hra-exit') || !$this->canSeeSensitive()) {
            return $this->denied();
        }
        $model = $this->caseOrFail($case);
        abort_unless($model->handover_note_path && Storage::disk('local')->exists($model->handover_note_path), 404);

        return $this->scanDownload($model->handover_note_path, $model->handover_note_name, 'Exit #' . $model->id, get_class($model), $model->id, $model->employee_id ?? null);
    }

    // ------------------------------------------------------------ helpers

    private function mustManage(): void
    {
        abort_unless($this->can('manage-hra-exit'), 403);
    }

    /** Case of this company whose employee the user may reach (establishment scope). */
    private function caseOrFail(int $id): HrExitCase
    {
        return HrExitCase::forCompany($this->cid())->whereIn('employee_id', $this->employeesQuery()->select('employees.id'))->findOrFail($id);
    }

    /** Active employees (not left) with no open exit case. */
    private function employeeOptions(): array
    {
        $cid = $this->cid();

        return $this->employeesQuery()->leftJoin('users as u', 'u.id', '=', 'employees.user_id')
            ->whereNotIn('employees.id', HrExitCase::forCompany($cid)->open()->select('employee_id'))
            ->whereNotIn('employees.id', HrEmployeeProfile::forCompany($cid)->whereIn('status', ['cancelled', 'transferred'])->select('employee_id'))
            ->orderBy('employees.employee_id')->limit(3000)->get(['employees.id', 'employees.employee_id as employee_no', 'u.name'])
            ->map(fn ($e) => ['id' => (int) $e->id, 'employee_no' => $e->employee_no, 'name' => $e->name])->all();
    }

    private function hasStoredSignature(): bool
    {
        return $this->signatures->stored(Auth::user(), $this->cid()) !== null;
    }
}
