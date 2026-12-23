<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrAuditLog;

/**
 * Audit log viewer (view-hra-audit-log). Sensitive values are stored masked, so they are masked here for everyone.
 *
 * index GET hra.audit.index -> Inertia 'HrAdvanced/Audit/Index'
 *   props: logs: paginator {data: Array<{id, employee_id|null, employee_label|null, record: string (e.g. HrEmployeeProfile), record_label (e.g. Profile,
 *            Document), record_id, field, field_label (readable, translated); old_value/new_value are readable too: *_id fields show the name,
 *            sensitive values stay '****',
 *            old_value|null, new_value|null, changed_by|null, changed_by_name|null, ip|null, created_at 'Y-m-d H:i:s'}>, ...},
 *          filters: {employee_id, date_from, date_to, field, per_page}, employee: {id, employee_no, name}|null
 *   A user limited to some establishments only sees entries of employees in those establishments.
 */
class AuditLogController extends HrAdvancedController
{
    private const RECORDS = [
        'HrEmployeeProfile' => 'Profile', 'HrDocument' => 'Document', 'Employee' => 'Employee', 'User' => 'User login',
        'hra_export' => 'Export', 'HrDocumentType' => 'Document type',
        'HrLeavePolicy' => 'Leave policy', 'HrLeaveDetail' => 'Leave details', 'HrExitCase' => 'Exit case', 'HrSettlement' => 'Settlement',
    ];

    private const FIELDS = [
        'name_ar' => 'Arabic name', 'file_no' => 'File number', 'salary_no' => 'Salary number', 'status' => 'Status', 'exit_permission' => 'Exit permission',
        'superior_employee_id' => 'Direct superior', 'grade_id' => 'Grade', 'establishment_id' => 'Establishment', 'work_location_id' => 'Work location',
        'job_title_id' => 'Job title', 'id_profession_id' => 'Profession on ID', 'nationality_id' => 'Nationality', 'branch_id' => 'Branch',
        'department_id' => 'Department', 'designation_id' => 'Designation', 'document_type_id' => 'Document type',
        'accommodation_allowance' => 'Accommodation allowance', 'transport_allowance' => 'Transport allowance', 'other_allowance' => 'Other allowance',
        'mobile_allowance' => 'Mobile allowance', 'contract_salary' => 'Contract salary', 'old_salary' => 'Old salary', 'basic_salary' => 'Basic salary',
        'increment_amount' => 'Increment amount', 'last_contract_date' => 'Last contract date', 'probation_end_date' => 'Probation end date', 'last_increment_date' => 'Last increment date',
        'salary_as_per_contract' => 'Salary as per contract', 'nda_signed' => 'NDA signed', 'nda_date' => 'NDA date', 'last_vacation_date' => 'Last vacation date',
        'last_rejoin_date' => 'Last re-joining date', 'annual_leave_days' => 'Annual leave days', 'air_ticket_destination' => 'Air ticket destination',
        'air_ticket_as_per_contract' => 'Air ticket as per contract', 'iban' => 'IBAN', 'qid_number' => 'QID number', 'date_of_birth' => 'Date of birth',
        'date_of_joining' => 'Date of joining', 'number' => 'Number', 'issue_date' => 'Issue date', 'expiry_date' => 'Expiry date', 'version' => 'Version',
        'is_current' => 'Current version', 'email' => 'Email', 'export' => 'Export', '_deleted' => 'Deleted', 'employee_id' => 'Employee',
    ];

    private function fieldLabel(string $field): string
    {
        return __(self::FIELDS[$field] ?? ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $field))));
    }

    private function recordLabel(string $type): string
    {
        return __(self::RECORDS[class_basename($type)] ?? ucfirst(str_replace('_', ' ', class_basename($type))));
    }

    /** Returns fn(field, value): the name behind an id field (one query per kind for the whole page), otherwise the stored value. */
    private function resolver($items): \Closure
    {
        $cid = $this->cid();
        $master = ['grade_id', 'work_location_id', 'job_title_id', 'id_profession_id', 'nationality_id'];
        $ids = fn (array $fields) => $items->whereIn('field', $fields)->flatMap(fn ($l) => [$l->old_value, $l->new_value])->filter(fn ($v) => is_numeric($v))->unique()->all();
        $maps = [
            'master' => DB::table('hra_masters')->where('created_by', $cid)->whereIn('id', $ids($master))->pluck('name_en', 'id'),
            'establishment_id' => DB::table('hra_establishments')->where('created_by', $cid)->whereIn('id', $ids(['establishment_id']))->pluck('name_en', 'id'),
            'document_type_id' => DB::table('hra_document_types')->where('created_by', $cid)->whereIn('id', $ids(['document_type_id']))->pluck('name_en', 'id'),
            'branch_id' => DB::table('branches')->where('created_by', $cid)->whereIn('id', $ids(['branch_id']))->pluck('branch_name', 'id'),
            'department_id' => DB::table('departments')->where('created_by', $cid)->whereIn('id', $ids(['department_id']))->pluck('department_name', 'id'),
            'designation_id' => DB::table('designations')->where('created_by', $cid)->whereIn('id', $ids(['designation_id']))->pluck('designation_name', 'id'),
            'superior_employee_id' => DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->where('e.created_by', $cid)
                ->whereIn('e.id', $ids(['superior_employee_id']))->get(['e.id', 'e.employee_id as no', 'u.name'])
                ->mapWithKeys(fn ($r) => [$r->id => trim($r->no . ' ' . $r->name)]),
        ];

        return function (string $field, ?string $value) use ($master, $maps) {
            if ($value === null || !is_numeric($value)) {
                return $value;
            }
            $map = in_array($field, $master, true) ? $maps['master'] : ($maps[$field] ?? null);

            return $map !== null ? ($map[(int) $value] ?? $value) : $value;
        };
    }

    public function index()
    {
        if (!$this->can('view-hra-audit-log')) {
            return $this->denied();
        }
        request()->validate([
            'employee_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'field' => ['nullable', 'string', 'max:100'],
        ]);
        $employeeId = request('employee_id') ? (int) request('employee_id') : null;
        $field = trim((string) request('field', '')) ?: null;

        $query = HrAuditLog::forCompany($this->cid())
            ->when($this->restricted(), fn ($q) => $q->whereIn('employee_id', $this->employeesQuery()->select('employees.id')))
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->when(request('date_from'), fn ($q, $d) => $q->where('created_at', '>=', \Carbon\Carbon::parse($d)->startOfDay()))
            ->when(request('date_to'), fn ($q, $d) => $q->where('created_at', '<=', \Carbon\Carbon::parse($d)->endOfDay()))
            ->when($field, fn ($q) => $q->where('field', $field))
            ->orderByDesc('id');

        $logs = $query->paginate($this->paginationSize(30))->withQueryString();
        $names = DB::table('users')->whereIn('id', collect($logs->items())->pluck('changed_by')->filter()->unique()->all())->pluck('name', 'id');
        $resolve = $this->resolver(collect($logs->items()));
        $logs->setCollection($logs->getCollection()->map(fn (HrAuditLog $l) => [
            'id' => $l->id,
            'field_label' => $this->fieldLabel($l->field),
            'record_label' => $this->recordLabel($l->auditable_type),
            'employee_id' => $l->employee_id,
            'employee_label' => $l->employee_label,
            'record' => class_basename($l->auditable_type),
            'record_id' => $l->auditable_id,
            'field' => $l->field,
            'old_value' => $resolve($l->field, $l->old_value),
            'new_value' => $resolve($l->field, $l->new_value),
            'changed_by' => $l->changed_by,
            'changed_by_name' => $names[$l->changed_by] ?? null,
            'ip' => $l->ip,
            'created_at' => $l->created_at?->format('Y-m-d H:i:s'),
        ]));

        $employee = $employeeId ? $this->employeesQuery()->leftJoin('users as u', 'u.id', '=', 'employees.user_id')
            ->where('employees.id', $employeeId)->first(['employees.id', 'employees.employee_id as employee_no', 'u.name']) : null;

        return Inertia::render('HrAdvanced/Audit/Index', [
            'logs' => $logs,
            'filters' => ['employee_id' => $employeeId, 'date_from' => request('date_from'), 'date_to' => request('date_to'), 'field' => $field, 'per_page' => $this->paginationSize(30)],
            'employee' => $employee ? ['id' => $employee->id, 'employee_no' => $employee->employee_no, 'name' => $employee->name] : null,
        ]);
    }
}
