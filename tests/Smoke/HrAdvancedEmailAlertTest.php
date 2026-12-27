<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\HrAdvanced\Mail\HrAlertMail;
use Workdo\HrAdvanced\Models\HrApprovalNotification;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrDocumentAlert;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Models\HrWorkAlert;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\DocumentAlertService;
use Workdo\HrAdvanced\Services\Notifications\EmailDelivery;
use Workdo\HrAdvanced\Services\Notifications\NotificationSettings;
use Workdo\HrAdvanced\Services\Reports\WorkAlertService;

require_once __DIR__ . '/HrAdvancedReportSupport.php';

/** HR Advanced: alert e-mails (off by default, per kind switches, never breaks the alert, no sensitive values, per company) and the settings page. Scratch database only. */
class HrAdvancedEmailAlertTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedReportSupport;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_work_alerts') || !Permission::where('name', 'manage-hra-money-settings')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations first (scratch database).');
        }
        $this->bootLoanTest();
        $this->seedReportData();
        Mail::fake();
        EmailDelivery::$configurator = fn () => true; // the platform mailer is not configured on a scratch database
    }

    protected function tearDown(): void
    {
        EmailDelivery::$configurator = null;
        parent::tearDown();
    }

    private function on(?\App\Models\User $company = null, array $off = []): void
    {
        $settings = [NotificationSettings::MASTER => true];
        foreach ($off as $key) {
            $settings[$key] = false;
        }
        NotificationSettings::save(($company ?? $this->company)->id, $settings);
    }

    private function sentCount(): int
    {
        return Mail::sent(HrAlertMail::class)->count();
    }

    public function test_email_is_off_by_default_and_sends_nothing(): void
    {
        $this->assertFalse(NotificationSettings::emailEnabled($this->company->id));
        app(DocumentAlertService::class)->run($this->company->id);
        app(WorkAlertService::class)->run($this->company->id);
        $this->assertGreaterThan(0, HrDocumentAlert::where('created_by', $this->company->id)->count());
        $this->assertGreaterThan(0, HrWorkAlert::forCompany($this->company->id)->count());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_enabled_sends_one_mail_per_new_document_alert_row_and_none_on_a_repeat_run(): void
    {
        $this->on();
        app(DocumentAlertService::class)->run($this->company->id);
        $rows = HrDocumentAlert::where('created_by', $this->company->id)->count();
        $this->assertGreaterThan(0, $rows);
        $this->assertSame($rows, $this->sentCount());
        $first = Mail::sent(HrAlertMail::class)->first();
        $this->assertStringContainsString('/', $first->mailSubject);
        $this->assertSame(route('hra.alerts.index'), $first->content['link']);

        app(DocumentAlertService::class)->run($this->company->id);
        $this->assertSame($rows, $this->sentCount());
    }

    public function test_work_alerts_are_mailed_per_new_row_for_clearance_and_contract_but_not_loan_arrears(): void
    {
        $this->on();
        app(WorkAlertService::class)->run($this->company->id);
        $mailed = HrWorkAlert::forCompany($this->company->id)->whereIn('kind', ['clearance_overdue', 'contract_ending', 'contract_end'])->count();
        $this->assertGreaterThan(0, HrWorkAlert::forCompany($this->company->id)->where('kind', 'clearance_overdue')->count());
        $this->assertSame($mailed, $this->sentCount());
        app(WorkAlertService::class)->run($this->company->id);
        $this->assertSame($mailed, $this->sentCount());
    }

    public function test_leave_alerts_are_mailed(): void
    {
        $this->on();
        app(\Workdo\HrAdvanced\Services\Leave\OnLeaveSync::class)->run($this->company->id);
        $rows = DB::table('hra_leave_alerts')->where('created_by', $this->company->id)->whereIn('alert_type', ['due_back', 'overdue', 'expiry_overlap'])->count();
        $this->assertGreaterThan(0, $rows);
        $this->assertSame($rows, $this->sentCount());
    }

    public function test_approval_waiting_and_escalation_notifications_are_mailed(): void
    {
        $this->on();
        $this->pendingApproval($this->e1);
        $waiting = HrApprovalNotification::forCompany($this->company->id)->whereIn('type', ['assigned', 'reminder'])->count();
        $this->assertGreaterThan(0, $waiting);
        $this->assertSame($waiting, $this->sentCount());

        $request = HrApprovalRequest::forCompany($this->company->id)->firstOrFail();
        $before = $this->sentCount();
        app(ApprovalEngine::class)->notify($request, null, [$this->company->id], 'escalated');
        $this->assertSame($before + 1, $this->sentCount());
        $mail = Mail::sent(HrAlertMail::class)->last();
        $this->assertTrue($mail->hasTo($this->company->email));
        $this->assertStringContainsString('escalated', $mail->mailSubject);

        // returned / approved / rejected stay in-app only
        app(ApprovalEngine::class)->notify($request, null, [$this->company->id], 'approved');
        $this->assertSame($before + 1, $this->sentCount());
    }

    public function test_a_kind_switched_off_sends_none_of_that_kind(): void
    {
        $this->on(null, ['email_document_expiry', 'email_approval_waiting']);
        app(DocumentAlertService::class)->run($this->company->id);
        $this->pendingApproval($this->e1);
        $this->assertSame(0, $this->sentCount());
        $this->assertGreaterThan(0, HrDocumentAlert::where('created_by', $this->company->id)->count()); // the in-app rows are still created
        $this->assertGreaterThan(0, HrApprovalNotification::forCompany($this->company->id)->count());

        app(WorkAlertService::class)->run($this->company->id); // clearance kind is still on
        $this->assertGreaterThan(0, $this->sentCount());
    }

    public function test_a_failing_mailer_never_breaks_the_alert_or_the_approval(): void
    {
        $this->on();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        app(DocumentAlertService::class)->run($this->company->id);
        app(WorkAlertService::class)->run($this->company->id);
        $this->pendingApproval($this->e1);
        $this->assertGreaterThan(0, HrDocumentAlert::where('created_by', $this->company->id)->count());
        $this->assertGreaterThan(0, HrWorkAlert::forCompany($this->company->id)->count());
        $this->assertGreaterThan(0, HrApprovalNotification::forCompany($this->company->id)->count());
        $this->assertSame(1, HrApprovalRequest::forCompany($this->company->id)->where('status', 'pending')->count());
        $this->assertFalse(EmailDelivery::notify($this->company->id, 'document_expiry', $this->company->id, []));
    }

    public function test_a_mailer_that_is_not_set_up_skips_silently(): void
    {
        $this->on();
        EmailDelivery::$configurator = fn () => false;
        app(DocumentAlertService::class)->run($this->company->id);
        $this->assertGreaterThan(0, HrDocumentAlert::where('created_by', $this->company->id)->count());
        Mail::assertNothingSent();
    }

    public function test_mails_carry_no_sensitive_values(): void
    {
        $this->on();
        app(DocumentAlertService::class)->run($this->company->id);
        app(WorkAlertService::class)->run($this->company->id);
        app(\Workdo\HrAdvanced\Services\Leave\OnLeaveSync::class)->run($this->company->id);
        $this->pendingApproval($this->e1);
        $this->assertGreaterThan(3, $this->sentCount());
        foreach (Mail::sent(HrAlertMail::class) as $mail) {
            $body = $mail->render();
            foreach (['QID-', 'PASSPORT-', '28000000001', '5000', '5,000', '4000', '3000', '900', '600'] as $secret) {
                // whole-token match: random employee numbers such as E660068 must not trip the short amounts
                $this->assertSame(0, preg_match('/(?<![0-9A-Za-z])' . preg_quote($secret, '/') . '(?![0-9A-Za-z])/', $body), $secret . ' must not be in an alert e-mail');
            }
            $this->assertStringContainsString('dir="rtl"', $body);
        }
    }

    public function test_the_settings_of_one_company_do_not_affect_another(): void
    {
        $this->on($this->other); // only the other company switched e-mail on
        $this->assertFalse(NotificationSettings::emailEnabled($this->company->id));
        app(DocumentAlertService::class)->run($this->company->id);
        app(WorkAlertService::class)->run($this->company->id);
        $this->assertSame(0, $this->sentCount());

        $this->on();
        NotificationSettings::save($this->other->id, [NotificationSettings::MASTER => false]);
        $this->assertTrue(NotificationSettings::emailEnabled($this->company->id));
        $this->assertFalse(NotificationSettings::emailEnabled($this->other->id));
        $this->assertSame('1', (string) HrSetting::get($this->company->id, 'email_enabled'));
    }

    public function test_the_settings_page_saves_audits_and_needs_the_permission(): void
    {
        $props = $this->props('/hr-advanced/notification-settings');
        $this->assertFalse($props['settings']['email_enabled']);
        $this->assertTrue($props['settings']['email_contract_ending']);
        $this->assertCount(8, $props['kinds']);

        $this->put(route('hra.notification-settings.update'), ['email_enabled' => 1, 'email_contract_ending' => 0])->assertSessionHasNoErrors();
        $this->assertTrue(NotificationSettings::emailEnabled($this->company->id));
        $this->assertFalse(NotificationSettings::kindEnabled($this->company->id, 'contract_ending'));
        $this->assertTrue(NotificationSettings::kindEnabled($this->company->id, 'document_expiry'));
        $this->assertGreaterThan(0, DB::table('hra_audit_logs')->where('created_by', $this->company->id)->where('auditable_type', 'hra_notification_settings')->count());
        $this->put(route('hra.notification-settings.update'), ['email_enabled' => 'maybe'])->assertSessionHasErrors('email_enabled');

        $staff = $this->staff($this->company, ['view-hra-loans']);
        $this->signIn($staff);
        $this->put(route('hra.notification-settings.update'), ['email_enabled' => 0])->assertSessionHas('error');
        $this->post(route('hra.notification-settings.test'))->assertSessionHas('error');
        $this->assertTrue(NotificationSettings::emailEnabled($this->company->id));
        $this->assertSame(0, $this->sentCount());
    }

    public function test_the_test_email_goes_only_to_the_signed_in_user(): void
    {
        $this->post(route('hra.notification-settings.test'))->assertSessionHas('success');
        $this->assertSame(1, $this->sentCount());
        $mail = Mail::sent(HrAlertMail::class)->first();
        $this->assertTrue($mail->hasTo($this->company->email));
        $this->assertCount(1, $mail->to);

        EmailDelivery::$configurator = fn () => false;
        $this->post(route('hra.notification-settings.test'))->assertSessionHas('error');
        $this->assertSame(1, $this->sentCount());
    }
}
