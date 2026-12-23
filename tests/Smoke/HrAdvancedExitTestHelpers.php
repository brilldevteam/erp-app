<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Exit\ExitCaseService;
use Workdo\HrAdvanced\Services\Forms\FormRequestService;
use Workdo\HrAdvanced\Services\Forms\FormSchema;

/** Shared setup for the Release 4 exit and settlement tests (scratch database only, every change is rolled back). */
trait HrAdvancedExitTestHelpers
{
    private User $company;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_exit_cases') || !Schema::hasTable('hra_settlements') || !Permission::where('name', 'view-hra-exit')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations 2026_12_27_* first (scratch database).');
        }
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']);
        DB::table('add_ons')->insertOrIgnore(['module' => 'HrAdvanced', 'name' => 'HR Advanced', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hr-advanced', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 31]);
        DB::table('add_ons')->where('module', 'HrAdvanced')->update(['is_enable' => 1]);
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->company = $this->makeCompany('hrx-a');
        $this->other = $this->makeCompany('hrx-b');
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
            'name' => 'HRX ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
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
            'created_by' => $company->id, 'creator_id' => $company->id, 'is_enable_login' => 1]);
        $employee = Employee::create($extra + ['employee_id' => 'E' . random_int(100000, 999999), 'gender' => 'Male', 'basic_salary' => 3000, 'user_id' => $user->id, 'creator_id' => $company->id, 'created_by' => $company->id]);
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

    private function exits(): ExitCaseService
    {
        return app(ExitCaseService::class);
    }

    private function forms(): FormRequestService
    {
        return app(FormRequestService::class);
    }

    private function inertia(string $url): \Illuminate\Testing\TestResponse
    {
        return $this->get($url, [
            'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        ]);
    }

    private function props(string $url): array
    {
        $response = $this->inertia($url);
        $response->assertOk();

        return $response->json('props');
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

    /** A draft case for an employee, last working day in $days days. */
    private function newCase(Employee $e, int|string $days = 30, array $extra = [], bool $withForm = true): HrExitCase
    {
        $lwd = is_int($days) ? now()->addDays($days)->toDateString() : $days;

        return $this->exits()->create($this->company->id, $this->company, $e, $extra + ['exit_type' => 'resignation', 'residence_outcome' => 'cancel_and_leave', 'last_working_day' => $lwd, 'reason' => 'Personal'], $withForm);
    }

    /** Valid input for an approver section: every required field, every checklist item (item overrides replace single items). */
    private function sectionInput(HrFormRequest $form, HrApprovalRequestStep $step, array $itemOverrides = []): array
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
        foreach ($itemOverrides[$step->form_section] ?? [] as $key => $entry) {
            $data['items'][$key] = $entry;
        }

        return $data;
    }

    /** The company owner approves pending form steps until the approval ends. @return string[] sections signed, in order */
    private function approveForm(HrFormRequest $form, array $itemOverrides = [], ?callable $afterEach = null): array
    {
        $signed = [];
        for ($guard = 0; $guard < 20; $guard++) {
            $form = $form->fresh();
            $approval = HrApprovalRequest::forCompany($this->company->id)->find($form->approval_request_id);
            if (!$approval || $approval->status !== 'pending') {
                break;
            }
            $steps = app(ApprovalEngine::class)->actionableStepsFor($this->company, $approval);
            $this->assertNotEmpty($steps, 'a pending approval must have a step the owner can act on');
            $step = $steps->first();
            $this->forms()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['comment' => 'ok', 'data' => $this->sectionInput($form, $step, $itemOverrides)] + $this->sig());
            $signed[] = $step->form_section;
            if ($afterEach) {
                $afterEach($step->form_section);
            }
        }

        return $signed;
    }

    /** Approves a settlement through its chain (owner acts on every step). @return int steps approved */
    private function approveSettlement(\Workdo\HrAdvanced\Models\HrSettlement $settlement): int
    {
        $count = 0;
        for ($guard = 0; $guard < 10; $guard++) {
            $approval = HrApprovalRequest::forCompany($this->company->id)->findOrFail($settlement->fresh()->approval_request_id);
            if ($approval->status !== 'pending') {
                break;
            }
            $steps = app(ApprovalEngine::class)->actionableStepsFor($this->company, $approval);
            $this->assertNotEmpty($steps);
            app(ApprovalEngine::class)->act($this->company->id, $this->company, $steps->first()->id, 'approve', 'ok');
            $count++;
        }

        return $count;
    }

    /** Case that went through the cancellation approval: status clearance, employee under cancellation. */
    private function approvedCase(Employee $e, int|string $days = 30, array $extra = []): HrExitCase
    {
        $case = $this->newCase($e, $days, $extra);
        $case = $this->exits()->submitCancellation($this->company->id, $this->company, $case, $this->sig());
        $this->approveForm(HrFormRequest::forCompany($this->company->id)->findOrFail($case->cancellation_form_request_id));

        return $case->fresh();
    }

    private function template(string $code, ?User $company = null): HrFormTemplate
    {
        return HrFormTemplate::forCompany(($company ?? $this->company)->id)->where('code', $code)->firstOrFail();
    }
}
