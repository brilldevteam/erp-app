<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\HrAdvanced\Http\Requests\LoanAdjustmentRequest;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\Money\LoanAdjustmentService;
use Workdo\HrAdvanced\Services\Money\LoanBalanceService;
use Workdo\HrAdvanced\Services\Money\LoanPayrollService;

/**
 * Loans (Release 4). A loan record is created by the final approval of a loan form (see FormPostingService) or by the loans import.
 * {loan} in every URL is hra_loans.id; employee_id is employees.id. Money is a number with 2 decimals (QAR or the company currency).
 * Without view-hra-sensitive-data every money figure (amounts, instalments, balances, event amounts, summary totals) is the string "****"
 * instead of a number; counts, dates and statuses stay. Users limited to establishments only reach loans of employees of those establishments; a loan of another company is a 404.
 * Only users with view-hra-loans see loans (an employee does not see their own loans here). Validation failures are normal Laravel errors
 * (field => message), never 500. Every read first reconciles the loans with payroll (instalments payroll deducted become paid, a closed loan
 * reopens when payroll is deleted).
 *
 * Status: active | closed | written_off | settled_early | moved_to_settlement | cancelled.
 * Instalment status: scheduled (not handed to payroll yet) | posted (a pending payroll item exists) | paid (deducted by payroll) | skipped | written_off | settled | cancelled.
 *
 * LoanRow: {id, employee_id, employee_no, name, establishment: {name_en, name_ar}|null, approved_amount, monthly_instalment, instalment_count,
 *           paid_count, start_month 'Y-m-d', approved_on|null, balance, status, is_imported, form: {id, number}|null}
 *
 * index GET hra.loans.index (/hr-advanced/loans) -> Inertia 'HrAdvanced/Loans/Index'   needs view-hra-loans
 *   props: rows: paginator<LoanRow>,
 *          filters: {status, q (employee number, name or form number), employee_id|null, establishment_id|null, per_page, sort, direction},
 *          summary: {open_count, open_balance, arrears_count (open loans with an unpaid instalment before this month), closed_count, imported_count},
 *          options: {statuses: string[], establishments: Array<{id, name_en, name_ar}>, employees: Array<{id, employee_no, name}>},
 *          permissions: {manage, approve_adjustments, export, import, manage_settings, view_forms},
 *          import_report: object|null, import_mode: 'dry_run'|'import'|null  (the report of the last import POST, shown once; shape: see LoanImportController)
 *   sort: sort=approved_on|approved_amount|balance|start_month|created_at, direction=asc|desc (default newest first)
 * show GET hra.loans.show ({loan}) -> 'HrAdvanced/Loans/Show'   needs view-hra-loans
 *   props: loan: {id, status, approved_amount, requested_amount|null, monthly_instalment, instalment_count, start_month, approved_on|null, balance,
 *            paid_amount, written_off_amount, reason|null, notes|null, approver_notes|null, consent_at|null 'Y-m-d H:i', is_imported, closed_at|null,
 *            settlement_id|null, created_at},
 *          employee: {id, employee_no, name, establishment: {id, name_en, name_ar}|null},
 *          form: {id, number}|null, instalments: Array<{id, sequence, due_month, amount, kind: regular|early_settlement, status, paid_at|null,
 *            skip_reason|null, payroll_item: {id, status, period_date}|null}>,
 *          events: Array<{id, action, amount|null, reason|null, actor_name|null, created_at 'Y-m-d H:i'}> (newest last),
 *          employee_balance: {open_balance, frozen_balance, outstanding_balance, open_loans_count, next_instalment|null, two_years_count, two_years_total},
 *          permissions: {skip, reschedule, early_settle, write_off, cancel, move_to_settlement, view_form}   (already combined with the loan state)
 * employee GET hra.loans.employee ({employee}) -> JSON   needs view-hra-loans (employee inside the user's establishments, else 404)
 *   {open_balance, frozen_balance, outstanding_balance, open_loans_count, next_instalment: {loan_id, due_month, amount}|null,
 *    last_two_years: Array<{loan_id, date, amount, balance, status}>, two_years_count, two_years_total}   (for the employee profile page)
 * Adjustments (all POST, redirect back with flash; each needs a reason; also written to the loan's event log and the HR audit log):
 *   skip      hra.loans.skip       ({loan}/instalments/{instalment}/skip)       manage-hra-loans. Body: reason. The instalment is not deducted; one is added at the end.
 *   reschedule hra.loans.reschedule ({loan}/instalments/{instalment}/reschedule) manage-hra-loans. Body: due_month ('YYYY-MM'), reason. Not before this month.
 *   early settle hra.loans.early-settle ({loan}/early-settle)                    manage-hra-loans (cash also needs approve-hra-loan-adjustments). Body: via (payroll|cash), reason, reference (required for cash).
 *   write off hra.loans.write-off  ({loan}/write-off)                           approve-hra-loan-adjustments. Body: reason.
 *   cancel    hra.loans.cancel     ({loan}/cancel)                              approve-hra-loan-adjustments. Body: reason. Only a loan with nothing deducted.
 *   move      hra.loans.move-to-settlement ({loan}/move-to-settlement)          approve-hra-loan-adjustments. Body: reason. Freezes the balance for the final settlement.
 *   A deducted (paid) or payroll-posted instalment is refused with errors.instalment.
 * export GET hra.loans.export (/hr-advanced/loans/export?format=csv|xlsx + the index filters) -> file   needs export-hra-loans and view-hra-loans
 *   Money columns are "****" unless the user has view-hra-sensitive-data. Logged in the audit log.
 */
class LoanController extends HrAdvancedController
{
    public const SORTS = ['approved_on' => 'l.approved_on', 'approved_amount' => 'l.approved_amount', 'balance' => 'l.balance', 'start_month' => 'l.start_month', 'created_at' => 'l.created_at'];

    public function __construct(
        private LoanPayrollService $payroll,
        private LoanBalanceService $balances,
        private LoanAdjustmentService $adjustments,
    ) {
    }

    public function index()
    {
        if (!$this->can('view-hra-loans')) {
            return $this->denied();
        }
        $this->reconcile();
        $filters = $this->filters();
        [$sort, $direction] = $this->sortBy(array_keys(self::SORTS), 'created_at');
        $rows = $this->listQuery($filters)
            ->orderBy(self::SORTS[$sort], request('sort') ? $direction : 'desc')->orderByDesc('l.id')
            ->select($this->listColumns())->paginate($this->paginationSize())->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($r) => $this->row($r)));

        $monthStart = now()->startOfMonth()->toDateString();
        $open = fn () => $this->baseQuery()->where(fn ($w) => $w->where('l.status', 'active')->orWhere(fn ($x) => $x->where('l.status', 'settled_early')->where('l.balance', '>', 0)));
        $summary = [
            'open_count' => $open()->count(),
            'open_balance' => $this->mask(round((float) $open()->sum('l.balance'), 2)),
            'arrears_count' => $open()->whereExists(fn ($q) => $q->select(DB::raw(1))->from('hra_loan_instalments as i')->whereColumn('i.loan_id', 'l.id')
                ->whereIn('i.status', HrLoanInstalment::UNPAID)->where('i.due_month', '<', $monthStart))->count(),
            'closed_count' => $this->baseQuery()->whereIn('l.status', ['closed', 'settled_early'])->where('l.balance', '<=', 0)->count(),
            'imported_count' => $this->baseQuery()->where('l.is_imported', true)->count(),
        ];

        return Inertia::render('HrAdvanced/Loans/Index', [
            'rows' => $rows,
            'filters' => $filters + ['per_page' => $this->paginationSize(), 'sort' => $sort, 'direction' => request('sort') ? $direction : 'desc'],
            'summary' => $summary,
            'options' => [
                'statuses' => HrLoan::STATUSES, 'establishments' => $this->establishmentOptions(),
                'employees' => $this->employeesQuery()->leftJoin('users as u', 'u.id', '=', 'employees.user_id')->whereExists(fn ($q) => $q->select(DB::raw(1))->from('hra_loans as hl')->whereColumn('hl.employee_id', 'employees.id'))
                    ->orderBy('employees.employee_id')->limit(3000)->get(['employees.id', 'employees.employee_id as employee_no', 'u.name'])
                    ->map(fn ($e) => ['id' => $e->id, 'employee_no' => $e->employee_no, 'name' => $e->name])->all(),
            ],
            'permissions' => [
                'manage' => $this->can('manage-hra-loans'), 'approve_adjustments' => $this->can('approve-hra-loan-adjustments'), 'export' => $this->can('export-hra-loans'),
                'import' => $this->importAllowed(), 'manage_settings' => $this->can('manage-hra-money-settings'), 'view_forms' => $this->can('view-hra-forms'),
            ],
            'import_report' => ($last = session()->pull('hra_loan_import_report'))['report'] ?? null,
            'import_mode' => $last['mode'] ?? null,
        ]);
    }

    public function show(int $loan)
    {
        if (!$this->can('view-hra-loans')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $this->reconcile();
        $model = $this->loanOrFail($loan);
        $employee = $this->employee($model->employee_id);
        $employee->load('user:id,name');
        $est = DB::table('hra_employee_profiles as hp')->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->where('hp.employee_id', $employee->id)->where('hp.created_by', $cid)->first(['es.id as est_id', 'es.name_en', 'es.name_ar']);
        $form = $model->form_request_id ? DB::table('hra_form_requests')->where('id', $model->form_request_id)->where('created_by', $cid)->first(['id', 'number']) : null;

        $instalments = HrLoanInstalment::forCompany($cid)->where('loan_id', $model->id)->orderBy('due_month')->orderBy('sequence')->get();
        $items = DB::table('hra_payroll_items')->where('created_by', $cid)->whereIn('id', $instalments->pluck('payroll_item_id')->filter()->all())->get(['id', 'status', 'period_date'])->keyBy('id');
        $names = DB::table('users')->whereIn('id', $model->events()->pluck('actor_user_id')->filter()->unique()->all())->pluck('name', 'id');
        $paid = round((float) $instalments->where('status', 'paid')->sum('amount'), 2);
        $writtenOff = round((float) $instalments->where('status', 'written_off')->sum('amount'), 2);
        $open = $model->isOpen();

        return Inertia::render('HrAdvanced/Loans/Show', [
            'loan' => [
                'id' => $model->id, 'status' => $model->status, 'approved_amount' => $this->mask((float) $model->approved_amount),
                'requested_amount' => $model->requested_amount !== null ? $this->mask((float) $model->requested_amount) : null,
                'monthly_instalment' => $this->mask((float) $model->monthly_instalment), 'instalment_count' => (int) $model->instalment_count,
                'start_month' => $model->start_month->format('Y-m-d'), 'approved_on' => $model->approved_on?->format('Y-m-d'), 'balance' => $this->mask((float) $model->balance),
                'paid_amount' => $this->mask($paid), 'written_off_amount' => $this->mask($writtenOff), 'reason' => $model->reason, 'notes' => $model->notes, 'approver_notes' => $model->approver_notes,
                'consent_at' => $model->consent_at?->format('Y-m-d H:i'), 'is_imported' => (bool) $model->is_imported,
                'closed_at' => $model->closed_at?->format('Y-m-d H:i'), 'settlement_id' => $model->settlement_id, 'created_at' => $model->created_at?->format('Y-m-d H:i'),
            ],
            'employee' => [
                'id' => $employee->id, 'employee_no' => $employee->employee_id, 'name' => $employee->user?->name,
                'establishment' => $est && $est->est_id ? ['id' => $est->est_id, 'name_en' => $est->name_en, 'name_ar' => $est->name_ar] : null,
            ],
            'form' => $form ? ['id' => $form->id, 'number' => $form->number] : null,
            'instalments' => $instalments->map(fn ($i) => [
                'id' => $i->id, 'sequence' => $i->sequence, 'due_month' => $i->due_month->format('Y-m-d'), 'amount' => $this->mask((float) $i->amount), 'kind' => $i->kind, 'status' => $i->status,
                'paid_at' => $i->paid_at?->format('Y-m-d H:i'), 'skip_reason' => $i->skip_reason,
                'payroll_item' => ($item = $items->get($i->payroll_item_id)) ? ['id' => $item->id, 'status' => $item->status, 'period_date' => substr((string) $item->period_date, 0, 10)] : null,
            ])->values(),
            'events' => $model->events()->get()->map(fn ($e) => [
                'id' => $e->id, 'action' => $e->action, 'amount' => $e->amount !== null ? $this->mask((float) $e->amount) : null, 'reason' => $e->reason,
                'actor_name' => $e->actor_user_id ? ($names[$e->actor_user_id] ?? null) : null, 'created_at' => $e->created_at?->format('Y-m-d H:i'),
            ])->values(),
            'employee_balance' => collect($this->maskedSummary($this->balances->forEmployee($cid, $employee->id)))->except('last_two_years')->all(),
            'permissions' => [
                'skip' => $open && $this->can('manage-hra-loans'), 'reschedule' => $open && $this->can('manage-hra-loans'),
                'early_settle' => $open && $model->status === 'active' && $this->can('manage-hra-loans'),
                'write_off' => $open && $this->can('approve-hra-loan-adjustments'),
                'cancel' => $model->status === 'active' && $paid <= 0 && $this->can('approve-hra-loan-adjustments'),
                'move_to_settlement' => $open && $this->can('approve-hra-loan-adjustments'),
                'view_form' => (bool) $form && $this->can('view-hra-forms'),
            ],
        ]);
    }

    public function employeeSummary(int $employee)
    {
        if (!$this->can('view-hra-loans')) {
            return response()->json(['message' => __('Permission denied')], 403);
        }
        $row = $this->employee($employee);

        return response()->json($this->maskedSummary($this->balances->forEmployee($this->cid(), $row->id)));
    }

    // ------------------------------------------------------------ adjustments

    public function skip(LoanAdjustmentRequest $request, int $loan, int $instalment)
    {
        if (!$this->can('manage-hra-loans')) {
            return $this->denied();
        }
        $this->adjustments->skip($this->cid(), Auth::user(), $this->loanOrFail($loan)->id, $instalment, $request->validated('reason'));

        return back()->with('success', __('The instalment has been skipped and added at the end of the schedule.'));
    }

    public function reschedule(LoanAdjustmentRequest $request, int $loan, int $instalment)
    {
        if (!$this->can('manage-hra-loans')) {
            return $this->denied();
        }
        $this->adjustments->reschedule($this->cid(), Auth::user(), $this->loanOrFail($loan)->id, $instalment, (string) $request->validated('due_month'), $request->validated('reason'));

        return back()->with('success', __('The instalment has been rescheduled.'));
    }

    public function earlySettle(LoanAdjustmentRequest $request, int $loan)
    {
        if (!$this->can('manage-hra-loans')) {
            return $this->denied();
        }
        $data = $request->validated();
        if (($data['via'] ?? 'payroll') === 'cash' && !$this->can('approve-hra-loan-adjustments')) {
            return $this->denied();
        }
        $this->adjustments->earlySettle($this->cid(), Auth::user(), $this->loanOrFail($loan)->id, $data['reason'], $data['via'] ?? 'payroll', $data['reference'] ?? null);

        return back()->with('success', __('The early settlement has been recorded.'));
    }

    public function writeOff(LoanAdjustmentRequest $request, int $loan)
    {
        if (!$this->can('approve-hra-loan-adjustments')) {
            return $this->denied();
        }
        $this->adjustments->writeOff($this->cid(), Auth::user(), $this->loanOrFail($loan)->id, $request->validated('reason'));

        return back()->with('success', __('The loan balance has been written off.'));
    }

    public function cancel(LoanAdjustmentRequest $request, int $loan)
    {
        if (!$this->can('approve-hra-loan-adjustments')) {
            return $this->denied();
        }
        $this->adjustments->cancel($this->cid(), Auth::user(), $this->loanOrFail($loan)->id, $request->validated('reason'));

        return back()->with('success', __('The loan has been cancelled.'));
    }

    public function moveToSettlement(LoanAdjustmentRequest $request, int $loan)
    {
        if (!$this->can('approve-hra-loan-adjustments')) {
            return $this->denied();
        }
        $this->adjustments->moveToSettlement($this->cid(), Auth::user(), $this->loanOrFail($loan)->id, $request->validated('reason'));

        return back()->with('success', __('The loan balance has been moved to the final settlement.'));
    }

    // ------------------------------------------------------------ export

    public function export()
    {
        if (!$this->can('export-hra-loans') || !$this->can('view-hra-loans')) {
            return $this->denied();
        }
        $this->reconcile();
        $format = request('format') === 'xlsx' ? 'xlsx' : 'csv';
        $sensitive = $this->canSeeSensitive();
        $rows = $this->listQuery($this->filters())->orderBy('l.id')->limit(20000)->select($this->listColumns())->get();

        $head = ['Employee No', 'Name', 'Status', 'Approved on', 'Approved amount', 'Monthly instalment', 'Instalments', 'Paid instalments', 'Start month', 'Balance', 'Imported', 'Form'];
        // Cells starting with = + - @ would run as formulas in Excel: neutralise them.
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
        $money = fn ($v) => $sensitive ? round((float) $v, 2) : '****';
        $lines = $rows->map(fn ($r) => array_map($safe, [
            $r->employee_no, $r->name, $r->status, $r->approved_on ? substr((string) $r->approved_on, 0, 10) : '', $money($r->approved_amount), $money($r->monthly_instalment),
            (int) $r->instalment_count, (int) $r->paid_count, substr((string) $r->start_month, 0, 10), $money($r->balance), $r->is_imported ? 'yes' : 'no', $r->form_number ?? '',
        ]))->all();

        AuditLogger::record('hra_export', 0, $this->cid(), null, ['export_loans' => [null, count($lines) . ' rows' . ($sensitive ? '' : ' (masked)')]]);

        $name = 'hr-loans-' . now()->format('Ymd-His') . '.' . $format;
        if ($format === 'xlsx') {
            $book = new Spreadsheet();
            $book->getActiveSheet()->fromArray([$head, ...$lines], null, 'A1');
            $tmp = tempnam(sys_get_temp_dir(), 'hra-loans-');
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

    // ------------------------------------------------------------ helpers

    /** A money figure for the screen: the number, or "****" for a user without view-hra-sensitive-data. */
    private function mask(float $value): float|string
    {
        return $this->canSeeSensitive() ? $value : '****';
    }

    /** The employee loan summary with every money figure masked when needed (counts and dates stay). */
    private function maskedSummary(array $summary): array
    {
        if ($this->canSeeSensitive()) {
            return $summary;
        }
        foreach (['open_balance', 'frozen_balance', 'outstanding_balance', 'two_years_total'] as $key) {
            $summary[$key] = '****';
        }
        if (!empty($summary['next_instalment'])) {
            $summary['next_instalment']['amount'] = '****';
        }
        $summary['last_two_years'] = array_map(fn ($row) => ['amount' => '****', 'balance' => '****'] + $row, $summary['last_two_years'] ?? []);

        return $summary;
    }

    /** The loan of this company that the user may reach (establishment scope); 404 otherwise. */
    private function loanOrFail(int $id): HrLoan
    {
        $loan = HrLoan::forCompany($this->cid())->findOrFail($id);
        $this->employee($loan->employee_id);

        return $loan;
    }

    /** Payroll may have deducted or reversed instalments since the last visit; a failure here must not break the page. */
    private function reconcile(): void
    {
        try {
            $this->payroll->syncFromPayroll($this->cid());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function importAllowed(): bool
    {
        return $this->can('import-hra-data') && $this->can('manage-hra-loans') && $this->canSeeSensitive() && !$this->restricted();
    }

    private function filters(): array
    {
        $status = in_array(request('status'), HrLoan::STATUSES, true) ? request('status') : '';

        return [
            'status' => $status,
            'q' => trim((string) request('q', '')) ?: null,
            'employee_id' => is_numeric(request('employee_id')) ? (int) request('employee_id') : null,
            'establishment_id' => is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null,
        ];
    }

    /** loans + employee + user + profile + establishment + form, tenant and establishment scoped. */
    private function baseQuery()
    {
        $cid = $this->cid();
        $query = DB::table('hra_loans as l')
            ->join('employees as e', 'e.id', '=', 'l.employee_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->leftJoin('hra_form_requests as f', 'f.id', '=', 'l.form_request_id')
            ->where('l.created_by', $cid)->where('e.created_by', $cid);
        EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');

        return $query;
    }

    private function listQuery(array $filters)
    {
        return $this->baseQuery()
            ->when($filters['status'], fn ($w) => $w->where('l.status', $filters['status']))
            ->when($filters['employee_id'], fn ($w) => $w->where('l.employee_id', $filters['employee_id']))
            ->when($filters['establishment_id'], fn ($w) => $w->where('hp.establishment_id', $filters['establishment_id']))
            ->when($filters['q'], function ($w) use ($filters) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
                $w->where(fn ($x) => $x->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like)->orWhere('f.number', 'like', $like));
            });
    }

    private function listColumns(): array
    {
        return [
            'l.id', 'l.employee_id', 'e.employee_id as employee_no', 'u.name', 'es.name_en as est_en', 'es.name_ar as est_ar', 'l.approved_amount', 'l.monthly_instalment',
            'l.instalment_count', 'l.start_month', 'l.approved_on', 'l.balance', 'l.status', 'l.is_imported', 'f.id as form_id', 'f.number as form_number',
            DB::raw("(select count(*) from hra_loan_instalments i where i.loan_id = l.id and i.status = 'paid') as paid_count"),
        ];
    }

    private function row($r): array
    {
        return [
            'id' => $r->id, 'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'name' => $r->name,
            'establishment' => $r->est_en ? ['name_en' => $r->est_en, 'name_ar' => $r->est_ar] : null,
            'approved_amount' => $this->mask((float) $r->approved_amount), 'monthly_instalment' => $this->mask((float) $r->monthly_instalment), 'instalment_count' => (int) $r->instalment_count,
            'paid_count' => (int) $r->paid_count, 'start_month' => substr((string) $r->start_month, 0, 10), 'approved_on' => $r->approved_on ? substr((string) $r->approved_on, 0, 10) : null,
            'balance' => $this->mask((float) $r->balance), 'status' => $r->status, 'is_imported' => (bool) $r->is_imported,
            'form' => $r->form_id ? ['id' => $r->form_id, 'number' => $r->form_number] : null,
        ];
    }
}
