<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\AuditReportQuery;
use App\Services\CompanyRegistrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Hrm\Models\Allowance;
use Workdo\Hrm\Models\AllowanceType;
use Workdo\Hrm\Models\Branch;
use Workdo\Hrm\Models\Deduction;
use Workdo\Hrm\Models\DeductionType;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Designation;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\EmployeeDocumentType;
use Workdo\Hrm\Models\EmployeeTransfer;
use Workdo\Hrm\Models\Loan;
use Workdo\Hrm\Models\LoanType;
use Workdo\Hrm\Models\Overtime;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\Hrm\Models\Shift;
use Workdo\Taskly\Models\Project;

/** Users, passwords, roles, employees and salary parts leave an audit record for every change. */
class AuditPeopleAccessTest extends TestCase
{
    use AuditAssertions, DatabaseTransactions;

    private const COMPANY = 4;

    private const PASSWORD = 'Audit-Secret-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
    }

    private function user(string $role = 'staff'): User
    {
        $user = User::create(['name' => 'Audit Person', 'email' => uniqid('audit').'@example.test', 'password' => Hash::make('old-password'), 'type' => $role,
            'is_enable_login' => true, 'is_disable' => 0, 'email_verified_at' => now(), 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $user->assignRole(Role::where('name', $role)->where('created_by', self::COMPANY)->firstOrFail());

        return $user;
    }

    private function employee(array $values = []): Employee
    {
        return $this->make(Employee::class, $values + ['employee_id' => 'AUD-1', 'user_id' => $this->user()->id, 'gender' => 'Female', 'basic_salary' => 5000,
            'hours_per_day' => 8, 'days_per_week' => 5, 'rate_per_hour' => 10] + $this->place('Old'));
    }

    private function place(string $name): array
    {
        $branch = $this->make(Branch::class, ['branch_name' => "{$name} branch"]);
        $department = $this->make(Department::class, ['department_name' => "{$name} department", 'branch_id' => $branch->id]);

        return ['branch_id' => $branch->id, 'department_id' => $department->id, 'designation_id' => $this->make(Designation::class,
            ['designation_name' => "{$name} job", 'branch_id' => $branch->id, 'department_id' => $department->id])->id];
    }

    private function assertNoPassword(AuditLog $log, User $user): void
    {
        $this->assertStringNotContainsString(self::PASSWORD, json_encode($log));
        $this->assertStringNotContainsString(trim(json_encode($user->password), '"'), json_encode($log));
        $this->assertStringNotContainsString('$2y$', json_encode($log));
    }

    public function test_user_is_created_changed_switched_off_and_deleted(): void
    {
        $role = Role::where('name', 'staff')->where('created_by', self::COMPANY)->firstOrFail();
        $values = ['name' => 'Audit Person', 'email' => 'audit.person@example.test', 'mobile_no' => null, 'is_enable_login' => 1];
        $this->ok($this->post(route('users.store'), $values + ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'type' => $role->id]));
        $this->assertSame(['user created'], $this->recorded());
        $user = User::findOrFail($this->last('user')->document_id);
        $this->assertSame(['staff'], $this->last('user')->new_values['roles']);
        $this->assertSame('(hidden)', $this->last('user')->new_values['password']);
        $this->assertNoPassword($this->last('user'), $user);

        $this->ok($this->put(route('users.update', $user), $values));
        $this->assertSame([], $this->recorded());
        $this->ok($this->put(route('users.update', $user), ['name' => 'New Name'] + $values));
        $this->assertSame(['user changed'], $this->recorded());
        $this->assertEquals([['name' => 'Audit Person'], ['name' => 'New Name']], [$this->last('user')->old_values, $this->last('user')->new_values]);

        $this->ok($this->patch(route('users.toggle-status', $user)));
        $this->assertSame(['user changed'], $this->recorded());
        $this->assertEquals(['is_enable_login' => 0, 'is_disable' => 1], $this->last('user')->new_values);

        $this->ok($this->patch(route('users.change-password', $user), ['password' => self::PASSWORD.'x', 'password_confirmation' => self::PASSWORD.'x']));
        $this->assertSame(['user password_changed'], $this->recorded());
        $this->assertSame(['password' => '(hidden)'], $this->last('user')->new_values);
        $this->assertNoPassword($this->last('user'), $user->fresh());

        $this->ok($this->delete(route('users.destroy', $user)));
        $this->assertSame(['user deleted'], $this->recorded());
        $this->assertSame(['staff'], $this->last('user')->old_values['roles']);
        $this->assertNull(User::find($user->id));
    }

    public function test_own_password_profile_and_reset_link(): void
    {
        $owner = User::findOrFail(self::COMPANY);
        $owner->forceFill(['password' => Hash::make(self::PASSWORD)])->save();
        $this->actingAs($owner);
        $this->ok($this->put(route('password.update'), ['current_password' => self::PASSWORD, 'password' => self::PASSWORD.'x', 'password_confirmation' => self::PASSWORD.'x']));
        $this->assertSame(['user password_changed'], $this->recorded());
        $this->assertEquals([self::COMPANY, self::COMPANY], [$this->last('user')->document_id, $this->last('user')->user_id]);

        $this->ok($this->patch(route('profile.update'), ['name' => 'Owner Name', 'email' => strtolower($owner->email), 'mobile_no' => '123', 'avatar' => 'avatar.png']));
        $this->assertSame(['user changed'], $this->recorded());
        $this->assertSame('Owner Name', $this->last('user')->new_values['name']);

        // Nobody is signed in when the link of the mail is used.
        $user = $this->user();
        Auth::logout();
        $data = ['token' => Password::createToken($user), 'email' => $user->email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->post(route('password.store'), $data)->assertRedirect(route('login'));
        $this->assertSame(['user password_reset'], $this->recorded());
        $this->assertNull($this->last('user')->user_id);
        $this->assertEquals($user->id, $this->last('user')->document_id);
        $this->assertNoPassword($this->last('user'), $user->fresh());
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_password_profile_and_deletion_in_the_mobile_app(): void
    {
        $this->source = 'api';
        $user = $this->user();
        $this->actingAs($user, 'sanctum');
        $this->postJson('api/edit-profile', ['name' => 'App Name', 'email' => $user->email, 'mobile_no' => null])->assertOk();
        $this->assertSame(['user changed'], $this->recorded());
        $this->deleteJson('api/delete-account')->assertOk();
        $this->assertSame(['user deleted'], $this->recorded());
        $this->assertNull(User::find($user->id));

        // A customer cannot delete the login when the invoices would go along.
        $customer = User::findOrFail(DB::table('sales_invoices')->where('created_by', self::COMPANY)->value('customer_id'));
        $invoices = DB::table('sales_invoices')->count();
        $this->actingAs($customer, 'sanctum');
        $this->deleteJson('api/delete-account');
        $this->assertSame([], $this->recorded());
        $this->assertNotNull(User::find($customer->id));
        $this->assertSame($invoices, DB::table('sales_invoices')->count());
    }

    public function test_login_of_a_production_client(): void
    {
        Auth::user()->givePermissionTo('manage-video-production-client-access');
        $project = $this->make(Project::class, ['name' => 'Audit film', 'category' => 'production', 'status' => 'Ongoing', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01']);
        $values = ['name' => 'Audit Client', 'email' => 'audit.client@example.test'];
        $password = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        Role::where('name', 'production-client')->where('created_by', self::COMPANY)->delete();
        $this->ok($this->post(route('video-production.client-access.store', $project), $values + $password));
        $this->assertSame(['role created', 'user created'], $this->recorded());
        $user = User::findOrFail($this->last('user')->document_id);
        $this->assertSame(['production-client'], $this->last('user')->new_values['roles']);

        $this->ok($this->put(route('video-production.client-access.update', [$project, $user]), ['is_enable_login' => false] + $values));
        $this->assertSame(['user changed'], $this->recorded());
        $this->ok($this->put(route('video-production.client-access.password', [$project, $user]), ['password' => 'Other-Secret-2', 'password_confirmation' => 'Other-Secret-2']));
        $this->assertSame(['user password_changed'], $this->recorded());
        $this->assertNoPassword($this->last('user'), $user->fresh());
    }

    public function test_a_new_company_and_logins_switched_by_a_plan(): void
    {
        $company = app(CompanyRegistrationService::class)->create('Audit Company', 'audit.company@example.test', self::PASSWORD);
        $log = $this->last('user');
        $this->assertEquals(['created', $company->id, $company->id, ['company']], [$log->action, $log->company_id, $log->document_id, $log->new_values['roles']]);
        $this->assertNoPassword($log, $company);

        // A plan without a user limit switches every login of the company on.
        $user = $this->user();
        $user->forceFill(['is_enable_login' => false, 'is_disable' => 1])->save();
        $this->mark();
        $plan = Plan::query()->firstOrFail();
        $plan->forceFill(['number_of_users' => -1])->save();
        $this->assertTrue(assignPlan($plan->id, 'Month', '', null, self::COMPANY)['is_success']);
        $log = AuditLog::where('document_type', 'user')->where('document_id', $user->id)->latest('id')->firstOrFail();
        $this->assertEquals(['changed', ['is_enable_login' => 1, 'is_disable' => 0]], [$log->action, $log->new_values]);
    }

    public function test_roles_keep_only_the_added_and_removed_permissions(): void
    {
        $values = ['name' => 'audit-role', 'label' => 'Audit Role', 'permissions' => ['manage-users', 'create-users']];
        $this->ok($this->post(route('roles.store'), $values));
        $this->assertSame(['role created'], $this->recorded());
        $log = $this->last('role');
        $this->assertSame(['Audit Role', ['create-users', 'manage-users']], [$log->document_number, $log->new_values['permissions']]);
        $role = Role::findOrFail($log->document_id);

        $this->ok($this->put(route('roles.update', $role), $values));
        $this->assertSame([], $this->recorded());
        $this->ok($this->put(route('roles.update', $role), ['permissions' => ['manage-users', 'edit-users']] + $values));
        $this->assertSame(['role changed'], $this->recorded());
        $this->assertEquals([['permissions' => ['create-users']], ['permissions' => ['edit-users']]], [$this->last('role')->old_values, $this->last('role')->new_values]);

        // Whoever has the role loses it with the role.
        $user = $this->user();
        $user->assignRole($role);
        $this->ok($this->delete(route('roles.destroy', $role)));
        $this->assertSame(['role deleted', 'user changed'], $this->recorded());
        $this->assertEquals([$user->id, ['roles' => ['audit-role']], ['roles' => []]],
            [$this->last('user')->document_id, $this->last('user')->old_values, $this->last('user')->new_values]);
        $this->assertSame(['edit-users', 'manage-users'], $this->last('role')->old_values['permissions']);
    }

    public function test_employee_with_private_data_and_salary(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $type = $this->make(EmployeeDocumentType::class, ['document_name' => 'Audit', 'is_required' => false])->id;
        $private = ['date_of_birth' => '1991-02-03', 'passport_number' => 'N7654321', 'qid_number' => '29912345678', 'country' => 'Qatar', 'country_code' => 'QA',
            'address_line_1' => 'Villa 987', 'address_line_2' => null, 'city' => 'Al Wakrah', 'state' => null, 'postal_code' => null, 'zone_number' => '9876', 'building_number' => '5432',
            'emergency_contact_name' => 'Relative Person', 'emergency_contact_relationship' => 'Cousin', 'emergency_contact_number' => '+974555666777', 'bank_name' => 'Private Bank',
            'account_holder_name' => 'Holder Person', 'account_number' => 'QA1234567890', 'bank_identifier_code' => 'PRIVQAQA', 'bank_branch' => 'Corniche', 'tax_payer_id' => 'TAX-4711'];
        $values = $private + ['gender' => 'Female', 'shift_id' => $this->make(Shift::class, ['shift_name' => 'Audit shift', 'is_night_shift' => false])->id,
            'date_of_joining' => '2026-01-01', 'employment_type' => 'Full Time', 'basic_salary' => 5000, 'hours_per_day' => 8, 'days_per_week' => 5, 'rate_per_hour' => 12]
            + $this->place('First');
        $login = ['name' => 'Audit Worker', 'email' => 'audit.worker@example.test', 'mobile_no' => null];
        $this->ok($this->post(route('hrm.employees.store'), $values + $login + ['employee_id' => 'AUD-77', 'user_mode' => 'new', 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD, 'role_id' => Role::where('name', 'staff')->where('created_by', self::COMPANY)->value('id'),
            'documents' => [['document_type_id' => $type, 'file' => UploadedFile::fake()->create('audit.pdf', 1, 'application/pdf')]]]));
        $this->assertSame(['employee created', 'employee_salary created', 'user created'], $this->recorded());
        $log = $this->last('employee');
        $this->assertSame('AUD-77 Audit Worker', $log->document_number);
        $this->assertSame(['First branch', 'Audit shift'], [current($log->labels['branch_id']), current($log->labels['shift'])]);
        $this->assertArrayNotHasKey('employee_id', $log->labels);
        foreach (array_filter($private) as $field => $value) {
            $this->assertSame('(hidden)', $log->new_values[$field], $field);
        }
        $employee = Employee::findOrFail($log->document_id);

        $this->ok($this->put(route('hrm.employees.update', $employee), $values + $login));
        $this->assertSame([], $this->recorded());
        $this->ok($this->put(route('hrm.employees.update', $employee), ['passport_number' => 'P1112223', 'employment_type' => 'Part Time', 'basic_salary' => 6500] + $values + $login));
        $this->assertSame(['employee changed', 'employee_salary changed'], $this->recorded());
        $this->assertEquals(['passport_number' => '(hidden)', 'employment_type' => 'Part Time'], $this->last('employee')->new_values);
        $this->assertEquals([['basic_salary' => 5000], ['basic_salary' => 6500]], [$this->last('employee_salary')->old_values, $this->last('employee_salary')->new_values]);

        $this->ok($this->put(route('hrm.set-salary.update', $employee), ['basic_salary' => 7000]));
        $this->assertSame(['employee_salary changed'], $this->recorded());
        $this->ok($this->delete(route('hrm.employees.destroy', $employee)));
        $this->assertSame(['employee deleted', 'employee_salary deleted'], $this->recorded());

        // No private value is anywhere, and no amount is in the record that everybody with the report may see.
        $open = AuditLog::where('document_type', 'employee')->where('document_id', $employee->id)->get();
        $this->assertCount(3, $open);
        foreach (['N7654321', 'P1112223', '29912345678', 'Villa 987', 'Wakrah', '9876', 'Relative', 'Cousin', '555666777', 'Private Bank', 'Holder', 'QA123', 'PRIVQ', 'Corniche',
            '4711', '1991', 'salary', 'rate_per_hour'] as $secret) {
            $this->assertStringNotContainsString($secret, $open->toJson(), $secret);
        }
    }

    public function test_transfer_and_promotion(): void
    {
        $employee = $this->employee();
        $to = $this->place('New');
        $transfer = $this->make(EmployeeTransfer::class, ['employee_id' => $employee->user_id, 'effective_date' => now()->toDateString(), 'reason' => 'Audit', 'status' => 'pending',
            'from_branch_id' => $employee->branch_id, 'to_branch_id' => $to['branch_id'], 'to_department_id' => $to['department_id'], 'to_designation_id' => $to['designation_id']]);
        $this->checkFailure = false; // a rejected transfer does not touch the employee
        $this->ok($this->put(route('hrm.employee-transfers.update-status', $transfer), ['status' => 'rejected']));
        $this->assertSame([], $this->recorded());
        $this->checkFailure = true;
        $this->ok($this->put(route('hrm.employee-transfers.update-status', $transfer), ['status' => 'approved']));
        $this->assertSame(['employee transferred'], $this->recorded());
        $log = $this->last('employee');
        $this->assertEquals($to, $log->new_values);
        $this->assertEqualsCanonicalizing(['Old branch', 'New branch'], array_values($log->labels['branch_id']));
        $this->assertSame('approved', $transfer->fresh()->status);

        $next = $this->place('Next');
        $this->ok($this->post(route('hrm.promotions.store'), ['employee_id' => $employee->user_id, 'current_branch_id' => $next['branch_id'],
            'current_department_id' => $next['department_id'], 'current_designation_id' => $next['designation_id'], 'effective_date' => '2026-12-01', 'reason' => 'Audit']));
        $this->assertSame(['employee promoted'], $this->recorded());
        $this->assertEquals($next, $this->last('employee')->new_values);
        $this->assertEquals($next['designation_id'], $employee->fresh()->designation_id);

        // The database empties the branch of the employee.
        $this->ok($this->delete(route('hrm.branches.destroy', $next['branch_id'])));
        $this->assertSame(['employee changed'], $this->recorded());
        $this->assertNull($this->last('employee')->new_values['branch_id']);
    }

    public function test_salary_parts_are_only_for_people_with_the_payroll_permission(): void
    {
        $employee = $this->employee();
        $parts = [
            'allowance' => [Allowance::class, AllowanceType::class, ['type' => 'fixed']],
            'deduction' => [Deduction::class, DeductionType::class, ['type' => 'fixed']],
            'loan' => [Loan::class, LoanType::class, ['title' => 'Audit loan', 'type' => 'fixed', 'start_date' => '2026-01-01', 'end_date' => '2026-06-01', 'reason' => null]],
            'overtime' => [Overtime::class, null, ['title' => 'Audit', 'total_days' => 2, 'hours' => 3, 'start_date' => '2026-01-01', 'end_date' => '2026-01-02', 'notes' => null, 'status' => 'active']],
        ];
        foreach ($parts as $name => [$class, $type, $values]) {
            $amount = $name === 'overtime' ? 'rate' : 'amount';
            if ($type) {
                $values["{$name}_type_id"] = $this->make($type, ['name' => "Audit {$name}"])->id;
            }
            $create = fn () => $this->ok($this->post(route("hrm.{$name}s.store"), $values + ['employee_id' => $employee->id, $amount => 300]));
            $create();
            $this->assertSame(["{$name} created"], $this->recorded());
            $record = $class::findOrFail($this->last($name)->document_id);
            $this->assertSame('Audit Person', $this->last($name)->document_number);
            $this->assertSame([$employee->user_id => 'Audit Person'], $this->last($name)->labels['employee_id']);

            $this->ok($this->put(route("hrm.{$name}s.update", $record), $values + [$amount => 450]));
            $this->assertSame(["{$name} changed"], $this->recorded());
            $this->assertEquals([[$amount => 300], [$amount => 450]], [$this->last($name)->old_values, $this->last($name)->new_values]);
            $this->ok($this->delete(route("hrm.{$name}s.destroy", $name === 'allowance' ? $record : [$record, $employee])));
            $this->assertSame(["{$name} deleted"], $this->recorded());

            // Deleting a type takes its rows along.
            $create();
            $this->recorded();
            if ($type) {
                $this->ok($this->delete(route("hrm.{$name}-types.destroy", $values["{$name}_type_id"])));
                $this->assertSame(["{$name} deleted"], $this->recorded());
            }
        }
        $this->ok($this->put(route('hrm.set-salary.update', $employee), ['basic_salary' => 7000]));
        $this->recorded();

        // The default staff role can open the payroll list; that is not enough to see salaries here.
        $viewer = $this->user();
        $viewer->givePermissionTo('view-audit-trail');
        $types = ['allowance', 'deduction', 'loan', 'overtime', 'employee_salary'];
        $this->assertSame([], array_intersect($types, (new AuditReportQuery($viewer->fresh()))->types()->all()));
        $viewer->givePermissionTo('view-any-payrolls');
        $this->assertEqualsCanonicalizing($types, array_values(array_intersect($types, (new AuditReportQuery($viewer->fresh()))->types()->all())));
    }

    public function test_a_login_with_payrolls_stays_and_its_salary_parts_are_recorded_with_it(): void
    {
        $employee = $this->employee();
        $user = User::findOrFail($employee->user_id);
        $this->make(Allowance::class, ['employee_id' => $user->id, 'allowance_type_id' => $this->make(AllowanceType::class, ['name' => 'Audit'])->id, 'type' => 'fixed', 'amount' => 10]);
        $payroll = $this->make(Payroll::class, ['title' => 'Audit', 'payroll_frequency' => 'monthly', 'pay_period_start' => '2026-01-01', 'pay_period_end' => '2026-01-31', 'pay_date' => '2026-01-31']);
        $entry = $this->make(PayrollEntry::class, ['payroll_id' => $payroll->id, 'employee_id' => $user->id]);

        $this->delete(route('users.destroy', $user))->assertSessionHas('error');
        $this->forgetMessages();
        $this->assertSame([], $this->recorded());
        $this->assertNotNull($entry->fresh());

        $payroll->delete();
        $this->ok($this->delete(route('users.destroy', $user)));
        $this->assertSame(['allowance deleted', 'employee changed', 'user deleted'], $this->recorded());
        $this->assertNull($this->last('employee')->new_values['user_id']);
    }
}
