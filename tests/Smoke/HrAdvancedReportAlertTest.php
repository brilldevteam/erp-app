<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrWorkAlert;
use Workdo\HrAdvanced\Services\Reports\WorkAlertService;

require_once __DIR__ . '/HrAdvancedReportSupport.php';

/** HR Advanced Release 4: hra:work-alerts (clearance overdue, contract end, loan arrears): recipients, scope, idempotence and the alerts page. Scratch database only. */
class HrAdvancedReportAlertTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedReportSupport;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_work_alerts') || !Permission::where('name', 'view-hra-reports')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations 2026_12_28_* first (scratch database).');
        }
        $this->bootLoanTest();
        $this->seedReportData();
    }

    private function alerts(string $kind)
    {
        return HrWorkAlert::forCompany($this->company->id)->where('kind', $kind)->get();
    }

    public function test_an_overdue_clearance_task_alerts_hr_users_of_that_establishment_once(): void
    {
        $hrB = $this->restrictedTo($this->estB, ['manage-hra-exit']);
        $hrA = $this->restrictedTo($this->estA, ['manage-hra-exit']);
        $noPermission = $this->staff($this->company, ['view-hra-exit']);
        // A second overdue task in estA and one that is not overdue.
        $caseA = $this->exitCase($this->e2, 'clearance');
        \Workdo\HrAdvanced\Models\HrExitTask::createForCompany($this->company->id, ['exit_case_id' => $caseA->id, 'kind' => 'manual', 'task_key' => 'a1', 'title' => 'Keys', 'due_date' => now()->subDays(3)->toDateString(), 'status' => 'open']);
        \Workdo\HrAdvanced\Models\HrExitTask::createForCompany($this->company->id, ['exit_case_id' => $caseA->id, 'kind' => 'manual', 'task_key' => 'a2', 'title' => 'Future', 'due_date' => now()->addDays(3)->toDateString(), 'status' => 'open']);
        \Workdo\HrAdvanced\Models\HrExitTask::createForCompany($this->company->id, ['exit_case_id' => $caseA->id, 'kind' => 'manual', 'task_key' => 'a3', 'title' => 'Done', 'due_date' => now()->subDays(3)->toDateString(), 'status' => 'done']);

        $this->artisan('hra:work-alerts', ['--company' => $this->company->id])->assertSuccessful();

        $rows = $this->alerts('clearance_overdue');
        $byTask = $rows->groupBy('source_id');
        $this->assertCount(2, $byTask, 'two overdue open tasks, nothing for the future or finished one');
        $this->assertEqualsCanonicalizing([$this->company->id, $hrB->id], $byTask[$this->overdueTask->id]->pluck('recipient_user_id')->all(), 'estB task: owner and the estB HR user');
        $estA = $byTask->filter(fn ($g, $id) => (int) $id !== $this->overdueTask->id)->first();
        $this->assertEqualsCanonicalizing([$this->company->id, $hrA->id], $estA->pluck('recipient_user_id')->all());
        $this->assertNotContains($noPermission->id, $rows->pluck('recipient_user_id')->all());
        $row = $byTask[$this->overdueTask->id]->first();
        $this->assertSame('hr', $row->recipient_type);
        $this->assertSame('overdue', $row->threshold_key);
        $this->assertSame($this->e4->id, (int) $row->employee_id);
        $this->assertSame($this->caseB->id, $row->payload['exit_case_id']);
        $this->assertSame('IT clearance', $row->payload['task_title']);

        // Second run sends nothing.
        $before = HrWorkAlert::count();
        $this->artisan('hra:work-alerts', ['--company' => $this->company->id])->assertSuccessful();
        $this->assertSame($before, HrWorkAlert::count());
        $second = app(WorkAlertService::class)->run($this->company->id);
        $this->assertSame(0, $second['sent']);
        $this->assertGreaterThan(0, $second['skipped']);
    }

    public function test_a_contract_ending_within_thirty_days_alerts_hr_and_the_superior(): void
    {
        $superior = $this->emp($this->company, [], ['establishment_id' => $this->estA->id]);
        \Workdo\HrAdvanced\Models\HrEmployeeProfile::where('employee_id', $this->e1->id)->update(['superior_employee_id' => $superior->id]);
        $doc = $this->document($this->e1, 'contract', now()->addDays(30)->toDateString());
        $soon = $this->document($this->e2, 'contract', now()->addDays(29)->toDateString());
        $this->document($this->e3, 'contract', now()->addDays(31)->toDateString());
        $cancelled = $this->document($this->e5, 'contract', now()->addDays(30)->toDateString());
        $hrA = $this->restrictedTo($this->estA, ['manage-hr-advanced']);
        $hrB = $this->restrictedTo($this->estB, ['manage-hr-advanced']);

        app(WorkAlertService::class)->run($this->company->id);

        $all = $this->alerts('contract_end');
        // within 30 days counts (a missed scheduler day is caught later); 31 days away and cancelled staff do not
        $this->assertTrue($all->pluck('source_id')->map(fn ($i) => (int) $i)->unique()->diff([$doc->id, $soon->id])->isEmpty(), 'only contracts inside the window of active employees');
        $this->assertContains($soon->id, $all->pluck('source_id')->map(fn ($i) => (int) $i)->all());
        $rows = $all->filter(fn ($r) => (int) $r->source_id === $doc->id)->values();
        $this->assertNotContains($cancelled->id, $all->pluck('source_id')->all());
        $this->assertEqualsCanonicalizing([$this->company->id, $hrA->id, $superior->user_id], $rows->pluck('recipient_user_id')->map(fn ($i) => (int) $i)->all());
        $this->assertNotContains($hrB->id, $rows->pluck('recipient_user_id')->all());
        $this->assertSame('superior', $rows->firstWhere('recipient_user_id', $superior->user_id)->recipient_type);
        $this->assertSame('d30', $rows->first()->threshold_key);
        $this->assertSame(now()->addDays(30)->toDateString(), $rows->first()->payload['expiry_date']);
        $this->assertSame(3, $rows->count());

        $this->assertSame(0, app(WorkAlertService::class)->run($this->company->id)['sent']);
    }

    public function test_a_probation_ending_within_the_alert_days_alerts_hr_and_the_superior_once_per_end_date(): void
    {
        $superior = $this->emp($this->company, [], ['establishment_id' => $this->estA->id]);
        $profile = fn ($e) => \Workdo\HrAdvanced\Models\HrEmployeeProfile::where('employee_id', $e->id);
        $profile($this->e1)->update(['superior_employee_id' => $superior->id, 'probation_end_date' => now()->addDays(30)->toDateString()]);
        $profile($this->e2)->update(['probation_end_date' => now()->addDays(31)->toDateString()]);
        $profile($this->e3)->update(['probation_end_date' => now()->subDay()->toDateString()]);
        $profile($this->e5)->update(['probation_end_date' => now()->addDays(10)->toDateString()]); // cancelled staff
        $hrA = $this->restrictedTo($this->estA, ['manage-hr-advanced']);
        $hrB = $this->restrictedTo($this->estB, ['manage-hr-advanced']);

        // no probation_months set: only the employees with their own date count (e4 joined years ago and has none)
        app(WorkAlertService::class)->run($this->company->id);
        $rows = $this->alerts('probation_end');
        $this->assertEqualsCanonicalizing([$this->e1->id], $rows->pluck('employee_id')->map(fn ($i) => (int) $i)->unique()->all());
        $this->assertEqualsCanonicalizing([$this->company->id, $hrA->id, $superior->user_id], $rows->pluck('recipient_user_id')->map(fn ($i) => (int) $i)->all());
        $this->assertNotContains($hrB->id, $rows->pluck('recipient_user_id')->all());
        $this->assertSame('employee', $rows->first()->source_type);
        $this->assertSame('p' . now()->addDays(30)->format('Ymd'), $rows->first()->threshold_key);
        $this->assertSame(now()->addDays(30)->toDateString(), $rows->first()->payload['probation_end_date']);
        $this->assertSame(0, app(WorkAlertService::class)->run($this->company->id)['sent'], 'a second run alerts nothing');

        // a changed end date is a new alert; the alert window is a company setting
        $profile($this->e1)->update(['probation_end_date' => now()->addDays(20)->toDateString()]);
        $this->assertSame(3, app(WorkAlertService::class)->run($this->company->id)['sent']);
        \Workdo\HrAdvanced\Services\Money\MoneySettings::save($this->company->id, ['probation_alert_days' => 45]);
        $this->assertGreaterThan(0, app(WorkAlertService::class)->run($this->company->id)['sent'], 'e2 (31 days) is inside a 45 day window');
        $this->assertContains($this->e2->id, $this->alerts('probation_end')->pluck('employee_id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_probation_end_is_worked_out_from_the_joining_date_when_the_company_sets_the_months(): void
    {
        \Workdo\HrAdvanced\Services\Money\MoneySettings::save($this->company->id, ['probation_months' => 6]);
        DB::table('employees')->where('id', $this->e1->id)->update(['date_of_joining' => now()->subMonths(6)->addDays(15)->toDateString()]);
        DB::table('employees')->where('id', $this->e3->id)->update(['date_of_joining' => now()->subMonths(6)->subDays(5)->toDateString()]); // already over
        // an own date wins over the joining date: e2 joined long ago but has a date in the window
        \Workdo\HrAdvanced\Models\HrEmployeeProfile::where('employee_id', $this->e2->id)->update(['probation_end_date' => now()->addDays(5)->toDateString()]);

        $dry = app(WorkAlertService::class)->run($this->company->id, true);
        $this->assertSame(0, $this->alerts('probation_end')->count(), 'a dry run writes nothing');
        $this->assertGreaterThan(0, $dry['sent']);
        app(WorkAlertService::class)->run($this->company->id);

        $this->assertEqualsCanonicalizing([$this->e1->id, $this->e2->id], $this->alerts('probation_end')->pluck('employee_id')->map(fn ($i) => (int) $i)->unique()->all());
        $e1 = $this->alerts('probation_end')->firstWhere('employee_id', $this->e1->id);
        $this->assertSame(now()->subMonths(6)->addDays(15)->addMonths(6)->toDateString(), $e1->payload['probation_end_date']);
    }

    public function test_loan_instalments_two_months_in_arrears_alert_hr_once_each(): void
    {
        $loan = $this->makeLoan($this->e1, 900, 300, Carbon::now()->startOfMonth()->subMonths(3));
        // Payroll never collected them: they are still scheduled.
        DB::table('hra_loan_instalments')->where('loan_id', $loan->id)->update(['status' => 'scheduled', 'payroll_item_id' => null]);
        $hr = $this->staff($this->company, ['manage-hra-loans']);
        $noLoans = $this->staff($this->company, ['manage-hra-exit']);

        $result = app(WorkAlertService::class)->run($this->company->id, true);
        $this->assertCount(4, array_filter($result['items'], fn ($i) => $i['kind'] === 'loan_arrears'), 'dry run: 2 instalments x (owner + hr), nothing saved');
        $this->assertSame(0, $this->alerts('loan_arrears')->count());

        app(WorkAlertService::class)->run($this->company->id);
        $rows = $this->alerts('loan_arrears');
        $this->assertCount(4, $rows);
        $this->assertCount(2, $rows->pluck('source_id')->unique(), 'instalments 1 and 2 are 3 and 2 months late; instalment 3 is only 1 month late');
        $this->assertEqualsCanonicalizing([$this->company->id, $hr->id], $rows->pluck('recipient_user_id')->unique()->values()->all());
        $this->assertNotContains($noLoans->id, $rows->pluck('recipient_user_id')->all());
        $this->assertSame('m2', $rows->first()->threshold_key);
        $this->assertSame($loan->id, $rows->first()->payload['loan_id']);

        // Instalment 3 becomes two months late next month; before that and on a second run nothing is added.
        $this->assertSame(0, app(WorkAlertService::class)->run($this->company->id)['sent']);

        // Closed or cancelled loans and paid instalments do not alert.
        DB::table('hra_loan_instalments')->where('loan_id', $loan->id)->update(['status' => 'paid']);
        $other = $this->makeLoan($this->e3, 300, 100, Carbon::now()->startOfMonth()->subMonths(4));
        DB::table('hra_loan_instalments')->where('loan_id', $other->id)->update(['status' => 'scheduled', 'payroll_item_id' => null]);
        DB::table('hra_loans')->where('id', $other->id)->update(['status' => 'cancelled']);
        $this->assertSame(0, app(WorkAlertService::class)->run($this->company->id)['sent']);
    }

    public function test_another_company_is_not_alerted_and_the_command_checks_its_option(): void
    {
        $foreign = $this->emp($this->other);
        $this->document($foreign, 'contract', now()->addDays(30)->toDateString());
        app(WorkAlertService::class)->run($this->company->id);
        $this->assertSame(0, HrWorkAlert::forCompany($this->other->id)->count());
        $this->assertSame(0, HrWorkAlert::forCompany($this->company->id)->where('employee_id', $foreign->id)->count());

        $this->artisan('hra:work-alerts', ['--company' => 'abc'])->assertFailed();
        $this->artisan('hra:work-alerts', ['--dry-run' => true])->assertSuccessful();
        $this->assertTrue(collect(Artisan::all())->has('hra:work-alerts'));
    }

    public function test_the_alerts_page_lists_my_work_alerts_and_read_marks_them(): void
    {
        $hrB = $this->restrictedTo($this->estB, ['manage-hra-exit', 'view-hra-exit']);
        app(WorkAlertService::class)->run($this->company->id);

        $this->signIn($hrB);
        $p = $this->props(route('hra.alerts.index'));
        $this->assertCount(1, $p['work_alerts']);
        $a = $p['work_alerts'][0];
        $this->assertSame('clearance_overdue', $a['kind']);
        $this->assertSame('hra.exits.show', $a['route']);
        $this->assertSame(['case' => $this->caseB->id], $a['route_params']);
        $this->assertSame($this->e4->employee_id, $a['employee_no']);
        $this->assertSame(1, $p['work_unread']);
        $this->assertSame(1, $p['unread_total']);
        $this->assertSame(0, $p['unread'], 'document unread count is unchanged');

        // Someone else's alert id cannot be marked read by this user.
        $mine = HrWorkAlert::forCompany($this->company->id)->where('recipient_user_id', $hrB->id)->firstOrFail();
        $ownerAlert = HrWorkAlert::forCompany($this->company->id)->where('recipient_user_id', $this->company->id)->firstOrFail();
        $this->post(route('hra.alerts.read'), ['id' => $ownerAlert->id, 'type' => 'work'])->assertRedirect();
        $this->assertNull($ownerAlert->fresh()->read_at);
        $this->post(route('hra.alerts.read'), ['id' => $mine->id])->assertRedirect();
        $this->assertNull($mine->fresh()->read_at, 'without type the id means a document alert');
        $this->post(route('hra.alerts.read'), ['id' => $mine->id, 'type' => 'work'])->assertRedirect();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertSame(0, $this->props(route('hra.alerts.index'))['work_unread']);

        // Mark all clears both kinds for the user.
        $this->signIn($this->company);
        $this->assertGreaterThan(0, $this->props(route('hra.alerts.index'))['work_unread']);
        $this->post(route('hra.alerts.read'))->assertRedirect();
        $this->assertSame(0, $this->props(route('hra.alerts.index'))['unread_total']);
    }

    public function test_loan_amounts_in_alert_payloads_are_masked_without_the_sensitive_permission(): void
    {
        $loan = $this->makeLoan($this->e1, 900, 300, Carbon::now()->startOfMonth()->subMonths(3));
        DB::table('hra_loan_instalments')->where('loan_id', $loan->id)->update(['status' => 'scheduled', 'payroll_item_id' => null]);
        $hr = $this->staff($this->company, ['manage-hra-loans']);
        app(WorkAlertService::class)->run($this->company->id);

        $this->signIn($hr);
        $payload = $this->props(route('hra.alerts.index'))['work_alerts'][0]['payload'];
        $this->assertSame('****', $payload['amount']);
        $this->signIn($this->company);
        $this->assertEquals(300.0, collect($this->props(route('hra.alerts.index'))['work_alerts'])->firstWhere('kind', 'loan_arrears')['payload']['amount']);
    }
}
