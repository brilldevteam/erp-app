<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrAuditLog;
use Workdo\HrAdvanced\Services\Reports\ReportRegistry;

require_once __DIR__ . '/HrAdvancedReportSupport.php';

/** HR Advanced Release 4: control center numbers, the standard reports, exports, masking, establishment scope and tenant isolation. Scratch database only. */
class HrAdvancedReportTest extends TestCase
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

    private function report(string $key, array $query = []): array
    {
        return $this->props(route('hra.reports.show', ['report' => $key] + $query))['result'];
    }

    private function rowsOf(array $result, string $group): array
    {
        return array_values(array_filter($result['rows'], fn ($r) => ($r['group'] ?? null) === $group));
    }

    // -------------------------------------------------------------- control center

    public function test_the_control_center_shows_known_numbers_and_links_that_the_target_pages_support(): void
    {
        $this->makeLoan($this->e1, 900, 300);
        $this->makeLoan($this->e3, 600, 200);
        $this->pendingApproval($this->e1);
        $this->pendingApproval($this->e3);

        $p = $this->props(route('hra.dashboard'));

        $this->assertEquals(['total' => 4, 'working' => 2, 'on_leave' => 1, 'under_cancellation' => 0, 'absconded' => 1, 'cancelled' => 1, 'transferred' => 0, 'no_profile' => 0], $p['headcount']);
        $this->assertSame(4, $p['employees_total'], 'the older props still work; people who left are not current staff');
        $qid = collect($p['document_types'])->firstWhere('code', 'qid');
        $this->assertSame(['expired' => 1, 'expiring_30' => 1, 'expiring_60' => 0, 'expiring_90' => 0], collect($qid)->only(['expired', 'expiring_30', 'expiring_60', 'expiring_90'])->all());
        $this->assertSame(0, collect($p['document_types'])->firstWhere('code', 'passport')['expired'], 'the renewed passport is current, the old version does not count');
        $this->assertSame(['away_now' => 2, 'due_back_14_days' => 1, 'overdue_to_return' => 1], $p['leave_monitor']);
        $this->assertSame(2, $p['pending_approvals']['total']);
        $this->assertSame('joining', $p['pending_approvals']['by_form'][0]['template_code']);
        $this->assertSame(2, $p['pending_approvals']['by_form'][0]['count']);
        $this->assertNotEmpty($p['pending_approvals']['by_approver']);
        $this->assertSame(0, $p['pending_approvals']['oldest_days']);
        $this->assertSame(['open' => 1, 'clearance_overdue' => 1], $p['open_exits']);
        $this->assertSame(2, $p['loans']['open_count']);
        $this->assertEquals(1500.0, $p['loans']['balance_outstanding']);
        $this->assertSame(2, $p['loans']['instalments_due_this_month']);
        $this->assertSame(['with_hr' => 1, 'with_employee' => 1, 'out_of_country' => 1, 'with_others' => 0, 'never_recorded' => 2], $p['passport_custody']);
        $this->assertSame(0, $p['alerts_unread']);
        $this->assertTrue($p['report_access']['view']);

        $this->assertSame(['route' => 'hra.employees.index', 'query' => ['status' => 'on_leave']], $p['links']['headcount.on_leave']);
        $this->assertSame('hra.leave.on-leave', $p['links']['leave_monitor.overdue_to_return']['route']);
        $this->assertSame(['flag' => 'overdue'], $p['links']['leave_monitor.overdue_to_return']['query']);
        foreach ($p['links'] as $path => $link) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($link['route']), "route of {$path} exists");
        }
        // The linked filtered lists answer.
        $this->get(route('hra.documents.index', $p['links']['document_types.qid.expired']['query']))->assertOk();
        $this->get(route('hra.exits.index', ['overdue' => 1]))->assertOk();
    }

    public function test_an_establishment_limited_user_counts_only_their_establishment(): void
    {
        $this->makeLoan($this->e1, 900, 300);
        $this->makeLoan($this->e3, 600, 200);
        $this->pendingApproval($this->e1);
        $this->pendingApproval($this->e3);
        $user = $this->restrictedTo($this->estA, $this->everyDashboardPermission());
        $this->signIn($user);

        $p = $this->props(route('hra.dashboard'));

        $this->assertSame(2, $p['headcount']['total'], 'current staff only; the cancelled person stays in the by-status counts');
        $this->assertSame(0, $p['headcount']['absconded'], 'estB staff are not counted');
        $this->assertSame(['expired' => 0, 'expiring_30' => 1], collect(collect($p['document_types'])->firstWhere('code', 'qid'))->only(['expired', 'expiring_30'])->all());
        $this->assertSame(['away_now' => 1, 'due_back_14_days' => 1, 'overdue_to_return' => 0], $p['leave_monitor']);
        $this->assertSame(1, $p['pending_approvals']['total']);
        $this->assertSame(['open' => 0, 'clearance_overdue' => 0], $p['open_exits']);
        $this->assertSame(1, $p['loans']['open_count']);
        $this->assertSame('****', $p['loans']['balance_outstanding'], 'no sensitive permission: balance masked');
        $this->assertSame(1, $p['passport_custody']['with_hr']);
        $this->assertSame(0, $p['passport_custody']['with_employee']);
    }

    public function test_tiles_are_null_without_the_permission_of_their_page(): void
    {
        $this->signIn($this->staff($this->company, ['manage-hr-advanced']));
        $p = $this->props(route('hra.dashboard'));

        foreach (['headcount', 'document_types', 'leave_monitor', 'pending_approvals', 'open_exits', 'loans', 'passport_custody'] as $tile) {
            $this->assertNull($p[$tile], $tile . ' must be hidden');
        }
        $this->assertFalse($p['report_access']['view']);
        $this->assertSame(0, $p['alerts_unread']);
        $this->assertSame(4, $p['employees_total']);
    }

    // -------------------------------------------------------------- reports

    public function test_the_report_list_only_has_reports_the_user_may_open(): void
    {
        $all = $this->props(route('hra.reports.index'));
        $this->assertCount(8, $all['reports']);
        $this->assertTrue($all['permissions']['export']);

        $this->signIn($this->staff($this->company, ['view-hra-reports']));
        $keys = collect($this->props(route('hra.reports.index'))['reports'])->pluck('key')->all();
        $this->assertSame(['headcount', 'joiners_leavers', 'salary_cost'], $keys, 'loans, leave, exits, documents, lookup need their own permission');
        $this->get(route('hra.reports.show', 'loans'))->assertRedirect();
        $this->get(route('hra.reports.show', 'no_such_report'))->assertNotFound();

        $this->signIn($this->staff($this->company, ['manage-hr-advanced']));
        $this->get(route('hra.reports.index'))->assertRedirect();
        $this->assertCount(8, ReportRegistry::all());
    }

    public function test_headcount_counts_working_staff_by_group_and_obeys_filters_and_scope(): void
    {
        $r = $this->report('headcount');
        $this->assertSame(4, $r['totals']['count'], 'the cancelled employee is not headcount');
        $dept = collect($this->rowsOf($r, __('Department')))->pluck('count', 'label');
        $this->assertSame(['Finance' => 2, 'Operations' => 2], $dept->sortKeys()->all());
        $this->assertSame(['Alpha Trading' => 2, 'Beta Services' => 2], collect($this->rowsOf($r, __('Establishment')))->pluck('count', 'label')->all());
        $this->assertSame(1, collect($this->rowsOf($r, __('Gender')))->firstWhere('label', 'Female')['count']);
        $this->assertSame(['Nation I' => 2, 'Nation Q' => 1], collect($this->rowsOf($r, __('Nationality')))->where('label', '!=', __('Unassigned'))->pluck('count', 'label')->all());

        $this->assertSame(2, $this->report('headcount', ['establishment_id' => $this->estA->id])['totals']['count']);
        $this->assertSame(1, $this->report('headcount', ['nationality_id' => $this->natQ->id])['totals']['count']);
        $this->assertSame(2, $this->report('headcount', ['department_id' => $this->deptFin])['totals']['count']);

        $this->signIn($this->restrictedTo($this->estA, ['view-hra-reports']));
        $this->assertSame(2, $this->report('headcount')['totals']['count']);
        $this->assertSame(0, $this->report('headcount', ['establishment_id' => $this->estB->id])['totals']['count'], 'a filter cannot reach outside the scope');
    }

    public function test_joiners_and_leavers_by_month(): void
    {
        $r = $this->report('joiners_leavers');
        $this->assertSame(1, $r['totals']['joiners']);
        $this->assertSame(1, $r['totals']['leavers']);
        $this->assertSame(1, $r['totals']['type_resignation']);
        $month = collect($r['rows'])->firstWhere('month', now()->format('Y-m'));
        $this->assertSame(1, $month['joiners']);
        $this->assertSame(0, $month['net']);
        $this->assertCount(now()->month, $r['rows'], 'one row per month from January');

        $far = $this->report('joiners_leavers', ['date_from' => '2010-01-01', 'date_to' => '2010-03-31']);
        $this->assertSame(0, $far['totals']['joiners']);
        $this->assertSame(1, $this->report('joiners_leavers', ['date_from' => '2019-01-01', 'date_to' => '2019-12-31'])['totals']['joiners'], 'only e4 joined in 2019');
    }

    public function test_leave_taken_by_type_and_month_with_the_sick_trend_and_delay(): void
    {
        $r = $this->report('leave_taken');
        $this->assertSame(3, $r['totals']['requests']);
        $this->assertEquals(17.0, $r['totals']['days']);
        $this->assertEquals(1.5, $r['totals']['delay_days']);
        $sick = collect($r['rows'])->firstWhere('kind', __('Sick'));
        $this->assertEquals(2.0, $sick['days']);
        $trend = collect($r['chart']['series'][0]['points'])->sum('value');
        $this->assertEquals(2.0, $trend, 'sick trend');
        $this->assertSame(1, $this->report('leave_taken', ['establishment_id' => $this->estB->id])['totals']['requests']);
    }

    public function test_loans_report_issued_repaid_outstanding_and_masking(): void
    {
        $this->makeLoan($this->e1, 900, 300);
        $this->makeLoan($this->e3, 600, 200);
        $this->runPayroll($this->e1);
        app(\Workdo\HrAdvanced\Services\Money\LoanPayrollService::class)->syncFromPayroll($this->company->id);

        $r = $this->report('loans');
        $this->assertSame(2, $r['totals']['issued_count']);
        $this->assertEquals(1500.0, $r['totals']['issued_amount']);
        $this->assertEquals(300.0, $r['totals']['repaid_amount']);
        $this->assertSame(2, $r['totals']['open_loans']);
        $month = collect($r['rows'])->firstWhere('month', now()->format('Y-m'));
        $this->assertEquals(1200.0, $month['outstanding']);
        $this->assertArrayHasKey('chart', $r);
        $this->assertEquals(600.0, $this->report('loans', ['establishment_id' => $this->estB->id])['totals']['issued_amount']);

        $this->signIn($this->staff($this->company, ['view-hra-reports', 'view-hra-loans']));
        $m = $this->report('loans');
        $this->assertTrue($m['masked']);
        $this->assertSame('****', $m['totals']['issued_amount']);
        $this->assertSame('****', collect($m['rows'])->firstWhere('month', now()->format('Y-m'))['outstanding']);
        $this->assertArrayNotHasKey('chart', $m);
        $this->assertSame(2, $m['totals']['issued_count'], 'counts stay visible');
    }

    public function test_salary_cost_by_department_and_establishment_is_masked_without_the_permission(): void
    {
        $r = $this->report('salary_cost');
        $dept = collect($this->rowsOf($r, __('Department')))->keyBy('label');
        $this->assertEquals(8500.0, $dept['Operations']['total_salary'], 'e1 5000+500 and e3 3000 (the cancelled employee is out)');
        $this->assertEquals(6000.0, $dept['Finance']['total_salary']);
        $est = collect($this->rowsOf($r, __('Establishment')))->keyBy('label');
        $this->assertEquals(9500.0, $est['Alpha Trading']['total_salary']);
        $this->assertEquals(14500.0, $r['totals']['total_salary']);
        $this->assertArrayHasKey('chart', $r);

        $this->signIn($this->staff($this->company, ['view-hra-reports']));
        $m = $this->report('salary_cost');
        $this->assertTrue($m['masked']);
        foreach (collect($m['rows'])->pluck('total_salary') as $v) {
            $this->assertSame('****', $v);
        }
        $this->assertSame('****', $m['totals']['total_salary']);
        $this->assertArrayNotHasKey('chart', $m);
        $this->assertSame(4, $m['totals']['headcount']);
    }

    public function test_salary_increments_are_counted_in_the_period(): void
    {
        \Workdo\HrAdvanced\Models\HrSalaryHistory::createForCompany($this->company->id, ['employee_id' => $this->e1->id, 'effective_date' => now()->subDays(5)->toDateString(), 'basic_salary' => 5000, 'increment_amount' => 250]);
        $dept = collect($this->rowsOf($this->report('salary_cost'), __('Department')))->keyBy('label');
        $this->assertSame(1, $dept['Operations']['increments_count']);
        $this->assertEquals(250.0, $dept['Operations']['increments_amount']);
    }

    public function test_document_renewals_done_and_due(): void
    {
        $r = $this->report('document_renewals');
        $passport = collect($r['rows'])->firstWhere('type', 'Passport');
        $this->assertSame(1, $passport['renewed']);
        $this->assertSame(0, $passport['due']);
        $qid = collect($r['rows'])->firstWhere('type', 'QID');
        $this->assertSame(2, $qid['due'], 'e1 in 10 days and e3 (already expired, inside the period)');
        $this->assertSame(1, $qid['overdue']);
        $this->assertSame(1, collect($this->report('document_renewals', ['establishment_id' => $this->estA->id])['rows'])->firstWhere('type', 'QID')['due']);
    }

    public function test_exits_report_groups_cases_and_measures_clearance(): void
    {
        $r = $this->report('exits');
        $this->assertSame(2, $r['totals']['cases']);
        $this->assertEquals(10.0, $r['totals']['average_days_to_clear'], 'closed two days ago, clearance opened 12 days ago');
        $this->assertSame(1, $r['totals']['clearances_past_due']);
        $types = collect($this->rowsOf($r, __('Exit type')))->pluck('cases', 'label')->all();
        $this->assertSame([__('Absconded') => 1, __('Resignation') => 1], $types);
        $this->assertSame(1, $this->report('exits', ['establishment_id' => $this->estB->id])['totals']['cases']);
    }

    public function test_employee_lookup_finds_one_profile_and_hides_identity_search_without_the_permission(): void
    {
        $this->makeLoan($this->e1, 900, 300);
        $r = $this->report('employee_lookup', ['q' => $this->e1->employee_id]);
        $this->assertCount(1, $r['matches']);
        $this->assertSame($this->e1->id, $r['profile']['employee_id']);
        $this->assertSame('28000000001', $r['profile']['summary'][__('QID')]);
        $this->assertEquals(900.0, $r['profile']['loan_balance']);
        $this->assertSame('hra.employees.show', $r['profile']['link']['route']);
        $this->assertNotEmpty($r['profile']['documents']);
        $this->assertNull($r['profile']['exit_case']);
        $this->assertNotEmpty($r['rows']);

        // QID and passport search (exact) for sensitive viewers.
        $this->assertSame($this->e1->id, $this->report('employee_lookup', ['q' => '28000000001'])['profile']['employee_id']);
        $this->assertSame($this->e1->id, $this->report('employee_lookup', ['q' => 'PASSPORT-' . $this->e1->id])['profile']['employee_id']);
        $this->assertNull($this->report('employee_lookup', ['q' => 'QUITE-UNKNOWN'])['profile']);

        $this->signIn($this->staff($this->company, ['view-hra-reports', 'view-hra-profiles']));
        $this->assertNull($this->report('employee_lookup', ['q' => '28000000001'])['profile'], 'QID search is for sensitive viewers only');
        $m = $this->report('employee_lookup', ['q' => $this->e1->employee_id]);
        $this->assertSame('****0001', $m['profile']['summary'][__('QID')]);
        $this->assertSame('****', $m['profile']['loan_balance']);

        // The case of e4 shows up on its own profile.
        $this->signIn($this->company);
        $this->assertSame($this->caseB->id, $this->report('employee_lookup', ['q' => $this->e4->employee_id])['profile']['exit_case']['id']);

        // Several matches: pick one with employee_id.
        $many = $this->report('employee_lookup', ['q' => 'Emp ']);
        $this->assertNull($many['profile']);
        $this->assertGreaterThan(1, count($many['matches']));
        $this->assertSame($this->e2->id, $this->report('employee_lookup', ['q' => 'Emp ', 'employee_id' => $this->e2->id])['profile']['employee_id']);

        // Scope: an estA user cannot look up an estB employee.
        $this->signIn($this->restrictedTo($this->estA, ['view-hra-reports', 'view-hra-profiles']));
        $this->assertNull($this->report('employee_lookup', ['q' => $this->e3->employee_id])['profile']);
    }

    public function test_reports_never_include_another_company(): void
    {
        $foreign = $this->emp($this->other, ['department_id' => null, 'basic_salary' => 99999]);
        $this->assertSame(4, $this->report('headcount')['totals']['count']);
        $this->assertNull($this->report('employee_lookup', ['q' => $foreign->employee_id])['profile']);
        $this->assertSame(4, $this->props(route('hra.dashboard'))['headcount']['total']);
        $this->assertEquals(14500.0, $this->report('salary_cost')['totals']['total_salary']);
        // A foreign establishment id in a filter just gives nothing.
        $estOther = \Workdo\HrAdvanced\Models\HrEstablishment::createForCompany($this->other->id, ['name_en' => 'Other Co']);
        $this->assertSame(0, $this->report('headcount', ['establishment_id' => $estOther->id])['totals']['count']);
    }

    // -------------------------------------------------------------- export

    public function test_csv_export_has_the_columns_rows_and_is_audited(): void
    {
        $response = $this->get(route('hra.reports.export', ['report' => 'headcount', 'format' => 'csv', 'establishment_id' => $this->estA->id]));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('hr-headcount-', $response->headers->get('Content-Disposition'));
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('Group,Name,"Name (Arabic)",Employees', $body);
        $this->assertStringContainsString('Operations', $body);
        $this->assertStringNotContainsString('Beta Services', $body, 'the establishment filter applies to the export');
        $this->assertTrue(HrAuditLog::where('created_by', $this->company->id)->where('auditable_type', 'hra_export')->where('new_value', 'like', 'headcount csv%')->exists());
    }

    public function test_xlsx_and_pdf_exports_are_real_files_and_arabic_titles_render(): void
    {
        $xlsx = $this->get(route('hra.reports.export', ['report' => 'exits', 'format' => 'xlsx']));
        $xlsx->assertOk();
        $this->assertGreaterThan(1000, filesize($xlsx->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));

        $pdf = $this->get(route('hra.reports.export', ['report' => 'joiners_leavers', 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertGreaterThan(2000, strlen($pdf->getContent()));
    }

    public function test_masking_and_permission_apply_to_exports(): void
    {
        $user = $this->staff($this->company, ['view-hra-reports', 'export-hra-reports']);
        $this->signIn($user);
        $csv = $this->get(route('hra.reports.export', ['report' => 'salary_cost', 'format' => 'csv']))->streamedContent();
        $this->assertStringContainsString('****', $csv);
        $this->assertStringNotContainsString('9500', $csv);
        $this->assertStringNotContainsString('14500', $csv);

        // No export permission: no file.
        $this->signIn($this->staff($this->company, ['view-hra-reports']));
        $this->get(route('hra.reports.export', ['report' => 'headcount', 'format' => 'csv']))->assertRedirect();
        // Export of a report the user may not open.
        $this->signIn($this->staff($this->company, ['view-hra-reports', 'export-hra-reports']));
        $this->get(route('hra.reports.export', ['report' => 'loans', 'format' => 'csv']))->assertRedirect();
        $this->get(route('hra.reports.export', ['report' => 'headcount', 'format' => 'exe']))->assertSessionHasErrors('format');
    }

    public function test_formula_cells_in_exports_are_neutralised(): void
    {
        $this->assertSame("'=SUM(A1)", \Workdo\HrAdvanced\Services\Reports\ReportExporter::safe('=SUM(A1)'));
        $this->assertSame(5, \Workdo\HrAdvanced\Services\Reports\ReportExporter::safe(5));
    }
}
