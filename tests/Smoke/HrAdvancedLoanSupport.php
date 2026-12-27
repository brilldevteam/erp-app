<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Database\Seeders\FormTemplateSeeder;
use Workdo\HrAdvanced\Database\Seeders\LeavePolicySeeder;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Forms\FormRequestService;
use Workdo\HrAdvanced\Services\Forms\FormSchema;
use Workdo\HrAdvanced\Services\Leave\PayrollItemService;
use Workdo\HrAdvanced\Services\Money\LoanLedger;
use Workdo\HrAdvanced\Services\Money\LoanPayrollService;
use Workdo\HrAdvanced\Services\Money\LoanService;

/** Shared helpers of the loan tests (scratch database, every change rolled back). */
trait HrAdvancedLoanSupport
{
    private User $company;
    private User $other;

    private function bootLoanTest(): void
    {
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']);
        DB::table('add_ons')->insertOrIgnore(['module' => 'HrAdvanced', 'name' => 'HR Advanced', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hr-advanced', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 31]);
        DB::table('add_ons')->where('module', 'HrAdvanced')->update(['is_enable' => 1]);
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->company = $this->makeCompany('hrn-a');
        $this->other = $this->makeCompany('hrn-b');
        foreach ([$this->company, $this->other] as $c) {
            DocumentTypeSeeder::seedForCompany($c->id);
            LeavePolicySeeder::seedForCompany($c->id);
            ApprovalChainSeeder::seedForCompany($c->id);
            FormTemplateSeeder::seedForCompany($c->id);
        }
        $this->signIn($this->company);
    }

    private function makeCompany(string $slug): User
    {
        $user = User::create([
            'name' => 'HRN ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
            'type' => 'company', 'is_enable_login' => 1, 'email_verified_at' => now(), 'active_plan' => 1, 'total_user' => -1,
        ]);
        $user->assignRole('company');
        DB::table('user_active_modules')->insert(['user_id' => $user->id, 'module' => 'HrAdvanced', 'created_at' => now(), 'updated_at' => now()]);
        foreach (Permission::where('add_on', 'HrAdvanced')->get() as $p) {
            $user->givePermissionTo($p);
        }

        return $user->fresh();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(User $company, array $permissions): User
    {
        $user = User::create([
            'name' => 'Staff ' . uniqid(), 'email' => 'st-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'email_verified_at' => now(), 'is_enable_login' => 1,
        ]);
        foreach ($permissions as $p) {
            $user->givePermissionTo($p);
        }

        return $user->fresh();
    }

    private function emp(?User $company = null, array $extra = [], array $profile = []): Employee
    {
        $company ??= $this->company;
        $user = User::create(['name' => 'Emp ' . uniqid(), 'email' => 'e-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'is_enable_login' => 0]);
        $employee = Employee::create($extra + ['employee_id' => 'E' . random_int(100000, 999999), 'gender' => 'Male', 'basic_salary' => 5000, 'user_id' => $user->id, 'creator_id' => $company->id, 'created_by' => $company->id]);
        HrEmployeeProfile::createForCompany($company->id, $profile + ['employee_id' => $employee->id, 'status' => 'working']);

        return $employee;
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(240, 80);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 10, 60, 120, 15, imagecolorallocate($img, 0, 0, 0));
        imageline($img, 120, 15, 230, 60, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    private function sig(): array
    {
        return ['signature_data' => $this->png()];
    }

    private function forms(): FormRequestService
    {
        return app(FormRequestService::class);
    }

    private function loanForm(Employee $e, array $request = []): HrFormRequest
    {
        $template = HrFormTemplate::forCompany($this->company->id)->where('code', 'loan')->firstOrFail();
        $request += ['loan_reason' => 'Family', 'loan_amount' => 3000, 'monthly_installment' => 300, 'consent' => true];

        return $this->forms()->create($this->company->id, $this->company, $template, $e, $request);
    }

    private function submitForm(HrFormRequest $form): HrFormRequest
    {
        return $this->forms()->submit($this->company->id, $this->company, $form, $this->sig(), null);
    }

    private function pendingStep(HrFormRequest $form): HrApprovalRequestStep
    {
        $approval = HrApprovalRequest::forCompany($this->company->id)->findOrFail($form->approval_request_id);

        return HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $approval->id)->where('round', $approval->round)->where('status', 'pending')->orderBy('id')->firstOrFail();
    }

    private function sectionInput(HrFormRequest $form, HrApprovalRequestStep $step, array $overrides = []): array
    {
        $schema = $this->forms()->version($form)->schema;
        $section = $step->form_section ? FormSchema::section($schema, $step->form_section) : null;
        $data = [];
        foreach ($section ? FormSchema::inputFields($section) : [] as $field) {
            if (empty($field['required'])) {
                continue;
            }
            $data[$field['key']] = match ($field['type']) {
                'date' => '2030-01-02', 'number', 'money' => 100, 'checkbox' => true, 'select' => $field['options'][0]['value'] ?? '1', default => 'ok',
            };
        }
        foreach ($section['items'] ?? [] as $item) {
            $data['items'][$item['key']] = ['status' => $section['item_statuses'][0]['value'], 'remarks' => 'ok', 'value' => isset($section['item_value']) ? 10 : null];
        }

        return array_replace($data, $overrides[$step->form_section] ?? []);
    }

    /** The company owner approves every pending step until the approval finishes. */
    private function approveAll(HrFormRequest $form, array $overrides = [], array $extraInput = []): void
    {
        for ($guard = 0; $guard < 20; $guard++) {
            $form = $form->fresh();
            $approval = HrApprovalRequest::forCompany($this->company->id)->find($form->approval_request_id);
            if (!$approval || $approval->status !== 'pending') {
                break;
            }
            $step = app(ApprovalEngine::class)->actionableStepsFor($this->company, $approval)->first();
            $this->assertNotNull($step, 'a pending approval must have a step the owner can act on');
            $this->forms()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['comment' => 'ok', 'data' => $this->sectionInput($form, $step, $overrides)] + $this->sig() + $extraInput);
        }
    }

    /** A loan made directly (as the form would), with the first payroll items. */
    private function makeLoan(Employee $e, float $approved = 900, float $instalment = 300, ?Carbon $start = null, array $attrs = [], ?array $schedule = null): HrLoan
    {
        $loan = app(LoanService::class)->persist($this->company->id, $this->company->id, $attrs + ['employee_id' => $e->id, 'approved_on' => now()->toDateString()], $approved, $instalment, $start ?? Carbon::now()->startOfMonth(), $schedule);
        LoanLedger::event($loan, 'created', $this->company->id, null, $approved, 'test');
        app(LoanPayrollService::class)->sync($loan);

        return $loan->fresh();
    }

    /** What Hrm payroll does with the pending items of an employee up to the end of the current month. */
    private function runPayroll(Employee $e, int $payrollId = 900001): array
    {
        $ids = app(PayrollItemService::class)->pending($this->company->id, $e->id, now()->endOfMonth())->where('kind', 'loan_instalment')->pluck('id')->all();
        app(PayrollItemService::class)->markPosted($this->company->id, $ids, $payrollId);

        return $ids;
    }

    private function pendingItems(HrLoan $loan)
    {
        return HrPayrollItem::forCompany($this->company->id)->where('employee_id', $loan->employee_id)->where('kind', 'loan_instalment')->where('status', 'pending')->orderBy('period_date')->get();
    }

    private function assertField(string $field, callable $fn): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), 'Expected an error on ' . $field . ', got ' . json_encode(array_keys($e->errors())));

            return;
        }
        $this->fail('Expected a validation error on ' . $field);
    }

    private function inertia(string $url): \Illuminate\Testing\TestResponse
    {
        return $this->get($url, [
            'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        ]);
    }
}
