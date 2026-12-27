<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

require_once __DIR__ . '/HrAdvancedLoanSupport.php';

/**
 * HR Advanced Release 4: the approved Hrm payroll hook for money items (loan instalments, settlement lines), the undertime hours
 * per day setting and the pro-rata first/last month. Runs the REAL Hrm PayrollCalculationService on the scratch database.
 */
class HrAdvancedPayrollMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedLoanSupport;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_loans') || !Schema::hasColumn('hra_payroll_items', 'amount') || !Permission::where('name', 'view-hra-loans')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations (2026_12_26_*) first.');
        }
        $this->bootLoanTest();
    }

    private function days(): array
    {
        $days = [];
        for ($d = Carbon::parse('2030-05-01'); $d <= Carbon::parse('2030-05-31'); $d->addDay()) {
            if (!in_array((int) $d->format('w'), [0, 6], true)) {
                $days[] = $d->format('Y-m-d');
            }
        }

        return $days;
    }

    private function payslip($employee): PayrollEntry
    {
        $payroll = Payroll::create(['title' => 'HRA money ' . uniqid(), 'payroll_frequency' => 'monthly', 'pay_period_start' => '2030-05-01',
            'pay_period_end' => '2030-05-31', 'pay_date' => '2030-06-01', 'status' => 'draft', 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        app(\Workdo\Hrm\Services\PayrollCalculationService::class)->processEmployeePayroll(
            $payroll, $employee, $this->days(), Carbon::parse('2030-05-01'), Carbon::parse('2030-05-31'), '2030-06-02'
        );

        return PayrollEntry::where('payroll_id', $payroll->id)->where('employee_id', $employee->user_id)->firstOrFail();
    }

    private function item(int $employeeId, string $kind, float $amount, string $label, string $date = '2030-05-31'): HrPayrollItem
    {
        return HrPayrollItem::createForCompany($this->company->id, ['employee_id' => $employeeId, 'kind' => $kind, 'quantity' => 1, 'amount' => $amount,
            'label' => $label, 'source_type' => 'test', 'source_id' => 1, 'period_date' => $date, 'status' => 'pending']);
    }

    public function test_money_items_are_deducted_or_paid_once_and_marked_posted(): void
    {
        $e = $this->emp();
        $base = $this->payslip($this->emp());
        $loan = $this->item($e->id, 'loan_instalment', 300, 'Loan instalment 1/3');
        $pay = $this->item($e->id, 'settlement_payment', 1000, 'End of service');
        $ded = $this->item($e->id, 'settlement_deduction', 150, 'Missing laptop');
        $late = $this->item($e->id, 'loan_instalment', 300, 'Loan instalment 2/3', '2030-06-30'); // next period: stays pending

        $slip = $this->payslip($e);
        $this->assertEqualsWithDelta((float) $base->total_loans + 450, (float) $slip->total_loans, 0.01);
        $this->assertEqualsWithDelta((float) $base->total_allowances + 1000, (float) $slip->total_allowances, 0.01);
        $this->assertEqualsWithDelta((float) $base->net_pay + 1000 - 450, (float) $slip->net_pay, 0.01);
        $this->assertArrayHasKey('Loan instalment 1/3', (array) $slip->loans_breakdown);
        $this->assertArrayHasKey('End of service', (array) $slip->allowances_breakdown);
        $this->assertSame(0.0, round((float) $slip->unpaid_leave_days - (float) $base->unpaid_leave_days, 4), 'money items must not count as unpaid days');

        foreach ([$loan, $pay, $ded] as $item) {
            $this->assertSame('posted', $item->fresh()->status);
        }
        $this->assertSame('pending', $late->fresh()->status);
    }

    public function test_undertime_hours_use_the_company_setting_for_hours_per_day(): void
    {
        $e = $this->emp();
        $base = $this->payslip($this->emp());
        MoneySettings::save($this->company->id, ['payroll_hours_per_day' => 4]);
        HrPayrollItem::createForCompany($this->company->id, ['employee_id' => $e->id, 'kind' => 'undertime_hours', 'quantity' => 2, 'period_date' => '2030-05-10', 'status' => 'pending']);

        $slip = $this->payslip($e);
        $this->assertEqualsWithDelta(0.5, (float) $slip->unpaid_leave_days - (float) $base->unpaid_leave_days, 0.001); // 2 h / 4 h per day
    }

    public function test_joiner_and_leaver_are_paid_pro_rata_without_extra_absence(): void
    {
        $full = $this->payslip($this->emp());
        $workingDays = count($this->days());

        $joiner = $this->emp(null, ['date_of_joining' => '2030-05-16']);
        $slip = $this->payslip($joiner);
        $before = count(array_filter($this->days(), fn ($d) => $d < '2030-05-16'));
        $this->assertEqualsWithDelta($before, (float) $slip->unpaid_leave_days, 0.001);
        // The test has no attendance rows, so every employed day is absent; days before joining are unpaid, never absent too (no double charge).
        $this->assertEquals($workingDays - $before, (int) $slip->absent_days, 'days before joining must not be counted as absent');
        $this->assertEqualsWithDelta((float) $full->net_pay, (float) $slip->net_pay, 0.05);
        $this->assertEqualsWithDelta($workingDays, (float) $slip->unpaid_leave_days + (int) $slip->absent_days, 0.001);

        $leaver = $this->emp();
        $employed = $this->emp();
        HrExitCase::createForCompany($this->company->id, ['employee_id' => $leaver->id, 'exit_type' => 'resignation', 'request_date' => '2030-04-01',
            'last_working_day' => '2030-05-15', 'status' => 'closed']);
        $slip = $this->payslip($leaver);
        $after = count(array_filter($this->days(), fn ($d) => $d > '2030-05-15'));
        $this->assertEqualsWithDelta($after, (float) $slip->unpaid_leave_days, 0.001);
        $this->assertEquals($workingDays - $after, (int) $slip->absent_days);
        $this->assertEqualsWithDelta($workingDays, (float) $slip->unpaid_leave_days + (int) $slip->absent_days, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $this->payslip($employed)->unpaid_leave_days, 0.001);
    }

    public function test_a_leaver_outside_the_period_gets_no_payslip_and_part_period_allowances_are_pro_rated(): void
    {
        $gone = $this->emp();
        HrExitCase::createForCompany($this->company->id, ['employee_id' => $gone->id, 'exit_type' => 'resignation', 'request_date' => '2030-03-01',
            'last_working_day' => '2030-04-15', 'status' => 'closed']);
        $payroll = Payroll::create(['title' => 'HRA gone', 'payroll_frequency' => 'monthly', 'pay_period_start' => '2030-05-01',
            'pay_period_end' => '2030-05-31', 'pay_date' => '2030-06-01', 'status' => 'draft', 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        app(\Workdo\Hrm\Services\PayrollCalculationService::class)->processEmployeePayroll($payroll, $gone, $this->days(), Carbon::parse('2030-05-01'), Carbon::parse('2030-05-31'), '2030-06-02');
        $this->assertSame(0, PayrollEntry::where('payroll_id', $payroll->id)->where('employee_id', $gone->user_id)->count());

        // with a pending settlement item the leaver still gets a payslip that carries it
        $this->item($gone->id, 'settlement_payment', 700, 'End of service');
        $slip = $this->payslip($gone);
        $this->assertArrayHasKey('End of service', (array) $slip->allowances_breakdown);
        $this->assertEqualsWithDelta(700.0, (float) $slip->total_allowances, 0.01); // no recurring allowance for a month not worked
    }

    public function test_without_hr_advanced_data_the_payslip_is_unchanged(): void
    {
        $a = $this->payslip($this->emp());
        $b = $this->payslip($this->emp());
        $this->assertEqualsWithDelta((float) $a->net_pay, (float) $b->net_pay, 0.001);
        $this->assertEquals(0.0, (float) $a->total_loans);
    }
    public function test_a_payroll_cannot_be_completed_or_paid_while_approved_hr_items_are_unposted(): void
    {
        $e = $this->emp();
        $entry = $this->payslip($e);
        $payroll = $entry->payroll;
        $this->grantPayrollPermissions();
        $late = $this->item($e->id, 'loan_instalment', 120, 'Approved after the run'); // due in the period, created after the run: still pending

        $body = ['title' => $payroll->title, 'payroll_frequency' => 'monthly', 'pay_period_start' => '2030-05-01', 'pay_period_end' => '2030-05-31',
            'pay_date' => '2030-06-01', 'notes' => null, 'status' => 'completed', 'is_payroll_paid' => 'unpaid'];
        $r = $this->put(route('hrm.payrolls.update', $payroll->id), $body); $r->assertSessionHas('error'); $this->assertStringContainsString('HR item', session('error'));
        $this->assertNotSame('completed', $payroll->fresh()->status, 'completing is refused while an HR item is unposted');

        $r = $this->patch(route('hrm.payroll-entries.pay', $entry->id)); $r->assertSessionHas('error'); $this->assertStringContainsString('HR item', session('error'));
        $this->assertNotSame('paid', $entry->fresh()->status, 'paying this employee is refused too');

        // Not the same employee / not due in this period: no block.
        $this->assertSame(0, app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)->unpostedForPayroll($this->company->id, $payroll->id, '2030-05-31', $this->emp()->user_id));
        $late->update(['period_date' => '2030-06-30']);
        $this->put(route('hrm.payrolls.update', $payroll->id), $body)->assertSessionHas('success');
        $this->assertSame('completed', $payroll->fresh()->status);
    }

    public function test_deleting_and_rerunning_a_payroll_picks_up_the_late_item(): void
    {
        $e = $this->emp();
        $entry = $this->payslip($e);
        $late = $this->item($e->id, 'loan_instalment', 120, 'Approved after the run');
        $svc = app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class);
        $this->assertSame(1, $svc->unpostedForPayroll($this->company->id, $entry->payroll_id, '2030-05-31'));
        $this->assertSame(0, $svc->unpostedForPayroll($this->company->id + 999999, $entry->payroll_id, '2030-05-31'), 'another company sees nothing');

        $slip = $this->payslip($e); // a new run reads the pending item
        $this->assertSame('posted', $late->fresh()->status);
        $this->assertSame(0, $svc->unpostedForPayroll($this->company->id, $slip->payroll_id, '2030-05-31'));
    }

    private function grantPayrollPermissions(): void
    {
        foreach (['edit-payrolls', 'pay-payslip', 'run-payrolls', 'manage-payrolls'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'hrm', 'label' => $name]);
        }
        // The Hrm routes sit behind the module middleware: switch Hrm on for the test company.
        \Illuminate\Support\Facades\DB::table('add_ons')->insertOrIgnore(['module' => 'Hrm', 'name' => 'Hrm', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hrm', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 30]);
        \Illuminate\Support\Facades\DB::table('add_ons')->where('module', 'Hrm')->update(['is_enable' => 1]);
        \Illuminate\Support\Facades\DB::table('user_active_modules')->insert(['user_id' => $this->company->id, 'module' => 'Hrm', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->signIn($this->staff($this->company, ['edit-payrolls', 'pay-payslip', 'run-payrolls']));
    }
}
