<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Services\ReportSchedules;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): scheduled report emails, configuration and preview only.
 * Checks: off by default; recipients only active users of the same company; nothing is ever sent or queued;
 * every recipient is checked again at delivery time (revoked right, disabled user, moved user); the preview builds
 * the report as the recipient; period filters and next due date; company isolation; audit.
 */
class ReportSchedulesTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User|int $user): void
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
    }

    private function switchOn(int $company = self::COMPANY): void
    {
        setSetting(ReportSchedules::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Schedule Staff '.uniqid(), 'email' => 's12-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->syncPermissions(Permission::whereIn('name', $permissions)->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function schedule(array $recipients, array $values = []): ReportSchedule
    {
        $this->post(route('double-entry.report-schedules.store'), $values + ['name' => 'Weekly forecast', 'report' => 'cash-position', 'period' => 'run_date',
            'frequency' => 'weekly', 'run_day' => 1, 'recipient_ids' => $recipients])->assertSessionHasNoErrors();

        return ReportSchedule::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
    }

    private function preview(ReportSchedule $schedule): array
    {
        return app(ReportSchedules::class)->preview($schedule->fresh(), '2027-01-04');
    }

    private function recipient(array $preview, int $id): array
    {
        return collect($preview['recipients'])->firstWhere('user_id', $id);
    }

    public function test_off_by_default_and_nothing_is_sent(): void
    {
        $this->login(self::COMPANY);
        $this->assertFalse(ReportSchedules::enabled(self::COMPANY));
        $this->assertTrue(ReportSchedules::DELIVERY_BUILT);   // built, but only runs behind enabled()
        $this->get(route('double-entry.report-schedules.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('schedulesEnabled', false)->where('forecastEnabled', false));
        $this->post(route('double-entry.report-schedules.store'), ['name' => 'x'])->assertForbidden();

        $this->switchOn();
        $schedule = $this->schedule([self::COMPANY]);
        $this->get(route('double-entry.report-schedules.index', ['preview' => $schedule->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('preview.sent', false)->where('preview.recipients.0.would_receive', true));
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    public function test_recipients_must_be_active_users_of_the_company_and_audit(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $audit = DB::table('audit_logs')->max('id');
        $client = User::where('created_by', self::COMPANY)->where('type', 'client')->value('id');
        foreach ([[self::OTHER], [$client], [999999999]] as $bad) {
            $this->post(route('double-entry.report-schedules.store'), ['name' => 'Bad', 'report' => 'cash-position', 'period' => 'run_date', 'frequency' => 'daily', 'recipient_ids' => $bad])
                ->assertSessionHasErrors('recipient_ids');
        }
        $this->post(route('double-entry.report-schedules.store'), ['name' => 'Bad', 'report' => 'no-such-report', 'period' => 'run_date', 'frequency' => 'daily', 'recipient_ids' => [self::COMPANY]])
            ->assertSessionHasErrors('report');
        $this->post(route('double-entry.report-schedules.store'), ['name' => 'Bad', 'report' => 'cash-position', 'period' => 'run_date', 'frequency' => 'weekly', 'run_day' => 9, 'recipient_ids' => [self::COMPANY]])
            ->assertSessionHasErrors('run_day');
        $schedule = $this->schedule([self::COMPANY]);
        $this->put(route('double-entry.report-schedules.update', $schedule), ['name' => 'Monthly forecast', 'report' => 'cash-position', 'period' => 'previous_month',
            'frequency' => 'monthly', 'run_day' => 5, 'recipient_ids' => [self::COMPANY], 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame(['monthly', 5, 'previous_month'], [$schedule->fresh()->frequency, $schedule->fresh()->run_day, $schedule->fresh()->period]);
        $actions = DB::table('audit_logs')->where('id', '>', $audit)->where('company_id', self::COMPANY)->where('document_type', 'report_schedule')->pluck('action')->all();
        $this->assertSame(['created', 'changed'], $actions);
    }

    public function test_recipients_are_checked_again_at_delivery_time(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $staff = $this->staff(['manage-double-entry-reports']);
        $this->login(self::COMPANY);
        $schedule = $this->schedule([self::COMPANY, $staff->id]);
        $service = app(ReportSchedules::class);
        $this->assertSame([self::COMPANY, $staff->id], $service->deliverable($schedule));
        $this->assertTrue($this->recipient($this->preview($schedule), $staff->id)['would_receive']);

        // The right is revoked after the schedule was saved: not sent to that user any more.
        $staff->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertSame([self::COMPANY], $service->deliverable($schedule->fresh()));
        $entry = $this->recipient($this->preview($schedule), $staff->id);
        $this->assertFalse($entry['would_receive']);
        $this->assertContains('The user no longer has the right to see finance reports.', $entry['reasons']);
        $this->assertArrayNotHasKey('rows', $entry);

        // Right back, then disabled; then moved to another company.
        $staff->syncPermissions(Permission::whereIn('name', ['manage-double-entry-reports'])->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertContains($staff->id, $service->deliverable($schedule->fresh()));
        DB::table('users')->where('id', $staff->id)->update(['is_disable' => 1]);
        $this->assertNotContains($staff->id, $service->deliverable($schedule->fresh()));
        DB::table('users')->where('id', $staff->id)->update(['is_disable' => 0, 'created_by' => self::OTHER]);
        $this->assertContains('The user is not part of this company.', $this->recipient($this->preview($schedule), $staff->id)['reasons']);

        // Schedule or feature off: nobody.
        $schedule->update(['is_active' => false]);
        $this->assertSame([], $service->deliverable($schedule->fresh()));
        $schedule->update(['is_active' => true]);
        setSetting(ReportSchedules::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertSame([], $service->deliverable($schedule->fresh()));
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_preview_builds_the_report_as_the_recipient(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        setSetting('close_checklist_enabled', 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $staff = $this->staff(['manage-double-entry-reports']);
        $this->login(self::COMPANY);
        // Provisional reports can no longer be scheduled (G1); a schedule saved before that still previews as the recipient.
        $this->post(route('double-entry.report-schedules.store'), ['name' => 'Checklist', 'report' => 'close-checklist', 'period' => 'previous_month', 'frequency' => 'monthly', 'run_day' => 4,
            'recipient_ids' => [self::COMPANY]])->assertSessionHasErrors('report');
        $schedule = ReportSchedule::create(['name' => 'Checklist', 'report' => 'close-checklist', 'period' => 'previous_month', 'frequency' => 'monthly', 'run_day' => 4,
            'recipient_ids' => [self::COMPANY, $staff->id], 'is_active' => true, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $preview = $this->preview($schedule);
        $this->assertSame('As of 2026-12-31', $preview['period']);
        $this->assertSame('close-checklist-2027-01-04.xlsx', $this->recipient($preview, self::COMPANY)['file']);
        // The staff member has the report right but not the checklist right: the report built as that user is empty.
        $this->assertSame(0, $this->recipient($preview, $staff->id)['rows']);
        $this->assertSame(['You do not have the right to see the close checklist.'], array_slice($this->recipient($preview, $staff->id)['notes'], 0, 1));
        $this->assertSame(self::COMPANY, auth()->id(), 'the signed-in user is restored after the preview');
    }

    public function test_preview_shows_figures_only_to_an_entitled_viewer(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $scheduler = $this->staff(['manage-report-schedules']);
        $reader = $this->staff(['manage-report-schedules', 'manage-double-entry-reports']);
        $this->login(self::COMPANY);
        $schedule = $this->schedule([self::COMPANY, $reader->id]);

        // Schedule right only, no report right: no figures for anyone, only who would receive it and the subject.
        $this->login($scheduler);
        $preview = $this->preview($schedule);
        foreach ([self::COMPANY, $reader->id] as $id) {
            $entry = $this->recipient($preview, $id);
            $this->assertTrue($entry['would_receive']);
            $this->assertArrayHasKey('subject', $entry);
            $this->assertArrayNotHasKey('rows', $entry);
            $this->assertArrayNotHasKey('summary', $entry);
            $this->assertArrayNotHasKey('notes', $entry);
            $this->assertSame('Figures are shown only for your own copy.', $entry['figures_hidden']);
        }
        $this->get(route('double-entry.report-schedules.index', ['preview' => $schedule->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('preview.recipients.0.summary')->missing('preview.recipients.1.summary'));

        // Report right too: own copy shows figures, the owner's copy does not.
        $this->login($reader);
        $preview = $this->preview($schedule);
        $this->assertArrayHasKey('rows', $this->recipient($preview, $reader->id));
        $this->assertArrayNotHasKey('rows', $this->recipient($preview, self::COMPANY));
        $this->assertSame($reader->id, auth()->id());

        // The company owner sees every recipient's figures.
        $this->login(self::COMPANY);
        $preview = $this->preview($schedule);
        $this->assertArrayHasKey('summary', $this->recipient($preview, self::COMPANY));
        $this->assertArrayHasKey('summary', $this->recipient($preview, $reader->id));
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_period_filters_and_next_due(): void
    {
        $service = app(ReportSchedules::class);
        $make = fn (array $v) => new ReportSchedule($v + ['report' => 'group-report-preview', 'period' => 'previous_month', 'frequency' => 'monthly', 'run_day' => 1, 'recipient_ids' => []]);
        $this->assertSame(['from_date' => '2026-12-01', 'to_date' => '2026-12-31'], $service->filters($make([]), '2027-01-15'));
        $this->assertSame(['from_date' => '2027-01-01', 'to_date' => '2027-01-15'], $service->filters($make(['period' => 'month_to_date']), '2027-01-15'));
        $this->assertSame(['from_date' => '2027-01-04', 'to_date' => '2027-01-10'], $service->filters($make(['period' => 'previous_week']), '2027-01-15'));
        $this->assertSame(['as_of_date' => '2027-01-15'], $service->filters($make(['report' => 'cash-flow-forecast', 'period' => 'run_date']), '2027-01-15'));
        $this->assertSame('2027-02-01', $service->nextDue($make([]), '2027-01-15'));
        $this->assertSame('2027-01-18', $service->nextDue($make(['frequency' => 'weekly', 'run_day' => 1]), '2027-01-15'));
        $this->assertSame('2027-01-15', $service->nextDue($make(['frequency' => 'daily', 'run_day' => null]), '2027-01-15'));
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $schedule = $this->schedule([self::COMPANY]);
        $this->login(self::OTHER);
        $this->switchOn(self::OTHER);
        $this->put(route('double-entry.report-schedules.update', $schedule), ['name' => 'Taken', 'report' => 'cash-flow-forecast', 'period' => 'run_date', 'frequency' => 'daily', 'recipient_ids' => [self::OTHER]])->assertNotFound();
        $this->get(route('double-entry.report-schedules.index', ['preview' => $schedule->id]))->assertNotFound();
        $this->get(route('double-entry.report-schedules.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('schedules', []));

        $staff = $this->staff(['manage-double-entry-reports', 'manage-cash-forecast']);
        $this->login($staff);
        $this->get(route('double-entry.report-schedules.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canSchedules', false)->where('schedules', [])->where('users', []));
        $this->post(route('double-entry.report-schedules.store'), ['name' => 'x'])->assertForbidden();
        $this->get(route('double-entry.report-schedules.index', ['preview' => $schedule->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('preview', null));
    }
}
