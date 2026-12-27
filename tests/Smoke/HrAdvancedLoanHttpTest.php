<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanEvent;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Models\HrUserEstablishment;
use Workdo\HrAdvanced\Services\Import\LoanImportService;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

require_once __DIR__ . '/HrAdvancedLoanSupport.php';

/** HR Advanced Release 4: loan pages, adjustments over HTTP, permissions, tenant isolation, export, settings page and the loans import. Scratch database only. */
class HrAdvancedLoanHttpTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedLoanSupport;

    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_loans') || !Schema::hasColumn('hra_payroll_items', 'amount') || !Permission::where('name', 'view-hra-loans')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations (2026_12_26_*) first.');
        }
        $this->bootLoanTest();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function props(string $url): array
    {
        $response = $this->inertia($url);
        $response->assertOk();

        return $response->json('props');
    }

    // ----------------------------------------------------------- pages

    public function test_index_and_show_give_the_documented_props(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 900, 300);
        $this->runPayroll($e);

        $index = $this->props(route('hra.loans.index'));
        $this->assertSame(1, $index['rows']['total']);
        $row = $index['rows']['data'][0];
        $this->assertSame($loan->id, $row['id']);
        $this->assertSame(1, $row['paid_count']);
        $this->assertEquals(600.0, $row['balance']);
        $this->assertSame(1, $index['summary']['open_count']);
        $this->assertEquals(600.0, $index['summary']['open_balance']);
        $this->assertTrue($index['permissions']['manage']);
        $this->assertContains('active', $index['options']['statuses']);
        $this->assertSame(0, $this->props(route('hra.loans.index', ['status' => 'closed']))['rows']['total']);
        $this->assertSame(1, $this->props(route('hra.loans.index', ['q' => $e->employee_id]))['rows']['total']);
        $this->assertSame(0, $this->props(route('hra.loans.index', ['q' => 'no-such-person']))['rows']['total']);

        $show = $this->props(route('hra.loans.show', $loan->id));
        $this->assertEquals(600.0, $show['loan']['balance']);
        $this->assertEquals(300.0, $show['loan']['paid_amount']);
        $this->assertCount(3, $show['instalments']);
        $this->assertSame('paid', $show['instalments'][0]['status']);
        $this->assertSame('posted', $show['instalments'][1]['status']);
        $this->assertSame('pending', $show['instalments'][1]['payroll_item']['status']);
        $this->assertEquals(600.0, $show['employee_balance']['open_balance']);
        $this->assertTrue($show['permissions']['skip']);
        $this->assertTrue($show['permissions']['write_off']);
        $this->assertFalse($show['permissions']['cancel'], 'a loan with deductions cannot be cancelled');
        $this->assertNotEmpty($show['events']);

        $summary = $this->getJson(route('hra.loans.employee', $e->id))->assertOk()->json();
        $this->assertEquals(600.0, $summary['open_balance']);
        $this->assertCount(1, $summary['last_two_years']);
    }

    public function test_adjustments_over_http_need_the_right_permission_and_a_reason(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 1200, 300);
        $first = HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 1)->firstOrFail();

        $this->post(route('hra.loans.skip', [$loan->id, $first->id]), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('hra.loans.skip', [$loan->id, $first->id]), ['reason' => 'On leave'])->assertSessionHas('success');
        $this->assertSame('skipped', $first->fresh()->status);

        $second = HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 2)->firstOrFail();
        $this->post(route('hra.loans.reschedule', [$loan->id, $second->id]), ['reason' => 'x'])->assertSessionHasErrors('due_month');
        $this->post(route('hra.loans.reschedule', [$loan->id, $second->id]), ['reason' => 'x', 'due_month' => now()->addMonths(3)->format('Y-m')])->assertSessionHas('success');
        $this->post(route('hra.loans.early-settle', $loan->id), ['reason' => 'x', 'via' => 'cash'])->assertSessionHasErrors('reference');
        $this->post(route('hra.loans.early-settle', $loan->id), ['reason' => 'x', 'via' => 'cash', 'reference' => 'R-1'])->assertSessionHas('success');
        $this->assertSame('settled_early', $loan->fresh()->status);

        // A user who may manage loans but not write them off.
        $other = $this->makeLoan($this->emp(), 600, 200);
        $manager = $this->staff($this->company, ['view-hra-loans', 'manage-hra-loans']);
        $this->signIn($manager);
        $this->post(route('hra.loans.write-off', $other->id), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('active', $other->fresh()->status);
        $this->assertFalse($this->props(route('hra.loans.show', $other->id))['permissions']['write_off']);
        // Cash early settlement and moving a balance to the settlement are financial decisions: they need the adjustment-approval permission as well.
        $this->post(route('hra.loans.move-to-settlement', $other->id), ['reason' => 'Employee leaving'])->assertSessionHas('error');
        $this->assertSame('active', $other->fresh()->status);
        $this->assertFalse($this->props(route('hra.loans.show', $other->id))['permissions']['move_to_settlement']);
        $cash = $this->makeLoan($this->emp(), 600, 200);
        $this->post(route('hra.loans.early-settle', $cash->id), ['reason' => 'x', 'via' => 'cash', 'reference' => 'R-9'])->assertSessionHas('error');
        $this->assertSame('active', $cash->fresh()->status);
        $this->post(route('hra.loans.early-settle', $cash->id), ['reason' => 'x', 'via' => 'payroll'])->assertSessionHas('success');
        $approver = $this->staff($this->company, ['view-hra-loans', 'manage-hra-loans', 'approve-hra-loan-adjustments']);
        $this->signIn($approver);
        $this->post(route('hra.loans.move-to-settlement', $other->id), ['reason' => 'Employee leaving'])->assertSessionHas('success');
        $this->assertSame('moved_to_settlement', $other->fresh()->status);

        // A user who may only view cannot change anything.
        $viewer = $this->staff($this->company, ['view-hra-loans']);
        $this->signIn($viewer);
        $third = $this->makeLoan($this->emp(), 600, 200);
        $this->post(route('hra.loans.cancel', $third->id), ['reason' => 'x'])->assertSessionHas('error');
        $this->post(route('hra.loans.move-to-settlement', $third->id), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('active', $third->fresh()->status);

        // Nobody without view-hra-loans sees a page.
        $nobody = $this->staff($this->company, []);
        $this->signIn($nobody);
        $this->get(route('hra.loans.index'))->assertSessionHas('error');
        $this->get(route('hra.loans.show', $third->id))->assertSessionHas('error');
        $this->getJson(route('hra.loans.employee', $third->employee_id))->assertForbidden();
    }

    public function test_other_companies_and_other_establishments_never_see_a_loan(): void
    {
        $mine = $this->makeLoan($this->emp(), 600, 200);
        $theirEmployee = $this->emp($this->other);
        $theirs = app(\Workdo\HrAdvanced\Services\Money\LoanService::class)->persist($this->other->id, $this->other->id, ['employee_id' => $theirEmployee->id], 500, 100, Carbon::now()->startOfMonth());

        $this->get(route('hra.loans.show', $theirs->id))->assertNotFound();
        $this->post(route('hra.loans.write-off', $theirs->id), ['reason' => 'x'])->assertNotFound();
        $this->post(route('hra.loans.skip', [$theirs->id, HrLoanInstalment::where('loan_id', $theirs->id)->value('id')]), ['reason' => 'x'])->assertNotFound();
        $this->getJson(route('hra.loans.employee', $theirEmployee->id))->assertNotFound();
        // An instalment of another loan of the same company cannot be used through this loan's URL.
        $this->post(route('hra.loans.skip', [$mine->id, HrLoanInstalment::where('loan_id', $theirs->id)->value('id')]), ['reason' => 'x'])->assertNotFound();
        $this->assertSame('active', $theirs->fresh()->status);
        $this->assertSame(1, $this->props(route('hra.loans.index'))['rows']['total']);

        // A user limited to one establishment only reaches the employees of that establishment.
        $estA = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est A', 'name_ar' => 'A']);
        $estB = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est B', 'name_ar' => 'B']);
        $inA = $this->emp(null, [], ['establishment_id' => $estA->id]);
        $inB = $this->emp(null, [], ['establishment_id' => $estB->id]);
        $loanA = $this->makeLoan($inA, 300, 100);
        $loanB = $this->makeLoan($inB, 300, 100);
        $restricted = $this->staff($this->company, ['view-hra-loans', 'manage-hra-loans', 'approve-hra-loan-adjustments']);
        HrUserEstablishment::createForCompany($this->company->id, ['user_id' => $restricted->id, 'establishment_id' => $estA->id]);
        $this->signIn($restricted);
        $this->assertSame([$loanA->id], collect($this->props(route('hra.loans.index'))['rows']['data'])->pluck('id')->all());
        $this->get(route('hra.loans.show', $loanB->id))->assertNotFound();
        $this->post(route('hra.loans.move-to-settlement', $loanB->id), ['reason' => 'x'])->assertNotFound();
        $this->getJson(route('hra.loans.employee', $inB->id))->assertNotFound();
    }

    // ----------------------------------------------------------- export

    public function test_export_needs_its_permission_and_masks_money_without_the_sensitive_permission(): void
    {
        $e = $this->emp();
        $this->makeLoan($e, 900, 300);

        $csv = $this->get(route('hra.loans.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($e->employee_id, $csv);
        $this->assertStringContainsString('900', $csv);

        $exporter = $this->staff($this->company, ['view-hra-loans', 'export-hra-loans']);
        $this->signIn($exporter);
        $masked = $this->get(route('hra.loans.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($e->employee_id, $masked);
        $this->assertStringContainsString('****', $masked);
        $this->assertStringNotContainsString('900', $masked);

        $this->signIn($this->staff($this->company, ['view-hra-loans']));
        $this->get(route('hra.loans.export'))->assertSessionHas('error');
        $this->signIn($this->company);
        $this->get(route('hra.loans.export', ['format' => 'xlsx']))->assertOk();
    }

    // ----------------------------------------------------------- settings page

    public function test_money_settings_page_returns_value_confirmed_and_default_and_validates(): void
    {
        $props = $this->props(route('hra.money-settings.index'));
        $this->assertSame('8', $props['settings']['payroll_hours_per_day']['value']);
        $this->assertFalse($props['settings']['payroll_hours_per_day']['is_confirmed']);
        $this->assertSame('8', $props['settings']['payroll_hours_per_day']['default']);
        $this->assertNull($props['settings']['loan_max_amount']['value']);
        $this->assertSame('payroll', $props['meta']['payroll_hours_per_day']['group']);
        $this->assertCount(18, $props['settings']);

        $this->put(route('hra.money-settings.update'), ['payroll_hours_per_day' => 25])->assertSessionHasErrors('payroll_hours_per_day');
        $this->put(route('hra.money-settings.update'), ['loan_max_instalments' => 0])->assertSessionHasErrors('loan_max_instalments');
        $this->put(route('hra.money-settings.update'), ['eos_year_days' => 100])->assertSessionHasErrors('eos_year_days');
        $this->put(route('hra.money-settings.update'), ['loan_max_amount' => 'many'])->assertSessionHasErrors('loan_max_amount');
        $this->put(route('hra.money-settings.update'), ['payroll_hours_per_day' => 9, 'loan_max_amount' => 5000, 'loan_one_open_at_a_time' => false, 'loan_max_eos_share_percent' => 50])->assertSessionHas('success');

        $cid = $this->company->id;
        $this->assertEquals(9.0, MoneySettings::hoursPerDay($cid));
        $this->assertEquals(5000.0, MoneySettings::number($cid, 'loan_max_amount'));
        $this->assertFalse(MoneySettings::flag($cid, 'loan_one_open_at_a_time'));
        $this->assertTrue(HrSetting::isConfirmed($cid, 'payroll_hours_per_day'));
        $this->assertFalse(HrSetting::isConfirmed($cid, 'eos_days_per_year'), 'keys that were not sent stay unconfirmed');
        $this->assertTrue(\Workdo\HrAdvanced\Models\HrAuditLog::where('auditable_type', 'hra_money_settings')->where('field', 'payroll_hours_per_day')->exists());

        // A blank nullable setting clears the limit.
        $this->put(route('hra.money-settings.update'), ['loan_max_amount' => ''])->assertSessionHasNoErrors();
        $this->assertNull(MoneySettings::number($cid, 'loan_max_amount'));
        $this->assertEquals(8.0, MoneySettings::hoursPerDay($this->other->id));

        $this->signIn($this->staff($this->company, ['view-hra-loans']));
        $this->get(route('hra.money-settings.index'))->assertSessionHas('error');
        $this->put(route('hra.money-settings.update'), ['payroll_hours_per_day' => 5])->assertSessionHas('error');
        $this->assertEquals(9.0, MoneySettings::hoursPerDay($cid));
    }

    // ----------------------------------------------------------- import

    /** @param array<int, array> $rows each: [code, date, approved, [monthOffset => value], balance|null] */
    private function workbook(array $rows, bool $balanceColumn = false): string
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Loans Record');
        $sheet->setCellValue('D1', 'DEMO COMPANY');
        $header = ['S.', 'Code', 'File No', 'Division', 'Name', 'Designation', 'Date', 'Approved'];
        $months = [];
        for ($i = -5; $i <= 3; $i++) {
            $months[$i] = Carbon::now()->startOfMonth()->addMonthsNoOverflow($i);
            $header[] = $months[$i]->format('M.y');
        }
        $header[] = 'Remarks';
        if ($balanceColumn) {
            $header[] = 'Balance';
        }
        $sheet->fromArray([$header], null, 'A6');
        $sheet->fromArray([['No.', null, null, null, null, null, null, '(QAR.)']], null, 'A7');
        $r = 8;
        foreach ($rows as $n => [$code, $date, $approved, $cells, $balance]) {
            $line = [$n + 1, $code, null, null, 'Demo', 'Staff', $date, $approved];
            foreach ($months as $i => $_) {
                $line[] = $cells[$i] ?? null;
            }
            $line[] = null;
            if ($balanceColumn) {
                $line[] = $balance;
            }
            $sheet->fromArray([$line], null, 'A' . $r++);
        }
        $path = tempnam(sys_get_temp_dir(), 'hra-loanwb-') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->tmpFiles[] = $path;

        return $path;
    }

    public function test_import_dry_run_reports_errors_saves_nothing_and_a_clean_file_imports_once(): void
    {
        $cid = $this->company->id;
        $a = $this->emp();
        $b = $this->emp();
        $c = $this->emp();
        $d = $this->emp();
        $date = now()->subMonths(5)->toDateString();
        $good = [
            [$a->employee_id, $date, 1500, [-3 => 300, -2 => 'vacation', -1 => 300, 0 => 300], 600],
            [$b->employee_id, $date, 600, [-3 => 300, -2 => 300], 0],
        ];
        $bad = [
            ['ZZ-NOBODY', $date, 500, [-1 => 100], 400],
            [$c->employee_id, $date, 500, [-2 => 300, -1 => 300], 0],
            [$d->employee_id, $date, 1000, [-1 => 300], 999],
        ];

        $service = app(LoanImportService::class);
        $report = $service->run($this->workbook(array_merge($good, $bad), true), $cid, $this->company, false);
        $this->assertFalse($report['ok']);
        foreach (['unknown_employee', 'overpaid', 'balance_mismatch'] as $type) {
            $this->assertArrayHasKey($type, $report['error_types'], $type);
        }
        $this->assertSame(0, HrLoan::forCompany($cid)->count());
        // A commit with errors saves nothing either.
        $this->assertFalse($service->run($this->workbook(array_merge($good, $bad), true), $cid, $this->company, true)['committed']);
        $this->assertSame(0, HrLoan::forCompany($cid)->count());

        $file = $this->workbook($good, true);
        $dry = $service->run($file, $cid, $this->company, false);
        $this->assertTrue($dry['ok'], json_encode($dry['issues']));
        $this->assertFalse($dry['committed']);
        $this->assertSame(2, $dry['summary']['loans_new']);
        $this->assertEquals(600.0, $dry['summary']['open_balance']);
        $this->assertSame(0, HrLoan::forCompany($cid)->count(), 'a dry run saves nothing');

        $done = $service->run($file, $cid, $this->company, true);
        $this->assertTrue($done['committed']);
        $this->assertSame(2, HrLoan::forCompany($cid)->count());

        $loanA = HrLoan::forCompany($cid)->where('employee_id', $a->id)->firstOrFail();
        $this->assertTrue($loanA->is_imported);
        $this->assertSame('active', $loanA->status);
        $this->assertEquals(1500.0, (float) $loanA->approved_amount);
        $this->assertEquals(300.0, (float) $loanA->monthly_instalment);
        $this->assertEquals(600.0, (float) $loanA->balance, 'balance = approved minus the paid months');
        $this->assertSame(Carbon::now()->subMonths(3)->startOfMonth()->toDateString(), $loanA->start_month->format('Y-m-d'));
        $rows = HrLoanInstalment::where('loan_id', $loanA->id)->orderBy('sequence')->get();
        $this->assertSame(3, $rows->where('status', 'paid')->count());
        $this->assertSame(1, $rows->where('status', 'skipped')->count());
        $this->assertSame('vacation', $rows->firstWhere('status', 'skipped')->skip_reason);
        $this->assertSame(2, $rows->where('status', 'scheduled')->count() + $rows->where('status', 'posted')->count());
        $this->assertEquals(1500.0, round((float) $rows->whereNotIn('status', ['skipped'])->sum('amount'), 2));
        // No payroll items for past months: only the next unpaid instalment (next month) is handed to payroll.
        $items = HrPayrollItem::forCompany($cid)->where('employee_id', $a->id)->where('kind', 'loan_instalment')->get();
        $this->assertCount(1, $items);
        $this->assertGreaterThan(now()->endOfMonth()->toDateString(), $items[0]->period_date->format('Y-m-d'));

        $loanB = HrLoan::forCompany($cid)->where('employee_id', $b->id)->firstOrFail();
        $this->assertSame('closed', $loanB->status);
        $this->assertEquals(0.0, (float) $loanB->balance);
        $this->assertSame(0, HrPayrollItem::forCompany($cid)->where('employee_id', $b->id)->count());
        $this->assertSame('import', HrLoanEvent::where('loan_id', $loanB->id)->value('action'));

        // Re-import is idempotent.
        $again = $service->run($file, $cid, $this->company, true);
        $this->assertTrue($again['ok']);
        $this->assertSame(0, $again['summary']['loans_new']);
        $this->assertSame(2, $again['summary']['duplicates_skipped']);
        $this->assertSame(2, HrLoan::forCompany($cid)->count());
    }

    public function test_import_route_needs_permissions_and_returns_the_report(): void
    {
        $e = $this->emp();
        $file = $this->workbook([[$e->employee_id, now()->subMonths(2)->toDateString(), 600, [-1 => 300], null]]);
        $upload = fn () => new UploadedFile($file, 'loans.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $dry = $this->postJson(route('hra.loans.import'), ['file' => $upload()])->assertOk()->json();
        $this->assertSame('dry_run', $dry['mode']);
        $this->assertTrue($dry['report']['ok']);
        $this->assertSame(0, HrLoan::forCompany($this->company->id)->count());
        $done = $this->postJson(route('hra.loans.import.confirm'), ['file' => $upload()])->assertOk()->json();
        $this->assertTrue($done['report']['committed']);
        $this->assertSame(1, HrLoan::forCompany($this->company->id)->count());
        $this->post(route('hra.loans.import'), ['file' => 'not a file'])->assertSessionHasErrors('file');

        // HR without the sensitive-data permission, or without the loan permission, cannot import.
        $this->signIn($this->staff($this->company, ['import-hra-data', 'manage-hra-loans']));
        $this->post(route('hra.loans.import'), ['file' => $upload()])->assertSessionHas('error');
        $this->signIn($this->staff($this->company, ['import-hra-data', 'view-hra-sensitive-data']));
        $this->post(route('hra.loans.import.confirm'), ['file' => $upload()])->assertSessionHas('error');
        $this->assertSame(1, HrLoan::forCompany($this->company->id)->count());
    }
}
