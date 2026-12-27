<?php

namespace Tests\Smoke;

use App\Mail\CommonEmailWithAttachment;
use App\Models\User;
use App\Services\AuthSessionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Mail\CustomerStatementMail;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\StatementEmailLog;
use Workdo\Account\Services\StatementEmail;
use Workdo\Account\Services\StatementEmailSender;
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Models\ReportScheduleDelivery;
use Workdo\DoubleEntry\Services\ReportSchedules;
use Workdo\DoubleEntry\Services\ScheduledReportSender;

/**
 * Finance G1 (Shakir #22, #65): failure boundaries of the two finance emails sent without a queue worker.
 * Unknown outcome is never resent; failures retry with a wait and stop after three tries; double requests are
 * refused by a database key; access, switch and lock are read again at send time; missed days are caught up from
 * the send hour in the email time zone; a test email goes only to the person who clicks; no formula in the file.
 */
class FinanceEmailDeliveryTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        config(['provisional.email' => true]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::forget('company_settings_'.self::COMPANY);
        parent::tearDown();
    }

    private function login(User|int $user): User
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    private function on(string $key): void
    {
        setSetting($key, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'G1 Staff '.uniqid(), 'email' => 'g1-'.uniqid().'@example.test', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->syncPermissions(Permission::whereIn('name', $permissions)->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function customer(string $invoiceNumber = 'G1-INV'): Customer
    {
        $user = User::create(['name' => 'G1 Customer', 'email' => 'g1c-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'client', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY]);
        $id = DB::table('customers')->insertGetId(['user_id' => $user->id, 'customer_code' => 'G1-'.uniqid(), 'company_name' => 'G1 Customer',
            'contact_person_name' => 'G1', 'contact_person_email' => 'g1-statement@example.test', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('sales_invoices')->insert(['invoice_number' => $invoiceNumber.'-'.uniqid(), 'invoice_date' => '2031-01-05', 'due_date' => '2031-02-05',
            'customer_id' => $user->id, 'subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 100, 'paid_amount' => 0,
            'balance_amount' => 100, 'status' => 'posted', 'type' => 'product', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now()]);

        return Customer::findOrFail($id);
    }

    private function log(Customer $customer, array $values = []): StatementEmailLog
    {
        return StatementEmailLog::create($values + ['created_by' => self::COMPANY, 'customer_id' => $customer->user_id, 'sent_by' => self::COMPANY,
            'recipient' => 'g1-statement@example.test', 'start_date' => '2031-01-01', 'end_date' => '2031-01-31', 'status' => 'requested']);
    }

    private function schedule(array $recipients, array $values = []): ReportSchedule
    {
        return ReportSchedule::create($values + ['name' => 'G1 daily', 'report' => 'cash-position', 'period' => 'run_date', 'frequency' => 'daily', 'run_day' => null,
            'recipient_ids' => $recipients, 'is_active' => true, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
    }

    public function test_the_email_lock_is_separate_from_the_provisional_lock(): void
    {
        config(['provisional.email' => false, 'provisional.finance' => true]);
        setSetting(StatementEmail::ENABLED, 'on', self::COMPANY);
        setSetting(ReportSchedules::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertFalse(StatementEmail::enabled(self::COMPANY));
        $this->assertFalse(ReportSchedules::enabled(self::COMPANY));
        $this->login(self::COMPANY);
        $this->put(route('account.customers.statement-email-switch'), ['enabled' => true])->assertSessionHas('error');

        config(['provisional.email' => true, 'provisional.finance' => false]);
        $this->assertTrue(StatementEmail::enabled(self::COMPANY));
        $this->assertTrue(ReportSchedules::enabled(self::COMPANY));
    }

    public function test_a_double_request_in_the_same_window_is_refused_by_the_database_key(): void
    {
        $this->on(StatementEmail::ENABLED);
        $customer = $this->customer();
        $this->login(self::COMPANY);
        // Another request for the same customer, period and recipient was saved a moment ago and has already been sent.
        $this->log($customer, ['status' => 'sent', 'request_key' => StatementEmailSender::requestKey(self::COMPANY, (int) $customer->user_id, '2031-01-01', '2031-01-31', 'g1-statement@example.test')]);
        $this->post(route('account.customers.workspace.statement-email', $customer->id), ['start_date' => '2031-01-01', 'end_date' => '2031-01-31'])
            ->assertSessionHas('error', 'This statement was just requested. Wait a few minutes before asking again.');
        $this->assertSame(1, StatementEmailLog::where('customer_id', $customer->user_id)->count());
        Mail::assertNothingSent();
    }

    public function test_a_stuck_send_becomes_unknown_and_is_never_resent(): void
    {
        $this->on(StatementEmail::ENABLED);
        $row = $this->log($this->customer(), ['status' => 'sending', 'attempts' => 1]);
        DB::table('statement_email_logs')->where('id', $row->id)->update(['updated_at' => now()->subMinutes(20)]);
        $schedule = $this->schedule([self::COMPANY]);
        $delivery = ReportScheduleDelivery::create(['schedule_id' => $schedule->id, 'created_by' => self::COMPANY, 'due_date' => '2031-01-06', 'recipient_id' => self::COMPANY, 'status' => 'sending', 'attempts' => 1]);
        DB::table('report_schedule_deliveries')->where('id', $delivery->id)->update(['updated_at' => now()->subMinutes(20)]);

        Artisan::call('finance:send-statement-emails');
        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-07']);
        $this->assertSame('unknown', $row->fresh()->status);
        $this->assertStringContainsString('may or may not have been delivered', $row->fresh()->last_error);
        $this->assertSame('unknown', $delivery->fresh()->status);
        $this->assertNull(app(StatementEmailSender::class)->send($row->id));
        $this->assertNull(app(ScheduledReportSender::class)->send($delivery->id));
        Mail::assertNothingSent();
    }

    public function test_a_transport_failure_retries_after_the_wait_then_fails_with_a_clean_error(): void
    {
        $this->on(StatementEmail::ENABLED);
        $row = $this->log($this->customer());
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection to smtp.example.com:587 refused for user=admin@example.com password=secret'));
        $sender = app(StatementEmailSender::class);

        $this->assertSame('retrying', $sender->send($row->id));
        $error = $row->fresh()->last_error;
        $this->assertStringNotContainsString('example.com', $error);
        $this->assertStringNotContainsString('secret', $error);
        $this->assertSame([], $sender->dueRetries(self::COMPANY), 'waits before the next try');
        DB::table('statement_email_logs')->where('id', $row->id)->update(['updated_at' => now()->subMinutes(6)]);
        $this->assertSame([$row->id], $sender->dueRetries(self::COMPANY));
        $this->assertSame('retrying', $sender->send($row->id));
        $this->assertSame('failed', $sender->send($row->id));
        $this->assertSame(3, (int) $row->fresh()->attempts);
        $this->assertNull($sender->send($row->id), 'no fourth try');
    }

    public function test_the_requester_losing_access_or_the_lock_closing_after_the_request_skips_the_send(): void
    {
        $this->on(StatementEmail::ENABLED);
        $customer = $this->customer();
        $clerk = $this->staff(['manage-customers', 'manage-any-customers', 'view-customer-detail-report']);
        $row = $this->log($customer, ['sent_by' => $clerk->id]);
        $clerk->syncPermissions(Permission::whereIn('name', ['manage-customers', 'manage-any-customers'])->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertSame('skipped', app(StatementEmailSender::class)->send($row->id));
        $this->assertStringContainsString('no longer has access', $row->fresh()->last_error);

        $second = $this->log($customer, ['start_date' => '2031-02-01', 'end_date' => '2031-02-28']);
        config(['provisional.email' => false]);
        $this->assertSame('skipped', app(StatementEmailSender::class)->send($second->id));
        Mail::assertNothingSent();
    }

    public function test_a_formula_like_document_number_stays_text_in_the_statement_file(): void
    {
        $this->on(StatementEmail::ENABLED);
        $row = $this->log($this->customer('=HYPERLINK("http://example.invalid","x")'));
        $this->assertSame('sent', app(StatementEmailSender::class)->send($row->id));
        Mail::assertSent(CustomerStatementMail::class, function ($mail) {
            $mail->build();
            $path = tempnam(sys_get_temp_dir(), 'g1x');
            file_put_contents($path, $mail->rawAttachments[0]['data']);
            $found = false;
            foreach (\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->getRowIterator() as $line) {
                foreach ($line->getCellIterator() as $cell) {
                    if (is_string($cell->getValue()) && str_contains($cell->getValue(), 'HYPERLINK')) {
                        $found = true;
                        $this->assertNotSame('f', $cell->getDataType());
                    }
                }
            }
            @unlink($path);

            return $found;
        });
    }

    public function test_missed_days_are_caught_up_from_the_send_hour_in_the_email_time_zone(): void
    {
        $this->on(ReportSchedules::ENABLED);
        $reader = $this->staff(['manage-double-entry-reports']);
        Carbon::setTestNow(Carbon::parse('2031-01-01 08:00', 'Asia/Qatar'));
        $schedule = $this->schedule([$reader->id]);

        Carbon::setTestNow(Carbon::parse('2031-01-04 05:30', 'Asia/Qatar'));   // before 06:00 Qatar time: today not yet due
        Artisan::call('finance:send-report-schedules');
        $dates = ReportScheduleDelivery::where('schedule_id', $schedule->id)->orderBy('due_date')->pluck('due_date')->map->toDateString()->all();
        $this->assertSame(['2031-01-01', '2031-01-02', '2031-01-03'], $dates, 'missed days since the schedule was created, not before');

        Carbon::setTestNow(Carbon::parse('2031-01-04 06:05', 'Asia/Qatar'));
        Artisan::call('finance:send-report-schedules');
        Artisan::call('finance:send-report-schedules');
        $this->assertSame(4, ReportScheduleDelivery::where('schedule_id', $schedule->id)->count(), 'each date once');
        $this->assertSame(4, ReportScheduleDelivery::where('schedule_id', $schedule->id)->where('status', 'sent')->count());
        Mail::assertSentCount(4);
    }

    public function test_a_test_email_goes_only_to_the_person_who_clicks_and_other_companies_are_refused(): void
    {
        $this->on(ReportSchedules::ENABLED);
        $other = $this->staff(['manage-double-entry-reports']);
        $schedule = $this->schedule([$other->id]);
        $me = $this->login(self::COMPANY);
        $this->post(route('double-entry.report-schedules.test', $schedule->id))->assertSessionHas('success');
        Mail::assertSent(CommonEmailWithAttachment::class, fn ($mail) => $mail->hasTo($me->email) && !$mail->hasTo($other->email));
        Mail::assertSentCount(1);
        $this->assertDatabaseHas('audit_logs', ['company_id' => self::COMPANY, 'document_type' => 'report_schedule', 'action' => 'test_sent']);
        $this->assertSame(0, ReportScheduleDelivery::where('schedule_id', $schedule->id)->count(), 'a test send is not a delivery');

        $foreign = ReportSchedule::create(['name' => 'Other company', 'report' => 'cash-position', 'period' => 'run_date', 'frequency' => 'daily',
            'recipient_ids' => [4], 'is_active' => true, 'creator_id' => 4, 'created_by' => 4]);
        $this->post(route('double-entry.report-schedules.test', $foreign->id))->assertNotFound();

        $provisional = $this->schedule([self::COMPANY], ['report' => 'cash-flow-forecast']);
        $this->post(route('double-entry.report-schedules.test', $provisional->id))->assertSessionHas('error');
        Mail::assertSentCount(1);
    }

    public function test_provisional_and_group_reports_cannot_be_scheduled_or_sent(): void
    {
        $this->on(ReportSchedules::ENABLED);
        $this->login(self::COMPANY);
        foreach (['cash-flow-forecast', 'translated-trial-balance', 'payroll-cost-by-department', 'user-access'] as $report) {
            $this->assertFalse(ReportSchedules::schedulable($report), $report);
            $this->post(route('double-entry.report-schedules.store'), ['name' => 'X', 'report' => $report, 'period' => 'run_date', 'frequency' => 'daily', 'recipient_ids' => [self::COMPANY]])
                ->assertSessionHasErrors('report');
        }
        $saved = $this->schedule([self::COMPANY], ['report' => 'group-report-preview']);   // saved before the rule
        Artisan::call('finance:send-report-schedules', ['--date' => '2031-01-06']);
        $delivery = ReportScheduleDelivery::where('schedule_id', $saved->id)->sole();
        $this->assertSame('skipped', $delivery->status);
        $this->assertStringContainsString('cannot be emailed on a schedule', $delivery->reason);
        Mail::assertNothingSent();
    }
}
