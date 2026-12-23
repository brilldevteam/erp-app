<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Find one employee by employee number, name, QID or passport number and get a one-page summary: status, documents, leave balance,
 * loan balance, current exit case and the link to the profile. QID and passport search is only for users with view-hra-sensitive-data
 * (exact match), and those numbers are shown masked to everyone else. Employee filters narrow the search like in every report.
 *
 * Result extras: matches (up to 10, {employee_id, employee_no, name}), profile (the summary of the one chosen/only match, or null).
 */
class EmployeeLookupReport extends AbstractReport
{
    public function key(): string
    {
        return 'employee_lookup';
    }

    public function title(): string
    {
        return __('Employee lookup');
    }

    public function titleAr(): string
    {
        return 'البحث عن موظف';
    }

    public function permission(): string
    {
        return 'view-hra-profiles';
    }

    public function filters(): array
    {
        return [...ReportFilters::EMPLOYEE, 'q', 'employee_id'];
    }

    public function defaultRange(): ?array
    {
        return null;
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        $empty = ['columns' => [['key' => 'field', 'label' => __('Field'), 'type' => 'text'], ['key' => 'value', 'label' => __('Value'), 'type' => 'text']],
            'rows' => [], 'matches' => [], 'profile' => null];
        $q = $filters['q'] ?? null;
        $chosen = $filters['employee_id'] ?? null;
        if ($q === null && $chosen === null) {
            return $empty;
        }
        $sensitive = SensitiveDataMasker::canView($user);

        $query = $this->employees($companyId, $user, $filters)->leftJoin('users as u', 'u.id', '=', 'e.user_id');
        if ($chosen !== null) {
            $query->where('e.id', $chosen);
        } else {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(function ($w) use ($like, $q, $sensitive, $companyId) {
                $w->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like)->orWhere('hp.name_ar', 'like', $like);
                if ($sensitive) {
                    $w->orWhere('e.qid_number', $q)->orWhereExists(function ($s) use ($q, $companyId) {
                        $s->selectRaw('1')->from('hra_documents as d')->join('hra_document_types as t', 't.id', '=', 'd.document_type_id')
                            ->whereColumn('d.employee_id', 'e.id')->where('d.created_by', $companyId)->where('d.is_current', true)
                            ->whereIn('t.code', ['qid', 'passport'])->where('d.number', $q);
                    });
                }
            });
        }
        $found = $query->orderBy('e.employee_id')->limit(10)->get(['e.id', 'e.employee_id as employee_no', 'u.name']);
        $matches = $found->map(fn ($r) => ['employee_id' => (int) $r->id, 'employee_no' => $r->employee_no, 'name' => $r->name])->all();
        if ($found->count() !== 1) {
            return ['matches' => $matches, 'profile' => null] + $empty;
        }

        $profile = $this->profile($companyId, (int) $found->first()->id, $sensitive);
        $rows = [];
        foreach ($profile['summary'] as $field => $value) {
            $rows[] = ['field' => $field, 'value' => is_scalar($value) || $value === null ? $value : json_encode($value, JSON_UNESCAPED_UNICODE)];
        }

        return ['matches' => $matches, 'profile' => $profile, 'rows' => $rows] + $empty;
    }

    /** @return array{employee_id: int, summary: array, documents: array, link: array} */
    private function profile(int $cid, int $employeeId, bool $sensitive): array
    {
        $row = DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->leftJoin('hra_masters as jt', 'jt.id', '=', 'hp.job_title_id')
            ->leftJoin('hra_masters as nat', 'nat.id', '=', 'hp.nationality_id')
            ->leftJoin('hra_masters as gr', 'gr.id', '=', 'hp.grade_id')
            ->leftJoin('departments as dep', 'dep.id', '=', 'e.department_id')
            ->where('e.id', $employeeId)->where('e.created_by', $cid)
            ->first(['e.id', 'e.employee_id as employee_no', 'e.date_of_joining', 'e.qid_number', 'u.name', 'hp.name_ar', 'hp.status', 'es.name_en as establishment',
                'jt.name_en as job', 'nat.name_en as nationality', 'gr.name_en as grade', 'dep.department_name as department']);

        $documents = DB::table('hra_documents as d')->join('hra_document_types as t', 't.id', '=', 'd.document_type_id')
            ->where('d.created_by', $cid)->where('d.employee_id', $employeeId)->where('d.is_current', true)->orderBy('t.name_en')
            ->get(['t.code', 't.name_en', 't.name_ar', 'd.number', 'd.expiry_date'])->map(function ($d) use ($sensitive) {
                $days = $d->expiry_date ? (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($d->expiry_date)->startOfDay(), false) : null;

                return ['code' => $d->code, 'name_en' => $d->name_en, 'name_ar' => $d->name_ar, 'number' => $sensitive ? $d->number : SensitiveDataMasker::mask($d->number),
                    'expiry_date' => $d->expiry_date ? substr((string) $d->expiry_date, 0, 10) : null, 'status' => HrDocument::statusForDays($days)];
            })->all();

        $loanBalance = round((float) DB::table('hra_loans')->where('created_by', $cid)->where('employee_id', $employeeId)
            ->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($w) => $w->where('status', 'settled_early')->where('balance', '>', 0)))->sum('balance'), 2);
        $leave = app(LeaveBalanceService::class)->summary($cid, $employeeId, 'annual', (int) now()->year);
        $case = HrExitCase::forCompany($cid)->where('employee_id', $employeeId)->open()->first(['id', 'exit_type', 'status', 'last_working_day']);
        $qid = $sensitive ? $row->qid_number : SensitiveDataMasker::mask($row->qid_number);

        $summary = [
            __('Employee no') => $row->employee_no, __('Name') => $row->name, __('Name (Arabic)') => $row->name_ar, __('Status') => $row->status,
            __('Establishment') => $row->establishment, __('Department') => $row->department, __('Job title') => $row->job, __('Nationality') => $row->nationality,
            __('Grade') => $row->grade, __('Date of joining') => $row->date_of_joining ? substr((string) $row->date_of_joining, 0, 10) : null, __('QID') => $qid,
            __('Annual leave balance (days)') => $leave['closing'],
            __('Loan balance') => $sensitive ? $loanBalance : SensitiveDataMasker::mask($loanBalance),
            __('Current exit case') => $case ? $case->exit_type . ' / ' . $case->status . ' / ' . $case->last_working_day?->toDateString() : null,
        ];
        foreach ($documents as $d) {
            $summary[__('Document') . ': ' . $d['name_en']] = trim(($d['number'] ? $d['number'] . ' - ' : '') . ($d['expiry_date'] ?? ''));
        }

        return [
            'employee_id' => (int) $row->id, 'summary' => $summary, 'documents' => $documents,
            'leave' => ['annual_balance' => $leave['closing']], 'loan_balance' => $sensitive ? $loanBalance : SensitiveDataMasker::mask($loanBalance),
            'exit_case' => $case ? ['id' => (int) $case->id, 'exit_type' => $case->exit_type, 'status' => $case->status, 'last_working_day' => $case->last_working_day?->toDateString()] : null,
            'link' => ['route' => 'hra.employees.show', 'params' => ['employee' => (int) $row->id]],
        ];
    }
}
