<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Timesheet\Models\Timesheet;

/** Timesheet 5.1: month view, own company only, and nobody reads another person's hours or leave. */
class TimesheetTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;
    private const MONDAY = '2031-06-02';
    private const OWN = ['manage-timesheet', 'manage-own-timesheet', 'create-timesheet', 'edit-timesheet', 'delete-timesheet'];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Module_is_active('Timesheet', self::COMPANY)) {
            $this->markTestSkipped('Needs Timesheet active for company 4.');
        }
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions = self::OWN, int $company = self::COMPANY): User
    {
        $user = User::forceCreate(['name' => 'Time staff', 'email' => 'time-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company, 'creator_id' => $company, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function entry(User $user, array $more = []): array
    {
        return $more + ['user_id' => $user->id, 'date' => self::MONDAY, 'hours' => 4, 'minutes' => 0, 'type' => 'manual', 'notes' => 'test'];
    }

    public function test_month_view_opens_and_ignores_bad_month(): void
    {
        foreach (['2031-06-01', 'not-a-month', ''] as $month) {
            $this->get(route('timesheet.index', ['month' => $month]))->assertOk()
                ->assertInertia(fn(AssertableInertia $page) => $page->has('timesheets')->has('workingDays')->has('employeeLeaves')->has('holidays'));
        }
    }

    public function test_whole_hours_allowed_but_not_zero(): void
    {
        $worker = $this->staff();
        $this->post(route('timesheet.store'), $this->entry($worker))->assertSessionHasNoErrors();
        $this->assertTrue(Timesheet::where('user_id', $worker->id)->where('hours', 4)->where('minutes', 0)->exists());
        $this->post(route('timesheet.store'), $this->entry($worker, ['hours' => 0, 'minutes' => 0]))->assertSessionHasErrors('minutes');
    }

    public function test_other_company_users_and_projects_are_refused(): void
    {
        $outsider = $this->staff([], self::OTHER_COMPANY);
        $this->post(route('timesheet.store'), $this->entry($outsider))->assertSessionHasErrors('user_id');

        $project = DB::table('projects')->where('created_by', '!=', self::COMPANY)->value('id');
        if ($project) {
            $this->post(route('timesheet.store'), $this->entry($this->staff(), ['type' => 'project', 'project_id' => $project]))->assertSessionHasErrors('project_id');
        }
        $this->assertSame(0, Timesheet::where('user_id', $outsider->id)->count());
    }

    public function test_attendance_hours_only_for_self_or_managed_people(): void
    {
        $other = $this->staff([], self::OTHER_COMPANY);
        $this->getJson(route('timesheet.attendance-hours', ['user_id' => $other->id, 'date' => self::MONDAY]))->assertForbidden();

        $me = $this->staff();
        $colleague = $this->staff();
        $this->signIn($me);
        $this->getJson(route('timesheet.attendance-hours', ['user_id' => $me->id, 'date' => self::MONDAY]))->assertOk();
        $this->getJson(route('timesheet.attendance-hours', ['user_id' => $colleague->id, 'date' => self::MONDAY]))->assertForbidden();

        $this->signIn($this->staff([]));
        $this->getJson(route('timesheet.attendance-hours', ['user_id' => $colleague->id, 'date' => self::MONDAY]))->assertForbidden();
    }

    public function test_staff_see_and_change_only_their_own(): void
    {
        $me = $this->staff();
        $colleague = $this->staff();
        $theirs = Timesheet::create($this->entry($colleague) + ['creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $mine = Timesheet::create($this->entry($me) + ['creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $leaveType = DB::table('leave_types')->where('created_by', self::COMPANY)->value('id');
        if ($leaveType) {
            DB::table('leave_applications')->insert(['employee_id' => $colleague->id, 'leave_type_id' => $leaveType, 'start_date' => self::MONDAY, 'end_date' => self::MONDAY,
                'total_days' => 1, 'reason' => 'x', 'status' => 'approved', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->signIn($me);
        $this->get(route('timesheet.index', ['month' => '2031-06-01']))->assertOk()->assertInertia(fn(AssertableInertia $page) => $page
            ->has('timesheets.data', 1)->where('timesheets.data.0.id', $mine->id)->where('employeeLeaves', []));

        $this->put(route('timesheet.update', $theirs), $this->entry($colleague, ['hours' => 9]));
        $this->delete(route('timesheet.destroy', $theirs));
        $this->assertSame(4, $theirs->refresh()->hours);

        // Staff cannot write a timesheet for somebody else.
        $this->post(route('timesheet.store'), $this->entry($colleague, ['hours' => 7]))->assertSessionHasNoErrors();
        $this->assertSame(0, Timesheet::where('user_id', $colleague->id)->where('hours', 7)->count());
    }

    public function test_no_entries_on_holidays_or_weekends(): void
    {
        $worker = $this->staff();
        $this->post(route('timesheet.store'), $this->entry($worker, ['date' => '2031-06-01']))->assertSessionHas('error');
        $this->assertSame(0, Timesheet::where('user_id', $worker->id)->count());
    }
}
