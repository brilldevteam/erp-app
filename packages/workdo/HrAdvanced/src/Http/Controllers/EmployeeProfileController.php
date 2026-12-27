<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\Hrm\Models\Branch;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Designation;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Http\Requests\EmployeeProfileRequest;
use Workdo\HrAdvanced\Http\Requests\PerformanceReviewRequest;
use Workdo\HrAdvanced\Http\Requests\SalaryHistoryRequest;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Models\HrPerformanceReview;
use Workdo\HrAdvanced\Models\HrSalaryHistory;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\EmployeeProvisioner;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Employee profile directory (Hrm employee + hra_employee_profiles + login-disabled user).
 *
 * Sensitive values (qid_number, iban, account_number, every salary figure) arrive masked (string "****" / "****1234") unless the user
 * has view-hra-sensitive-data. Without that permission sensitive fields are also ignored on save, so a masked value is never written back.
 * Dates are 'Y-m-d' strings.
 *
 * index  GET  hra.employees.index  -> Inertia 'HrAdvanced/Employees/Index'
 *   props: employees: Laravel paginator {data: EmployeeRow[], current_page, last_page, per_page, total, links[], ...},
 *          filters: {q, establishment_id, status, grade_id, nationality_id, sort, direction, per_page},
 *          options: {establishments: Opt[], grades: Opt[], nationalities: Opt[], statuses: string[]},
 *          permissions: {create, edit, export, sensitive: bool}
 *   EmployeeRow: {id, employee_no, name, name_ar|null, status|null, establishment|null, grade|null, nationality|null, job_title|null,
 *                 work_location|null, date_of_joining|null, service_years|null, qid_number|null (masked), total_salary (masked), has_profile: bool}
 *   Opt: {id, name_en, name_ar}; establishment/grade/... in a row are {name_en, name_ar} or null.
 *   sort values: employee_no | name | date_of_joining | status; direction asc|desc.
 * create GET  hra.employees.create -> 'HrAdvanced/Employees/Create'  props: generated_employee_no: string, options (as in show)
 * store  POST hra.employees.store  body = profile form fields (employee_no and name required). Creates the Hrm employee, a login-disabled user
 *          (placeholder `<employee_no>@import.local` email when none, no email sent) and the profile in one transaction. Redirects to show.
 * show   GET  hra.employees.show   -> 'HrAdvanced/Employees/Show'; edit GET hra.employees.edit -> 'HrAdvanced/Employees/Edit' (same props)
 *   props: employee: {id, user_id, login_enabled: bool, has_profile: bool, email_is_placeholder: bool,
 *            identity:  {employee_no, name, name_ar, file_no, salary_no, gender, date_of_birth, age, qid_number, nationality_id},
 *            placement: {establishment_id, work_location_id, job_title_id, id_profession_id, grade_id, branch_id, department_id, designation_id,
 *                        superior_employee_id, superior_name, date_of_joining, service_years, status, exit_permission, notes},
 *            salary:    {basic_salary, accommodation_allowance, transport_allowance, other_allowance, mobile_allowance, total_salary, contract_salary,
 *                        salary_as_per_contract, last_contract_date, probation_end_date, old_salary, last_increment_date, increment_amount, increment_percentage},
 *            education_nda: {education, nda_signed, nda_date},
 *            contact:   {email, mobile_no, emergency_contact_name, emergency_contact_relationship, emergency_contact_number},
 *            leave:     {last_vacation_date, last_rejoin_date, annual_leave_days, air_ticket_destination, air_ticket_as_per_contract},
 *            banking:   {iban, bank_name, account_holder_name, account_number, bank_identifier_code, bank_branch}},
 *          documents: DocumentRow[] (see DocumentController; every version, newest first within a type),
 *          passport: {current: PassportMovementRow|null, movements: PassportMovementRow[]} (see PassportCustodyController),
 *          salary_history: Array<{id, effective_date, basic_salary, accommodation_allowance, transport_allowance, other_allowance,
 *                                 mobile_allowance, previous_total, new_total, increment_amount, reason, notes}> (masked),
 *          performance_reviews: Array<{id, review_date, period_label, score, rating, comments}>,
 *          options: {establishments: Opt[], masters: {grade, nationality, job_title, id_profession, work_location: Opt[] (+establishment_id)},
 *                    branches: {id, branch_name}[], departments: {id, department_name, branch_id}[], designations: {id, designation_name, ...}[],
 *                    employees: {id, employee_no, name}[], document_types: DocumentTypeOpt[], statuses: string[], holders: string[]},
 *          permissions: {edit, sensitive, manage_documents, manage_passport, view_audit}
 * update PUT  hra.employees.update  body = profile form fields (employee_no cannot change)
 * salary-history POST hra.employees.salary-history.store  body: effective_date (unique per employee), basic_salary, *_allowance?, reason?, notes?
 *          needs edit-hra-profiles and view-hra-sensitive-data.
 * performance-reviews POST hra.employees.reviews.store  body: review_date, period_label?, score 0-100?, rating?, comments?
 * export GET  hra.employees.export?format=csv|xlsx (+ list filters) needs export-hra-employees; masked unless view-hra-sensitive-data
 */
class EmployeeProfileController extends HrAdvancedController
{
    private const SORTS = [
        'employee_no' => 'employees.employee_id',
        'name' => 'u.name',
        'date_of_joining' => 'employees.date_of_joining',
        'status' => 'hp.status',
    ];

    /** Money and identity fields: masked in responses and not writable without view-hra-sensitive-data. */
    private const SENSITIVE_INPUT = [
        'qid_number', 'iban', 'account_number', 'basic_salary', 'contract_salary', 'old_salary', 'increment_amount',
        'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance',
    ];

    private const EMPLOYEE_FIELDS = [
        'gender', 'date_of_birth', 'date_of_joining', 'qid_number', 'basic_salary', 'branch_id', 'department_id', 'designation_id',
        'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number',
        'bank_name', 'account_holder_name', 'account_number', 'bank_identifier_code', 'bank_branch',
    ];

    private const PROFILE_FIELDS = [
        'name_ar', 'file_no', 'salary_no', 'status', 'exit_permission', 'notes', 'superior_employee_id', 'grade_id', 'establishment_id',
        'work_location_id', 'job_title_id', 'id_profession_id', 'nationality_id',
        'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance',
        'contract_salary', 'salary_as_per_contract', 'last_contract_date', 'probation_end_date', 'old_salary', 'last_increment_date', 'increment_amount',
        'education', 'nda_signed', 'nda_date', 'last_vacation_date', 'last_rejoin_date', 'annual_leave_days',
        'air_ticket_destination', 'air_ticket_as_per_contract', 'iban',
    ];

    // ------------------------------------------------------------------ list

    public function index()
    {
        if (!$this->can('view-hra-profiles') && !$this->can('manage-hra-profiles')) {
            return $this->denied();
        }

        $filters = $this->filters();
        [$sort, $direction] = $this->sortBy(array_keys(self::SORTS), 'employee_no');
        $employees = $this->listQuery($filters)
            ->orderBy(self::SORTS[$sort], $direction)->orderBy('employees.id')
            ->paginate($this->paginationSize())->withQueryString();
        $employees->setCollection($this->rows(collect($employees->items())));

        $masters = $this->masterOptions(['grade', 'nationality']);

        return Inertia::render('HrAdvanced/Employees/Index', [
            'employees' => $employees,
            'filters' => $filters + ['sort' => $sort, 'direction' => $direction, 'per_page' => $this->paginationSize()],
            'options' => [
                'establishments' => $this->establishmentOptions(),
                'grades' => $masters['grade'],
                'nationalities' => $masters['nationality'],
                'statuses' => HrEmployeeProfile::STATUSES,
            ],
            'permissions' => [
                'create' => $this->can('create-hra-profiles'),
                'edit' => $this->can('edit-hra-profiles'),
                'export' => $this->can('export-hra-employees'),
                'sensitive' => $this->canSeeSensitive(),
            ],
        ]);
    }

    private function filters(): array
    {
        $int = fn ($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
        $status = request('status');

        return [
            'q' => trim((string) request('q', '')) ?: null,
            'establishment_id' => $int(request('establishment_id')),
            'status' => in_array($status, HrEmployeeProfile::STATUSES, true) ? $status : null,
            'grade_id' => $int(request('grade_id')),
            'nationality_id' => $int(request('nationality_id')),
        ];
    }

    private function listQuery(array $filters)
    {
        $cid = $this->cid();
        $query = DB::table('employees')
            ->leftJoin('hra_employee_profiles as hp', function ($join) use ($cid) {
                $join->on('hp.employee_id', '=', 'employees.id')->where('hp.created_by', '=', $cid);
            })
            ->leftJoin('users as u', 'u.id', '=', 'employees.user_id')
            ->where('employees.created_by', $cid)
            ->select([
                'employees.id', 'employees.employee_id as employee_no', 'employees.date_of_joining', 'employees.qid_number', 'employees.basic_salary',
                'u.name', 'hp.id as profile_id', 'hp.name_ar', 'hp.status', 'hp.establishment_id', 'hp.grade_id', 'hp.nationality_id', 'hp.job_title_id',
                'hp.work_location_id', 'hp.accommodation_allowance', 'hp.transport_allowance', 'hp.other_allowance', 'hp.mobile_allowance',
            ]);
        EstablishmentScope::applyToEmployees($query, Auth::user(), $cid);

        if ($filters['q']) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
            $canQid = $this->canSeeSensitive();
            $query->where(function ($q) use ($like, $canQid) {
                $q->where('employees.employee_id', 'like', $like)->orWhere('u.name', 'like', $like)
                    ->orWhere('hp.name_ar', 'like', $like)->orWhere('hp.file_no', 'like', $like)->orWhere('hp.salary_no', 'like', $like);
                if ($canQid) {
                    $q->orWhere('employees.qid_number', 'like', $like);
                }
            });
        }
        foreach (['establishment_id', 'status', 'grade_id', 'nationality_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where("hp.{$column}", $filters[$column]);
            }
        }

        return $query;
    }

    /** Raw list rows -> EmployeeRow arrays (masters resolved in two queries). */
    private function rows($items)
    {
        $masterIds = $items->flatMap(fn ($r) => [$r->grade_id, $r->nationality_id, $r->job_title_id, $r->work_location_id])->filter()->unique()->all();
        $masters = HrMaster::forCompany($this->cid())->whereIn('id', $masterIds)->get(['id', 'name_en', 'name_ar'])->keyBy('id');
        $establishments = HrEstablishment::forCompany($this->cid())
            ->whereIn('id', $items->pluck('establishment_id')->filter()->unique()->all())->get(['id', 'name_en', 'name_ar'])->keyBy('id');
        $name = fn ($set, $id) => $id && isset($set[$id]) ? ['name_en' => $set[$id]->name_en, 'name_ar' => $set[$id]->name_ar] : null;
        $sensitive = $this->canSeeSensitive();

        return $items->map(function ($r) use ($masters, $establishments, $name, $sensitive) {
            $total = round((float) $r->basic_salary + (float) $r->accommodation_allowance + (float) $r->transport_allowance
                + (float) $r->other_allowance + (float) $r->mobile_allowance, 2);
            $join = $r->date_of_joining ? \Carbon\Carbon::parse($r->date_of_joining)->startOfDay() : null;

            return [
                'id' => $r->id,
                'employee_no' => $r->employee_no,
                'name' => $r->name,
                'name_ar' => $r->name_ar,
                'status' => $r->status,
                'establishment' => $name($establishments, $r->establishment_id),
                'grade' => $name($masters, $r->grade_id),
                'nationality' => $name($masters, $r->nationality_id),
                'job_title' => $name($masters, $r->job_title_id),
                'work_location' => $name($masters, $r->work_location_id),
                'date_of_joining' => $r->date_of_joining ? substr((string) $r->date_of_joining, 0, 10) : null,
                'service_years' => $join ? ($join->isFuture() ? 0.0 : round($join->diffInDays(now()->startOfDay()) / 365.25, 1)) : null,
                'qid_number' => $sensitive ? $r->qid_number : SensitiveDataMasker::mask($r->qid_number),
                'total_salary' => $sensitive ? $total : SensitiveDataMasker::mask($total),
                'has_profile' => $r->profile_id !== null,
            ];
        });
    }

    // ---------------------------------------------------------------- export

    public function export()
    {
        if (!$this->can('export-hra-employees')) {
            return $this->denied();
        }
        $format = request('format') === 'xlsx' ? 'xlsx' : 'csv';
        $rows = $this->rows($this->listQuery($this->filters())->orderBy('employees.employee_id')->limit(20000)->get());

        $head = ['Employee No', 'Name', 'Name (Arabic)', 'Status', 'Establishment', 'Grade', 'Nationality', 'Job title', 'Work location',
            'Date of joining', 'Service years', 'QID', 'Total salary'];
        // Cells starting with = + - @ would run as formulas in Excel: neutralise them.
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
        $lines = $rows->map(fn ($r) => array_map($safe, [
            $r['employee_no'], $r['name'], $r['name_ar'], $r['status'], $r['establishment']['name_en'] ?? '', $r['grade']['name_en'] ?? '',
            $r['nationality']['name_en'] ?? '', $r['job_title']['name_en'] ?? '', $r['work_location']['name_en'] ?? '',
            $r['date_of_joining'], $r['service_years'], $r['qid_number'], $r['total_salary'],
        ]))->all();

        AuditLogger::record('hra_export', 0, $this->cid(), null, ['export' => [null, count($lines) . ' rows' . ($this->canSeeSensitive() ? '' : ' (masked)')]]);

        $name = 'hr-employees-' . now()->format('Ymd-His') . '.' . $format;
        if ($format === 'xlsx') {
            $book = new Spreadsheet();
            $book->getActiveSheet()->fromArray([$head, ...$lines], null, 'A1');
            $tmp = tempnam(sys_get_temp_dir(), 'hra-exp-');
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

    // ---------------------------------------------------------------- create

    public function create()
    {
        if (!$this->can('create-hra-profiles')) {
            return $this->denied();
        }

        return Inertia::render('HrAdvanced/Employees/Create', [
            'generated_employee_no' => Employee::generateEmployeeId(),
            'options' => $this->formOptions(),
        ]);
    }

    public function store(EmployeeProfileRequest $request)
    {
        if (!$this->can('create-hra-profiles')) {
            return $this->denied();
        }
        $data = $this->stripSensitive($request->validated());
        $cid = $this->cid();

        if (!$this->establishmentAllowed($data['establishment_id'] ?? null)) {
            return back()->withErrors(['establishment_id' => __('Choose one of your establishments.')])->withInput();
        }
        $seats = EmployeeProvisioner::seatsLeft($cid);
        if ($seats !== null && $seats < 1) {
            return back()->with('error', __('You have reached the maximum user limit. Please upgrade your plan.'));
        }

        $employee = DB::transaction(function () use ($data, $cid) {
            $user = EmployeeProvisioner::createLoginDisabledUser($cid, $data['name'], $data['employee_no'], $data['email'] ?? null, $data['mobile_no'] ?? null, Auth::id());

            $employee = new Employee();
            $employee->employee_id = $data['employee_no'];
            $employee->user_id = $user->id;
            $employee->creator_id = Auth::id();
            $employee->created_by = $cid;
            foreach (self::EMPLOYEE_FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $employee->{$field} = $data[$field];
                }
            }
            $employee->save();

            HrEmployeeProfile::createForCompany($cid, ['employee_id' => $employee->id] + $this->profileAttributes($data), Auth::id());

            return $employee;
        });

        return redirect()->route('hra.employees.show', $employee->id)->with('success', __('The employee has been created successfully.'));
    }

    // ------------------------------------------------------------ show / edit

    public function show(int $employee)
    {
        return $this->page($employee, 'HrAdvanced/Employees/Show');
    }

    public function edit(int $employee)
    {
        if (!$this->can('edit-hra-profiles')) {
            return $this->denied();
        }

        return $this->page($employee, 'HrAdvanced/Employees/Edit');
    }

    private function page(int $id, string $component)
    {
        if (!$this->can('view-hra-profiles') && !$this->can('manage-hra-profiles')) {
            return $this->denied();
        }
        $employee = $this->employee($id);
        $employee->load('user:id,name,email,mobile_no,is_enable_login');
        $profile = HrEmployeeProfile::forCompany($this->cid())->where('employee_id', $employee->id)->first();
        $sensitive = $this->canSeeSensitive();
        $mask = fn ($v) => $sensitive ? $v : SensitiveDataMasker::mask($v);
        $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : null;

        $superior = $profile?->superior_employee_id
            ? Employee::where('created_by', $this->cid())->with('user:id,name')->find($profile->superior_employee_id) : null;
        $p = $profile ?? new HrEmployeeProfile();

        $payload = [
            'id' => $employee->id,
            'user_id' => $employee->user_id,
            'login_enabled' => (bool) ($employee->user?->is_enable_login),
            'has_profile' => $profile !== null,
            'email_is_placeholder' => EmployeeProvisioner::isPlaceholder($employee->user?->email),
            'identity' => [
                'employee_no' => $employee->employee_id,
                'name' => $employee->user?->name,
                'name_ar' => $p->name_ar,
                'file_no' => $p->file_no,
                'salary_no' => $p->salary_no,
                'gender' => $employee->gender,
                'date_of_birth' => $d($employee->date_of_birth),
                'age' => $employee->date_of_birth ? \Carbon\Carbon::parse($employee->date_of_birth)->age : null,
                'qid_number' => $mask($employee->qid_number),
                'nationality_id' => $p->nationality_id,
            ],
            'placement' => [
                'establishment_id' => $p->establishment_id,
                'work_location_id' => $p->work_location_id,
                'job_title_id' => $p->job_title_id,
                'id_profession_id' => $p->id_profession_id,
                'grade_id' => $p->grade_id,
                'branch_id' => $employee->branch_id,
                'department_id' => $employee->department_id,
                'designation_id' => $employee->designation_id,
                'superior_employee_id' => $p->superior_employee_id,
                'superior_name' => $superior?->user?->name,
                'date_of_joining' => $d($employee->date_of_joining),
                'service_years' => $profile?->service_years,
                'status' => $p->status ?? 'working',
                'exit_permission' => $p->exit_permission,
                'notes' => $p->notes,
            ],
            'salary' => [
                'basic_salary' => $mask($employee->basic_salary),
                'accommodation_allowance' => $mask($p->accommodation_allowance),
                'transport_allowance' => $mask($p->transport_allowance),
                'other_allowance' => $mask($p->other_allowance),
                'mobile_allowance' => $mask($p->mobile_allowance),
                'total_salary' => $mask($profile?->total_salary ?? (float) $employee->basic_salary),
                'contract_salary' => $mask($p->contract_salary),
                'salary_as_per_contract' => (bool) ($p->salary_as_per_contract ?? true),
                'last_contract_date' => $d($p->last_contract_date),
                'probation_end_date' => $d($p->probation_end_date),
                'old_salary' => $mask($p->old_salary),
                'last_increment_date' => $d($p->last_increment_date),
                'increment_amount' => $mask($p->increment_amount),
                'increment_percentage' => $sensitive ? $profile?->increment_percentage : null,
            ],
            'education_nda' => ['education' => $p->education, 'nda_signed' => (bool) $p->nda_signed, 'nda_date' => $d($p->nda_date)],
            'contact' => [
                'email' => $employee->user?->email,
                'mobile_no' => $employee->user?->mobile_no,
                'emergency_contact_name' => $employee->emergency_contact_name,
                'emergency_contact_relationship' => $employee->emergency_contact_relationship,
                'emergency_contact_number' => $employee->emergency_contact_number,
            ],
            'leave' => [
                'last_vacation_date' => $d($p->last_vacation_date),
                'last_rejoin_date' => $d($p->last_rejoin_date),
                'annual_leave_days' => $p->annual_leave_days,
                'air_ticket_destination' => $p->air_ticket_destination,
                'air_ticket_as_per_contract' => (bool) ($p->air_ticket_as_per_contract ?? true),
            ],
            'banking' => [
                'iban' => $mask($p->iban),
                'bank_name' => $employee->bank_name,
                'account_holder_name' => $employee->account_holder_name,
                'account_number' => $mask($employee->account_number),
                'bank_identifier_code' => $employee->bank_identifier_code,
                'bank_branch' => $employee->bank_branch,
            ],
        ];

        $movements = HrPassportMovement::forCompany($this->cid())->where('employee_id', $employee->id)
            ->orderByDesc('moved_at')->orderByDesc('id')->limit(50)->get();

        return Inertia::render($component, [
            'employee' => $payload,
            'documents' => DocumentController::rowsForEmployee($employee->id, $this->cid(), $sensitive),
            'passport' => [
                'current' => $movements->first() ? PassportCustodyController::row($movements->first()) : null,
                'movements' => $movements->map(fn ($m) => PassportCustodyController::row($m))->values(),
            ],
            'salary_history' => HrSalaryHistory::forCompany($this->cid())->where('employee_id', $employee->id)->orderByDesc('effective_date')->get()
                ->map(fn (HrSalaryHistory $h) => [
                    'id' => $h->id,
                    'effective_date' => $d($h->effective_date),
                    'basic_salary' => $mask($h->basic_salary),
                    'accommodation_allowance' => $mask($h->accommodation_allowance),
                    'transport_allowance' => $mask($h->transport_allowance),
                    'other_allowance' => $mask($h->other_allowance),
                    'mobile_allowance' => $mask($h->mobile_allowance),
                    'previous_total' => $mask($h->previous_total),
                    'new_total' => $mask($h->new_total),
                    'increment_amount' => $mask($h->increment_amount),
                    'reason' => $h->reason,
                    'notes' => $h->notes,
                ]),
            'performance_reviews' => HrPerformanceReview::forCompany($this->cid())->where('employee_id', $employee->id)->orderByDesc('review_date')->get()
                ->map(fn (HrPerformanceReview $r) => [
                    'id' => $r->id, 'review_date' => $d($r->review_date), 'period_label' => $r->period_label,
                    'score' => $r->score, 'rating' => $r->rating, 'comments' => $r->comments,
                ]),
            'options' => $this->formOptions(),
            'permissions' => [
                'edit' => $this->can('edit-hra-profiles'),
                'sensitive' => $sensitive,
                'manage_documents' => $this->can('create-hra-documents') || $this->can('edit-hra-documents'),
                'manage_passport' => $this->can('manage-hra-passport-custody'),
                'view_audit' => $this->can('view-hra-audit-log'),
            ],
        ]);
    }

    private function formOptions(): array
    {
        $cid = $this->cid();

        return [
            'establishments' => $this->establishmentOptions(),
            'masters' => $this->masterOptions(['grade', 'nationality', 'job_title', 'id_profession', 'work_location']),
            'branches' => Branch::where('created_by', $cid)->orderBy('branch_name')->get(['id', 'branch_name']),
            'departments' => Department::where('created_by', $cid)->orderBy('department_name')->get(['id', 'department_name', 'branch_id']),
            'designations' => Designation::where('created_by', $cid)->orderBy('designation_name')->get(['id', 'designation_name', 'branch_id', 'department_id']),
            'employees' => $this->employeesQuery()->leftJoin('users as su', 'su.id', '=', 'employees.user_id')->orderBy('employees.employee_id')
                ->get(['employees.id', 'employees.employee_id as employee_no', 'su.name']),
            'document_types' => $this->documentTypeOptions(),
            'statuses' => HrEmployeeProfile::STATUSES,
            'holders' => HrPassportMovement::HOLDERS,
        ];
    }

    // ---------------------------------------------------------------- update

    public function update(EmployeeProfileRequest $request, int $employee)
    {
        if (!$this->can('edit-hra-profiles')) {
            return $this->denied();
        }
        $model = $this->employee($employee);
        $data = $this->stripSensitive($request->validated());
        $cid = $this->cid();

        if (array_key_exists('establishment_id', $data) && !$this->establishmentAllowed($data['establishment_id'])) {
            return back()->withErrors(['establishment_id' => __('Choose one of your establishments.')]);
        }

        DB::transaction(function () use ($model, $data, $cid) {
            $model = Employee::where('id', $model->id)->where('created_by', $cid)->lockForUpdate()->firstOrFail();

            foreach (self::EMPLOYEE_FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $model->{$field} = $data[$field];
                }
            }
            $changes = [];
            foreach ($model->getDirty() as $field => $new) {
                $changes[$field] = [$model->getOriginal($field), $new];
            }
            $model->save();
            if ($changes) {
                AuditLogger::record(Employee::class, $model->id, $cid, $model->id, $changes, AuditLogger::EMPLOYEE_SENSITIVE);
            }

            // Only a login-disabled (or placeholder-address) user is changed from here. A user who can sign in keeps their own name, email
            // and mobile: changing an email would let HR take the account over through "forgot password".
            $user = $model->user;
            if ($user && $user->created_by == $cid && (!$user->is_enable_login || EmployeeProvisioner::isPlaceholder($user->email))) {
                $oldEmail = $user->email;
                $user->name = $data['name'] ?? $user->name;
                if (!empty($data['email'])) {
                    $user->email = $data['email'];
                }
                if (array_key_exists('mobile_no', $data)) {
                    $user->mobile_no = $data['mobile_no'];
                }
                $user->save();
                if ($oldEmail !== $user->email) {
                    AuditLogger::record(\App\Models\User::class, $user->id, $cid, $model->id, ['email' => [$oldEmail, $user->email]], ['email']);
                }
            }

            $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $model->id)->lockForUpdate()->first();
            $attributes = $this->profileAttributes($data);
            if ($profile) {
                $profile->update($attributes);
            } else {
                HrEmployeeProfile::createForCompany($cid, ['employee_id' => $model->id] + $attributes, Auth::id());
            }
        });

        return redirect()->route('hra.employees.show', $model->id)->with('success', __('The employee details are updated successfully.'));
    }

    // ------------------------------------------------- salary history, reviews

    public function storeSalaryHistory(SalaryHistoryRequest $request, int $employee)
    {
        if (!$this->can('edit-hra-profiles') || !$this->canSeeSensitive()) {
            return $this->denied();
        }
        $model = $this->employee($employee);
        $v = $request->validated();
        $parts = ['basic_salary', 'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance'];
        foreach ($parts as $part) {
            $v[$part] = (float) ($v[$part] ?? 0);
        }
        $new = round(array_sum(array_intersect_key($v, array_flip($parts))), 2);

        DB::transaction(function () use ($model, $v, $new) {
            $previous = HrSalaryHistory::forCompany($this->cid())->where('employee_id', $model->id)
                ->where('effective_date', '<', $v['effective_date'])->orderByDesc('effective_date')->lockForUpdate()->first();
            HrSalaryHistory::createForCompany($this->cid(), $v + [
                'employee_id' => $model->id,
                'previous_total' => $previous?->new_total,
                'new_total' => $new,
                'increment_amount' => $previous ? round($new - (float) $previous->new_total, 2) : null,
            ], Auth::id());
        });

        return back()->with('success', __('The salary record has been added.'));
    }

    public function storePerformanceReview(PerformanceReviewRequest $request, int $employee)
    {
        if (!$this->can('edit-hra-profiles')) {
            return $this->denied();
        }
        $model = $this->employee($employee);
        $v = $request->validated();
        $v['period_label'] = $v['period_label'] ?? '';
        HrPerformanceReview::createForCompany($this->cid(), $v + ['employee_id' => $model->id, 'reviewer_id' => Auth::id()], Auth::id());

        return back()->with('success', __('The performance review has been added.'));
    }

    // --------------------------------------------------------------- helpers

    private function stripSensitive(array $data): array
    {
        if (!$this->canSeeSensitive()) {
            foreach (self::SENSITIVE_INPUT as $field) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    private function profileAttributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
        foreach (['status', 'salary_as_per_contract', 'nda_signed', 'air_ticket_as_per_contract'] as $notNull) {
            if (array_key_exists($notNull, $attributes) && $attributes[$notNull] === null) {
                unset($attributes[$notNull]);
            }
        }
        foreach (['accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance'] as $money) {
            if (array_key_exists($money, $attributes) && $attributes[$money] === null) {
                $attributes[$money] = 0;
            }
        }

        return $attributes;
    }

    /** A user limited to some establishments may only place employees there (and must choose one). */
    private function establishmentAllowed(mixed $establishmentId): bool
    {
        if (!$this->restricted()) {
            return true;
        }

        return $establishmentId !== null && EstablishmentScope::allows(Auth::user(), $this->cid(), (int) $establishmentId);
    }
}
