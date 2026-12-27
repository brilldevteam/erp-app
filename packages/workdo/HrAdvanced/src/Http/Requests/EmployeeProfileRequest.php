<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;

/** Create (no `employee` route param) and update of the full profile. Every id must belong to the company. */
class EmployeeProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function inCompany(string $table, ?string $type = null)
    {
        $rule = Rule::exists($table, 'id')->where('created_by', creatorId());

        return $type ? $rule->where('type', $type) : $rule;
    }

    public function rules(): array
    {
        $employeeId = $this->route('employee');
        $userId = $employeeId ? DB::table('employees')->where('id', $employeeId)->where('created_by', creatorId())->value('user_id') : null;
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999'];

        return [
            // identity
            'employee_no' => [$employeeId ? 'prohibited' : 'required', 'string', 'max:50', Rule::unique('employees', 'employee_id')->where('created_by', creatorId())],
            'name' => ['required', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'file_no' => ['nullable', 'string', 'max:50'],
            'salary_no' => ['nullable', 'string', 'max:50'],
            'gender' => ['nullable', Rule::in(['Male', 'Female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'qid_number' => ['nullable', 'string', 'max:11'],
            'nationality_id' => ['nullable', $this->inCompany('hra_masters', 'nationality')],
            // placement
            'establishment_id' => ['nullable', $this->inCompany('hra_establishments')],
            'work_location_id' => ['nullable', $this->inCompany('hra_masters', 'work_location')],
            'job_title_id' => ['nullable', $this->inCompany('hra_masters', 'job_title')],
            'id_profession_id' => ['nullable', $this->inCompany('hra_masters', 'id_profession')],
            'grade_id' => ['nullable', $this->inCompany('hra_masters', 'grade')],
            'branch_id' => ['nullable', $this->inCompany('branches')],
            'department_id' => ['nullable', $this->inCompany('departments')],
            'designation_id' => ['nullable', $this->inCompany('designations')],
            'superior_employee_id' => ['nullable', 'integer', $employeeId ? Rule::notIn([(int) $employeeId]) : 'nullable', function ($attribute, $value, $fail) {
                // Must be an employee this user may reach (company + establishment scope).
                $query = \Workdo\Hrm\Models\Employee::query()->where('employees.created_by', creatorId())->where('employees.id', (int) $value);
                \Workdo\HrAdvanced\Services\EstablishmentScope::applyToEmployees($query, $this->user(), (int) creatorId());
                if (!$query->exists()) {
                    $fail(__('The selected superior is invalid.'));
                }
            }],
            'date_of_joining' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(HrEmployeeProfile::STATUSES)],
            'exit_permission' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            // salary
            'basic_salary' => $money,
            'accommodation_allowance' => $money,
            'transport_allowance' => $money,
            'other_allowance' => $money,
            'mobile_allowance' => $money,
            'contract_salary' => $money,
            'salary_as_per_contract' => ['nullable', 'boolean'],
            'last_contract_date' => ['nullable', 'date'],
            'probation_end_date' => ['nullable', 'date'],
            'old_salary' => $money,
            'last_increment_date' => ['nullable', 'date'],
            'increment_amount' => $money,
            // education / NDA
            'education' => ['nullable', 'string', 'max:255'],
            'nda_signed' => ['nullable', 'boolean'],
            'nda_date' => ['nullable', 'date'],
            // contact
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'mobile_no' => ['nullable', 'string', 'max:30'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:255'],
            'emergency_contact_number' => ['nullable', 'string', 'max:20'],
            // leave settings
            'last_vacation_date' => ['nullable', 'date'],
            'last_rejoin_date' => ['nullable', 'date'],
            'annual_leave_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'air_ticket_destination' => ['nullable', 'string', 'max:255'],
            'air_ticket_as_per_contract' => ['nullable', 'boolean'],
            // banking
            'iban' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9 ]+$/'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_holder_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'bank_identifier_code' => ['nullable', 'string', 'max:255'],
            'bank_branch' => ['nullable', 'string', 'max:255'],
        ];
    }
}
