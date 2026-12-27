<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Hrm\Models\Designation;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\EmployeeDocumentType;
use Workdo\Hrm\Models\Shift;

/** Passport Number in the employee's Employment Information: optional, saved on create and edit. */
class EmployeePassportNumberTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    public function test_passport_number_is_saved_on_create_and_edit_and_stays_optional(): void
    {
        Storage::fake('public');
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1))]);

        $designation = Designation::where('created_by', self::COMPANY)->whereNotNull('department_id')->whereNotNull('branch_id')->firstOrFail();
        $email = 'passport-'.uniqid().'@example.test';
        $payload = [
            'employee_id' => 'EMP-PASS-'.uniqid(), 'date_of_birth' => '1990-01-01', 'gender' => 'Male',
            'shift_id' => Shift::where('created_by', self::COMPANY)->firstOrFail()->id,
            'date_of_joining' => '2026-12-01', 'employment_type' => 'Full Time', 'passport_number' => 'N1234567',
            'country' => 'Qatar', 'country_code' => 'QA', 'address_line_1' => '', 'address_line_2' => '', 'city' => '', 'state' => '', 'postal_code' => '',
            'emergency_contact_name' => 'Test', 'emergency_contact_relationship' => 'Friend', 'emergency_contact_number' => '+97433123456',
            'bank_name' => 'Test', 'account_holder_name' => 'Test', 'account_number' => '1', 'bank_identifier_code' => '1', 'bank_branch' => 'Test',
            'tax_payer_id' => '', 'basic_salary' => 1, 'hours_per_day' => 8, 'days_per_week' => 5, 'rate_per_hour' => 1,
            'branch_id' => $designation->branch_id, 'department_id' => $designation->department_id, 'designation_id' => $designation->id,
            'user_mode' => 'new', 'name' => 'Passport Test', 'email' => $email, 'mobile_no' => '+97433123456',
            'password' => 'Passport#Test2026', 'password_confirmation' => 'Passport#Test2026',
            'role_id' => Role::where('created_by', self::COMPANY)->whereNotIn('name', (new User)->not_emp_type)->firstOrFail()->id,
            'documents' => [[
                'document_type_id' => EmployeeDocumentType::where('created_by', self::COMPANY)->firstOrFail()->id,
                'file' => UploadedFile::fake()->create('test.pdf', 5, 'application/pdf'),
            ]],
        ];

        $this->post(route('hrm.employees.store'), $payload)->assertSessionHasNoErrors();
        $employee = Employee::where('employee_id', $payload['employee_id'])->firstOrFail();
        $this->assertSame('N1234567', $employee->passport_number);

        $edit = array_diff_key($payload, array_flip(['documents', 'user_mode', 'password', 'password_confirmation', 'role_id']));
        $this->put(route('hrm.employees.update', $employee), ['passport_number' => 'P7654321'] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('P7654321', $employee->refresh()->passport_number);

        $this->put(route('hrm.employees.update', $employee), ['passport_number' => str_repeat('1', 21)] + $edit)->assertSessionHasErrors('passport_number');
        $this->put(route('hrm.employees.update', $employee), ['passport_number' => ''] + $edit)->assertSessionHasNoErrors();
        $this->assertNull($employee->refresh()->passport_number);
    }
}
