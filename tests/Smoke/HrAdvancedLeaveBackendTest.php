<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Hrm\Events\UpdateLeaveStatus;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Models\LeaveType;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Database\Seeders\LeavePolicySeeder;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeaveLedger;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Services\Import\LeaveImportService;
use Workdo\HrAdvanced\Services\Leave\LeaveApprovalService;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;
use Workdo\HrAdvanced\Services\Leave\LeaveRequestService;
use Workdo\HrAdvanced\Services\Leave\OnLeaveSync;
use Workdo\HrAdvanced\Services\Leave\PayrollItemService;
use Workdo\HrAdvanced\Services\Leave\RejoinService;

/** HR Advanced Release 2 (Leave) backend. Runs on a scratch database; every change is rolled back. */
class HrAdvancedLeaveBackendTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private User $other;
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_leave_details') || !Permission::where('name', 'approve-hra-leave')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations (2026_12_23_*) first.');
        }
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']);
        DB::table('add_ons')->insertOrIgnore(['module' => 'HrAdvanced', 'name' => 'HR Advanced', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hr-advanced', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 31]);
        DB::table('add_ons')->where('module', 'HrAdvanced')->update(['is_enable' => 1]);
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->company = $this->makeCompany('hrl-a');
        $this->other = $this->makeCompany('hrl-b');
        foreach ([$this->company, $this->other] as $c) {
            DocumentTypeSeeder::seedForCompany($c->id);
            LeavePolicySeeder::seedForCompany($c->id);
        }
        $this->signIn($this->company);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    // ----------------------------------------------------------- helpers

    private function makeCompany(string $slug): User
    {
        $user = User::create([
            'name' => 'HRL ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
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

    private function policy(string $kind, array $values, ?User $company = null): HrLeavePolicy
    {
        $policy = HrLeavePolicy::forCompany(($company ?? $this->company)->id)->where('kind', $kind)->whereNull('grade_id')->whereNull('establishment_id')->firstOrFail();
        $policy->update($values);

        return $policy->fresh();
    }

    private function data(Employee $e, ?Employee $handover, string $kind = 'annual', string $start = '2030-03-04', string $end = '2030-03-08', array $extra = []): array
    {
        return $extra + [
            'employee_id' => $e->id, 'kind' => $kind, 'start_date' => $start, 'end_date' => $end, 'reason' => 'Test',
            'handover_to_employee_id' => $handover?->id, 'conditions_accepted' => true, 'ticket_option' => 'company',
        ];
    }

    private function create(array $data, ?UploadedFile $file = null): HrLeaveDetail
    {
        return app(LeaveRequestService::class)->create($this->company->id, $this->company, $data, $file)['detail'];
    }

    private function approve(HrLeaveDetail $d, array $hr = [], array $opts = []): HrLeaveDetail
    {
        return app(LeaveApprovalService::class)->approve($this->company->id, $this->company, $d->leave_application_id, $hr, $opts);
    }

    private function assertRule(string $field, callable $fn): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), 'Expected an error on ' . $field . ', got ' . json_encode(array_keys($e->errors())));

            return;
        }
        $this->fail('Expected a validation error on ' . $field);
    }

    private function ledgerSum(Employee $e, string $bucket, int $year): float
    {
        return round((float) HrLeaveLedger::forCompany($this->company->id)->where('employee_id', $e->id)->where('bucket', $bucket)->where('year', $year)->sum('days'), 2);
    }

    private function doc(Employee $e, string $code, ?string $expiry): HrDocument
    {
        $type = HrDocumentType::forCompany($e->created_by)->where('code', $code)->firstOrFail();

        return HrDocument::createForCompany($e->created_by, ['employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'N' . random_int(100000, 999999) . 'X', 'expiry_date' => $expiry]);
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

    // ----------------------------------------------------------- policies

    public function test_defaults_are_seeded_neutral_and_idempotent(): void
    {
        $cid = $this->company->id;
        $this->assertSame(10, HrLeavePolicy::forCompany($cid)->count());
        LeavePolicySeeder::seedForCompany($cid);
        LeavePolicySeeder::seedForCompany($cid);
        $this->assertSame(10, HrLeavePolicy::forCompany($cid)->count());
        $this->assertSame(10, LeaveType::where('created_by', $cid)->whereIn('name', array_column(LeavePolicySeeder::DEFAULTS, 0))->count());
        foreach (HrLeavePolicy::forCompany($cid)->get() as $p) {
            $this->assertNull($p->entitlement_days_per_year, $p->kind . ' entitlement must be unconfirmed');
            $this->assertSame('none', $p->accrual);
            $this->assertNull($p->paid_days);
        }
        $emergency = HrLeavePolicy::forCompany($cid)->where('kind', 'emergency')->first();
        $this->assertEquals(10, $emergency->max_days_per_request);
        $this->assertSame(1, $emergency->max_requests_per_year);
        $this->assertTrue($emergency->excess_from_annual);
        $this->assertTrue((bool) HrLeavePolicy::forCompany($cid)->where('kind', 'maternity')->value('female_only'));
        $this->assertTrue((bool) HrLeavePolicy::forCompany($cid)->where('kind', 'hajj')->value('once_in_service'));
        $this->assertTrue((bool) HrLeavePolicy::forCompany($cid)->where('kind', 'sick')->value('requires_attachment'));
        $this->assertTrue((bool) HrLeavePolicy::forCompany($cid)->where('kind', 'local')->value('half_day_allowed'));
        $this->assertFalse((bool) LeaveType::where('created_by', $cid)->where('name', 'Unpaid Leave')->value('is_paid'));
        $this->assertTrue((bool) LeaveType::where('created_by', $cid)->where('name', 'Annual Leave')->value('is_paid'));
    }

    public function test_policy_resolution_order_most_specific_wins(): void
    {
        $cid = $this->company->id;
        $g1 = HrMaster::createForCompany($cid, ['type' => 'grade', 'name_en' => 'G1']);
        $g2 = HrMaster::createForCompany($cid, ['type' => 'grade', 'name_en' => 'G2']);
        $e1 = HrEstablishment::createForCompany($cid, ['name_en' => 'E1']);
        $typeId = HrLeavePolicy::forCompany($cid)->where('kind', 'annual')->value('leave_type_id');
        $mk = fn (array $scope, float $days) => HrLeavePolicy::createForCompany($cid, $scope + ['kind' => 'annual', 'leave_type_id' => $typeId, 'entitlement_days_per_year' => $days]);
        $mk(['grade_id' => $g1->id], 11);
        $mk(['establishment_id' => $e1->id], 22);
        $mk(['grade_id' => $g1->id, 'establishment_id' => $e1->id], 33);

        $r = app(LeavePolicyResolver::class);
        $this->assertEquals(33, $r->resolve($cid, 'annual', $g1->id, $e1->id)->entitlement_days_per_year);
        $this->assertEquals(22, $r->resolve($cid, 'annual', $g2->id, $e1->id)->entitlement_days_per_year);
        $this->assertEquals(22, $r->resolve($cid, 'annual', null, $e1->id)->entitlement_days_per_year);
        $this->assertEquals(11, $r->resolve($cid, 'annual', $g1->id, null)->entitlement_days_per_year);
        $this->assertNull($r->resolve($cid, 'annual', $g2->id, null)->entitlement_days_per_year); // default
        $this->assertNull($r->resolve($cid, 'annual', null, null)->entitlement_days_per_year);

        $employee = $this->emp(null, [], ['grade_id' => $g1->id, 'establishment_id' => $e1->id]);
        $this->assertEquals(33, $r->forEmployee($cid, $employee->id, 'annual')->entitlement_days_per_year);
        // Inactive policies never match.
        HrLeavePolicy::forCompany($cid)->where('grade_id', $g1->id)->where('establishment_id', $e1->id)->update(['is_active' => false]);
        $this->assertEquals(22, $r->forEmployee($cid, $employee->id, 'annual')->entitlement_days_per_year);
    }

    // ----------------------------------------------------------- request rules

    public function test_request_rules_overlap_female_once_cap_attachment_handover_halfday(): void
    {
        $e = $this->emp();
        $h = $this->emp();
        $first = $this->create($this->data($e, $h));
        $this->assertSame('requested', $first->state);
        $this->assertSame('pending', LeaveApplication::find($first->leave_application_id)->status);
        $this->assertEquals(5, $first->days);
        $this->assertSame($e->user_id, LeaveApplication::find($first->leave_application_id)->employee_id);

        // overlap with the pending one
        $this->assertRule('start_date', fn () => $this->create($this->data($e, $h, 'annual', '2030-03-08', '2030-03-10')));
        // handover rules
        $this->assertRule('handover_to_employee_id', fn () => $this->create($this->data($e, null, 'annual', '2030-04-01', '2030-04-02')));
        $this->assertRule('handover_to_employee_id', fn () => $this->create($this->data($e, $e, 'annual', '2030-04-01', '2030-04-02')));
        $foreign = $this->emp($this->other);
        $this->assertRule('handover_to_employee_id', fn () => $this->create($this->data($e, $foreign, 'annual', '2030-04-01', '2030-04-02')));
        $away = $this->emp(null, [], ['status' => 'on_leave']);
        $this->assertRule('handover_to_employee_id', fn () => $this->create($this->data($e, $away, 'annual', '2030-04-01', '2030-04-02')));
        // conditions
        $this->assertRule('conditions_accepted', fn () => $this->create($this->data($e, $h, 'annual', '2030-04-01', '2030-04-02', ['conditions_accepted' => false])));
        // ticket option follows policy
        $this->assertRule('ticket_option', fn () => $this->create($this->data($e, $h, 'annual', '2030-04-01', '2030-04-02', ['ticket_option' => 'none'])));
        // half day not allowed on annual, allowed on local
        $this->assertRule('is_half_day', fn () => $this->create($this->data($e, $h, 'annual', '2030-04-01', '2030-04-01', ['is_half_day' => true])));
        $half = $this->create($this->data($e, null, 'local', '2030-04-01', '2030-04-05', ['is_half_day' => true, 'ticket_option' => 'none']));
        $this->assertEquals(0.5, $half->days);
        $halfApp = LeaveApplication::find($half->leave_application_id);
        $this->assertTrue($halfApp->is_half_day);
        $this->assertSame('2030-04-01', $halfApp->end_date->format('Y-m-d'));

        // female only (maternity)
        $this->assertRule('kind', fn () => $this->create($this->data($e, null, 'maternity', '2030-06-01', '2030-06-30')));
        $woman = $this->emp(null, ['gender' => 'Female']);
        $this->assertSame('requested', $this->create($this->data($woman, null, 'maternity', '2030-06-01', '2030-06-30'))->state);

        // once in service (hajj)
        $this->create($this->data($e, null, 'hajj', '2030-07-01', '2030-07-10'));
        $this->assertRule('kind', fn () => $this->create($this->data($e, null, 'hajj', '2031-07-01', '2031-07-10')));

        // attachment on sick
        $this->assertRule('medical_certificate', fn () => $this->create($this->data($e, null, 'sick', '2030-09-01', '2030-09-02')));
        $sick = $this->create($this->data($e, null, 'sick', '2030-09-01', '2030-09-02'), UploadedFile::fake()->create('cert.pdf', 20, 'application/pdf'));
        $this->assertNotNull($sick->medical_certificate_path);
        Storage::disk('local')->assertExists($sick->medical_certificate_path);

        // omrah reason required, undertime hours required
        $this->assertRule('reason', fn () => $this->create($this->data($e, null, 'omrah', '2030-10-01', '2030-10-07', ['reason' => ''])));
        $this->assertRule('undertime_hours', fn () => $this->create($this->data($e, null, 'undertime', '2030-10-10', '2030-10-10')));
        $under = $this->create($this->data($e, null, 'undertime', '2030-10-10', '2030-10-10', ['undertime_hours' => 2]));
        $this->assertEquals(0, $under->days);
        $this->assertEquals(2, $under->undertime_hours);

        // employee without a user account
        $noUser = Employee::create(['employee_id' => 'NU1', 'gender' => 'Male', 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $this->assertRule('employee_id', fn () => $this->create($this->data($noUser, $h, 'local', '2030-11-01', '2030-11-02', ['ticket_option' => 'none'])));
    }

    public function test_emergency_cap_excess_from_annual_and_yearly_limit(): void
    {
        $e = $this->emp();
        $detail = $this->create($this->data($e, null, 'emergency', '2030-05-01', '2030-05-12', ['ticket_option' => 'none']));
        $this->assertEquals(12, $detail->days);
        $this->assertEquals(2, $detail->excess_annual_days);

        $this->approve($detail);
        $this->assertSame(-10.0, $this->ledgerSum($e, 'emergency', 2030));
        $this->assertSame(-2.0, $this->ledgerSum($e, 'annual', 2030));

        // once a year
        $this->assertRule('kind', fn () => $this->create($this->data($e, null, 'emergency', '2030-08-01', '2030-08-02', ['ticket_option' => 'none'])));

        // excess needs annual balance when the annual entitlement is confirmed
        $this->policy('annual', ['entitlement_days_per_year' => 1]);
        $e2 = $this->emp();
        $this->assertRule('end_date', fn () => $this->create($this->data($e2, null, 'emergency', '2030-05-01', '2030-05-12', ['ticket_option' => 'none'])));
        // 10 days exactly: no excess, no annual check
        $ok = $this->create($this->data($e2, null, 'emergency', '2030-05-01', '2030-05-10', ['ticket_option' => 'none']));
        $this->assertEquals(0, $ok->excess_annual_days);
    }

    public function test_balance_check_skipped_when_policy_not_set_and_enforced_when_set(): void
    {
        $e = $this->emp();
        $h = $this->emp();
        $result = app(LeaveRequestService::class)->create($this->company->id, $this->company, $this->data($e, $h));
        $this->assertContains('policy_not_set', $result['warnings']);

        $this->policy('annual', ['entitlement_days_per_year' => 6]);
        // 5 days already pending: only 1 left
        $this->assertRule('start_date', fn () => $this->create($this->data($e, $h, 'annual', '2030-04-01', '2030-04-03')));
        $this->assertSame('requested', $this->create($this->data($e, $h, 'annual', '2030-04-01', '2030-04-01'))->state);
        $balances = app(LeaveBalanceService::class);
        $policy = HrLeavePolicy::forCompany($this->company->id)->where('kind', 'annual')->first();
        $this->assertSame(0.0, $balances->available($this->company->id, $e->id, $policy, 'annual', 2030));
        // accrual policies read the ledger only
        $policy->update(['accrual' => 'monthly']);
        $this->assertSame(-6.0, $balances->available($this->company->id, $e->id, $policy->fresh(), 'annual', 2030)); // ledger 0 minus 6 pending
    }

    public function test_approval_rechecks_balance_only_when_policy_sets_days(): void
    {
        // placeholder policy (no yearly days): approval still works, as before
        $e = $this->emp();
        $h = $this->emp();
        $free = $this->create($this->data($e, $h));
        $this->assertSame('approved', $this->approve($free)->state);

        // days set: a request that fitted when made is refused once the balance has dropped
        $this->policy('annual', ['entitlement_days_per_year' => 6]);
        $e2 = $this->emp();
        $first = $this->create($this->data($e2, $h, 'annual', '2030-03-04', '2030-03-08')); // 5 days
        HrLeavePolicy::forCompany($this->company->id)->where('kind', 'annual')->whereNull('grade_id')->whereNull('establishment_id')
            ->update(['entitlement_days_per_year' => 3]);
        $this->assertRule('state', fn () => $this->approve($first));
        $this->assertNotSame('approved', $first->fresh()->state);

        // enough balance again: approves
        $this->policy('annual', ['entitlement_days_per_year' => 6]);
        $this->assertSame('approved', $this->approve($first->fresh())->state);
    }

    public function test_working_day_basis_skips_weekends_and_holidays(): void
    {
        $e = $this->emp();
        DB::table('settings')->updateOrInsert(['key' => 'working_days', 'created_by' => $this->company->id], ['value' => json_encode([0, 1, 2, 3, 4]), 'is_public' => 0, 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::forget('company_settings_' . $this->company->id);
        $this->policy('local', ['day_basis' => 'working']);
        // 2030-03-04 is a Monday; Mon-Sun = 7 calendar days, Fri+Sat excluded = 5
        $d = $this->create($this->data($e, null, 'local', '2030-03-04', '2030-03-10', ['ticket_option' => 'none']));
        $this->assertEquals(5, $d->days);
        Holiday::create(['name' => 'H', 'start_date' => '2030-03-12', 'end_date' => '2030-03-12', 'created_by' => $this->company->id, 'creator_id' => $this->company->id]);
        $d2 = $this->create($this->data($e, null, 'local', '2030-03-11', '2030-03-13', ['ticket_option' => 'none']));
        $this->assertEquals(2, $d2->days); // Mon, Wed (Tue is a holiday)
    }

    // ----------------------------------------------------------- approval

    public function test_approve_posts_ledger_once_and_is_idempotent(): void
    {
        $e = $this->emp();
        $h = $this->emp();
        $this->policy('annual', ['entitlement_days_per_year' => 30]);
        $d = $this->create($this->data($e, $h));
        $approved = $this->approve($d, [], ['comment' => 'ok']);

        $this->assertSame('approved', $approved->state);
        $app = LeaveApplication::find($d->leave_application_id);
        $this->assertSame('approved', $app->status);
        $this->assertSame($this->company->id, (int) $app->approved_by);
        $this->assertSame(1, HrLeaveLedger::forCompany($this->company->id)->where('leave_application_id', $app->id)->count());
        $this->assertSame(-5.0, $this->ledgerSum($e, 'annual', 2030));
        $this->assertSame('2030-03-04', HrEmployeeProfile::where('employee_id', $e->id)->first()->last_vacation_date->format('Y-m-d'));

        $this->assertRule('state', fn () => $this->approve($d));
        $svc = app(LeaveBalanceService::class);
        $this->assertSame([], $svc->postTaken($approved->fresh(), $app->fresh()));
        app(LeaveApprovalService::class)->syncFromHrm($app->fresh());
        app(LeaveApprovalService::class)->syncFromHrm($app->fresh());
        $this->assertSame(1, HrLeaveLedger::forCompany($this->company->id)->where('leave_application_id', $app->id)->count());
        $this->assertSame(25.0, $svc->available($this->company->id, $e->id, HrLeavePolicy::forCompany($this->company->id)->where('kind', 'annual')->first(), 'annual', 2030));
    }

    public function test_approval_blocked_by_qid_or_passport_expiry_override_needs_permission_and_reason_and_is_audited(): void
    {
        $e = $this->emp();
        $h = $this->emp();
        $this->doc($e, 'qid', '2030-03-06'); // before the leave end (03-08)
        $d = $this->create($this->data($e, $h));
        $this->assertContains('expiry_overlap:qid', app(LeaveRequestService::class)->plan($this->company->id, $e, $this->data($e, $h, 'annual', '2030-03-04', '2030-03-08', ['_x' => 1]), $d->leave_application_id)['warnings']);

        $this->assertRule('expiry', fn () => $this->approve($d));
        $this->assertRule('expiry', fn () => $this->approve($d, [], ['override_reason' => 'trust me'])); // no permission
        $this->assertRule('override_reason', fn () => $this->approve($d, [], ['can_override' => true]));
        $this->assertSame('requested', $d->fresh()->state);
        $this->assertSame(0, HrLeaveLedger::forCompany($this->company->id)->count());

        $approved = $this->approve($d, [], ['can_override' => true, 'override_reason' => 'Renewal in progress']);
        $this->assertSame('approved', $approved->state);
        $this->assertSame('Renewal in progress', $approved->hr_override_reason);
        $this->assertSame($this->company->id, (int) $approved->hr_override_by);
        $this->assertTrue(DB::table('hra_audit_logs')->where('created_by', $this->company->id)->where('field', 'hr_override_reason')->where('new_value', 'Renewal in progress')->exists());

        // passport, and a document that expires AFTER the leave does not block
        $e2 = $this->emp();
        $this->doc($e2, 'passport', '2030-03-08');
        $d2 = $this->create($this->data($e2, $h, 'annual', '2030-03-04', '2030-03-08'));
        $this->assertRule('expiry', fn () => $this->approve($d2));
        $e3 = $this->emp();
        $this->doc($e3, 'qid', '2030-03-09');
        $this->doc($e3, 'passport', null);
        $this->assertSame('approved', $this->approve($this->create($this->data($e3, $h, 'annual', '2030-03-04', '2030-03-08')))->state);
        // snapshot masks the numbers
        $snap = $d->fresh()->expiry_snapshot;
        $this->assertStringStartsWith('****', $snap['qid']['number']);
        $this->assertSame('2030-03-06', $snap['qid']['expiry_date']);
    }

    public function test_reject_and_cancel_reverse_the_ledger_and_payroll_items(): void
    {
        $e = $this->emp();
        $h = $this->emp();
        $pending = $this->create($this->data($e, $h));
        $this->assertRule('comment', fn () => app(LeaveApprovalService::class)->reject($this->company->id, $this->company, $pending->leave_application_id, ' '));
        $rejected = app(LeaveApprovalService::class)->reject($this->company->id, $this->company, $pending->leave_application_id, 'No cover');
        $this->assertSame('rejected', $rejected->state);
        $this->assertSame('rejected', LeaveApplication::find($pending->leave_application_id)->status);
        $this->assertSame(0, HrLeaveLedger::forCompany($this->company->id)->count());
        $this->assertRule('state', fn () => $this->approve($pending));

        // approved local leave with unpaid days -> ledger + payroll item; cancel reverses both
        $local = $this->create($this->data($e, null, 'local', '2030-04-01', '2030-04-03', ['ticket_option' => 'none']));
        $this->approve($local, ['hr_paid_days' => 1, 'hr_unpaid_days' => 2]);
        $this->assertSame(-3.0, $this->ledgerSum($e, 'local', 2030));
        $this->assertSame(1, HrPayrollItem::forCompany($this->company->id)->where('status', 'pending')->count());
        $cancelled = app(LeaveApprovalService::class)->cancel($this->company->id, $this->company, $local->leave_application_id, 'Changed plans');
        $this->assertSame('cancelled', $cancelled->state);
        $this->assertSame(0.0, $this->ledgerSum($e, 'local', 2030));
        $this->assertSame(2, HrLeaveLedger::forCompany($this->company->id)->where('leave_application_id', $local->leave_application_id)->count());
        $this->assertSame(0, HrPayrollItem::forCompany($this->company->id)->where('status', 'pending')->count());
        $this->assertSame('rejected', LeaveApplication::find($local->leave_application_id)->status); // Hrm has no cancelled status
        $this->assertRule('state', fn () => app(LeaveApprovalService::class)->cancel($this->company->id, $this->company, $local->leave_application_id, 'again'));
        $this->assertRule('reason', fn () => app(LeaveApprovalService::class)->cancel($this->company->id, $this->company, $pending->leave_application_id, ''));

        // payroll already used the item -> cancel is refused and nothing changes
        $other = $this->create($this->data($e, null, 'local', '2030-05-01', '2030-05-03', ['ticket_option' => 'none']));
        $this->approve($other, ['hr_unpaid_days' => 1]);
        $items = app(PayrollItemService::class);
        $items->markPosted($this->company->id, $items->pending($this->company->id)->pluck('id')->all(), 99);
        $this->assertRule('state', fn () => app(LeaveApprovalService::class)->cancel($this->company->id, $this->company, $other->leave_application_id, 'late'));
        $this->assertSame('approved', $other->fresh()->state);
        $this->assertSame(-3.0, $this->ledgerSum($e, 'local', 2030));
    }

    // ----------------------------------------------------------- re-joining

    private function endedLeave(Employee $e, string $kind = 'local', int $endDaysAgo = 5, array $extra = []): HrLeaveDetail
    {
        $start = now()->subDays($endDaysAgo + 3)->toDateString();
        $end = now()->subDays($endDaysAgo)->toDateString();

        return $this->approve($this->create($this->data($e, null, $kind, $start, $end, ['ticket_option' => 'none'] + $extra)));
    }

    public function test_rejoin_delay_days_math_holidays_zero_and_negative(): void
    {
        $e = $this->emp();
        $d = $this->endedLeave($e);
        $end = Carbon::parse(LeaveApplication::find($d->leave_application_id)->end_date->format('Y-m-d'));
        $rejoin = app(RejoinService::class);
        $cid = $this->company->id;

        $this->assertSame(0, $rejoin->delayDays($cid, $d, $end, $end->copy()->addDay()));      // back the day after the end: no delay
        $this->assertSame(0, $rejoin->delayDays($cid, $d, $end, $end));                         // same day as the end
        $this->assertSame(0, $rejoin->delayDays($cid, $d, $end, $end->copy()->subDays(2)));      // early: never negative
        $this->assertSame(1, $rejoin->delayDays($cid, $d, $end, $end->copy()->addDays(2)));
        $this->assertSame(3, $rejoin->delayDays($cid, $d, $end, $end->copy()->addDays(4)));

        // holidays inside the window are excluded only when the policy says so
        Holiday::create(['name' => 'H', 'start_date' => $end->copy()->addDay()->toDateString(), 'end_date' => $end->copy()->addDays(2)->toDateString(), 'created_by' => $cid, 'creator_id' => $cid]);
        $this->assertSame(3, $rejoin->delayDays($cid, $d, $end, $end->copy()->addDays(4)));      // counts_holidays_in_delay default true
        $this->policy('local', ['counts_holidays_in_delay' => false]);
        $this->assertSame(1, app(RejoinService::class)->delayDays($cid, $d, $end, $end->copy()->addDays(4))); // window = end+1..end+3, two holidays removed
        $this->assertSame(0, app(RejoinService::class)->delayDays($cid, $d, $end, $end->copy()->addDays(3))); // window end+1..end+2 are both holidays
    }

    public function test_rejoin_record_treatments_checklist_and_status(): void
    {
        $cid = $this->company->id;
        $rejoin = app(RejoinService::class);

        // unpaid treatment -> payroll item; status back to working; last_rejoin_date
        $e = $this->emp();
        $d = $this->endedLeave($e);
        $this->assertSame('on_leave', HrEmployeeProfile::where('employee_id', $e->id)->value('status'));
        $end = Carbon::parse(LeaveApplication::find($d->leave_application_id)->end_date->format('Y-m-d'));
        $back = $end->copy()->addDays(3)->toDateString(); // 2 delay days
        $this->assertRule('delay_treatment', fn () => $rejoin->record($cid, $this->company, $d->leave_application_id, ['actual_return_date' => $back]));
        $this->assertRule('actual_return_date', fn () => $rejoin->record($cid, $this->company, $d->leave_application_id, ['actual_return_date' => now()->addDay()->toDateString(), 'delay_treatment' => 'unpaid']));
        $done = $rejoin->record($cid, $this->company, $d->leave_application_id, ['actual_return_date' => $back, 'delay_treatment' => 'unpaid', 'notes' => 'late flight']);
        $this->assertSame('ended', $done->state);
        $this->assertEquals(2, $done->delay_days);
        $this->assertSame('working', HrEmployeeProfile::where('employee_id', $e->id)->value('status'));
        $this->assertSame($back, HrEmployeeProfile::where('employee_id', $e->id)->first()->last_rejoin_date->format('Y-m-d'));
        $item = HrPayrollItem::forCompany($cid)->where('kind', 'delay_days')->where('leave_application_id', $d->leave_application_id)->first();
        $this->assertEquals(2, $item->quantity);
        $this->assertSame('pending', $item->status);
        $this->assertSame($end->copy()->addDay()->toDateString(), $item->period_date->format('Y-m-d'));
        $this->assertRule('state', fn () => $rejoin->record($cid, $this->company, $d->leave_application_id, ['actual_return_date' => $back, 'delay_treatment' => 'unpaid']));
        $this->assertSame(1, HrPayrollItem::forCompany($cid)->where('kind', 'delay_days')->count());

        // annual balance treatment -> ledger row; no payroll item
        $e2 = $this->emp();
        $d2 = $this->endedLeave($e2);
        $end2 = Carbon::parse(LeaveApplication::find($d2->leave_application_id)->end_date->format('Y-m-d'));
        $rejoin->record($cid, $this->company, $d2->leave_application_id, ['actual_return_date' => $end2->copy()->addDays(2)->toDateString(), 'delay_treatment' => 'annual_balance']);
        $this->assertSame(-1.0, $this->ledgerSum($e2, 'annual', (int) $end2->copy()->addDays(2)->format('Y')));
        $this->assertSame(0, HrPayrollItem::forCompany($cid)->where('employee_id', $e2->id)->where('kind', 'delay_days')->count());

        // no delay needs no treatment
        $e3 = $this->emp();
        $d3 = $this->endedLeave($e3);
        $end3 = Carbon::parse(LeaveApplication::find($d3->leave_application_id)->end_date->format('Y-m-d'));
        $r3 = $rejoin->record($cid, $this->company, $d3->leave_application_id, ['actual_return_date' => $end3->copy()->addDay()->toDateString()]);
        $this->assertEquals(0, $r3->delay_days);
        $this->assertSame('none', $r3->delay_treatment);

        // annual leave: checklist must be cleared unless HR closes with a reason
        $e4 = $this->emp();
        $h = $this->emp();
        $a = $this->approve($this->create($this->data($e4, $h, 'annual', now()->subDays(10)->toDateString(), now()->subDays(5)->toDateString())));
        $backDate = now()->subDays(4)->toDateString();
        $this->assertRule('checklist', fn () => $rejoin->record($cid, $this->company, $a->leave_application_id, ['actual_return_date' => $backDate]));
        $this->assertRule('checklist', fn () => $rejoin->record($cid, $this->company, $a->leave_application_id, ['actual_return_date' => $backDate, 'confirm_outstanding' => true], false));
        $this->assertRule('override_reason', fn () => $rejoin->record($cid, $this->company, $a->leave_application_id, ['actual_return_date' => $backDate, 'confirm_outstanding' => true], true));
        $this->assertCount(8, $rejoin->checklist($cid, $a));
        foreach (['equipment', 'keys', 'laptop', 'sim', 'vehicle', 'accommodation_keys', 'other'] as $item) {
            $rejoin->updateItem($cid, $this->company, $a, $item, 'returned', null);
        }
        $rejoin->updateItem($cid, $this->company, $a, 'passport', 'not_applicable', 'passport is out');
        $this->assertSame('ended', $rejoin->record($cid, $this->company, $a->leave_application_id, ['actual_return_date' => $backDate])->state);

        // HR closes with outstanding items and a reason
        $e5 = $this->emp();
        $b = $this->approve($this->create($this->data($e5, $h, 'annual', now()->subDays(10)->toDateString(), now()->subDays(5)->toDateString())));
        $closed = $rejoin->record($cid, $this->company, $b->leave_application_id, ['actual_return_date' => $backDate, 'confirm_outstanding' => true, 'override_reason' => 'Employee abroad'], true);
        $this->assertSame('Employee abroad', $closed->rejoin_override_reason);
    }

    // ----------------------------------------------------------- payroll items

    public function test_payroll_items_created_once_followed_and_unique(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $d = $this->create($this->data($e, null, 'local', '2030-04-01', '2030-04-04', ['ticket_option' => 'none']));
        $this->assertRule('hr_paid_days', fn () => $this->approve($d, ['hr_paid_days' => 3, 'hr_unpaid_days' => 3]));
        $this->approve($d, ['hr_paid_days' => 3]); // unpaid = the rest
        $live = fn () => HrPayrollItem::forCompany($cid)->where('leave_application_id', $d->leave_application_id)->where('status', '!=', 'cancelled');
        $this->assertSame(1, $live()->count());
        $this->assertEquals(1, $live()->first()->quantity);

        $svc = app(LeaveApprovalService::class);
        $svc->updateHr($cid, $this->company, $d->leave_application_id, ['hr_unpaid_days' => 2, 'hr_paid_days' => 2]);
        $this->assertSame(1, $live()->count());
        $this->assertEquals(2, $live()->first()->quantity);
        $svc->updateHr($cid, $this->company, $d->leave_application_id, ['hr_unpaid_days' => 0, 'hr_paid_days' => 4]);
        $this->assertSame(0, $live()->count());
        $svc->updateHr($cid, $this->company, $d->leave_application_id, ['hr_unpaid_days' => 1, 'hr_paid_days' => 3]);
        $this->assertSame(1, $live()->count());
        $this->assertSame(2, HrPayrollItem::forCompany($cid)->where('leave_application_id', $d->leave_application_id)->count()); // one cancelled, one live

        // the database itself refuses a second live row
        try {
            DB::table('hra_payroll_items')->insert(['employee_id' => $e->id, 'leave_application_id' => $d->leave_application_id, 'kind' => 'unpaid_days', 'quantity' => 1,
                'period_date' => '2030-04-01', 'status' => 'pending', 'is_active' => 1, 'created_by' => $cid, 'created_at' => now(), 'updated_at' => now()]);
            $this->fail('Duplicate live payroll item was accepted');
        } catch (\Illuminate\Database\QueryException $e2) {
            $this->assertSame('23000', (string) $e2->getCode());
        }

        // pending / markPosted / tenant safety
        $items = app(PayrollItemService::class);
        $this->assertCount(1, $items->pending($cid));
        $this->assertCount(0, $items->pending($cid, null, '2030-03-01'));
        $this->assertSame(0, $items->markPosted($this->other->id, $live()->pluck('id')->all(), 5));
        $this->assertSame(1, $items->markPosted($cid, $live()->pluck('id')->all(), 5));
        $this->assertSame(0, $items->markPosted($cid, $live()->pluck('id')->all(), 6)); // already posted
        $this->assertCount(0, $items->pending($cid));

        // unpaid kind: Hrm deducts natively (type is unpaid) -> no item; if the Hrm type is paid the item carries all days
        $u = $this->create($this->data($e, null, 'unpaid', '2030-06-01', '2030-06-05', ['ticket_option' => 'none']));
        $this->approve($u);
        $this->assertSame(0, HrPayrollItem::forCompany($cid)->where('leave_application_id', $u->leave_application_id)->count());
        LeaveType::where('created_by', $cid)->where('name', 'Unpaid Leave')->update(['is_paid' => true]);
        $u2 = $this->create($this->data($e, null, 'unpaid', '2030-07-01', '2030-07-05', ['ticket_option' => 'none']));
        $this->approve($u2);
        $this->assertEquals(5, HrPayrollItem::forCompany($cid)->where('leave_application_id', $u2->leave_application_id)->value('quantity'));

        // undertime: unpaid hours
        $ut = $this->create($this->data($e, null, 'undertime', '2030-08-01', '2030-08-01', ['undertime_hours' => 2, 'ticket_option' => 'none']));
        $this->approve($ut, ['hr_unpaid_hours' => 1.5]);
        $row = HrPayrollItem::forCompany($cid)->where('leave_application_id', $ut->leave_application_id)->first();
        $this->assertSame('undertime_hours', $row->kind);
        $this->assertEquals(1.5, $row->quantity);
        $this->assertSame(0, HrLeaveLedger::forCompany($cid)->where('leave_application_id', $ut->leave_application_id)->count());
    }

    public function test_blocking_for_period_lists_missing_hr_days_and_unrecorded_returns(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $d = $this->endedLeave($e, 'local', 5); // approved, ended 5 days ago, no hr days, no return
        $blocking = app(PayrollItemService::class)->blockingForPeriod($cid, now()->subMonth(), now());
        $reasons = collect($blocking)->where('leave_application_id', $d->leave_application_id)->pluck('reason')->all();
        $this->assertEqualsCanonicalizing(['hr_days_missing', 'return_not_recorded'], $reasons);
        app(LeaveApprovalService::class)->updateHr($cid, $this->company, $d->leave_application_id, ['hr_paid_days' => 4, 'hr_unpaid_days' => 0]);
        $end = LeaveApplication::find($d->leave_application_id)->end_date->format('Y-m-d');
        app(RejoinService::class)->record($cid, $this->company, $d->leave_application_id, ['actual_return_date' => Carbon::parse($end)->addDay()->toDateString()]);
        $this->assertSame([], collect(app(PayrollItemService::class)->blockingForPeriod($cid, now()->subMonth(), now()))->where('leave_application_id', $d->leave_application_id)->all());
    }

    // ----------------------------------------------------------- ledger

    public function test_ledger_rows_are_immutable_and_opening_adjust_accrual_carry_forward(): void
    {
        $cid = $this->company->id;
        $e = $this->emp(null, ['date_of_joining' => '2020-01-01']);
        $svc = app(LeaveBalanceService::class);

        $this->assertRule('reason', fn () => $svc->credit($cid, $e, 'annual', 2030, 'opening', 10, ' ', $this->company->id));
        $row = $svc->credit($cid, $e, 'annual', 2030, 'opening', 10, 'Carried from the old system', $this->company->id);
        $this->assertRule('entry_type', fn () => $svc->credit($cid, $e, 'annual', 2030, 'opening', 5, 'again', $this->company->id));
        $svc->credit($cid, $e, 'annual', 2030, 'adjustment', -2, 'Correction', $this->company->id);
        $this->assertSame(8.0, $this->ledgerSum($e, 'annual', 2030));
        $this->assertSame(['opening' => 10.0, 'accrued' => 0.0, 'taken' => 0.0, 'adjusted' => -2.0, 'closing' => 8.0], $svc->summary($cid, $e->id, 'annual', 2030));

        try {
            $row->update(['days' => 99]);
            $this->fail('Ledger row was updated');
        } catch (\LogicException $x) {
            $this->assertStringContainsString('immutable', $x->getMessage());
        }
        try {
            $row->delete();
            $this->fail('Ledger row was deleted');
        } catch (\LogicException $x) {
            $this->assertStringContainsString('immutable', $x->getMessage());
        }
        $this->assertSame(8.0, $this->ledgerSum($e, 'annual', 2030));

        // monthly accrual: entitlement / 12, once per month
        $this->policy('annual', ['entitlement_days_per_year' => 24, 'accrual' => 'monthly']);
        $r1 = $svc->runAccrual($cid, 2031, 1, $this->company->id);
        $this->assertSame(1, $r1['created']);
        $r2 = $svc->runAccrual($cid, 2031, 1, $this->company->id);
        $this->assertSame(0, $r2['created']);
        $this->assertSame(1, $r2['skipped']);
        $svc->runAccrual($cid, 2031, 2, $this->company->id);
        $this->assertSame(4.0, $this->ledgerSum($e, 'annual', 2031));
        // carry forward 2030 closing (8) into 2032? only previous year: 2031 closing 4 -> 2032 opening
        $cf = $svc->carryForward($cid, 2032, ['annual'], $this->company->id);
        $this->assertSame(1, $cf['created']);
        $this->assertSame(0, $svc->carryForward($cid, 2032, ['annual'], $this->company->id)['created']);
        $this->assertSame(4.0, $this->ledgerSum($e, 'annual', 2032));

        // staff cancelled/absconded never accrue; someone who joins later does not accrue earlier
        $gone = $this->emp(null, [], ['status' => 'cancelled']);
        $late = $this->emp(null, ['date_of_joining' => '2040-01-01']);
        $svc->runAccrual($cid, 2033, 1, $this->company->id);
        $this->assertSame(0.0, $this->ledgerSum($gone, 'annual', 2033));
        $this->assertSame(0.0, $this->ledgerSum($late, 'annual', 2033));
    }

    // ----------------------------------------------------------- sync command

    public function test_leave_sync_sets_and_clears_on_leave_and_alerts_are_idempotent(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $h = $this->emp();
        // starts tomorrow: approval does not change status
        $future = $this->approve($this->create($this->data($e, $h, 'annual', now()->addDay()->toDateString(), now()->addDays(6)->toDateString())));
        $this->assertSame('working', HrEmployeeProfile::where('employee_id', $e->id)->value('status'));

        $sync = app(OnLeaveSync::class);
        $dry = $sync->run($cid, now()->addDay(), true);
        $this->assertSame(1, $dry['set_on_leave']);
        $this->assertSame('working', HrEmployeeProfile::where('employee_id', $e->id)->value('status')); // dry run saved nothing

        $first = $sync->run($cid, now()->addDay());
        $this->assertSame(1, $first['set_on_leave']);
        $this->assertSame('on_leave', HrEmployeeProfile::where('employee_id', $e->id)->value('status'));
        $again = $sync->run($cid, now()->addDay());
        $this->assertSame(0, $again['set_on_leave']);
        $this->assertSame(0, $again['alerts']);
        $this->assertTrue(DB::table('hra_audit_logs')->where('created_by', $cid)->where('field', 'status')->where('new_value', 'on_leave')->exists());

        // due back within 14 days alert for HR (company user), once
        $this->assertSame(1, DB::table('hra_leave_alerts')->where('created_by', $cid)->where('alert_type', 'due_back')->where('leave_application_id', $future->leave_application_id)->where('recipient_user_id', $this->company->id)->count());

        // the command itself, scheduled name, idempotent
        $this->assertSame(0, Artisan::call('hra:leave-sync', ['--company' => $cid]));
        $count = DB::table('hra_leave_alerts')->where('created_by', $cid)->count();
        Artisan::call('hra:leave-sync', ['--company' => $cid]);
        $this->assertSame($count, DB::table('hra_leave_alerts')->where('created_by', $cid)->count());
        $this->assertSame(2, Artisan::call('hra:leave-sync', ['--company' => 'abc'])); // invalid company id is refused

        // overdue: ended yesterday, not recorded
        $e2 = $this->emp();
        $late = $this->approve($this->create($this->data($e2, $h, 'annual', now()->subDays(8)->toDateString(), now()->subDay()->toDateString())));
        $sync->run($cid);
        $this->assertSame(1, DB::table('hra_leave_alerts')->where('leave_application_id', $late->leave_application_id)->where('alert_type', 'overdue')->where('recipient_user_id', $this->company->id)->count());
        $this->assertSame('on_leave', HrEmployeeProfile::where('employee_id', $e2->id)->value('status'));

        // recording the return clears on_leave
        $items = app(RejoinService::class);
        foreach (['equipment', 'keys', 'laptop', 'sim', 'passport', 'vehicle', 'accommodation_keys', 'other'] as $it) {
            $items->updateItem($cid, $this->company, $late, $it, 'returned', null);
        }
        $items->record($cid, $this->company, $late->leave_application_id, ['actual_return_date' => now()->toDateString(), 'delay_treatment' => 'none']);
        $this->assertSame('working', HrEmployeeProfile::where('employee_id', $e2->id)->value('status'));
        $sync->run($cid);
        $this->assertSame('working', HrEmployeeProfile::where('employee_id', $e2->id)->value('status'));

        // QID expiring inside an open leave raises an expiry_overlap alert (once)
        $e3 = $this->emp();
        $leave3 = $this->create($this->data($e3, $h, 'annual', now()->addDays(20)->toDateString(), now()->addDays(30)->toDateString()));
        $this->doc($e3, 'qid', now()->addDays(25)->toDateString());
        $sync->run($cid);
        $sync->run($cid);
        $this->assertSame(1, DB::table('hra_leave_alerts')->where('leave_application_id', $leave3->leave_application_id)->where('alert_type', 'expiry_overlap')->where('recipient_user_id', $this->company->id)->count());

        // a manually set status that is not on_leave/working is never touched, undertime never puts anyone on leave
        $e4 = $this->emp(null, [], ['status' => 'absconded']);
        $this->approve($this->create($this->data($e4, null, 'local', now()->subDay()->toDateString(), now()->addDay()->toDateString(), ['ticket_option' => 'none'])));
        $sync->run($cid);
        $this->assertSame('absconded', HrEmployeeProfile::where('employee_id', $e4->id)->value('status'));
        $e5 = $this->emp();
        $this->approve($this->create($this->data($e5, null, 'undertime', now()->toDateString(), now()->toDateString(), ['undertime_hours' => 1, 'ticket_option' => 'none'])));
        $sync->run($cid);
        $this->assertSame('working', HrEmployeeProfile::where('employee_id', $e5->id)->value('status'));
    }

    // ----------------------------------------------------------- Hrm screen events

    public function test_leave_approved_in_the_hrm_screen_posts_the_ledger_exactly_once_and_never_throws(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $typeId = HrLeavePolicy::forCompany($cid)->where('kind', 'annual')->value('leave_type_id');
        $app = new LeaveApplication();
        $app->fill(['employee_id' => $e->user_id, 'leave_type_id' => $typeId, 'start_date' => '2030-09-02', 'end_date' => '2030-09-06', 'total_days' => 5, 'reason' => 'Old screen',
            'status' => 'pending', 'creator_id' => $cid, 'created_by' => $cid]);
        $app->save();
        \Workdo\Hrm\Events\CreateLeaveApplication::dispatch(request(), $app);
        $detail = HrLeaveDetail::forCompany($cid)->where('leave_application_id', $app->id)->first();
        $this->assertNotNull($detail);
        $this->assertSame('requested', $detail->state);
        $this->assertSame('annual', $detail->kind);
        $this->assertSame(0, HrLeaveLedger::forCompany($cid)->count());

        $app->status = 'approved';
        $app->approved_by = $cid;
        $app->approved_at = now();
        $app->save();
        UpdateLeaveStatus::dispatch(request(), $app);
        UpdateLeaveStatus::dispatch(request(), $app);
        $this->assertSame('approved', $detail->fresh()->state);
        $this->assertSame(1, HrLeaveLedger::forCompany($cid)->where('leave_application_id', $app->id)->count());
        $this->assertSame(-5.0, $this->ledgerSum($e, 'annual', 2030));

        // moved back to pending in Hrm: charge reversed once
        $app->status = 'pending';
        $app->save();
        UpdateLeaveStatus::dispatch(request(), $app);
        UpdateLeaveStatus::dispatch(request(), $app);
        $this->assertSame(0.0, $this->ledgerSum($e, 'annual', 2030));
        $this->assertSame('requested', $detail->fresh()->state);
        // approved again: charged again
        $app->status = 'approved';
        $app->save();
        UpdateLeaveStatus::dispatch(request(), $app);
        $this->assertSame(-5.0, $this->ledgerSum($e, 'annual', 2030));

        // a leave whose type has no HR Advanced policy, or a garbage application, never breaks Hrm
        $plainType = LeaveType::create(['name' => 'Plain', 'max_days_per_year' => 5, 'is_paid' => true, 'color' => '#000000', 'creator_id' => $cid, 'created_by' => $cid]);
        $plain = new LeaveApplication();
        $plain->fill(['employee_id' => $e->user_id, 'leave_type_id' => $plainType->id, 'start_date' => '2031-01-02', 'end_date' => '2031-01-03', 'total_days' => 2, 'reason' => 'x',
            'status' => 'approved', 'creator_id' => $cid, 'created_by' => $cid]);
        $plain->save();
        UpdateLeaveStatus::dispatch(request(), $plain);
        $this->assertNull(HrLeaveDetail::forCompany($cid)->where('leave_application_id', $plain->id)->first());
        $ghost = new LeaveApplication(['employee_id' => 0, 'status' => 'approved']);
        UpdateLeaveStatus::dispatch(request(), $ghost);
        $this->assertTrue(true);
    }

    // ----------------------------------------------------------- HTTP: permissions, tenants, scopes

    public function test_every_action_is_permission_checked(): void
    {
        $e = $this->emp();
        $h = $this->emp();
        $d = $this->create($this->data($e, $h));
        $id = $d->leave_application_id;
        $none = $this->staff($this->company, ['view-hra-profiles']);
        $this->signIn($none);

        $gets = [route('hra.leave.index'), route('hra.leave.create'), route('hra.leave.show', $id), route('hra.leave.on-leave'), route('hra.leave.calendar'),
            route('hra.leave.balances.index'), route('hra.leave.balances.show', $e->id), route('hra.leave.policies.index'), route('hra.leave.rejoin.form', $id), route('hra.leave.certificate', $id)];
        foreach ($gets as $url) {
            $this->get($url)->assertSessionHas('error');
        }
        $this->get(route('hra.leave.preview', ['employee_id' => $e->id]))->assertForbidden();
        $this->get(route('hra.leave.rejoin.preview', $id))->assertForbidden();
        $posts = [
            [route('hra.leave.store'), $this->data($e, $h, 'annual', '2030-05-01', '2030-05-02')], [route('hra.leave.approve', $id), []], [route('hra.leave.reject', $id), ['comment' => 'x']],
            [route('hra.leave.cancel', $id), ['reason' => 'x']], [route('hra.leave.rejoin.store', $id), ['actual_return_date' => now()->toDateString()]],
            [route('hra.leave.balances.adjust', $e->id), ['bucket' => 'annual', 'year' => 2030, 'entry_type' => 'adjustment', 'days' => 1, 'reason' => 'x']],
            [route('hra.leave.balances.accrual'), ['mode' => 'accrual', 'year' => 2030, 'month' => 1]], [route('hra.leave.policies.store'), ['kind' => 'annual']],
        ];
        foreach ($posts as [$url, $body]) {
            $this->post($url, $body)->assertSessionHas('error');
        }
        $this->put(route('hra.leave.hr.update', $id), ['hr_paid_days' => 1])->assertSessionHas('error');
        $this->put(route('hra.leave.rejoin.item', [$id, 'keys']), ['status' => 'returned'])->assertSessionHas('error');
        $policyId = HrLeavePolicy::forCompany($this->company->id)->value('id');
        $this->put(route('hra.leave.policies.update', $policyId), [])->assertSessionHas('error');
        $this->delete(route('hra.leave.policies.destroy', $policyId))->assertSessionHas('error');
        $this->post(route('hra.leave.alerts.read'))->assertStatus(302); // own alerts only, harmless

        // nothing changed
        $this->assertSame('requested', $d->fresh()->state);
        $this->assertSame(1, HrLeaveDetail::forCompany($this->company->id)->count());
        $this->assertSame(0, HrLeaveLedger::forCompany($this->company->id)->count());

        // approve needs approve-hra-leave specifically
        $viewer = $this->staff($this->company, ['view-hra-leave', 'create-hra-leave']);
        $this->signIn($viewer);
        $this->post(route('hra.leave.approve', $id))->assertSessionHas('error');
        $this->get(route('hra.leave.show', $id))->assertOk();
        $approver = $this->staff($this->company, ['view-hra-leave', 'approve-hra-leave']);
        $this->signIn($approver);
        $this->post(route('hra.leave.approve', $id))->assertSessionHasNoErrors();
        $this->assertSame('approved', $d->fresh()->state);
        // override permission is separate from approve
        $e2 = $this->emp();
        $this->doc($e2, 'qid', '2030-05-02');
        $blocked = $this->create($this->data($e2, $h, 'annual', '2030-05-01', '2030-05-05'));
        $this->post(route('hra.leave.approve', $blocked->leave_application_id), ['override_reason' => 'please'])->assertSessionHasErrors('expiry');
        $this->assertSame('requested', $blocked->fresh()->state);
        $overrider = $this->staff($this->company, ['view-hra-leave', 'approve-hra-leave', 'override-hra-leave-expiry']);
        $this->signIn($overrider);
        $this->post(route('hra.leave.approve', $blocked->leave_application_id), ['override_reason' => 'Renewal booked'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $blocked->fresh()->state);
    }

    public function test_other_companys_ids_are_rejected_everywhere(): void
    {
        $foreignEmp = $this->emp($this->other);
        $foreignHandover = $this->emp($this->other);
        $this->signIn($this->other);
        $foreign = app(LeaveRequestService::class)->create($this->other->id, $this->other, $this->data($foreignEmp, $foreignHandover))['detail'];
        $this->signIn($this->company);
        $id = $foreign->leave_application_id;

        $this->get(route('hra.leave.show', $id))->assertNotFound();
        $this->post(route('hra.leave.approve', $id))->assertNotFound();
        $this->post(route('hra.leave.reject', $id), ['comment' => 'x'])->assertNotFound();
        $this->post(route('hra.leave.cancel', $id), ['reason' => 'x'])->assertNotFound();
        $this->put(route('hra.leave.hr.update', $id), ['hr_paid_days' => 1])->assertNotFound();
        $this->post(route('hra.leave.handover.confirm', $id))->assertNotFound();
        $this->get(route('hra.leave.rejoin.form', $id))->assertNotFound();
        $this->post(route('hra.leave.rejoin.store', $id), ['actual_return_date' => now()->toDateString()])->assertNotFound();
        $this->get(route('hra.leave.certificate', $id))->assertNotFound();
        $this->get(route('hra.leave.balances.show', $foreignEmp->id))->assertNotFound();
        $this->post(route('hra.leave.balances.adjust', $foreignEmp->id), ['bucket' => 'annual', 'year' => 2030, 'entry_type' => 'adjustment', 'days' => 1, 'reason' => 'x'])->assertNotFound();
        $foreignPolicy = HrLeavePolicy::forCompany($this->other->id)->value('id');
        $this->put(route('hra.leave.policies.update', $foreignPolicy), ['is_paid' => 'yes', 'accrual' => 'none', 'day_basis' => 'calendar', 'ticket_mode' => 'none'])->assertNotFound();
        $this->delete(route('hra.leave.policies.destroy', $foreignPolicy))->assertNotFound();
        $this->get(route('hra.leave.preview', ['employee_id' => $foreignEmp->id, 'kind' => 'annual']))->assertNotFound();

        // creating for / handing over to another company's employee is a validation error, nothing saved
        $mine = $this->emp();
        $before = HrLeaveDetail::count();
        $this->post(route('hra.leave.store'), $this->data($foreignEmp, null, 'local', '2030-05-01', '2030-05-02', ['ticket_option' => 'none']))->assertSessionHasErrors('employee_id');
        $this->post(route('hra.leave.store'), $this->data($mine, $foreignHandover))->assertSessionHasErrors('handover_to_employee_id');
        $this->assertSame($before, HrLeaveDetail::count());
        // policy scoped to a foreign grade/establishment/leave type is rejected
        $foreignGrade = HrMaster::createForCompany($this->other->id, ['type' => 'grade', 'name_en' => 'FG']);
        $this->post(route('hra.leave.policies.store'), ['kind' => 'annual', 'grade_id' => $foreignGrade->id, 'is_paid' => 'yes', 'accrual' => 'none', 'day_basis' => 'calendar', 'ticket_mode' => 'none'])->assertSessionHasErrors('grade_id');

        // list pages never show the other company's rows
        $props = $this->props(route('hra.leave.index'));
        $this->assertSame(0, $props['rows']['total']);
        $this->assertSame(0, $props['summary']['requested']);
    }

    public function test_establishment_scoped_user_sees_only_own_establishment_leave(): void
    {
        $cid = $this->company->id;
        $estA = HrEstablishment::createForCompany($cid, ['name_en' => 'A']);
        $estB = HrEstablishment::createForCompany($cid, ['name_en' => 'B']);
        $a = $this->emp(null, [], ['establishment_id' => $estA->id]);
        $b = $this->emp(null, [], ['establishment_id' => $estB->id]);
        $la = $this->create($this->data($a, null, 'local', '2030-05-01', '2030-05-02', ['ticket_option' => 'none']));
        $lb = $this->create($this->data($b, null, 'local', '2030-05-01', '2030-05-02', ['ticket_option' => 'none']));

        $limited = $this->staff($this->company, ['view-hra-leave', 'create-hra-leave', 'approve-hra-leave', 'view-hra-leave-calendar', 'view-hra-leave-ledger']);
        DB::table('hra_user_establishments')->insert(['user_id' => $limited->id, 'establishment_id' => $estA->id, 'created_by' => $cid]);
        $this->signIn($limited);

        $rows = collect($this->props(route('hra.leave.index'))['rows']['data'])->pluck('id')->all();
        $this->assertSame([$la->leave_application_id], $rows);
        $this->get(route('hra.leave.show', $lb->leave_application_id))->assertNotFound();
        $this->get(route('hra.leave.show', $la->leave_application_id))->assertOk();
        $this->post(route('hra.leave.approve', $lb->leave_application_id))->assertNotFound();
        $this->post(route('hra.leave.store'), $this->data($b, null, 'local', '2030-06-01', '2030-06-02', ['ticket_option' => 'none']))->assertNotFound();
        $this->get(route('hra.leave.balances.show', $b->id))->assertNotFound();
        $calendar = $this->props(route('hra.leave.calendar', ['month' => '2030-05']));
        $this->assertSame([$a->id], collect($calendar['rows']['data'])->pluck('employee_id')->all());
        $this->assertSame(1, $calendar['daily_away']['2030-05-01']);
        $employees = collect($this->props(route('hra.leave.balances.index'))['rows']['data'])->pluck('employee_id')->all();
        $this->assertContains($a->id, $employees);
        $this->assertNotContains($b->id, $employees);

        // unrestricted company sees both
        $this->signIn($this->company);
        $this->assertCount(2, $this->props(route('hra.leave.index'))['rows']['data']);
    }

    // ----------------------------------------------------------- HTTP: pages and flows

    public function test_pages_flow_store_show_approve_rejoin_and_certificate_download(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $h = $this->emp();
        $airport = HrMaster::createForCompany($cid, ['type' => 'airport', 'name_en' => 'Test Airport']);

        $create = $this->props(route('hra.leave.create'));
        $this->assertCount(10, $create['options']['kinds']);
        $this->assertCount(10, $create['options']['policies']);
        $this->assertTrue(collect($create['options']['policies'])->every(fn ($p) => $p['values_unconfirmed']));
        $this->assertSame(['annual', 'business'], $create['options']['handover_required_kinds']);

        $preview = $this->getJson(route('hra.leave.preview', ['employee_id' => $e->id, 'kind' => 'annual', 'start_date' => '2030-03-04', 'end_date' => '2030-03-08']))->assertOk()->json();
        $this->assertTrue($preview['ok']);
        $this->assertEquals(5, $preview['days']);
        $this->assertContains('policy_not_set', $preview['warnings']);
        $this->assertNotEmpty($preview['handover_candidates']);
        $bad = $this->getJson(route('hra.leave.preview', ['employee_id' => $e->id, 'kind' => 'maternity', 'start_date' => '2030-03-04', 'end_date' => '2030-03-08']))->assertOk()->json();
        $this->assertFalse($bad['ok']);
        $this->assertArrayHasKey('kind', (array) $bad['errors']);

        $response = $this->post(route('hra.leave.store'), $this->data($e, $h, 'annual', '2030-03-04', '2030-03-08', [
            'destination_country' => 'Testland', 'destination_airport_id' => $airport->id, 'handover_items' => [['label' => 'IT access', 'department' => 'IT'], ['label' => 'Keys']],
            'address_abroad' => 'Somewhere', 'phone_abroad' => '+1 555', 'last_working_day' => '2030-03-03',
        ]));
        $leaveId = LeaveApplication::where('created_by', $cid)->where('employee_id', $e->user_id)->value('id');
        $response->assertRedirect(route('hra.leave.show', $leaveId));

        $show = $this->props(route('hra.leave.show', $leaveId));
        $this->assertSame('requested', $show['leave']['state']);
        $this->assertSame('Test Airport', $show['leave']['destination_airport']['name_en']);
        $this->assertCount(2, $show['handover']['items']);
        $this->assertContains('policy_not_set', $show['warnings']);
        $this->assertContains('handover_not_confirmed', $show['warnings']);
        $this->assertTrue($show['permissions']['approve']);
        $this->assertFalse($show['permissions']['record_rejoin']);

        // handover confirmation: only the named person (or edit permission)
        $handoverUser = User::find($h->user_id);
        $handoverUser->forceFill(['is_enable_login' => 1, 'email_verified_at' => now()])->save();
        $this->signIn($this->staff($this->company, ['view-hra-leave']));
        $this->post(route('hra.leave.handover.confirm', $leaveId))->assertSessionHasErrors('handover');
        $this->signIn($handoverUser);
        $this->post(route('hra.leave.handover.confirm', $leaveId))->assertSessionHasNoErrors();
        $this->assertNotNull(HrLeaveDetail::where('leave_application_id', $leaveId)->value('handover_confirmed_at'));
        $this->signIn($this->company);

        $this->post(route('hra.leave.approve', $leaveId), ['hr_eligible_paid_days' => 5, 'comment' => 'Enjoy'])->assertSessionHasNoErrors();
        $show = $this->props(route('hra.leave.show', $leaveId));
        $this->assertSame('approved', $show['leave']['state']);
        $this->assertEquals(5.0, $show['leave']['hr']['eligible_paid_days']);
        $this->assertCount(1, $show['ledger']);
        $this->assertEquals(-5.0, $show['balance']['taken']);
        $this->assertCount(8, $show['checklist']);

        $on = $this->props(route('hra.leave.on-leave'));
        $this->assertSame(0, $on['counts']['on_leave']); // starts in 2030
        $cal = $this->props(route('hra.leave.calendar', ['month' => '2030-03']));
        $this->assertCount(31, $cal['days']);
        $this->assertSame(1, $cal['daily_away']['2030-03-05']);
        $this->assertSame($leaveId, $cal['rows']['data'][0]['leaves'][0]['leave_id']);

        $bal = $this->props(route('hra.leave.balances.show', ['employee' => $e->id, 'year' => 2030]));
        $this->assertCount(10, $bal['buckets']);
        $this->assertEquals(-5.0, $bal['ledger']['data'][0]['balance_after']);
        $this->assertTrue($bal['buckets'][0]['policy_unconfirmed']);
        $list = $this->props(route('hra.leave.index', ['state' => 'approved', 'kind' => 'annual', 'q' => substr((string) $e->employee_id, 0, 3)]));
        $this->assertSame(1, $list['rows']['total']);
        $this->assertSame(0, $list['summary']['approved_this_year']); // the leave starts in 2030

        // sick certificate: stored privately, downloadable only with the sensitive-data permission
        $sick = $this->post(route('hra.leave.store'), [
            'employee_id' => $e->id, 'kind' => 'sick', 'start_date' => '2030-09-01', 'end_date' => '2030-09-02', 'medical_certificate' => UploadedFile::fake()->create('c.pdf', 20, 'application/pdf'),
        ]);
        $sickId = HrLeaveDetail::forCompany($cid)->where('kind', 'sick')->value('leave_application_id');
        $sick->assertRedirect(route('hra.leave.show', $sickId));
        $this->get(route('hra.leave.certificate', $sickId))->assertOk();
        $noSensitive = $this->staff($this->company, ['view-hra-leave']);
        $this->signIn($noSensitive);
        $this->get(route('hra.leave.certificate', $sickId))->assertSessionHas('error');
        $this->assertFalse($this->props(route('hra.leave.show', $sickId))['permissions']['download_certificate']);
        $this->signIn($this->company);
        $this->post(route('hra.leave.store'), ['employee_id' => $e->id, 'kind' => 'sick', 'start_date' => '2030-10-01', 'end_date' => '2030-10-02'])->assertSessionHasErrors('medical_certificate');
    }

    public function test_policy_controller_crud_and_balance_controller_actions(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $props = $this->props(route('hra.leave.policies.index'));
        $this->assertSame(10, $props['unconfirmed_count']);
        $this->assertSame(10, $props['policies']['total']);
        $default = HrLeavePolicy::forCompany($cid)->where('kind', 'annual')->first();
        $grade = HrMaster::createForCompany($cid, ['type' => 'grade', 'name_en' => 'Senior']);

        $body = ['is_paid' => 'yes', 'accrual' => 'none', 'day_basis' => 'calendar', 'ticket_mode' => 'employee_choice', 'entitlement_days_per_year' => 30];
        $this->put(route('hra.leave.policies.update', $default->id), $body)->assertSessionHasNoErrors();
        $this->assertEquals(30, $default->fresh()->entitlement_days_per_year);
        $this->assertSame(9, $this->props(route('hra.leave.policies.index'))['unconfirmed_count']);
        $this->put(route('hra.leave.policies.update', $default->id), ['accrual' => 'monthly', 'entitlement_days_per_year' => null] + $body)->assertSessionHasErrors('entitlement_days_per_year');

        $this->post(route('hra.leave.policies.store'), ['kind' => 'annual', 'grade_id' => $grade->id, 'entitlement_days_per_year' => 35] + $body)->assertSessionHasNoErrors();
        $scoped = HrLeavePolicy::forCompany($cid)->where('grade_id', $grade->id)->first();
        $this->assertSame($default->leave_type_id, $scoped->leave_type_id);
        $this->post(route('hra.leave.policies.store'), ['kind' => 'annual', 'grade_id' => $grade->id] + $body)->assertSessionHasErrors('kind'); // duplicate scope
        $this->post(route('hra.leave.policies.store'), ['kind' => 'nonsense'] + $body)->assertSessionHasErrors('kind');
        $this->delete(route('hra.leave.policies.destroy', $default->id))->assertSessionHas('error');
        $this->assertNotNull(HrLeavePolicy::find($default->id));
        $this->delete(route('hra.leave.policies.destroy', $scoped->id))->assertSessionHasNoErrors();
        $this->assertNull(HrLeavePolicy::find($scoped->id));
        $this->assertTrue(DB::table('hra_audit_logs')->where('created_by', $cid)->where('auditable_type', HrLeavePolicy::class)->where('field', 'entitlement_days_per_year')->exists());

        // balances: adjust needs a reason, opening once, accrual and carry forward
        $adjust = route('hra.leave.balances.adjust', $e->id);
        $this->post($adjust, ['bucket' => 'annual', 'year' => 2030, 'entry_type' => 'adjustment', 'days' => 2])->assertSessionHasErrors('reason');
        $this->post($adjust, ['bucket' => 'annual', 'year' => 2030, 'entry_type' => 'taken', 'days' => 2, 'reason' => 'x'])->assertSessionHasErrors('entry_type');
        $this->post($adjust, ['bucket' => 'annual', 'year' => 2030, 'entry_type' => 'opening', 'days' => 12, 'reason' => 'Imported opening'])->assertSessionHasNoErrors();
        $this->post($adjust, ['bucket' => 'annual', 'year' => 2030, 'entry_type' => 'opening', 'days' => 3, 'reason' => 'twice'])->assertSessionHasErrors('entry_type');
        $this->assertSame(12.0, $this->ledgerSum($e, 'annual', 2030));
        $this->put(route('hra.leave.policies.update', $default->id), ['accrual' => 'yearly'] + $body)->assertSessionHasNoErrors();
        $this->post(route('hra.leave.balances.accrual'), ['mode' => 'accrual', 'year' => 2031])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $this->ledgerSum($e, 'annual', 2031));
        $this->post(route('hra.leave.balances.accrual'), ['mode' => 'accrual', 'year' => 2031])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $this->ledgerSum($e, 'annual', 2031)); // idempotent
        $this->post(route('hra.leave.balances.accrual'), ['mode' => 'carry_forward', 'year' => 2032])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $this->ledgerSum($e, 'annual', 2032));
        $this->post(route('hra.leave.balances.accrual'), ['mode' => 'bogus', 'year' => 2032])->assertSessionHasErrors('mode');
        $index = $this->props(route('hra.leave.balances.index', ['year' => 2031]));
        $this->assertFalse($index['policy_unconfirmed']);
        $this->assertEquals(30.0, $index['rows']['data'][0]['annual']['closing']);
    }

    public function test_item_and_handover_item_endpoints(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $h = $this->emp();
        $d = $this->create($this->data($e, $h, 'annual', '2030-03-04', '2030-03-08', ['handover_items' => [['label' => 'Keys']]]));
        $itemId = DB::table('hra_leave_handover_items')->where('leave_application_id', $d->leave_application_id)->value('id');
        $this->post(route('hra.leave.handover-items.confirm', [$d->leave_application_id, $itemId]), ['notes' => 'received'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('hra_leave_handover_items')->where('id', $itemId)->value('confirmed_at'));
        $this->post(route('hra.leave.handover-items.confirm', [$d->leave_application_id, $itemId]), ['confirmed' => false])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('hra_leave_handover_items')->where('id', $itemId)->value('confirmed_at'));
        $this->post(route('hra.leave.handover-items.confirm', [$d->leave_application_id, 999999]))->assertNotFound();

        $this->approve($d);
        $this->put(route('hra.leave.rejoin.item', [$d->leave_application_id, 'keys']), ['status' => 'returned', 'notes' => 'ok'])->assertSessionHasNoErrors();
        $this->assertSame('returned', DB::table('hra_leave_return_items')->where('leave_application_id', $d->leave_application_id)->where('item', 'keys')->value('status'));
        $this->put(route('hra.leave.rejoin.item', [$d->leave_application_id, 'keys']), ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->put(route('hra.leave.rejoin.item', [$d->leave_application_id, 'nonsense']), ['status' => 'returned'])->assertNotFound();
        $form = $this->props(route('hra.leave.rejoin.form', $d->leave_application_id));
        $this->assertCount(8, $form['checklist']);
        $this->assertSame(now()->toDateString(), $form['suggested_return_date']);
        $this->assertTrue($form['permissions']['confirm_outstanding']);
        $this->getJson(route('hra.leave.rejoin.preview', [$d->leave_application_id, 'actual_return_date' => '2030-03-12']))->assertOk()->assertJson(['delay_days' => 3, 'needs_treatment' => true]);
    }

    // ----------------------------------------------------------- importer

    private function leaveWorkbook(array $sheets): string
    {
        $book = new Spreadsheet();
        $first = true;
        foreach ($sheets as $title => $rows) {
            $sheet = $first ? $book->getActiveSheet() : $book->createSheet();
            $first = false;
            $sheet->setTitle($title);
            foreach ($rows as $r => $row) {
                foreach ($row as $c => $value) {
                    if ($value === null) {
                        continue;
                    }
                    if ($value instanceof \DateTimeInterface) {
                        $sheet->setCellValue([$c + 1, $r + 1], XlDate::PHPToExcel($value));
                    } else {
                        $sheet->setCellValue([$c + 1, $r + 1], $value);
                    }
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'hra-leave-') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->tmpFiles[] = $path;

        return $path;
    }

    private function d(string $date): \DateTime
    {
        return new \DateTime($date);
    }

    private function sheetsFor(array $codes): array
    {
        [$a, $b, $c] = $codes;

        return [
            'On Leave' => [
                [null, null, 'ACME'], [], [], [],
                ['No', 'Division', 'Salary No.', 'File No.', 'Name', 'Designation', 'type of leave', 'Air Passage due', 'Outward', null, 'Inward', null, 'Number of days Approved'],
                ['م', 'القسم', 'الرقم الوظيفي', null, null, null, 'نوعية الأجازة', null, 'Destination', 'From', 'Location', 'To', 'عدد الأيام'],
                [null, null, null, null, null, null, null, null, 'الوجهة'],
                ['1', '#VALUE!', $a, null, null, null, 'Vacation', 'Yes', 'Manila', $this->d(now()->subDays(3)->toDateString()), 'Doha', null, '30'],
            ],
            'sick leave' => [
                [null, null, null, 'ACME'], [], [], [], [null, null, null, null, null, null, null, 'Date'],
                ['S.', 'Code', 'File No', 'Division', 'Name', 'Designation', 'Date of Joining', null, null, 'Local Leave', 'Aug.20'],
                ['No.', null, null, null, null, null, null, 'From', 'To', 'Days Paid'],
                ['1', $b, null, null, null, null, null, $this->d('2024-06-04'), $this->d('2024-06-04'), '0.5'],
                ['2', $b, null, null, null, null, null, $this->d('2024-08-06'), $this->d('2024-08-10'), '5'],
            ],
            'absences' => [
                [], [], [], [], [], ['S.', 'Code', 'Division', 'Name', 'Designation', 'Date of Joining', null, null, 'Local Leave'],
                ['No.', null, null, null, null, null, 'From', 'To', 'Days Paid'],
                ['1', $c, null, null, null, null, $this->d('2023-06-11'), $this->d('2023-06-13')],
                ['2', $c, null, null, null, null, $this->d('2023-10-08'), null],
            ],
            'Maternity and Pilgrimage' => [
                [], [], [], [], [],
                ['S.', 'Code', 'File No', 'Division', 'Name', 'Designation', 'Date of Joining', 'Type of leave', null, null, 'Local Leave'],
                ['1', $a, null, null, null, null, null, 'Omrah', $this->d('2022-01-10'), $this->d('2022-01-19'), '10'],
                ['2', $b, null, null, null, null, null, 'Undertime', $this->d('2023-03-11'), $this->d('2023-03-11'), '0.5'],
            ],
            'Unpaid ' => [
                [], [], [], [], [], ['S.', 'Code', 'File No', 'Division', 'Name', 'Designation', 'Date of Joining', 'Type of leave', null, null, 'Local Leave'],
                ['No.', null, null, null, null, null, null, null, 'From', 'To', 'Days Paid'],
                ['1', $c, null, null, null, null, null, 'Emergency', $this->d('2024-06-13'), $this->d('2024-06-26')],
                ['2', $a, null, null, null, null, null, 'Unpaid Leave', $this->d('2024-04-18'), $this->d('2024-04-22')],
            ],
        ];
    }

    private function importSnapshot(): array
    {
        $cid = $this->company->id;

        return [
            'apps' => LeaveApplication::where('created_by', $cid)->count(), 'details' => HrLeaveDetail::forCompany($cid)->count(), 'ledger' => HrLeaveLedger::forCompany($cid)->count(),
            'items' => HrPayrollItem::forCompany($cid)->count(), 'alerts' => DB::table('hra_leave_alerts')->where('created_by', $cid)->count(),
        ];
    }

    public function test_leave_import_dry_run_saves_nothing_real_run_imports_and_reimport_is_idempotent(): void
    {
        $cid = $this->company->id;
        $a = $this->emp(null, ['employee_id' => 'T1001']);
        $b = $this->emp(null, ['employee_id' => 'T1002']);
        $c = $this->emp(null, ['employee_id' => 'T1003']);
        $path = $this->leaveWorkbook($this->sheetsFor(['T1001', 'T1002', 'T1003']));
        $service = app(LeaveImportService::class);
        $before = $this->importSnapshot();

        $dry = $service->run($path, $cid, $this->company, false);
        $this->assertTrue($dry['ok'], json_encode($dry['issues']));
        $this->assertFalse($dry['committed']);
        $this->assertSame($before, $this->importSnapshot());
        $this->assertSame(9, $dry['summary']['leaves_new']);
        $this->assertSame(['On Leave', 'sick leave', 'absences', 'Maternity and Pilgrimage', 'Unpaid '], array_column($dry['sheets'], 'sheet'));
        $this->assertSame(1, $dry['summary']['active_now']);
        $this->assertSame(['annual' => 1, 'sick' => 2, 'unpaid' => 3, 'omrah' => 1, 'undertime' => 1, 'emergency' => 1], $dry['summary']['by_kind']);
        $this->assertSame(8, $dry['summary']['ledger_rows']); // undertime posts no ledger row

        $real = $service->run($path, $cid, $this->company, true);
        $this->assertTrue($real['committed']);
        $after = $this->importSnapshot();
        $this->assertSame(9, $after['details']);
        $this->assertSame(9, $after['apps']);
        $this->assertSame(8, $after['ledger']);
        $this->assertSame(0, $after['items']);   // no payroll items for history
        $this->assertSame(0, $after['alerts']);  // no alerts for history
        $this->assertSame(9, HrLeaveDetail::forCompany($cid)->where('is_imported', true)->count());
        $this->assertSame(8, HrLeaveLedger::forCompany($cid)->where('is_imported', true)->where('source', 'import')->count());
        $this->assertSame(0, HrLeaveDetail::forCompany($cid)->where('state', 'requested')->count());
        $this->assertSame(8, HrLeaveDetail::forCompany($cid)->where('state', 'ended')->count());
        $this->assertSame(1, HrLeaveDetail::forCompany($cid)->where('state', 'approved')->count()); // the current On Leave row (30 days from 3 days ago)
        $this->assertSame('on_leave', HrEmployeeProfile::where('employee_id', $a->id)->value('status'));
        $this->assertSame(-0.5, round((float) HrLeaveLedger::forCompany($cid)->where('employee_id', $b->id)->where('bucket', 'sick')->where('effective_date', '2024-06-04')->sum('days'), 2));
        $this->assertSame(-5.0, round((float) HrLeaveLedger::forCompany($cid)->where('employee_id', $b->id)->where('bucket', 'sick')->where('effective_date', '2024-08-06')->sum('days'), 2));
        $half = LeaveApplication::where('employee_id', $b->user_id)->whereDate('start_date', '2024-06-04')->first();
        $this->assertTrue($half->is_half_day);
        $this->assertSame('approved', $half->status);
        $absence = LeaveApplication::where('employee_id', $c->user_id)->whereDate('start_date', '2023-10-08')->first();
        $this->assertSame('2023-10-08', $absence->end_date->format('Y-m-d')); // empty To = single day
        $this->assertSame('unpaid', HrLeaveDetail::where('leave_application_id', $absence->id)->value('kind'));

        // re-import: everything is a duplicate, nothing is added
        $again = $service->run($path, $cid, $this->company, true);
        $this->assertTrue($again['ok']);
        $this->assertSame(0, $again['summary']['leaves_new']);
        $this->assertSame(9, $again['summary']['duplicates_skipped']);
        $this->assertSame($after, $this->importSnapshot());
        $this->assertSame(9, collect($again['issues'])->where('type', 'duplicate')->count());
    }

    public function test_leave_import_errors_are_row_numbered_and_block_everything(): void
    {
        $cid = $this->company->id;
        $this->emp(null, ['employee_id' => 'T2001']);
        $noUser = Employee::create(['employee_id' => 'T2002', 'gender' => 'Male', 'creator_id' => $cid, 'created_by' => $cid]);
        $sheets = [
            'sick leave' => [
                [], [], [], [], [],
                ['S.', 'Code', 'File No', 'Division', 'Name', 'Designation', 'Date of Joining', null, null, 'Local Leave'],
                ['No.', null, null, null, null, null, null, 'From', 'To', 'Days Paid'],
                ['1', 'T2001', null, null, null, null, null, $this->d('2024-01-10'), $this->d('2024-01-12'), '3'],      // row 8 ok
                ['2', 'ZZ999', null, null, null, null, null, $this->d('2024-02-10'), $this->d('2024-02-12'), '3'],      // row 9 unknown employee
                ['3', 'T2002', null, null, null, null, null, $this->d('2024-02-10'), $this->d('2024-02-12'), '3'],      // row 10 no user
                ['4', 'T2001', null, null, null, null, null, $this->d('2024-03-10'), $this->d('2024-03-05'), '3'],      // row 11 to < from
                ['5', 'T2001', null, null, null, null, null, 'not a date', $this->d('2024-03-05'), '3'],                  // row 12 bad date
                ['6', 'T2001', null, null, null, null, null, $this->d('2024-01-11'), $this->d('2024-01-13'), '3'],      // row 13 overlaps row 8
                ['7', 'T2001', null, null, null, null, null, $this->d('2024-01-10'), $this->d('2024-01-12'), '3'],      // row 14 duplicate of row 8 (warning)
                ['8', 'T2001', null, null, null, null, null, $this->d('2024-05-10'), $this->d('2024-05-12'), 'abc'],    // row 15 bad days
            ],
            'Maternity and Pilgrimage' => [
                [], [], [], [], [],
                ['S.', 'Code', 'File No', 'Division', 'Name', 'Designation', 'Date of Joining', 'Type of leave', null, null, 'Local Leave'],
                ['1', 'T2001', null, null, null, null, null, 'Teleportation', $this->d('2022-01-10'), $this->d('2022-01-19'), '10'], // row 7 unknown type
            ],
        ];
        $path = $this->leaveWorkbook($sheets);
        $service = app(LeaveImportService::class);
        $before = $this->importSnapshot();

        $dry = $service->run($path, $cid, $this->company, false);
        $this->assertFalse($dry['ok']);
        $errors = collect($dry['issues'])->where('severity', 'error');
        $this->assertEqualsCanonicalizing(['unknown_employee', 'no_user', 'date_order', 'bad_date', 'overlap', 'invalid_value', 'unknown_type'], $errors->pluck('type')->unique()->all());
        $rowOf = fn (string $type) => $errors->where('type', $type)->first();
        $this->assertSame(9, $rowOf('unknown_employee')['row']);
        $this->assertSame('sick leave', $rowOf('unknown_employee')['sheet']);
        $this->assertSame(10, $rowOf('no_user')['row']);
        $this->assertSame(11, $rowOf('date_order')['row']);
        $this->assertSame(12, $rowOf('bad_date')['row']);
        $this->assertSame(13, $rowOf('overlap')['row']);
        $this->assertSame(15, $rowOf('invalid_value')['row']);
        $this->assertSame(7, $rowOf('unknown_type')['row']);
        $this->assertSame('Maternity and Pilgrimage', $rowOf('unknown_type')['sheet']);
        $dup = collect($dry['issues'])->where('type', 'duplicate')->first();
        $this->assertSame('warning', $dup['severity']);
        $this->assertSame(14, $dup['row']);

        // a real run with errors saves nothing (all or nothing)
        $real = $service->run($path, $cid, $this->company, true);
        $this->assertFalse($real['ok']);
        $this->assertFalse($real['committed']);
        $this->assertSame($before, $this->importSnapshot());

        // missing columns / no sheets / not a workbook
        $noSheet = $service->run($this->leaveWorkbook(['Other' => [['a', 'b']]]), $cid, $this->company, false);
        $this->assertFalse($noSheet['ok']);
        $this->assertSame('missing_column', $noSheet['issues'][0]['type']);
        $noHeader = $service->run($this->leaveWorkbook(['sick leave' => [['x', 'y'], ['1', '2']]]), $cid, $this->company, false);
        $this->assertSame('missing_column', $noHeader['issues'][0]['type']);
        $junk = tempnam(sys_get_temp_dir(), 'hra-bad-') . '.xlsx';
        file_put_contents($junk, 'nope');
        $this->tmpFiles[] = $junk;
        $this->assertSame('unreadable_file', $service->run($junk, $cid, $this->company, false)['issues'][0]['type']);
    }

    public function test_leave_import_through_the_http_endpoint_needs_permission(): void
    {
        $cid = $this->company->id;
        $this->emp(null, ['employee_id' => 'T3001']);
        $path = $this->leaveWorkbook([
            'sick leave' => [[], [], [], [], [], ['S.', 'Code', 'Name', 'From', 'To', 'Days Paid'], ['1', 'T3001', null, $this->d('2024-01-10'), $this->d('2024-01-11'), '2']],
        ]);
        $upload = fn () => new UploadedFile($path, 'leave.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $before = $this->importSnapshot();

        $this->signIn($this->staff($this->company, ['view-hra-leave']));
        $this->post(route('hra.import.confirm'), ['file' => $upload(), 'import_type' => 'leave'])->assertSessionHas('error');
        $this->assertSame($before, $this->importSnapshot());

        $this->signIn($this->company);
        $dry = $this->post(route('hra.import.analyse'), ['file' => $upload(), 'import_type' => 'leave'], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('dry_run', $dry->json('mode'));
        $this->assertSame('leave', $dry->json('report.type'));
        $this->assertSame(1, $dry->json('report.summary.leaves_new'));
        $this->assertSame($before, $this->importSnapshot());
        $this->post(route('hra.import.analyse'), ['file' => $upload(), 'import_type' => 'bogus'], ['Accept' => 'application/json'])->assertStatus(422);
        $real = $this->post(route('hra.import.confirm'), ['file' => $upload(), 'import_type' => 'leave'], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue($real->json('report.committed'));
        $this->assertSame($before['details'] + 1, $this->importSnapshot()['details']);
    }

    public function test_hrm_payroll_hook_deducts_pending_items_once_and_marks_them_posted(): void
    {
        $cid = $this->company->id;
        $with = $this->emp();
        $without = $this->emp();
        HrPayrollItem::createForCompany($cid, ['employee_id' => $with->id, 'kind' => 'unpaid_days', 'quantity' => 1, 'period_date' => '2030-05-10', 'status' => 'pending']);
        HrPayrollItem::createForCompany($cid, ['employee_id' => $with->id, 'kind' => 'undertime_hours', 'quantity' => 2, 'period_date' => '2030-05-11', 'status' => 'pending']);
        // an item dated after the pay period must not be picked up
        HrPayrollItem::createForCompany($cid, ['employee_id' => $with->id, 'kind' => 'unpaid_days', 'quantity' => 4, 'period_date' => '2030-09-01', 'status' => 'pending']);

        $payroll = \Workdo\Hrm\Models\Payroll::create(['title' => 'HRA hook', 'payroll_frequency' => 'monthly', 'pay_period_start' => '2030-05-01',
            'pay_period_end' => '2030-05-31', 'pay_date' => '2030-06-01', 'status' => 'draft', 'creator_id' => $cid, 'created_by' => $cid]);
        $days = [];
        for ($d = Carbon::parse('2030-05-01'); $d <= Carbon::parse('2030-05-31'); $d->addDay()) {
            if (!in_array((int) $d->format('w'), [0, 6], true)) {
                $days[] = $d->format('Y-m-d');
            }
        }
        $svc = app(\Workdo\Hrm\Services\PayrollCalculationService::class);
        foreach ([$with, $without] as $employee) {
            $svc->processEmployeePayroll($payroll, $employee, $days, Carbon::parse('2030-05-01'), Carbon::parse('2030-05-31'), '2030-06-02');
        }

        $a = \Workdo\Hrm\Models\PayrollEntry::where('payroll_id', $payroll->id)->where('employee_id', $with->user_id)->first();
        $b = \Workdo\Hrm\Models\PayrollEntry::where('payroll_id', $payroll->id)->where('employee_id', $without->user_id)->first();
        $this->assertEqualsWithDelta(1.25, (float) $a->unpaid_leave_days - (float) $b->unpaid_leave_days, 0.001); // 1 day + 2h / 8
        $this->assertEqualsWithDelta(1.25 * (float) $a->per_day_salary, (float) $b->net_pay - (float) $a->net_pay, 0.01);
        $this->assertCount(2, array_filter($a->leave_breakdown, fn ($r) => str_contains($r['leave_type'], '(HR)')));

        $this->assertSame(2, HrPayrollItem::forCompany($cid)->where('status', 'posted')->where('payroll_id', $payroll->id)->count());
        $this->assertSame(1, HrPayrollItem::forCompany($cid)->where('status', 'pending')->count()); // the September item stays pending
    }

    public function test_security_review_guards_self_approval_handover_state_and_payroll_delete(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $h = $this->emp();
        $svc = app(LeaveApprovalService::class);

        // nobody approves their own leave without the override permission
        $mine = $this->create($this->data($e, $h, 'annual', '2030-03-04', '2030-03-08'));
        $owner = User::find($e->user_id);
        $this->assertRule('state', fn () => $svc->approve($cid, $owner, $mine->leave_application_id, [], ['can_override' => false]));
        $this->assertSame('requested', $mine->fresh()->state);
        $this->assertSame('approved', $svc->approve($cid, $owner, $mine->leave_application_id, [], ['can_override' => true])->state);

        // a rejected leave can no longer have its handover confirmed
        $other = $this->create($this->data($e, $h, 'annual', '2030-05-06', '2030-05-10'));
        $svc->reject($cid, $this->company, $other->leave_application_id, 'No');
        $this->assertRule('handover', fn () => app(LeaveRequestService::class)->confirmHandover($other->fresh(), $this->company, true));

        // deleting a payroll frees the HR items it used
        $perm = Permission::firstOrCreate(['name' => 'delete-payrolls', 'guard_name' => 'web'], ['module' => 'payroll', 'label' => 'Delete payrolls']);
        $this->company->givePermissionTo($perm);
        DB::table('add_ons')->insertOrIgnore(['module' => 'Hrm', 'name' => 'Hrm', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hrm', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 30]);
        DB::table('add_ons')->where('module', 'Hrm')->update(['is_enable' => 1]);
        DB::table('user_active_modules')->insertOrIgnore(['user_id' => $cid, 'module' => 'Hrm', 'created_at' => now(), 'updated_at' => now()]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->signIn($this->company->fresh());
        $payroll = \Workdo\Hrm\Models\Payroll::create(['title' => 'HRA del', 'payroll_frequency' => 'monthly', 'pay_period_start' => '2030-05-01',
            'pay_period_end' => '2030-05-31', 'pay_date' => '2030-06-01', 'status' => 'completed', 'creator_id' => $cid, 'created_by' => $cid]);
        $item = HrPayrollItem::createForCompany($cid, ['employee_id' => $e->id, 'kind' => 'unpaid_days', 'quantity' => 1, 'period_date' => '2030-05-10',
            'status' => 'posted', 'payroll_id' => $payroll->id, 'posted_at' => now()]);
        $this->delete(route('hrm.payrolls.destroy', $payroll->id));
        $this->assertNull(\Workdo\Hrm\Models\Payroll::find($payroll->id));
        $item->refresh();
        $this->assertSame('pending', $item->status);
        $this->assertNull($item->payroll_id);
    }

    // ----------------------------------------------------------- Release 3 close-out tasks

    public function test_hrm_employee_delete_is_refused_with_a_message_when_the_employee_has_leave_history(): void
    {
        DB::table('add_ons')->insertOrIgnore(['module' => 'Hrm', 'name' => 'HRM', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hrm', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 1]);
        DB::table('add_ons')->where('module', 'Hrm')->update(['is_enable' => 1]);
        DB::table('user_active_modules')->insert(['user_id' => $this->company->id, 'module' => 'Hrm', 'created_at' => now(), 'updated_at' => now()]);
        $this->company->givePermissionTo(Permission::firstOrCreate(['name' => 'delete-employees', 'guard_name' => 'web'], ['module' => 'employees', 'label' => 'Delete Employees', 'add_on' => 'Hrm']));
        $this->signIn($this->company->fresh());

        $withHistory = $this->emp();
        $h = $this->emp();
        $this->approve($this->create($this->data($withHistory, $h)));
        $this->assertTrue(HrLeaveLedger::forCompany($this->company->id)->where('employee_id', $withHistory->id)->exists());

        $this->from(route('hrm.employees.index'))->delete(route('hrm.employees.destroy', $withHistory->id))
            ->assertRedirect(route('hrm.employees.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'leave history') && str_contains($m, 'cannot be deleted'));
        $this->assertNotNull(Employee::find($withHistory->id), 'employee with leave history must stay');
        $this->assertTrue(HrLeaveLedger::forCompany($this->company->id)->where('employee_id', $withHistory->id)->exists(), 'ledger must stay');

        // An employee without any HR Advanced history can still be deleted from the old screen.
        $clean = $this->emp();
        $this->from(route('hrm.employees.index'))->delete(route('hrm.employees.destroy', $clean->id))->assertSessionHas('success');
        $this->assertNull(Employee::find($clean->id));

        // The guard itself: a request without ledger rows (only a sidecar) also blocks.
        $pending = $this->emp();
        $this->create($this->data($pending, $h, 'annual', '2031-03-04', '2031-03-06'));
        $this->assertNotNull(\Workdo\HrAdvanced\Services\EmployeeDeletionGuard::reason($pending));
        $this->assertNull(\Workdo\HrAdvanced\Services\EmployeeDeletionGuard::reason($this->emp()));

        // Another company's employee: 404 (no hint about its HR history), never deleted. The guard also refuses it on its own.
        $foreign = $this->emp($this->other);
        $this->from(route('hrm.employees.index'))->delete(route('hrm.employees.destroy', $foreign->id))
            ->assertNotFound();
        $this->assertNotNull(Employee::find($foreign->id));
        $this->assertSame('Employee not found.', \Workdo\HrAdvanced\Services\EmployeeDeletionGuard::reason($foreign));
    }

    public function test_sick_leave_reason_is_hidden_without_sensitive_data_permission(): void
    {
        $e = $this->emp();
        $sick = $this->create($this->data($e, null, 'sick', '2030-05-06', '2030-05-07', ['reason' => 'Private medical detail']),
            UploadedFile::fake()->create('note.pdf', 10, 'application/pdf'));
        $annual = $this->create($this->data($e, $this->emp(), 'annual', '2030-06-03', '2030-06-05', ['reason' => 'Family visit']));

        // Company (has view-hra-sensitive-data) sees it.
        $show = $this->props(route('hra.leave.show', $sick->leave_application_id));
        $this->assertSame('Private medical detail', $show['leave']['reason']);
        $this->assertFalse($show['leave']['reason_hidden']);

        // Staff with view-hra-leave only: sick reason hidden, other kinds still shown.
        $staff = $this->staff($this->company, ['view-hra-leave']);
        $this->signIn($staff);
        $show = $this->props(route('hra.leave.show', $sick->leave_application_id));
        $this->assertNull($show['leave']['reason']);
        $this->assertTrue($show['leave']['reason_hidden']);
        $this->assertStringNotContainsString('Private medical detail', json_encode($show));
        $other = $this->props(route('hra.leave.show', $annual->leave_application_id));
        $this->assertSame('Family visit', $other['leave']['reason']);
        $this->assertFalse($other['leave']['reason_hidden']);

        // Same staff with the sensitive-data permission sees it again.
        $staff->givePermissionTo('view-hra-sensitive-data');
        $this->signIn($staff->fresh());
        $this->assertSame('Private medical detail', $this->props(route('hra.leave.show', $sick->leave_application_id))['leave']['reason']);
    }
}
