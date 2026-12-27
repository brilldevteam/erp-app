<?php

namespace Tests\Smoke;

use App\Mail\CommonEmailWithAttachment;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Jobs\SendScheduledReport;
use Workdo\DoubleEntry\Services\ScheduledReportSender;
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Models\ReportScheduleDelivery;
use Workdo\DoubleEntry\Services\FinanceReportExcel;
use Workdo\DoubleEntry\Services\ReportSchedules;

/**
 * Finance phase 2, item 65 (G1): scheduled report delivery without a queue worker. Off unless the switch is on and the
 * finance email server lock is open. The command sends each delivery directly; nothing is pushed to a queue.
 */
class ReportScheduleDeliveryTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        parent::tearDown();
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'P2 Delivery '.uniqid(), 'email' => 'p2d-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->syncPermissions(Permission::whereIn('name', $permissions)->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function schedule(array $recipients): ReportSchedule
    {
        // 2031-01-06 is a Monday: a weekly schedule on day 1 is due then.
        return ReportSchedule::create(['name' => 'P2 weekly', 'report' => 'cash-position', 'period' => 'run_date', 'frequency' => 'weekly', 'run_day' => 1,
            'recipient_ids' => $recipients, 'is_active' => true, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
    }

    private function switchOn(): void
    {
        setSetting(ReportSchedules::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    public function test_locked_server_or_switch_off_sends_nothing(): void
    {
        Queue::fake();
        Mail::fake();
        $reader = $this->staff(['manage-double-entry-reports']);
        $schedule = $this->schedule([$reader->id]);

        config(['provisional.email' => false, 'provisional.finance' => true]);
        $this->switchOn();                                     // setting on, but the email lock is closed
        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-06']);
        config(['provisional.email' => true]);
        setSetting(ReportSchedules::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-06']);

        $this->assertSame(0, ReportScheduleDelivery::where('schedule_id', $schedule->id)->count());
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_the_email_lock_alone_opens_report_emails(): void
    {
        Mail::fake();
        config(['provisional.email' => true, 'provisional.finance' => false]);   // other provisional features stay locked
        $this->switchOn();
        $reader = $this->staff(['manage-double-entry-reports']);
        $schedule = $this->schedule([$reader->id]);
        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-06']);
        $this->assertSame('sent', ReportScheduleDelivery::where('schedule_id', $schedule->id)->sole()->status);
    }

    public function test_due_report_is_sent_once_directly_as_the_recipient(): void
    {
        config(['provisional.email' => true]);
        Queue::fake();
        Mail::fake();
        $this->switchOn();
        $reader = $this->staff(['manage-double-entry-reports']);
        $noRight = $this->staff([]);
        $schedule = $this->schedule([$reader->id, $noRight->id]);

        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-07']);   // Tuesday: not due
        $this->assertSame(0, ReportScheduleDelivery::where('schedule_id', $schedule->id)->count());

        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-06']);
        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-06']);   // second run the same day: nothing new
        $rows = ReportScheduleDelivery::where('schedule_id', $schedule->id)->get()->keyBy('recipient_id');
        $this->assertCount(2, $rows);
        $this->assertSame('sent', $rows[$reader->id]->status);
        $this->assertSame('skipped', $rows[$noRight->id]->status);
        $this->assertStringContainsString('right to see finance reports', $rows[$noRight->id]->reason);
        Queue::assertNothingPushed();
        Mail::assertSent(CommonEmailWithAttachment::class, fn ($mail) => $mail->hasTo($reader->email)
            && str_contains($mail->template->subject, 'Cash Position')
            && $mail->build() && str_ends_with($mail->rawAttachments[0]['name'], 'cash-position-2031-01-06.xlsx')
            && str_starts_with($mail->rawAttachments[0]['data'], 'PK'));
        Mail::assertSentCount(1);

        // The old job, run by a worker for the same row, sends nothing more.
        (new SendScheduledReport($rows[$reader->id]->id))->handle(app(ScheduledReportSender::class));
        Mail::assertSentCount(1);
    }

    public function test_revoke_after_scheduling_skips_the_email(): void
    {
        config(['provisional.email' => true]);
        Mail::fake();
        $this->switchOn();
        $reader = $this->staff(['manage-double-entry-reports']);
        $schedule = $this->schedule([$reader->id]);
        DB::table('report_schedule_deliveries')->insert(['schedule_id' => $schedule->id, 'created_by' => self::COMPANY, 'due_date' => '2031-01-06', 'recipient_id' => $reader->id,
            'status' => 'pending', 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $delivery = ReportScheduleDelivery::where('schedule_id', $schedule->id)->sole();

        $reader->syncPermissions([]);                          // right taken away before the send
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(ScheduledReportSender::class)->send($delivery->id);

        Mail::assertNothingSent();
        $this->assertSame('skipped', $delivery->fresh()->status);
    }

    public function test_commands_run_every_five_minutes(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
        foreach (['finance:send-report-schedules', 'finance:send-statement-emails'] as $command) {
            $found = $events->filter(fn ($event) => str_contains((string) $event->command, $command));
            $this->assertCount(1, $found, $command);
            $this->assertSame('*/5 * * * *', $found->first()->expression);
        }
    }
}
