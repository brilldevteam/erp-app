<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder;
use Workdo\HrAdvanced\Models\HrApprovalAction;
use Workdo\HrAdvanced\Models\HrApprovalChain;
use Workdo\HrAdvanced\Models\HrApprovalDelegation;
use Workdo\HrAdvanced\Models\HrApprovalNotification;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrApprovalStep;
use Workdo\HrAdvanced\Models\HrDepartmentHead;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Approval\ConditionEvaluator;
use Workdo\HrAdvanced\Services\Approval\EscalationService;
use Workdo\HrAdvanced\Services\Approval\WorkingDayClock;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Holiday;

/** HR Advanced Release 3: approval engine backend. Runs on a scratch database; every change is rolled back. */
class HrAdvancedApprovalTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private User $other;
    private int $subjectSeq = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        // The fake handler implements a package interface, so it can only be loaded once the app (and its autoloader) is up.
        require_once __DIR__ . '/HrAdvancedApprovalFakeHandler.php';
        if (!Schema::hasTable('hra_approval_chains') || !Permission::where('name', 'manage-hra-approval-chains')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations (2026_12_24_*) first.');
        }
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']);
        DB::table('add_ons')->insertOrIgnore(['module' => 'HrAdvanced', 'name' => 'HR Advanced', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hr-advanced', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 31]);
        DB::table('add_ons')->where('module', 'HrAdvanced')->update(['is_enable' => 1]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->company = $this->makeCompany('apr-a');
        $this->other = $this->makeCompany('apr-b');
        foreach ([$this->company, $this->other] as $c) {
            ApprovalChainSeeder::seedForCompany($c->id);
        }
        FakeApprovalSubjectHandler::$calls = [];
        FakeApprovalSubjectHandler::$failOnApproved = false;
        ApprovalEngine::registerSubject('fake_subject', FakeApprovalSubjectHandler::class);
        $this->signIn($this->company);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ----------------------------------------------------------- helpers

    private function makeCompany(string $slug): User
    {
        $user = User::create([
            'name' => 'APR ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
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

    private function staff(?User $company = null, array $permissions = []): User
    {
        $company ??= $this->company;
        $user = User::create([
            'name' => 'Staff ' . uniqid(), 'email' => 'st-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'email_verified_at' => now(), 'is_enable_login' => 1,
        ]);
        foreach ($permissions as $p) {
            $user->givePermissionTo($p);
        }

        return $user->fresh();
    }

    private function role(?User $company = null): Role
    {
        return Role::create(['name' => 'apr-role-' . uniqid(), 'label' => 'Approval role', 'guard_name' => 'web', 'created_by' => ($company ?? $this->company)->id]);
    }

    private function emp(array $extra = [], array $profile = [], ?User $company = null): Employee
    {
        $company ??= $this->company;
        $user = User::create(['name' => 'Emp ' . uniqid(), 'email' => 'e-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'is_enable_login' => 0]);
        $employee = Employee::create($extra + ['employee_id' => 'E' . random_int(100000, 999999), 'gender' => 'Male', 'basic_salary' => 5000, 'user_id' => $user->id, 'creator_id' => $company->id, 'created_by' => $company->id]);
        HrEmployeeProfile::createForCompany($company->id, $profile + ['employee_id' => $employee->id, 'status' => 'working']);

        return $employee;
    }

    private function engine(): ApprovalEngine
    {
        return app(ApprovalEngine::class);
    }

    private function start(string $chain = 'short_leave', array $context = [], ?Employee $employee = null, ?User $requester = null): HrApprovalRequest
    {
        $employee ??= $this->emp();

        return $this->engine()->start($this->company->id, $chain, 'fake_subject', ++$this->subjectSeq, $employee->id, $requester ?? $this->company, $context);
    }

    /** The pending steps of the current round. */
    private function pending(HrApprovalRequest $r)
    {
        return HrApprovalRequestStep::where('approval_request_id', $r->id)->where('round', $r->fresh()->round)->where('status', 'pending')->orderBy('position')->orderBy('id')->get();
    }

    private function act(User $user, HrApprovalRequestStep $step, string $action = 'approve', ?string $comment = null, array $payload = []): HrApprovalRequest
    {
        return $this->engine()->act($this->company->id, $user, $step->id, $action, $comment, $payload);
    }

    /** Approve every pending step as the company owner (the fallback approver of unset steps) until the request ends. */
    private function approveAll(HrApprovalRequest $r): HrApprovalRequest
    {
        for ($i = 0; $i < 30; $i++) {
            $r = $r->fresh();
            if ($r->status !== 'pending') {
                break;
            }
            foreach ($this->pending($r) as $step) {
                $this->act($this->company, $step);
            }
        }

        return $r->fresh();
    }

    private function setApprover(string $chain, string $section, Role|User $who, ?User $company = null): void
    {
        $company ??= $this->company;
        $c = HrApprovalChain::forCompany($company->id)->where('code', $chain)->firstOrFail();
        $steps = HrApprovalStep::forCompany($company->id)->where('chain_id', $c->id)->where('form_section', $section)->get();
        foreach ($steps as $s) {
            $s->role_id = $who instanceof Role ? $who->id : null;
            $s->user_id = $who instanceof User ? $who->id : null;
            $s->approver_type = $who instanceof Role ? 'role' : 'fixed_user';
            $s->save();
        }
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

    // ----------------------------------------------------------- seeder

    public function test_seeder_creates_ten_placeholder_chains_and_four_settings_and_is_idempotent(): void
    {
        $cid = $this->company->id;
        $this->assertSame(10, HrApprovalChain::forCompany($cid)->count());
        $this->assertSame(
            ['contract_cancellation', 'exit_clearance', 'final_settlement', 'handover', 'joining', 'leave', 'loan', 'rejoin', 'short_leave', 'special_leave'],
            HrApprovalChain::forCompany($cid)->orderBy('code')->pluck('code')->all()
        );
        $this->assertSame(10, HrApprovalChain::forCompany($cid)->where('is_placeholder', true)->count());
        foreach (HrApprovalChain::forCompany($cid)->get() as $chain) {
            $this->assertNotEmpty($chain->name_ar);
        }
        $this->assertSame(7, HrApprovalStep::forCompany($cid)->where('chain_id', HrApprovalChain::forCompany($cid)->where('code', 'joining')->value('id'))->count());
        $this->assertSame(4, HrApprovalStep::forCompany($cid)->where('chain_id', HrApprovalChain::forCompany($cid)->where('code', 'exit_clearance')->value('id'))->distinct()->count('id'));
        $this->assertSame(1, HrApprovalStep::forCompany($cid)->where('chain_id', HrApprovalChain::forCompany($cid)->where('code', 'exit_clearance')->value('id'))->distinct()->count('position'));
        $this->assertSame(0, HrApprovalStep::forCompany($cid)->whereNotNull('role_id')->count());
        $gm = HrApprovalStep::forCompany($cid)->where('form_section', 'gm')->where('chain_id', HrApprovalChain::forCompany($cid)->where('code', 'leave')->value('id'))->first();
        $this->assertEquals(['field' => 'days', 'operator' => '>', 'setting' => 'approval_gm_leave_days'], $gm->condition); // MySQL JSON reorders keys

        $this->assertSame('30', HrSetting::get($cid, 'approval_gm_leave_days'));
        $this->assertSame('5000', HrSetting::get($cid, 'approval_gm_loan_amount'));
        $this->assertSame('2', HrSetting::get($cid, 'approval_escalation_working_days'));
        $this->assertNull(HrSetting::get($cid, 'approval_escalation_user_id'));
        $this->assertSame(0, HrSetting::forCompany($cid)->where('is_confirmed', true)->count());

        // HR edits survive a second run.
        HrApprovalChain::forCompany($cid)->where('code', 'loan')->first()->update(['name_en' => 'My loans']);
        HrSetting::put($cid, 'approval_gm_loan_amount', 9000);
        $steps = HrApprovalStep::forCompany($cid)->count();
        ApprovalChainSeeder::seedForCompany($cid);
        $this->assertSame(10, HrApprovalChain::forCompany($cid)->count());
        $this->assertSame($steps, HrApprovalStep::forCompany($cid)->count());
        $this->assertSame('My loans', HrApprovalChain::forCompany($cid)->where('code', 'loan')->value('name_en'));
        $this->assertSame('9000', HrSetting::get($cid, 'approval_gm_loan_amount'));
        $this->assertTrue(HrSetting::isConfirmed($cid, 'approval_gm_loan_amount'));
        $this->assertSame(4, HrSetting::forCompany($cid)->count());
    }

    // ----------------------------------------------------------- engine: sequential, fallback, conditions

    public function test_sequential_chain_opens_one_step_at_a_time_and_posts_once_at_the_end(): void
    {
        $head = $this->staff();
        $hrManager = $this->staff();
        $gm = $this->staff();
        $dept = Department::create(['department_name' => 'Ops', 'created_by' => $this->company->id, 'creator_id' => $this->company->id]);
        HrDepartmentHead::createForCompany($this->company->id, ['department_id' => $dept->id, 'user_id' => $head->id]);
        $this->setApprover('short_leave', 'hr_manager', $hrManager);
        $this->setApprover('short_leave', 'gm', $gm);
        $e = $this->emp(['department_id' => $dept->id]);

        $r = $this->start('short_leave', ['days' => 2], $e);
        $this->assertSame('pending', $r->status);
        $this->assertSame(1, $r->current_position);
        $step1 = $this->pending($r)->all();
        $this->assertCount(1, $step1);
        $this->assertSame([$head->id], $step1[0]->assignee_user_ids);
        $this->assertFalse($step1[0]->is_fallback);
        $this->assertNotNull($step1[0]->due_at);
        $this->assertSame('waiting', HrApprovalRequestStep::where('approval_request_id', $r->id)->where('position', 2)->value('status'));
        $this->assertTrue(HrApprovalNotification::where('user_id', $head->id)->where('type', 'assigned')->exists());

        // Someone who is not the approver is refused; so is the next approver before their turn.
        $this->assertFalse($this->engine()->canAct($hrManager, $step1[0]));
        try {
            $this->act($hrManager, $step1[0]);
            $this->fail('Expected an authorization error');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $r = $this->act($head, $step1[0], 'approve', 'ok');
        $this->assertSame('pending', $r->status);
        $this->assertSame(2, $r->current_position);
        $this->assertSame(0, FakeApprovalSubjectHandler::count('approved'));
        $step2 = $this->pending($r)->first();
        $this->assertSame([$hrManager->id], $step2->assignee_user_ids);
        $r = $this->act($hrManager, $step2);
        $step3 = $this->pending($r)->first();
        $this->assertSame([$gm->id], $step3->assignee_user_ids);
        $r = $this->act($gm, $step3, 'approve', null, ['k' => 'v']);

        $this->assertSame('approved', $r->status);
        $this->assertNull($r->current_position);
        $this->assertNotNull($r->completed_at);
        $this->assertSame(1, FakeApprovalSubjectHandler::count('approved'));
        $this->assertSame(3, FakeApprovalSubjectHandler::count('stepApproved'));
        $this->assertGreaterThan(0, FakeApprovalSubjectHandler::$calls[array_key_last(FakeApprovalSubjectHandler::$calls) - 1][2], 'handler runs inside the transaction');
        $this->assertTrue(HrApprovalNotification::where('user_id', $this->company->id)->where('type', 'approved')->exists());
        $this->assertSame(['submit', 'approve', 'approve', 'approve'], HrApprovalAction::where('approval_request_id', $r->id)->orderBy('id')->pluck('action')->all());

        // Finished steps cannot be acted on again.
        $this->assertRule('step', fn () => $this->act($gm, $step3));
    }

    public function test_unset_approver_falls_back_to_the_company_account_and_unknown_chain_is_refused(): void
    {
        $r = $this->start('short_leave');
        $step = $this->pending($r)->first();
        $this->assertTrue($step->is_fallback);
        $this->assertSame([$this->company->id], $step->assignee_user_ids);
        $this->assertTrue($this->engine()->canAct($this->company, $step));

        HrApprovalChain::forCompany($this->company->id)->where('code', 'loan')->update(['is_active' => false]);
        $this->assertRule('chain', fn () => $this->start('loan'));
        $this->assertRule('chain', fn () => $this->start('no_such_chain'));
        $this->assertRule('subject_type', fn () => $this->engine()->start($this->company->id, 'short_leave', 'unregistered_type', 1, $this->emp()->id, $this->company));
        // One approval per subject.
        $e = $this->emp();
        $this->engine()->start($this->company->id, 'short_leave', 'fake_subject', 5, $e->id, $this->company);
        $this->assertRule('subject_id', fn () => $this->engine()->start($this->company->id, 'short_leave', 'fake_subject', 5, $e->id, $this->company));
    }

    public function test_conditions_skip_or_include_the_general_manager_and_fail_safe(): void
    {
        // days = 10 (limit 30): the gm step is skipped, with an action row.
        $r = $this->start('leave', ['days' => 10]);
        $gm = HrApprovalRequestStep::where('approval_request_id', $r->id)->where('form_section', 'gm')->first();
        $this->assertSame('skipped', $gm->status);
        $this->assertTrue(HrApprovalAction::where('approval_request_id', $r->id)->where('request_step_id', $gm->id)->where('action', 'skip')->exists());
        $r = $this->approveAll($r);
        $this->assertSame('approved', $r->status);
        $this->assertSame('skipped', $gm->fresh()->status);

        // days = 45 and missing days: included.
        $r2 = $this->start('leave', ['days' => 45]);
        $this->assertSame('waiting', HrApprovalRequestStep::where('approval_request_id', $r2->id)->where('form_section', 'gm')->value('status'));
        $r3 = $this->start('leave', []);
        $this->assertSame('waiting', HrApprovalRequestStep::where('approval_request_id', $r3->id)->where('form_section', 'gm')->value('status'));
        $r2 = $this->approveAll($r2);
        $this->assertSame('approved', $r2->status);
        $this->assertSame('approved', HrApprovalRequestStep::where('approval_request_id', $r2->id)->where('form_section', 'gm')->value('status'));

        // The threshold is a company setting: raise it and 45 days skips the gm.
        HrSetting::put($this->company->id, 'approval_gm_leave_days', 60);
        $r4 = $this->start('leave', ['days' => 45]);
        $this->assertSame('skipped', HrApprovalRequestStep::where('approval_request_id', $r4->id)->where('form_section', 'gm')->value('status'));
        // Loan chain uses the amount.
        $r5 = $this->start('loan', ['amount' => 5000]);
        $this->assertSame('skipped', HrApprovalRequestStep::where('approval_request_id', $r5->id)->where('form_section', 'gm')->value('status'));
        $r6 = $this->start('loan', ['amount' => 5001]);
        $this->assertSame('waiting', HrApprovalRequestStep::where('approval_request_id', $r6->id)->where('form_section', 'gm')->value('status'));

        $c = new ConditionEvaluator();
        $cid = $this->company->id;
        $this->assertTrue($c->passes($cid, null, []));
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '>', 'value' => 5], ['days' => 6]));
        $this->assertFalse($c->passes($cid, ['field' => 'days', 'operator' => '>', 'value' => 5], ['days' => 5]));
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '>=', 'value' => 5], ['days' => 5]));
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '<', 'value' => 5], ['days' => 4]));
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '<=', 'value' => 5], ['days' => 5]));
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '=', 'value' => 5], ['days' => 5]));
        $this->assertFalse($c->passes($cid, ['field' => 'days', 'operator' => '=', 'value' => 5], ['days' => 6]));
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '>', 'value' => 5], ['days' => 'abc']), 'fail-safe: not a number includes the step');
        HrSetting::put($cid, 'approval_gm_leave_days', null);
        $this->assertTrue($c->passes($cid, ['field' => 'days', 'operator' => '>', 'setting' => 'approval_gm_leave_days'], ['days' => 1]), 'fail-safe: empty setting includes the step');
    }

    // ----------------------------------------------------------- engine: parallel, reject, return

    public function test_parallel_steps_all_approve_before_the_next_position_opens(): void
    {
        $it = $this->staff();
        $acc = $this->staff();
        $this->setApprover('handover', 'it_vehicle', $it);
        $this->setApprover('handover', 'accounts', $acc);
        $r = $this->start('handover');
        $steps = $this->pending($r);
        $this->assertCount(3, $steps);
        $this->assertSame([1, 1, 1], $steps->pluck('position')->all());
        $this->assertSame(1, $r->current_position);

        $itStep = $steps->firstWhere('form_section', 'it_vehicle');
        $accStep = $steps->firstWhere('form_section', 'accounts');
        $deptStep = $steps->firstWhere('form_section', 'dept_head');
        $r = $this->act($it, $itStep);
        $r = $this->act($acc, $accStep);
        $this->assertSame(1, $r->fresh()->current_position, 'position 2 is not open yet');
        $this->assertSame('waiting', HrApprovalRequestStep::where('approval_request_id', $r->id)->where('position', 2)->value('status'));
        $r = $this->act($this->company, $deptStep); // dept head not set: company account
        $this->assertSame(2, $r->current_position);
        $this->assertCount(1, $this->pending($r));
        $r = $this->approveAll($r);
        $this->assertSame('approved', $r->status);
    }

    public function test_the_same_person_holding_two_steps_acts_twice(): void
    {
        $both = $this->staff();
        $this->setApprover('handover', 'it_vehicle', $both);
        $this->setApprover('handover', 'accounts', $both);
        $r = $this->start('handover');
        $mine = $this->pending($r)->filter(fn ($s) => in_array($both->id, $s->assignee_user_ids))->values();
        $this->assertCount(2, $mine);
        $this->act($both, $mine[0]);
        $this->assertCount(1, $this->engine()->actionableStepsFor($both, $r->fresh()));
        $this->act($both, $mine[1]);
        $this->assertCount(0, $this->engine()->actionableStepsFor($both, $r->fresh()));
    }

    public function test_reject_closes_the_request_cancels_the_rest_and_needs_a_comment(): void
    {
        $r = $this->start('handover');
        $steps = $this->pending($r);
        $this->assertRule('comment', fn () => $this->act($this->company, $steps[0], 'reject'));
        $this->assertRule('comment', fn () => $this->act($this->company, $steps[0], 'reject', '   '));
        $this->assertRule('action', fn () => $this->act($this->company, $steps[0], 'maybe'));

        $r = $this->act($this->company, $steps[0], 'reject', 'Not allowed');
        $this->assertSame('rejected', $r->status);
        $this->assertSame(1, FakeApprovalSubjectHandler::count('rejected'));
        $this->assertSame('rejected', $steps[0]->fresh()->status);
        $this->assertSame('cancelled', $steps[1]->fresh()->status);
        $this->assertSame('cancelled', $steps[2]->fresh()->status);
        $this->assertSame(0, HrApprovalRequestStep::where('approval_request_id', $r->id)->whereIn('status', ['pending', 'waiting'])->count());
        $this->assertTrue(HrApprovalNotification::where('approval_request_id', $r->id)->where('type', 'rejected')->exists());
        $this->assertRule('step', fn () => $this->act($this->company, $steps[1]));
    }

    public function test_return_then_resubmit_starts_a_new_round_from_the_current_chain_and_keeps_history(): void
    {
        $r = $this->start('short_leave');
        $r = $this->act($this->company, $this->pending($r)->first(), 'return', 'Please add the dates');
        $chain = HrApprovalChain::forCompany($this->company->id)->where('code', 'short_leave')->first();
        HrApprovalStep::createForCompany($this->company->id, [
            'chain_id' => $chain->id, 'position' => 4, 'name_en' => 'Extra check', 'kind' => 'approve', 'approver_type' => 'role', 'is_placeholder' => true,
        ]);

        $this->assertRule('status', fn () => $this->engine()->resubmit($this->company->id, $this->company, $this->start('short_leave')->id));
        $r = $this->engine()->resubmit($this->company->id, $this->company, $r->id, ['days' => 3]);
        $this->assertSame('pending', $r->status);
        $this->assertSame(2, $r->round);
        $this->assertSame(['days' => 3], $r->context);
        $this->assertSame(4, HrApprovalRequestStep::where('approval_request_id', $r->id)->where('round', 2)->count(), 'new snapshot has the added step');
        $this->assertSame(3, HrApprovalRequestStep::where('approval_request_id', $r->id)->where('round', 1)->count());
        $this->assertSame('Please add the dates', HrApprovalRequestStep::where('approval_request_id', $r->id)->where('round', 1)->where('status', 'returned')->value('comment'));
        $this->assertSame(1, $this->pending($r)->count());

        $timeline = $this->engine()->timeline($r);
        $this->assertCount(2, $timeline['rounds']);
        $this->assertSame(1, $timeline['rounds'][0]['round']);
        $this->assertSame('Please add the dates', collect($timeline['rounds'][0]['steps'])->firstWhere('status', 'returned')['comment']);
        $this->assertSame(['submit', 'return', 'resubmit'], collect($timeline['actions'])->pluck('action')->all());

        $r = $this->approveAll($r);
        $this->assertSame('approved', $r->status);
        $this->assertSame(1, FakeApprovalSubjectHandler::count('approved'));
    }

    public function test_cancel_calls_the_handler_once_and_only_while_open(): void
    {
        $r = $this->start('short_leave');
        $this->assertRule('reason', fn () => $this->engine()->cancel($this->company->id, $this->company, $r->id, ' '));
        $r = $this->engine()->cancel($this->company->id, $this->company, $r->id, 'Withdrawn');
        $this->assertSame('cancelled', $r->status);
        $this->assertSame(1, FakeApprovalSubjectHandler::count('cancelled'));
        $this->assertSame(0, HrApprovalRequestStep::where('approval_request_id', $r->id)->whereIn('status', ['pending', 'waiting'])->count());
        $this->assertRule('status', fn () => $this->engine()->cancel($this->company->id, $this->company, $r->id, 'Again'));

        $done = $this->approveAll($this->start('short_leave'));
        $this->assertRule('status', fn () => $this->engine()->cancel($this->company->id, $this->company, $done->id, 'Too late'));
    }

    public function test_a_failing_handler_rolls_the_final_approval_back(): void
    {
        $r = $this->start('exit_clearance');
        FakeApprovalSubjectHandler::$failOnApproved = true;
        $steps = $this->pending($r);
        $this->assertCount(4, $steps);
        for ($i = 0; $i < 3; $i++) {
            $this->act($this->company, $steps[$i]);
        }
        try {
            $this->act($this->company, $steps[3]);
            $this->fail('Expected the handler error to surface');
        } catch (\RuntimeException $e) {
            $this->assertSame('posting failed', $e->getMessage());
        }
        $this->assertSame('pending', $r->fresh()->status);
        $this->assertSame('pending', $steps[3]->fresh()->status, 'the last approval was rolled back');
        $this->assertSame(3, HrApprovalAction::where('approval_request_id', $r->id)->where('action', 'approve')->count());
        $this->assertSame(0, HrApprovalNotification::where('approval_request_id', $r->id)->where('type', 'approved')->count());

        FakeApprovalSubjectHandler::$failOnApproved = false;
        $r = $this->act($this->company, $steps[3]);
        $this->assertSame('approved', $r->status);
    }

    // ----------------------------------------------------------- self approval, delegation

    public function test_the_employee_never_acts_on_their_own_request(): void
    {
        $e = $this->emp();
        $employeeUser = User::find($e->user_id);
        // The employee is the fixed approver of the leave steps: the resolver refuses and falls back to the company account.
        $this->setApprover('short_leave', 'dept_head', $employeeUser);
        $r = $this->start('short_leave', [], $e);
        $step = $this->pending($r)->first();
        $this->assertTrue($step->is_fallback);
        $this->assertNotContains($employeeUser->id, $step->assignee_user_ids);

        // Even a row forced into the assignee list does not let them act.
        \Workdo\HrAdvanced\Models\HrApprovalStepAssignee::createForCompany($this->company->id, ['request_step_id' => $step->id, 'user_id' => $employeeUser->id, 'source' => 'resolved']);
        $this->assertFalse($this->engine()->canAct($employeeUser, $step));
        try {
            $this->act($employeeUser, $step);
            $this->fail('Expected refusal');
        } catch (AuthorizationException $e2) {
            $this->assertStringContainsString('own request', $e2->getMessage());
        }
        $this->assertSame(0, $this->engine()->actionableQuery($employeeUser)->count());
        $this->assertSame(0, $this->engine()->pendingCountFor($employeeUser));
    }

    public function test_delegation_respects_date_range_company_and_one_hop(): void
    {
        $boss = $this->staff();
        $deputy = $this->staff();
        $third = $this->staff();
        $role = $this->role();
        $boss->assignRole($role);
        $this->setApprover('short_leave', 'dept_head', $role);
        Carbon::setTestNow(Carbon::parse('2030-03-06 10:00:00'));

        $r = $this->start('short_leave');
        $step = $this->pending($r)->first();
        $this->assertSame([$boss->id], $step->assignee_user_ids);
        $this->assertFalse($this->engine()->canAct($deputy, $step));

        $mk = fn (User $from, User $to, string $s, string $e, bool $active = true) => HrApprovalDelegation::createForCompany($this->company->id, [
            'user_id' => $from->id, 'delegate_user_id' => $to->id, 'starts_on' => $s, 'ends_on' => $e, 'is_active' => $active,
        ]);

        // Not started yet / already ended / switched off: no.
        $future = $mk($boss, $deputy, '2030-03-07', '2030-03-10');
        $this->assertFalse($this->engine()->canAct($deputy, $step));
        $future->update(['starts_on' => '2030-03-01', 'ends_on' => '2030-03-05']);
        $this->assertFalse($this->engine()->canAct($deputy, $step));
        $future->update(['starts_on' => '2030-03-01', 'ends_on' => '2030-03-10', 'is_active' => false]);
        $this->assertFalse($this->engine()->canAct($deputy, $step));

        // Last day inclusive and first day inclusive: yes.
        $future->update(['is_active' => true, 'starts_on' => '2030-03-06', 'ends_on' => '2030-03-06']);
        $this->assertTrue($this->engine()->canAct($deputy, $step));
        $this->assertSame(1, $this->engine()->pendingCountFor($deputy));

        // One hop: the deputy hands their own approvals to a third person; the third person still cannot act for the boss.
        $mk($deputy, $third, '2030-03-01', '2030-03-10');
        $this->assertFalse($this->engine()->canAct($third, $step));

        // Another company's user can never act, even with a delegation row.
        $foreign = $this->staff($this->other);
        $this->assertFalse($this->engine()->canAct($foreign, $step));

        $r = $this->act($deputy, $step, 'approve', 'for the boss');
        $done = $step->fresh();
        $this->assertSame($deputy->id, $done->acted_by_user_id);
        $this->assertSame($boss->id, $done->on_behalf_of_user_id);
        $action = HrApprovalAction::where('request_step_id', $step->id)->where('action', 'approve')->first();
        $this->assertSame($boss->id, $action->on_behalf_of_user_id);
        $this->assertSame($deputy->id, $action->actor_user_id);
        $this->assertSame($boss->id, collect($this->engine()->timeline($r)['rounds'][0]['steps'])->firstWhere('id', $step->id)['on_behalf_of']['id']);

        // The assignee still can act themself (no delegation needed).
        $step2 = $this->pending($r)->first();
        $this->assertTrue($this->engine()->canAct($this->company, $step2));
    }

    public function test_delegation_is_not_available_after_the_end_date(): void
    {
        $boss = $this->staff();
        $deputy = $this->staff();
        $this->setApprover('short_leave', 'dept_head', $boss);
        Carbon::setTestNow(Carbon::parse('2030-03-06 10:00:00'));
        HrApprovalDelegation::createForCompany($this->company->id, ['user_id' => $boss->id, 'delegate_user_id' => $deputy->id, 'starts_on' => '2030-03-06', 'ends_on' => '2030-03-08', 'is_active' => true]);
        $step = $this->pending($this->start('short_leave'))->first();
        $this->assertTrue($this->engine()->canAct($deputy, $step));
        Carbon::setTestNow(Carbon::parse('2030-03-09 00:30:00'));
        $this->assertFalse($this->engine()->canAct($deputy, $step));
    }

    // ----------------------------------------------------------- escalation

    public function test_escalation_reminds_first_then_escalates_once_and_is_idempotent(): void
    {
        $boss = $this->staff();
        $esc = $this->staff();
        $this->setApprover('short_leave', 'dept_head', $boss);
        HrSetting::put($this->company->id, 'approval_escalation_user_id', $esc->id);
        Carbon::setTestNow(Carbon::parse('2030-03-04 09:00:00')); // Monday; no working-days setting: every day counts
        $r = $this->start('short_leave');
        $step = $this->pending($r)->first();
        $this->assertSame('2030-03-06 09:00:00', $step->due_at->toDateTimeString());
        $svc = app(EscalationService::class);

        Carbon::setTestNow(Carbon::parse('2030-03-06 08:00:00'));
        $this->assertSame(['reminded' => 0, 'escalated' => 0], $svc->run($this->company->id));

        Carbon::setTestNow(Carbon::parse('2030-03-06 10:00:00'));
        $this->assertSame(['reminded' => 1, 'escalated' => 0], $svc->run($this->company->id));
        $step = $step->fresh();
        $this->assertNotNull($step->reminded_at);
        $this->assertNull($step->escalated_at);
        $this->assertSame('2030-03-08 10:00:00', $step->due_at->toDateTimeString());
        $this->assertTrue(HrApprovalNotification::where('user_id', $boss->id)->where('type', 'reminder')->exists());
        $this->assertTrue(HrApprovalAction::where('request_step_id', $step->id)->where('action', 'remind')->whereNull('actor_user_id')->exists());
        $this->assertSame(['reminded' => 0, 'escalated' => 0], $svc->run($this->company->id), 'same run twice changes nothing');

        Carbon::setTestNow(Carbon::parse('2030-03-08 11:00:00'));
        $this->assertSame(['reminded' => 0, 'escalated' => 1], $svc->run($this->company->id));
        $step = $step->fresh();
        $this->assertNotNull($step->escalated_at);
        $this->assertSame($esc->id, $step->escalated_to_user_id);
        $this->assertEqualsCanonicalizing([$boss->id, $esc->id], $step->assignee_user_ids);
        $this->assertTrue(HrApprovalNotification::where('user_id', $esc->id)->where('type', 'escalated')->exists());
        $this->assertTrue($this->engine()->canAct($esc, $step));
        $this->assertSame('escalated', \Workdo\HrAdvanced\Models\HrApprovalStepAssignee::where('request_step_id', $step->id)->where('user_id', $esc->id)->value('source'));
        $this->assertSame(['reminded' => 0, 'escalated' => 0], $svc->run($this->company->id));
        $this->assertSame(1, HrApprovalAction::where('request_step_id', $step->id)->where('action', 'escalate')->count());

        // Artisan command runs the same service.
        Carbon::setTestNow(Carbon::parse('2030-03-20 09:00:00'));
        $this->assertSame(0, Artisan::call('hra:approval-escalations', ['--company' => $this->company->id]));
        $this->assertSame(1, HrApprovalAction::where('request_step_id', $step->id)->where('action', 'escalate')->count());
    }

    public function test_escalation_target_falls_back_to_step_user_then_next_approvers_then_owner(): void
    {
        $boss = $this->staff();
        $stepEsc = $this->staff();
        $hrManager = $this->staff();
        $this->setApprover('short_leave', 'dept_head', $boss);
        $this->setApprover('short_leave', 'hr_manager', $hrManager);
        $svc = app(EscalationService::class);
        $cid = $this->company->id;
        $go = function (): HrApprovalRequestStep {
            Carbon::setTestNow(Carbon::parse('2030-03-04 09:00:00'));
            $r = $this->start('short_leave');
            $step = $this->pending($r)->first();
            Carbon::setTestNow(Carbon::parse('2030-03-06 10:00:00'));
            app(EscalationService::class)->run($this->company->id);
            Carbon::setTestNow(Carbon::parse('2030-03-09 10:00:00'));
            app(EscalationService::class)->run($this->company->id);

            return $step->fresh();
        };

        // No setting, no step user: the approvers of the next position (HR manager).
        $step = $go();
        $this->assertSame($hrManager->id, $step->escalated_to_user_id);

        // Step escalation user wins over the next position.
        HrApprovalStep::forCompany($cid)->where('form_section', 'dept_head')->whereIn('chain_id', HrApprovalChain::forCompany($cid)->where('code', 'short_leave')->pluck('id'))->update(['escalation_user_id' => $stepEsc->id]);
        $step = $go();
        $this->assertSame($stepEsc->id, $step->escalated_to_user_id);

        // Nothing configured and the next position has no approver either: the company account.
        HrApprovalStep::forCompany($cid)->whereIn('chain_id', HrApprovalChain::forCompany($cid)->where('code', 'short_leave')->pluck('id'))->update(['escalation_user_id' => null]);
        $this->setApprover('short_leave', 'hr_manager', $this->role());
        $step = $go();
        $this->assertSame($cid, $step->escalated_to_user_id);
        $this->assertNotNull($svc);
    }

    public function test_due_dates_count_working_days_and_skip_holidays(): void
    {
        $cid = $this->company->id;
        DB::table('settings')->updateOrInsert(['key' => 'working_days', 'created_by' => $cid], ['value' => json_encode([0, 1, 2, 3, 4]), 'is_public' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('company_settings_' . $cid);
        $clock = app(WorkingDayClock::class);
        // 2030-03-07 is a Thursday; Fri and Sat are the weekend.
        $this->assertSame('2030-03-11 09:00:00', $clock->addWorkingDays($cid, Carbon::parse('2030-03-07 09:00:00'), 2)->toDateTimeString());
        Holiday::create(['name' => 'H', 'start_date' => '2030-03-11', 'end_date' => '2030-03-11', 'created_by' => $cid, 'creator_id' => $cid]);
        $clock = app(WorkingDayClock::class); // LeaveDays caches holidays per instance
        $this->assertSame('2030-03-12 09:00:00', $clock->addWorkingDays($cid, Carbon::parse('2030-03-07 09:00:00'), 2)->toDateTimeString());
        Cache::forget('company_settings_' . $cid);
    }

    // ----------------------------------------------------------- tenant isolation

    public function test_tenant_isolation_in_the_engine(): void
    {
        $r = $this->start('short_leave');
        $step = $this->pending($r)->first();
        $foreignOwner = $this->other;
        try {
            $this->engine()->act($this->other->id, $foreignOwner, $step->id, 'approve');
            $this->fail('Expected not found');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertTrue(true);
        }
        try {
            $this->engine()->cancel($this->other->id, $foreignOwner, $r->id, 'x');
            $this->fail('Expected not found');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertTrue(true);
        }
        // An actor of another company cannot pass a company id that is not theirs.
        $this->expectException(AuthorizationException::class);
        $this->engine()->act($this->company->id, $foreignOwner, $step->id, 'approve');
    }

    // ----------------------------------------------------------- web: inbox, monitor, timeline

    public function test_inbox_lists_my_steps_including_delegated_ones_and_marks_notifications_read(): void
    {
        $boss = $this->staff();
        $deputy = $this->staff();
        $this->setApprover('short_leave', 'dept_head', $boss);
        $r = $this->start('short_leave');
        $step = $this->pending($r)->first();

        $this->signIn($boss);
        $props = $this->props('/hr-advanced/approvals');
        $this->assertSame('todo', $props['tab']);
        $this->assertCount(1, $props['rows']['data']);
        $row = $props['rows']['data'][0];
        $this->assertSame($step->id, $row['step_id']);
        $this->assertSame('FK-' . $r->subject_id, $row['summary']['number']);
        $this->assertNull($row['on_behalf_of']);
        $this->assertFalse($props['has_stored_signature']);
        $this->assertSame(1, $props['counts']['todo']);
        $this->assertSame(1, $props['counts']['unread']);
        $this->assertFalse($props['permissions']['manage_chains']);

        $this->post('/hr-advanced/approvals/notifications/read', [])->assertRedirect();
        $this->assertSame(0, HrApprovalNotification::where('user_id', $boss->id)->whereNull('read_at')->count());
        $this->assertSame(0, $this->props('/hr-advanced/approvals')['counts']['unread']);

        // The deputy sees it only while the delegation runs.
        $this->signIn($deputy);
        $this->assertCount(0, $this->props('/hr-advanced/approvals')['rows']['data']);
        HrApprovalDelegation::createForCompany($this->company->id, ['user_id' => $boss->id, 'delegate_user_id' => $deputy->id, 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addDay()->toDateString(), 'is_active' => true]);
        $rows = $this->props('/hr-advanced/approvals')['rows']['data'];
        $this->assertCount(1, $rows);
        $this->assertSame($boss->id, $rows[0]['on_behalf_of']['id']);

        // Done tab lists what I acted on.
        $this->act($deputy, $step);
        $done = $this->props('/hr-advanced/approvals?tab=done');
        $this->assertSame('done', $done['tab']);
        $this->assertCount(1, $done['rows']['data']);
        $this->assertSame('approved', $done['rows']['data'][0]['step_status']);
        $this->assertCount(0, $this->props('/hr-advanced/approvals')['rows']['data']);

        // The employee never sees their own request as a task.
        $e = $this->emp();
        $r2 = $this->start('short_leave', [], $e);
        User::where('id', $e->user_id)->update(['is_enable_login' => 1, 'email_verified_at' => now()]);
        $this->signIn(User::find($e->user_id));
        $this->assertCount(0, $this->props('/hr-advanced/approvals')['rows']['data']);
    }

    public function test_monitor_and_timeline_permissions(): void
    {
        $viewer = $this->staff(null, ['view-hra-approvals-all']);
        $plain = $this->staff();
        $requester = $this->staff();
        $e = $this->emp();
        $r = $this->start('short_leave', [], $e, $requester);

        $this->signIn($viewer);
        $props = $this->props('/hr-advanced/approvals/requests');
        $this->assertSame(1, $props['summary']['pending']);
        $this->assertSame($r->id, $props['rows']['data'][0]['id']);
        $this->assertSame('Fake request', $props['rows']['data'][0]['summary']['title_en']);
        $this->assertCount(1, $props['rows']['data'][0]['current_steps']);
        $this->assertCount(0, $this->props('/hr-advanced/approvals/requests?status=approved')['rows']['data']);
        $this->get('/hr-advanced/approvals/requests/' . $r->id . '/timeline')->assertOk()->assertJsonPath('request.id', $r->id)->assertJsonPath('summary.number', 'FK-' . $r->subject_id);

        $this->signIn($plain);
        $this->get('/hr-advanced/approvals/requests')->assertRedirect();
        $this->get('/hr-advanced/approvals/requests/' . $r->id . '/timeline')->assertForbidden();

        $this->signIn($requester);
        $this->get('/hr-advanced/approvals/requests/' . $r->id . '/timeline')->assertOk();
        User::where('id', $e->user_id)->update(['is_enable_login' => 1, 'email_verified_at' => now()]);
        $this->signIn(User::find($e->user_id));
        $this->get('/hr-advanced/approvals/requests/' . $r->id . '/timeline')->assertOk();

        // An assignee can see it; another company's user gets 404.
        $this->signIn($this->company);
        $this->get('/hr-advanced/approvals/requests/' . $r->id . '/timeline')->assertOk();
        $this->signIn($this->other);
        $this->get('/hr-advanced/approvals/requests/' . $r->id . '/timeline')->assertNotFound();
    }

    // ----------------------------------------------------------- web: chains, settings, delegations

    public function test_chain_screens_need_the_permission_and_edits_stay_inside_the_company(): void
    {
        $plain = $this->staff();
        $this->signIn($plain);
        $this->get('/hr-advanced/approvals/chains')->assertRedirect();
        $this->get('/hr-advanced/approvals/settings')->assertRedirect();

        $this->signIn($this->company);
        $props = $this->props('/hr-advanced/approvals/chains');
        $this->assertCount(10, $props['rows']);
        $this->assertSame(10, collect($props['rows'])->where('is_placeholder', true)->count());
        $leave = collect($props['rows'])->firstWhere('code', 'leave');
        $edit = $this->props('/hr-advanced/approvals/chains/' . $leave['id']);
        $this->assertCount(5, $edit['steps']);
        $this->assertSame('days', $edit['steps'][4]['condition']['field']);
        $this->assertCount(2, $edit['options']['condition_settings']);

        // Other company's chain: 404. Other company's role/user: validation error.
        $foreignChain = HrApprovalChain::forCompany($this->other->id)->where('code', 'leave')->first();
        $this->get('/hr-advanced/approvals/chains/' . $foreignChain->id)->assertNotFound();
        $this->post('/hr-advanced/approvals/chains/' . $foreignChain->id . '/toggle')->assertNotFound();

        $foreignRole = $this->role($this->other);
        $foreignUser = $this->staff($this->other);
        $step = $edit['steps'][2];
        $payload = ['name_en' => 'HR officer', 'kind' => 'approve', 'approver_type' => 'role', 'role_id' => $foreignRole->id];
        $this->from('/x')->put('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps/' . $step['id'], $payload)->assertSessionHasErrors('role_id');
        $this->from('/x')->put('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps/' . $step['id'], ['approver_type' => 'fixed_user', 'user_id' => $foreignUser->id] + $payload)->assertSessionHasErrors('user_id');
        $this->assertNull(HrApprovalStep::find($step['id'])->role_id);

        // Setting every role step's approver clears the placeholder flag.
        $roles = [];
        foreach ($edit['steps'] as $s) {
            if ($s['approver_type'] === 'role') {
                $role = $roles[] = $this->role();
                $this->put('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps/' . $s['id'], ['name_en' => $s['name_en'], 'name_ar' => $s['name_ar'], 'kind' => $s['kind'], 'form_section' => $s['form_section'], 'approver_type' => 'role', 'role_id' => $role->id, 'condition' => $s['condition']])->assertSessionHasNoErrors();
            }
        }
        $this->assertFalse((bool) HrApprovalChain::find($leave['id'])->is_placeholder);
        $this->assertSame(3, HrApprovalStep::where('chain_id', $leave['id'])->whereNotNull('role_id')->count());

        // Add a parallel step, reorder, delete, toggle.
        $this->post('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps', ['name_en' => 'Legal', 'kind' => 'approve', 'approver_type' => 'fixed_user', 'position' => 1])->assertSessionHasNoErrors();
        $this->assertTrue((bool) HrApprovalChain::find($leave['id'])->is_placeholder, 'a new step without an approver makes the chain a placeholder again');
        $steps = HrApprovalStep::where('chain_id', $leave['id'])->orderBy('position')->orderBy('id')->get();
        $this->assertSame([1, 1, 2, 3, 4, 5], $steps->pluck('position')->all());
        $legal = $steps->firstWhere('name_en', 'Legal');
        $this->delete('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps/' . $legal->id)->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 3, 4, 5], HrApprovalStep::where('chain_id', $leave['id'])->orderBy('position')->pluck('position')->all());

        $order = HrApprovalStep::where('chain_id', $leave['id'])->orderBy('position')->get()->map(fn ($s, $i) => ['id' => $s->id, 'position' => 5 - $i])->all();
        $this->post('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps/reorder', ['steps' => $order])->assertSessionHasNoErrors();
        $this->assertSame($order[4]['id'], HrApprovalStep::where('chain_id', $leave['id'])->orderBy('position')->value('id'));
        $this->from('/x')->post('/hr-advanced/approvals/chains/' . $leave['id'] . '/steps/reorder', ['steps' => array_slice($order, 1)])->assertSessionHasErrors('steps');

        $this->post('/hr-advanced/approvals/chains/' . $leave['id'] . '/toggle')->assertSessionHasNoErrors();
        $this->assertFalse((bool) HrApprovalChain::find($leave['id'])->is_active);
        $this->put('/hr-advanced/approvals/chains/' . $leave['id'], ['name_en' => 'Leave chain', 'name_ar' => 'سلسلة'])->assertSessionHasNoErrors();
        $this->assertSame('Leave chain', HrApprovalChain::find($leave['id'])->name_en);
    }

    public function test_settings_validate_and_save_and_department_heads_stay_in_the_company(): void
    {
        $this->signIn($this->company);
        $props = $this->props('/hr-advanced/approvals/settings');
        $this->assertSame('30', $props['settings']['approval_gm_leave_days']['value']);
        $this->assertFalse($props['settings']['approval_gm_leave_days']['is_confirmed']);

        $bad = ['approval_gm_leave_days' => 30, 'approval_gm_loan_amount' => 5000, 'approval_escalation_working_days' => 99];
        $this->from('/x')->put('/hr-advanced/approvals/settings', $bad)->assertSessionHasErrors('approval_escalation_working_days');
        $foreign = $this->staff($this->other);
        $this->from('/x')->put('/hr-advanced/approvals/settings', ['approval_escalation_working_days' => 3, 'approval_escalation_user_id' => $foreign->id] + $bad)->assertSessionHasErrors('approval_escalation_user_id');

        $esc = $this->staff();
        $this->put('/hr-advanced/approvals/settings', ['approval_gm_leave_days' => 45, 'approval_gm_loan_amount' => 7500.5, 'approval_escalation_working_days' => 3, 'approval_escalation_user_id' => $esc->id])->assertSessionHasNoErrors();
        $cid = $this->company->id;
        $this->assertSame('45', HrSetting::get($cid, 'approval_gm_leave_days'));
        $this->assertSame((string) $esc->id, HrSetting::get($cid, 'approval_escalation_user_id'));
        $this->assertSame(4, HrSetting::forCompany($cid)->where('is_confirmed', true)->count());

        $dept = Department::create(['department_name' => 'Ops', 'created_by' => $cid, 'creator_id' => $cid]);
        $foreignDept = Department::create(['department_name' => 'Other', 'created_by' => $this->other->id, 'creator_id' => $this->other->id]);
        $this->from('/x')->put('/hr-advanced/approvals/settings/department-heads', ['heads' => [['department_id' => $foreignDept->id, 'user_id' => $esc->id]]])->assertSessionHasErrors('heads.0.department_id');
        $this->from('/x')->put('/hr-advanced/approvals/settings/department-heads', ['heads' => [['department_id' => $dept->id, 'user_id' => $foreign->id]]])->assertSessionHasErrors('heads.0.user_id');
        $this->put('/hr-advanced/approvals/settings/department-heads', ['heads' => [['department_id' => $dept->id, 'user_id' => $esc->id]]])->assertSessionHasNoErrors();
        $this->assertSame($esc->id, HrDepartmentHead::forCompany($cid)->where('department_id', $dept->id)->value('user_id'));
        $listed = collect($this->props('/hr-advanced/approvals/settings')['departments'])->firstWhere('id', $dept->id);
        $this->assertSame($esc->id, $listed['head_user_id']);
        $this->put('/hr-advanced/approvals/settings/department-heads', ['heads' => [['department_id' => $dept->id, 'user_id' => null]]])->assertSessionHasNoErrors();
        $this->assertSame(0, HrDepartmentHead::forCompany($cid)->count());

        $this->signIn($this->staff());
        $this->put('/hr-advanced/approvals/settings', ['approval_gm_leave_days' => 1, 'approval_gm_loan_amount' => 1, 'approval_escalation_working_days' => 1])->assertRedirect();
        $this->assertSame('45', HrSetting::get($cid, 'approval_gm_leave_days'));
    }

    public function test_delegation_screen_own_and_managed_delegations(): void
    {
        $me = $this->staff();
        $deputy = $this->staff();
        $someone = $this->staff();
        $foreign = $this->staff($this->other);
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $this->signIn($me);
        $this->props('/hr-advanced/approvals/delegations');
        $this->from('/x')->post('/hr-advanced/approvals/delegations', ['delegate_user_id' => $me->id, 'starts_on' => $today, 'ends_on' => $tomorrow])->assertSessionHasErrors('delegate_user_id');
        $this->from('/x')->post('/hr-advanced/approvals/delegations', ['delegate_user_id' => $foreign->id, 'starts_on' => $today, 'ends_on' => $tomorrow])->assertSessionHasErrors('delegate_user_id');
        $this->from('/x')->post('/hr-advanced/approvals/delegations', ['delegate_user_id' => $deputy->id, 'starts_on' => $tomorrow, 'ends_on' => $today])->assertSessionHasErrors('ends_on');
        $this->from('/x')->post('/hr-advanced/approvals/delegations', ['delegate_user_id' => $deputy->id, 'starts_on' => '2020-01-01', 'ends_on' => '2020-01-05'])->assertSessionHasErrors('ends_on');

        // user_id is ignored without the manage permission.
        $this->post('/hr-advanced/approvals/delegations', ['user_id' => $someone->id, 'delegate_user_id' => $deputy->id, 'starts_on' => $today, 'ends_on' => $tomorrow, 'reason' => 'Holiday'])->assertSessionHasNoErrors();
        $row = HrApprovalDelegation::forCompany($this->company->id)->latest('id')->first();
        $this->assertSame($me->id, $row->user_id);
        $props = $this->props('/hr-advanced/approvals/delegations');
        $this->assertCount(1, $props['rows']['data']);
        $this->assertTrue($props['rows']['data'][0]['is_current']);
        $this->assertTrue($props['rows']['data'][0]['can_revoke']);
        $this->assertFalse($props['permissions']['manage_others']);

        $this->signIn($deputy);
        $this->assertCount(1, $this->props('/hr-advanced/approvals/delegations')['delegated_to_me']);
        $this->post('/hr-advanced/approvals/delegations/' . $row->id . '/revoke')->assertRedirect();
        $this->assertTrue((bool) $row->fresh()->is_active, 'only the owner or a manager may revoke');

        $this->signIn($this->company);
        $this->post('/hr-advanced/approvals/delegations', ['user_id' => $someone->id, 'delegate_user_id' => $deputy->id, 'starts_on' => $today, 'ends_on' => $tomorrow])->assertSessionHasNoErrors();
        $this->assertSame($someone->id, HrApprovalDelegation::forCompany($this->company->id)->latest('id')->value('user_id'));
        $this->assertCount(2, $this->props('/hr-advanced/approvals/delegations?scope=all')['rows']['data']);

        $this->signIn($me);
        $this->post('/hr-advanced/approvals/delegations/' . $row->id . '/revoke')->assertSessionHasNoErrors();
        $this->assertFalse((bool) $row->fresh()->is_active);

        $this->signIn($this->other);
        $this->post('/hr-advanced/approvals/delegations/' . $row->id . '/revoke')->assertNotFound();
    }

    public function test_action_log_rows_are_immutable_and_store_ip_and_agent(): void
    {
        $r = $this->start('short_leave');
        $step = $this->pending($r)->first();
        $this->signIn($this->company);
        $this->withHeaders(['User-Agent' => str_repeat('A', 400)]);
        $this->act($this->company, $step);
        $row = HrApprovalAction::where('request_step_id', $step->id)->where('action', 'approve')->first();
        $this->assertLessThanOrEqual(255, strlen((string) $row->user_agent));
        $row->comment = 'edited';
        try {
            $row->save();
            $this->fail('Expected the log to be immutable');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $this->expectException(\LogicException::class);
        $row->delete();
    }

    // ----------------------------------------------------------- security review: segregation of duties, scope, delegations

    public function test_the_person_who_raised_the_request_cannot_approve_it_and_the_step_goes_to_someone_else(): void
    {
        $role = $this->role();
        $raiser = $this->staff();
        $colleague = $this->staff();
        $raiser->assignRole($role);
        $colleague->assignRole($role);
        $this->setApprover('short_leave', 'dept_head', $role);

        $r = $this->start('short_leave', [], null, $raiser);
        $step = $this->pending($r)->first();
        $this->assertFalse($step->is_fallback);
        $this->assertSame([$colleague->id], $step->assignee_user_ids);
        $this->assertFalse($this->engine()->canAct($raiser, $step));
        $this->assertSame(0, $this->engine()->pendingCountFor($raiser));
        try {
            $this->act($raiser, $step);
            $this->fail('The requester must not approve their own request');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('raised', $e->getMessage());
        }
        // Even a forced assignee row does not let the requester act.
        \Workdo\HrAdvanced\Models\HrApprovalStepAssignee::createForCompany($this->company->id, ['request_step_id' => $step->id, 'user_id' => $raiser->id, 'source' => 'resolved']);
        $this->assertFalse($this->engine()->canAct($raiser, $step));
        $this->assertSame(0, $this->engine()->actionableQuery($raiser)->count());
        $this->assertTrue($this->engine()->canAct($colleague, $step));
        $this->act($colleague, $step);
        $this->assertSame('approved', $step->fresh()->status);
    }

    public function test_when_only_the_requester_holds_the_role_the_step_falls_back_to_the_owner(): void
    {
        $role = $this->role();
        $raiser = $this->staff();
        $raiser->assignRole($role);
        $this->setApprover('short_leave', 'dept_head', $role);

        $r = $this->start('short_leave', [], null, $raiser);
        $step = $this->pending($r)->first();
        $this->assertTrue($step->is_fallback);
        $this->assertSame([$this->company->id], $step->assignee_user_ids);
        $this->assertFalse($this->engine()->canAct($raiser, $step));
        $this->assertTrue($this->engine()->canAct($this->company, $step));
    }

    public function test_the_company_owner_may_act_on_a_fallback_step_even_when_the_owner_raised_the_request(): void
    {
        $r = $this->start('short_leave', [], null, $this->company);
        $step = $this->pending($r)->first();
        $this->assertTrue($step->is_fallback);
        $this->assertTrue($this->engine()->canAct($this->company, $step));
        $this->assertSame(1, $this->engine()->actionableQuery($this->company)->count());
        $this->assertSame('approved', $this->approveAll($r)->status);

        // A configured (non-fallback) step is different: the owner who raised it cannot approve as the owner.
        $role = $this->role();
        $hr = $this->staff();
        $hr->assignRole($role);
        $this->setApprover('short_leave', 'dept_head', $role);
        $r2 = $this->start('short_leave', [], null, $this->company);
        $configured = $this->pending($r2)->first();
        $this->assertFalse($configured->is_fallback);
        $this->assertFalse($this->engine()->canAct($this->company, $configured));
    }

    public function test_a_delegate_cannot_approve_a_request_they_raised(): void
    {
        $role = $this->role();
        $approver = $this->staff();
        $raiser = $this->staff();
        $approver->assignRole($role);
        $this->setApprover('short_leave', 'dept_head', $role);
        HrApprovalDelegation::createForCompany($this->company->id, [
            'user_id' => $approver->id, 'delegate_user_id' => $raiser->id, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDay()->toDateString(), 'is_active' => true,
        ], $this->company->id);

        $r = $this->start('short_leave', [], null, $raiser);
        $step = $this->pending($r)->first();
        $this->assertSame([$approver->id], $step->assignee_user_ids);
        $this->assertFalse($this->engine()->canAct($raiser, $step));
        $this->assertSame(0, $this->engine()->actionableQuery($raiser)->count());
        $this->expectException(AuthorizationException::class);
        $this->act($raiser, $step);
    }

    public function test_role_approvers_limited_to_another_establishment_are_not_assigned(): void
    {
        $estA = \Workdo\HrAdvanced\Models\HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est A']);
        $estB = \Workdo\HrAdvanced\Models\HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est B']);
        $role = $this->role();
        $limited = $this->staff();
        $free = $this->staff();
        $limited->assignRole($role);
        $free->assignRole($role);
        DB::table('hra_user_establishments')->insert(['user_id' => $limited->id, 'establishment_id' => $estA->id, 'created_by' => $this->company->id, 'creator_id' => $this->company->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->setApprover('short_leave', 'dept_head', $role);

        $inB = $this->start('short_leave', [], $this->emp([], ['establishment_id' => $estB->id]));
        $this->assertSame([$free->id], $this->pending($inB)->first()->assignee_user_ids);
        $inA = $this->start('short_leave', [], $this->emp([], ['establishment_id' => $estA->id]));
        $this->assertEqualsCanonicalizing([$limited->id, $free->id], $this->pending($inA)->first()->assignee_user_ids);
        $none = $this->start('short_leave', [], $this->emp());
        $this->assertEqualsCanonicalizing([$limited->id, $free->id], $this->pending($none)->first()->assignee_user_ids);

        // Only the limited officer holds the role: an employee of establishment B goes to the company account.
        $free->removeRole($role);
        $fallback = $this->pending($this->start('short_leave', [], $this->emp([], ['establishment_id' => $estB->id])))->first();
        $this->assertTrue($fallback->is_fallback);
        $this->assertSame([$this->company->id], $fallback->assignee_user_ids);
    }

    public function test_escalation_targets_respect_the_requester_and_the_establishment(): void
    {
        $estA = \Workdo\HrAdvanced\Models\HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est A']);
        $estB = \Workdo\HrAdvanced\Models\HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est B']);
        $limited = $this->staff();
        DB::table('hra_user_establishments')->insert(['user_id' => $limited->id, 'establishment_id' => $estA->id, 'created_by' => $this->company->id, 'creator_id' => $this->company->id, 'created_at' => now(), 'updated_at' => now()]);
        HrSetting::put($this->company->id, HrSetting::ESCALATION_USER, (string) $limited->id);
        Carbon::setTestNow('2030-03-04 09:00:00');
        $r = $this->start('short_leave', [], $this->emp([], ['establishment_id' => $estB->id]));
        Carbon::setTestNow('2030-03-20 09:00:00');
        app(EscalationService::class)->run($this->company->id);
        Carbon::setTestNow('2030-04-20 09:00:00');
        app(EscalationService::class)->run($this->company->id);
        $step = $this->pending($r)->first();
        $this->assertNotNull($step->escalated_at);
        $this->assertNotContains($limited->id, $step->assignee_user_ids);
        $this->assertSame($this->company->id, (int) $step->escalated_to_user_id);
    }

    public function test_delegations_cannot_take_over_someone_elses_approvals_and_last_at_most_90_days(): void
    {
        $someone = $this->staff();
        $deputy = $this->staff();
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();
        $url = '/hr-advanced/approvals/delegations';

        // A manager (the company owner) cannot hand someone else's approvals to themself.
        $this->signIn($this->company);
        $this->from('/x')->post($url, ['user_id' => $someone->id, 'delegate_user_id' => $this->company->id, 'starts_on' => $today, 'ends_on' => $tomorrow])->assertSessionHasErrors('delegate_user_id');
        $this->assertSame(0, HrApprovalDelegation::forCompany($this->company->id)->count());

        // 90 days is the maximum (start + 89), 91 is refused.
        $this->from('/x')->post($url, ['user_id' => $someone->id, 'delegate_user_id' => $deputy->id, 'starts_on' => $today, 'ends_on' => now()->addDays(90)->toDateString()])->assertSessionHasErrors('ends_on');
        $this->from('/x')->post($url, ['user_id' => $someone->id, 'delegate_user_id' => $deputy->id, 'starts_on' => $today, 'ends_on' => now()->addDays(89)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(1, HrApprovalDelegation::forCompany($this->company->id)->count());

        // A non-manager: user_id is ignored (the delegator is always them), delegating to themself is refused, the same 90 day cap applies.
        $me = $this->staff();
        $this->signIn($me);
        $this->from('/x')->post($url, ['user_id' => $someone->id, 'delegate_user_id' => $me->id, 'starts_on' => $today, 'ends_on' => $tomorrow])->assertSessionHasErrors('delegate_user_id');
        $this->from('/x')->post($url, ['delegate_user_id' => $deputy->id, 'starts_on' => $today, 'ends_on' => now()->addDays(120)->toDateString()])->assertSessionHasErrors('ends_on');
        $this->post($url, ['user_id' => $someone->id, 'delegate_user_id' => $deputy->id, 'starts_on' => $today, 'ends_on' => $tomorrow])->assertSessionHasNoErrors();
        $this->assertSame($me->id, (int) HrApprovalDelegation::forCompany($this->company->id)->latest('id')->value('user_id'));
    }
}
