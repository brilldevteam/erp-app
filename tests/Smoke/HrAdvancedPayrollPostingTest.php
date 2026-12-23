<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSalaryHistory;
use Workdo\HrAdvanced\Services\Leave\LeaveApprovalService;
use Workdo\HrAdvanced\Services\Leave\LeaveRequestService;
use Workdo\HrAdvanced\Services\Leave\PayrollItemService;
use Workdo\HrAdvanced\Services\Money\MoneySettings;
use Workdo\HrAdvanced\Services\Money\SalaryChangeService;

require_once __DIR__ . '/HrAdvancedLoanSupport.php';

/**
 * HR Advanced: what HR sends to payroll each month - air ticket allowance and salary change adjustments. Runs the REAL Hrm
 * PayrollCalculationService on the scratch database (every change rolled back).
 */
class HrAdvancedPayrollPostingTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedLoanSupport;

    protected function setUp(): void
    {
        parent::setUp();
        $kind = Schema::hasTable('hra_payroll_items') ? DB::selectOne("SELECT CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hra_payroll_items' AND COLUMN_NAME = 'kind'") : null;
        if (!$kind || (int) $kind->len < 30 || !Permission::where('name', 'view-hra-loans')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations (up to 2026_12_29_000001) first.');
        }
        $this->bootLoanTest();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ----------------------------------------------------------- helpers

    private function days(string $ym): array
    {
        $first = Carbon::parse($ym . '-01');
        $days = [];
        for ($d = $first->copy(); $d <= $first->copy()->endOfMonth(); $d->addDay()) {
            if (!in_array((int) $d->format('w'), [0, 6], true)) {
                $days[] = $d->format('Y-m-d');
            }
        }

        return $days;
    }

    private function payslip($employee, string $ym): PayrollEntry
    {
        $first = Carbon::parse($ym . '-01');
        $payroll = Payroll::create(['title' => 'HRA posting ' . uniqid(), 'payroll_frequency' => 'monthly', 'pay_period_start' => $first->toDateString(),
            'pay_period_end' => $first->copy()->endOfMonth()->toDateString(), 'pay_date' => $first->copy()->addMonth()->toDateString(), 'status' => 'draft',
            'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        app(\Workdo\Hrm\Services\PayrollCalculationService::class)->processEmployeePayroll(
            $payroll, $employee, $this->days($ym), $first, $first->copy()->endOfMonth(), $first->copy()->addMonth()->addDay()->toDateString()
        );

        return PayrollEntry::where('payroll_id', $payroll->id)->where('employee_id', $employee->user_id)->firstOrFail();
    }

    private function annual(\Workdo\Hrm\Models\Employee $e, array $extra = [], string $start = '2030-03-04', string $end = '2030-03-08'): HrLeaveDetail
    {
        $handover = $this->emp();
        $data = $extra + [
            'employee_id' => $e->id, 'kind' => 'annual', 'start_date' => $start, 'end_date' => $end, 'reason' => 'Test',
            'handover_to_employee_id' => $handover->id, 'conditions_accepted' => true, 'ticket_option' => 'allowance', 'ticket_allowance_amount' => 800,
        ];

        return app(LeaveRequestService::class)->create($this->company->id, $this->company, $data)['detail'];
    }

    private function approveLeave(HrLeaveDetail $d): HrLeaveDetail
    {
        return app(LeaveApprovalService::class)->approve($this->company->id, $this->company, $d->leave_application_id);
    }

    private function tickets(HrLeaveDetail $d)
    {
        return HrPayrollItem::forCompany($this->company->id)->where('leave_application_id', $d->leave_application_id)->where('kind', 'ticket_allowance');
    }

    private function history(int $employeeId, string $date, float $basic): HrSalaryHistory
    {
        return HrSalaryHistory::createForCompany($this->company->id, ['employee_id' => $employeeId, 'effective_date' => $date, 'basic_salary' => $basic]);
    }

    private function adjustments(int $employeeId)
    {
        return HrPayrollItem::forCompany($this->company->id)->where('employee_id', $employeeId)->where('source_type', 'salary_history')->where('status', '!=', 'cancelled')->orderBy('period_date')->get();
    }

    private function sync(int $employeeId): array
    {
        return app(SalaryChangeService::class)->syncEmployee($this->company->id, $employeeId);
    }

    // ----------------------------------------------------------- ticket allowance

    public function test_ticket_allowance_item_is_created_once_with_amount_label_and_next_salary_month(): void
    {
        $e = $this->emp();
        $d = $this->approveLeave($this->annual($e));

        $items = $this->tickets($d)->get();
        $this->assertCount(1, $items);
        $item = $items->first();
        $this->assertSame('pending', $item->status);
        $this->assertEquals(800, $item->amount);
        $this->assertSame('Air ticket allowance', $item->label);
        $this->assertSame('leave', $item->source_type);
        $this->assertSame($d->id, (int) $item->source_id);
        $this->assertSame('2030-04-01', $item->period_date->format('Y-m-d'), 'next_salary = first payroll month after the leave starts');

        // saving the HR section again (or any re-sync) never creates a second item
        app(LeaveApprovalService::class)->updateHr($this->company->id, $this->company, $d->leave_application_id, ['hr_paid_days' => 5, 'hr_unpaid_days' => 0]);
        app(PayrollItemService::class)->syncLeaveItems($d->fresh());
        $this->assertSame(1, $this->tickets($d)->count());
    }

    public function test_ticket_timing_setting_advance_makes_it_due_now_and_is_validated(): void
    {
        $this->assertSame('next_salary', MoneySettings::ticketPayTiming($this->company->id));
        MoneySettings::save($this->company->id, ['ticket_pay_timing' => 'advance']);
        $e = $this->emp();
        $d = $this->approveLeave($this->annual($e, [], '2030-09-02', '2030-09-06'));
        $item = $this->tickets($d)->first();
        $this->assertSame(now()->toDateString(), $item->period_date->format('Y-m-d'));
        $this->assertTrue(app(PayrollItemService::class)->pending($this->company->id, $e->id, now())->contains('id', $item->id));

        // the settings page takes only the two words
        $this->put(route('hra.money-settings.update'), ['ticket_pay_timing' => 'whenever'])->assertSessionHasErrors('ticket_pay_timing');
        $this->put(route('hra.money-settings.update'), ['ticket_pay_timing' => 'next_salary'])->assertSessionHasNoErrors();
        $this->assertSame('next_salary', MoneySettings::ticketPayTiming($this->company->id));
        $props = $this->get(route('hra.money-settings.index'), ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->json('props');
        $this->assertSame('select', $props['meta']['ticket_pay_timing']['type']);
        $this->assertSame(['next_salary', 'advance'], $props['meta']['ticket_pay_timing']['options']);
    }

    public function test_no_ticket_item_without_allowance_or_amount_and_imported_history_is_skipped(): void
    {
        $e = $this->emp();
        $company = $this->approveLeave($this->annual($e, ['ticket_option' => 'company', 'ticket_allowance_amount' => null], '2030-03-04', '2030-03-08'));
        $this->assertSame(0, $this->tickets($company)->count());

        $d = $this->approveLeave($this->annual($e, [], '2030-04-01', '2030-04-05'));
        $this->assertSame(1, $this->tickets($d)->count());
        // amount zero or missing -> the pending item is cancelled, nothing is created
        $d->forceFill(['ticket_allowance_amount' => 0])->save();
        app(PayrollItemService::class)->syncLeaveItems($d->fresh());
        $this->assertSame(0, $this->tickets($d)->where('status', '!=', 'cancelled')->count());
        $d->forceFill(['ticket_allowance_amount' => null])->save();
        $this->assertNull(app(PayrollItemService::class)->syncTicketAllowance($d->fresh()));

        $imported = $this->approveLeave($this->annual($e, [], '2030-05-06', '2030-05-10'));
        $this->tickets($imported)->delete();
        $imported->forceFill(['is_imported' => true])->save();
        $this->assertNull(app(PayrollItemService::class)->syncTicketAllowance($imported->fresh()));
    }

    public function test_ticket_item_is_cancelled_with_the_leave_but_not_once_payroll_used_it(): void
    {
        $e = $this->emp();
        $d = $this->approveLeave($this->annual($e));
        app(LeaveApprovalService::class)->cancel($this->company->id, $this->company, $d->leave_application_id, 'Plans changed');
        $this->assertSame(0, $this->tickets($d)->where('status', '!=', 'cancelled')->count());
        $this->assertSame(1, $this->tickets($d)->where('status', 'cancelled')->count());

        $d2 = $this->approveLeave($this->annual($e, [], '2030-06-03', '2030-06-07'));
        app(PayrollItemService::class)->markPosted($this->company->id, $this->tickets($d2)->pluck('id')->all(), 99);
        try {
            app(LeaveApprovalService::class)->cancel($this->company->id, $this->company, $d2->leave_application_id, 'Too late');
            $this->fail('A leave whose ticket allowance was paid cannot be cancelled here.');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('state', $ex->errors());
        }
        $this->assertSame('posted', $this->tickets($d2)->first()->status);
    }

    public function test_ticket_allowance_is_paid_through_the_hrm_payroll_run_once(): void
    {
        $e = $this->emp();
        $base = $this->payslip($this->emp(), '2030-03');
        $d = $this->approveLeave($this->annual($e)); // due 2030-04-01

        $march = $this->payslip($e, '2030-03');
        $this->assertEqualsWithDelta((float) $base->total_allowances, (float) $march->total_allowances, 0.001, 'not due in the leave month');
        $this->assertSame('pending', $this->tickets($d)->first()->status);

        $april = $this->payslip($e, '2030-04');
        $this->assertEqualsWithDelta((float) $base->total_allowances + 800, (float) $april->total_allowances, 0.01);
        $this->assertArrayHasKey('Air ticket allowance', (array) $april->allowances_breakdown);
        $this->assertSame('posted', $this->tickets($d)->first()->status);
        $this->assertSame(0.0, round((float) $april->unpaid_leave_days - (float) $base->unpaid_leave_days, 4), 'a money item is not an unpaid day');

        $may = $this->payslip($e, '2030-05');
        $this->assertArrayNotHasKey('Air ticket allowance', (array) $may->allowances_breakdown, 'paid once only');
    }

    // ----------------------------------------------------------- salary changes

    public function test_increase_when_the_record_already_holds_the_new_salary_deducts_the_days_before_the_effective_date(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $e = $this->emp(null, ['basic_salary' => 6000]); // HR already updated the employee record
        $this->history($e->id, '2030-01-01', 5000);
        $this->history($e->id, '2030-05-16', 6000);

        $result = $this->sync($e->id);
        $this->assertSame(1, $result['created']);
        $items = $this->adjustments($e->id);
        $this->assertCount(1, $items);
        $this->assertSame('salary_adjustment_deduct', $items[0]->kind);
        $this->assertEquals(483.87, (float) $items[0]->amount); // 1000 x 15 / 31
        $this->assertSame('2030-05-31', $items[0]->period_date->format('Y-m-d'));
        $this->assertSame('salary_history', $items[0]->source_type);

        // idempotent
        $again = $this->sync($e->id);
        $this->assertSame(['created' => 0, 'updated' => 0, 'cancelled' => 0], $again);
        $this->assertCount(1, $this->adjustments($e->id));

        $same = $this->emp(null, ['basic_salary' => 6000]);
        $base = $this->payslip($same, '2030-05');
        $slip = $this->payslip($e, '2030-05');
        $this->assertEqualsWithDelta((float) $base->net_pay - 483.87, (float) $slip->net_pay, 0.02);
        $this->assertArrayHasKey('Salary adjustment 2030-05', (array) $slip->loans_breakdown);
        $this->assertSame('posted', $this->adjustments($e->id)[0]->status);
        $this->assertSame(0, $this->sync($e->id)['created']);
    }

    public function test_increase_when_the_record_still_holds_the_old_salary_pays_the_days_from_the_effective_date_and_follows_a_later_record_update(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $e = $this->emp(null, ['basic_salary' => 5000]);
        $this->history($e->id, '2030-01-01', 5000);
        $this->history($e->id, '2030-05-16', 6000);

        $this->sync($e->id);
        $item = $this->adjustments($e->id)->first();
        $this->assertSame('salary_adjustment_pay', $item->kind);
        $this->assertEquals(516.13, (float) $item->amount); // 1000 x 16 / 31

        // HR now updates the employee record: the pending item flips to the deduction, so the salary is never paid twice
        $e->update(['basic_salary' => 6000]);
        $result = $this->sync($e->id);
        $this->assertSame(1, $result['updated']);
        $item = $this->adjustments($e->id)->first();
        $this->assertSame('salary_adjustment_deduct', $item->kind);
        $this->assertEquals(483.87, (float) $item->amount);

        // and if the record matches the history exactly from the first of the month nothing is left to adjust
        $e->update(['basic_salary' => 5000]);
        $this->sync($e->id);
        $this->assertSame('salary_adjustment_pay', $this->adjustments($e->id)->first()->kind);

        // paid through the run: the lazy sync inside the Hrm hook creates/refreshes it, the payslip carries it once
        $base = $this->payslip($this->emp(null, ['basic_salary' => 5000]), '2030-05');
        $slip = $this->payslip($e, '2030-05');
        $this->assertEqualsWithDelta((float) $base->net_pay + 516.13, (float) $slip->net_pay, 0.02);
        $this->assertArrayHasKey('Salary adjustment 2030-05', (array) $slip->allowances_breakdown);
        $this->assertSame('posted', $this->adjustments($e->id)->first()->status);
    }

    public function test_the_payroll_run_itself_refreshes_the_adjustment_before_reading_it(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $e = $this->emp(null, ['basic_salary' => 6000]);
        $this->history($e->id, '2030-01-01', 5000);
        $this->history($e->id, '2030-05-16', 6000);
        $this->assertCount(0, $this->adjustments($e->id), 'nothing synced yet');

        $base = $this->payslip($this->emp(null, ['basic_salary' => 6000]), '2030-05');
        $slip = $this->payslip($e, '2030-05');
        $this->assertEqualsWithDelta((float) $base->net_pay - 483.87, (float) $slip->net_pay, 0.02);
    }

    public function test_decrease_is_the_mirror_image(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $stillOld = $this->emp(null, ['basic_salary' => 6000]);
        $this->history($stillOld->id, '2030-01-01', 6000);
        $this->history($stillOld->id, '2030-05-16', 5000);
        $this->sync($stillOld->id);
        $item = $this->adjustments($stillOld->id)->first();
        $this->assertSame('salary_adjustment_deduct', $item->kind);
        $this->assertEquals(516.13, (float) $item->amount);

        $already = $this->emp(null, ['basic_salary' => 5000]);
        $this->history($already->id, '2030-01-01', 6000);
        $this->history($already->id, '2030-05-16', 5000);
        $this->sync($already->id);
        $item = $this->adjustments($already->id)->first();
        $this->assertSame('salary_adjustment_pay', $item->kind);
        $this->assertEquals(483.87, (float) $item->amount);
    }

    public function test_a_change_on_the_first_of_the_month_with_the_new_salary_stored_needs_no_adjustment_and_single_rows_or_equal_basics_never_do(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $first = $this->emp(null, ['basic_salary' => 6000]);
        $this->history($first->id, '2030-01-01', 5000);
        $this->history($first->id, '2030-05-01', 6000);
        $this->assertSame(0, $this->sync($first->id)['created']);

        $single = $this->emp(null, ['basic_salary' => 6000]);
        $this->history($single->id, '2030-05-16', 6000);
        $this->assertSame(0, $this->sync($single->id)['created']);

        $equal = $this->emp(null, ['basic_salary' => 5000]);
        $this->history($equal->id, '2030-01-01', 5000);
        $this->history($equal->id, '2030-05-16', 5000);
        $this->assertSame(0, $this->sync($equal->id)['created']);
    }

    public function test_rows_older_than_twelve_months_are_ignored(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $e = $this->emp(null, ['basic_salary' => 5000]); // record never updated
        $this->history($e->id, '2028-01-01', 5000);
        $this->history($e->id, '2028-06-16', 6000);
        $this->assertSame(0, $this->sync($e->id)['created']);
        $this->assertSame(['employees' => 0, 'created' => 0, 'updated' => 0, 'cancelled' => 0], app(SalaryChangeService::class)->syncCompany($this->company->id));
    }

    public function test_a_change_after_the_month_was_paid_becomes_arrears_in_the_next_payroll(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $e = $this->emp(null, ['basic_salary' => 5000]);
        $paidApril = $this->payslip($e, '2030-04'); // April was paid with 5000 before HR recorded the change
        $this->assertEquals(5000, (float) $paidApril->basic_salary);
        $this->history($e->id, '2030-01-01', 5000);
        $this->history($e->id, '2030-04-10', 6000); // retroactive increase, employee record still 5000

        $result = app(SalaryChangeService::class)->syncCompany($this->company->id);
        $this->assertSame(2, $result['created']);
        $items = $this->adjustments($e->id);
        $this->assertCount(2, $items);
        $this->assertSame('2030-04-30', $items[0]->period_date->format('Y-m-d'));
        $this->assertSame('salary_adjustment_pay', $items[0]->kind);
        $this->assertEquals(700.00, (float) $items[0]->amount); // 5000 paid, 5700 due: 1000 x 21 / 30
        $this->assertSame('2030-05-31', $items[1]->period_date->format('Y-m-d'));
        $this->assertEquals(1000.00, (float) $items[1]->amount); // May: whole month at the new salary

        $base = $this->payslip($this->emp(null, ['basic_salary' => 5000]), '2030-05');
        $may = $this->payslip($e, '2030-05');
        $this->assertEqualsWithDelta((float) $base->net_pay + 1700, (float) $may->net_pay, 0.02);
        $this->assertSame(['posted', 'posted'], $this->adjustments($e->id)->pluck('status')->all());
        $this->assertSame(0, app(SalaryChangeService::class)->syncCompany($this->company->id)['created']);
    }

    public function test_the_command_syncs_and_is_scheduled(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $e = $this->emp(null, ['basic_salary' => 6000]);
        $this->history($e->id, '2030-01-01', 5000);
        $this->history($e->id, '2030-05-16', 6000);
        $this->assertSame(0, Artisan::call('hra:salary-sync', ['--company' => (string) $this->company->id]));
        $this->assertCount(1, $this->adjustments($e->id));
        $this->assertSame(2, Artisan::call('hra:salary-sync', ['--company' => 'abc']));
        $scheduled = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->contains(fn ($ev) => str_contains((string) $ev->command, 'hra:salary-sync'));
        $this->assertTrue($scheduled, 'hra:salary-sync is scheduled');
    }

    public function test_other_companies_data_is_never_touched_and_kinds_are_registered(): void
    {
        Carbon::setTestNow('2030-05-20 10:00:00');
        $this->assertContains('ticket_allowance', HrPayrollItem::MONEY_PAYMENTS);
        $this->assertContains('salary_adjustment_pay', HrPayrollItem::MONEY_PAYMENTS);
        $this->assertContains('salary_adjustment_deduct', HrPayrollItem::MONEY_DEDUCTIONS);
        foreach (['ticket_allowance', 'salary_adjustment_pay', 'salary_adjustment_deduct'] as $kind) {
            $this->assertContains($kind, HrPayrollItem::KINDS);
        }
        $foreign = $this->emp($this->other, ['basic_salary' => 6000]);
        HrSalaryHistory::createForCompany($this->other->id, ['employee_id' => $foreign->id, 'effective_date' => '2030-01-01', 'basic_salary' => 5000]);
        HrSalaryHistory::createForCompany($this->other->id, ['employee_id' => $foreign->id, 'effective_date' => '2030-05-16', 'basic_salary' => 6000]);
        $this->assertSame(0, app(SalaryChangeService::class)->syncCompany($this->company->id)['employees']);
        $this->assertSame(0, app(SalaryChangeService::class)->syncEmployee($this->company->id, $foreign->id)['created']);
        $this->assertSame(1, app(SalaryChangeService::class)->syncEmployee($this->other->id, $foreign->id)['created']);
    }

    // ----------------------------------------------------------- payroll hand-over rules

    public function test_pending_items_stay_pending_until_a_payroll_takes_them_and_the_new_kinds_are_not_unpaid_days(): void
    {
        $e = $this->emp();
        $future = HrPayrollItem::createForCompany($this->company->id, ['employee_id' => $e->id, 'kind' => 'ticket_allowance', 'quantity' => 1, 'amount' => 100,
            'label' => 'Air ticket allowance', 'source_type' => 'test', 'source_id' => 1, 'period_date' => '2030-07-01', 'status' => 'pending']);
        $this->payslip($e, '2030-05');
        $this->assertSame('pending', $future->fresh()->status, 'an item dated after the period is not taken');
        $this->assertCount(1, app(PayrollItemService::class)->pending($this->company->id, $e->id, '2030-07-31'));
        // the leave based payroll block only concerns leaves; money items never block a run
        $this->assertSame([], app(PayrollItemService::class)->blockingForPeriod($this->company->id, '2030-05-01', '2030-05-31'));
    }
}
