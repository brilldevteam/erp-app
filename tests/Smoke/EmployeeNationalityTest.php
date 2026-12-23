<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Hrm\Models\Designation;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\EmployeeDocumentType;
use Workdo\Hrm\Models\Shift;

/**
 * Shakir Step 5 stage S6: employee nationality (2-letter country code). Optional and data only: saved on
 * create and edit, can be cleared, validated, shown in the audit history, never filled in for existing
 * employees and never taken from the address country.
 */
class EmployeeNationalityTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    public function test_existing_employees_are_not_backfilled(): void
    {
        $this->assertSame(0, DB::table('employees')->whereNotNull('nationality_code')->count(), 'no nationality is filled in by the migration');
    }

    public function test_nationality_is_optional_saved_cleared_validated_and_audited(): void
    {
        Storage::fake('public');
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1))]);

        $designation = Designation::where('created_by', self::COMPANY)->whereNotNull('department_id')->whereNotNull('branch_id')->firstOrFail();
        $payload = [
            'employee_id' => 'EMP-NAT-'.uniqid(), 'date_of_birth' => '1990-01-01', 'gender' => 'Female',
            'shift_id' => Shift::where('created_by', self::COMPANY)->firstOrFail()->id,
            'date_of_joining' => '2026-12-01', 'employment_type' => 'Full Time',
            'country' => 'Qatar', 'country_code' => 'QA', 'address_line_1' => '', 'address_line_2' => '', 'city' => '', 'state' => '', 'postal_code' => '',
            'emergency_contact_name' => 'Test', 'emergency_contact_relationship' => 'Friend', 'emergency_contact_number' => '+97433123456',
            'bank_name' => 'Test', 'account_holder_name' => 'Test', 'account_number' => '1', 'bank_identifier_code' => '1', 'bank_branch' => 'Test',
            'tax_payer_id' => '', 'basic_salary' => 1, 'hours_per_day' => 8, 'days_per_week' => 5, 'rate_per_hour' => 1,
            'branch_id' => $designation->branch_id, 'department_id' => $designation->department_id, 'designation_id' => $designation->id,
            'user_mode' => 'new', 'name' => 'Nationality Test', 'email' => 'nat-'.uniqid().'@example.test', 'mobile_no' => '+97433123456',
            'password' => 'Nationality#Test2026', 'password_confirmation' => 'Nationality#Test2026',
            'role_id' => Role::where('created_by', self::COMPANY)->whereNotIn('name', (new User)->not_emp_type)->firstOrFail()->id,
            'documents' => [[
                'document_type_id' => EmployeeDocumentType::where('created_by', self::COMPANY)->firstOrFail()->id,
                'file' => UploadedFile::fake()->create('test.pdf', 5, 'application/pdf'),
            ]],
        ];

        // Left empty: stays empty even though the address country is Qatar.
        $this->post(route('hrm.employees.store'), $payload)->assertSessionHasNoErrors();
        $employee = Employee::where('employee_id', $payload['employee_id'])->firstOrFail();
        $this->assertNull($employee->nationality_code, 'not taken from the address country');

        $edit = array_diff_key($payload, array_flip(['documents', 'user_mode', 'password', 'password_confirmation', 'role_id']));
        $this->put(route('hrm.employees.update', $employee), ['nationality_code' => 'lk'] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('LK', $employee->refresh()->nationality_code, 'saved in capitals');
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('new_values', 'like', '%nationality_code%')->orderByDesc('id')->first();
        $this->assertNotNull($audit, 'the change is in the audit history');
        $this->assertSame('LK', json_decode($audit->new_values, true)['nationality_code'] ?? null);

        foreach (['QAT', 'Q', '1A', 'Qatar'] as $bad) {
            $this->put(route('hrm.employees.update', $employee), ['nationality_code' => $bad] + $edit)->assertSessionHasErrors('nationality_code');
        }
        $this->assertSame('LK', $employee->refresh()->nationality_code);

        $this->put(route('hrm.employees.update', $employee), ['nationality_code' => ''] + $edit)->assertSessionHasNoErrors();
        $this->assertNull($employee->refresh()->nationality_code, 'can be cleared');

        // Created with a nationality.
        $payload['employee_id'] = 'EMP-NAT-'.uniqid();
        $payload['email'] = 'nat-'.uniqid().'@example.test';
        $payload['nationality_code'] = 'QA';
        $this->post(route('hrm.employees.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('QA', Employee::where('employee_id', $payload['employee_id'])->value('nationality_code'));
    }

    public function test_only_users_who_may_edit_employees_can_change_it(): void
    {
        $employee = Employee::where('created_by', self::COMPANY)->firstOrFail();
        $before = $employee->nationality_code;
        $id = DB::table('users')->insertGetId([
            'name' => 'No HR Staff', 'email' => 'nohr-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $response = $this->put(route('hrm.employees.update', $employee), ['nationality_code' => 'QA']);
        $this->assertContains($response->getStatusCode(), [302, 403]);
        $this->assertSame($before, $employee->refresh()->nationality_code, 'unchanged without the edit right');

        // Another company cannot change it either.
        $other = User::findOrFail(664);
        $this->actingAs($other)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($other->security_version ?? 1))]);
        $this->put(route('hrm.employees.update', $employee), ['nationality_code' => 'QA']);
        $this->assertSame($before, $employee->refresh()->nationality_code);
    }
}
