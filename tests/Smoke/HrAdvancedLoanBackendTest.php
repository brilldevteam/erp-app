<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrAuditLog;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanEvent;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;
use Workdo\HrAdvanced\Services\Leave\PayrollItemService;
use Workdo\HrAdvanced\Services\Money\EndOfServiceCalculator;
use Workdo\HrAdvanced\Services\Money\LoanAdjustmentService;
use Workdo\HrAdvanced\Services\Money\LoanBalanceService;
use Workdo\HrAdvanced\Services\Money\LoanPayrollService;
use Workdo\HrAdvanced\Services\Money\LoanPolicyService;
use Workdo\HrAdvanced\Services\Money\LoanService;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

require_once __DIR__ . '/HrAdvancedLoanSupport.php';

/** HR Advanced Release 4: loans (record, schedule, payroll hand-off, adjustments, balances, end-of-service estimate). Scratch database only. */
class HrAdvancedLoanBackendTest extends TestCase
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

    private function svc(): LoanService
    {
        return app(LoanService::class);
    }

    private function adj(): LoanAdjustmentService
    {
        return app(LoanAdjustmentService::class);
    }

    // ----------------------------------------------------------- creation from the form

    public function test_final_approval_of_a_loan_form_creates_the_loan_once_with_its_schedule_and_first_payroll_item(): void
    {
        $e = $this->emp(null, ['basic_salary' => 5000, 'date_of_joining' => now()->subYears(3)->toDateString()]);
        $form = $this->submitForm($this->loanForm($e, ['loan_amount' => 3000, 'monthly_installment' => 300]));
        $this->assertSame(0, HrLoan::forCompany($this->company->id)->count());
        $this->approveAll($form, ['hr_manager' => ['approved_amount' => 2500]]);

        $loan = HrLoan::forCompany($this->company->id)->where('form_request_id', $form->id)->firstOrFail();
        $this->assertSame('active', $loan->status);
        $this->assertEquals(2500.0, (float) $loan->approved_amount);
        $this->assertEquals(300.0, (float) $loan->monthly_instalment);
        $this->assertSame(9, $loan->instalment_count);
        $this->assertSame(Carbon::now()->addMonthNoOverflow()->startOfMonth()->toDateString(), $loan->start_month->format('Y-m-d'));
        $this->assertEquals(2500.0, (float) $loan->balance);
        $this->assertNotNull($loan->consent_at);
        $this->assertSame($loan->id, $form->fresh()->data['result']['loan_id']);
        $this->assertEquals(2500.0, (float) $form->fresh()->data['result']['approved_amount']);

        $rows = HrLoanInstalment::where('loan_id', $loan->id)->orderBy('sequence')->get();
        $this->assertCount(9, $rows);
        $this->assertEquals(100.0, (float) $rows->last()->amount, 'the last instalment is the remainder');
        $this->assertEquals(2500.0, round((float) $rows->sum('amount'), 2));

        // One pending payroll item: the next unpaid due month only.
        $items = $this->pendingItems($loan);
        $this->assertCount(1, $items);
        $this->assertEquals(300.0, (float) $items[0]->amount);
        $this->assertSame('Loan instalment 1/9', $items[0]->label);
        $this->assertSame('loan_instalment', $items[0]->source_type);
        $this->assertSame($rows[0]->id, (int) $items[0]->source_id);
        $this->assertSame($loan->start_month->copy()->endOfMonth()->toDateString(), $items[0]->period_date->format('Y-m-d'));
        $this->assertSame('posted', $rows[0]->status);
        $this->assertSame('created', HrLoanEvent::where('loan_id', $loan->id)->value('action'));

        // Idempotent per form: a second call returns the same loan and creates nothing.
        $again = $this->svc()->createFromForm($form->fresh(), $this->company);
        $this->assertSame($loan->id, $again->id);
        $this->assertSame(1, HrLoan::forCompany($this->company->id)->count());
        $this->assertSame(9, HrLoanInstalment::where('loan_id', $loan->id)->count());
        $this->assertCount(1, $this->pendingItems($loan));
    }

    public function test_the_gm_amount_wins_over_the_hr_manager_amount_and_the_instalment_never_exceeds_it(): void
    {
        $e = $this->emp();
        $form = $this->submitForm($this->loanForm($e, ['loan_amount' => 9000, 'monthly_installment' => 500]));
        $this->approveAll($form, ['hr_manager' => ['approved_amount' => 8000], 'gm' => ['approved_amount' => 400]]);
        $loan = HrLoan::forCompany($this->company->id)->where('form_request_id', $form->id)->firstOrFail();
        $this->assertEquals(400.0, (float) $loan->approved_amount);
        $this->assertEquals(400.0, (float) $loan->monthly_instalment);
        $this->assertSame(1, $loan->instalment_count);
    }

    // ----------------------------------------------------------- limits

    public function test_limits_come_from_company_settings_and_nothing_is_checked_when_a_setting_is_empty(): void
    {
        $cid = $this->company->id;
        $e = $this->emp(null, ['basic_salary' => 1000, 'date_of_joining' => now()->subYears(2)->toDateString()]);
        $policy = app(LoanPolicyService::class);

        // Defaults: 24 instalments, one open loan, 6 months of service. No amount limits.
        $this->assertSame([], $policy->check($cid, $e, 100000, 5000));
        $codes = fn (array $v) => array_column($v, 'code');
        $this->assertContains('max_instalments', $codes($policy->check($cid, $e, 3000, 100)));

        MoneySettings::save($cid, ['loan_max_amount' => 2000, 'loan_max_basic_multiple' => 1.5, 'loan_max_eos_share_percent' => 10, 'loan_min_service_months' => 36]);
        $found = $codes($policy->check($cid, $e, 5000, 1000));
        foreach (['max_amount', 'max_basic_multiple', 'max_eos_share', 'min_service'] as $code) {
            $this->assertContains($code, $found);
        }
        // Clearing a limit switches the rule off again.
        MoneySettings::save($cid, ['loan_max_amount' => null, 'loan_max_basic_multiple' => null, 'loan_max_eos_share_percent' => null, 'loan_min_service_months' => 0]);
        $this->assertSame([], $policy->check($cid, $e, 5000, 1000));

        // Nonsense numbers are refused whatever the settings say.
        $this->assertSame(['invalid_instalment'], array_unique($codes($policy->check($cid, $e, 100, 0))));
        $this->assertSame(['invalid_instalment'], array_unique($codes($policy->check($cid, $e, 100, 500))));
        // Unknown joining date or salary: the rules that need them are skipped.
        $bare = $this->emp(null, ['basic_salary' => null]);
        MoneySettings::save($cid, ['loan_min_service_months' => 12, 'loan_max_basic_multiple' => 1]);
        $this->assertSame([], $policy->check($cid, $bare, 5000, 500));
    }

    public function test_violations_at_request_time_are_field_errors_and_the_one_open_loan_rule_uses_real_loans(): void
    {
        $e = $this->emp();
        MoneySettings::save($this->company->id, ['loan_max_amount' => 1000]);
        $this->assertField('data.request.loan_amount', fn () => $this->submitForm($this->loanForm($e, ['loan_amount' => 3000, 'monthly_installment' => 500])));
        $this->assertField('data.request.monthly_installment', fn () => $this->submitForm($this->loanForm($e, ['loan_amount' => 500, 'monthly_installment' => 900])));
        MoneySettings::save($this->company->id, ['loan_max_amount' => null]);
        $this->assertField('data.request.monthly_installment', fn () => $this->submitForm($this->loanForm($e, ['loan_amount' => 30000, 'monthly_installment' => 100])));

        $this->submitForm($this->loanForm($e, ['loan_amount' => 600, 'monthly_installment' => 100]));  // a pending form is not a loan yet
        $this->makeLoan($e, 600, 100);
        $this->assertField('data.request.loan_amount', fn () => $this->submitForm($this->loanForm($e, ['loan_amount' => 600, 'monthly_installment' => 100])));
        MoneySettings::save($this->company->id, ['loan_one_open_at_a_time' => false]);
        $this->assertSame('submitted', $this->submitForm($this->loanForm($e, ['loan_amount' => 600, 'monthly_installment' => 100]))->status);
    }

    public function test_at_final_approval_violations_refuse_unless_the_approver_overrides_with_a_reason(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $form = $this->submitForm($this->loanForm($e, ['loan_amount' => 3000, 'monthly_installment' => 300]));
        MoneySettings::save($cid, ['loan_max_amount' => 1000]); // the limit changed after the request was made

        // Refused: the whole approval rolls back, no loan exists.
        $this->assertField('override_reason', fn () => $this->approveAll($form, ['hr_manager' => ['approved_amount' => 2500]]));
        $this->assertSame(0, HrLoan::forCompany($cid)->count());
        $this->assertNotSame('approved', $form->fresh()->status);

        // An approver without the override permission is refused outright.
        $data = $form->fresh()->data;
        $data['hr_manager']['approved_amount'] = 2500;
        $form->forceFill(['data' => $data])->save();
        $nobody = $this->staff($this->company, ['view-hra-loans']);
        $this->assertField('form', fn () => $this->svc()->createFromForm($form->fresh(), $nobody, ['override_reason' => 'please']));
        $this->assertSame(0, HrLoan::forCompany($cid)->count());

        // With the permission and a reason the loan is created and the reason is kept in the event.
        $this->approveAll($form, ['hr_manager' => ['approved_amount' => 2500]], ['override_reason' => 'GM agreed by phone']);
        $loan = HrLoan::forCompany($cid)->where('form_request_id', $form->id)->firstOrFail();
        $event = HrLoanEvent::where('loan_id', $loan->id)->where('action', 'created')->firstOrFail();
        $this->assertStringContainsString('GM agreed by phone', (string) $event->reason);
        $this->assertStringContainsString('max_amount', (string) $event->reason);
    }

    // ----------------------------------------------------------- payroll hand-off

    public function test_payroll_deducts_instalments_the_balance_follows_and_the_loan_closes_at_zero(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 900, 300);
        $this->assertCount(1, $this->pendingItems($loan));

        $this->runPayroll($e);                       // payroll of month 1
        $result = app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $this->assertSame(1, $result['paid']);
        $loan = $loan->fresh();
        $this->assertEquals(600.0, (float) $loan->balance);
        $this->assertSame('active', $loan->status);
        $this->assertSame('paid', HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 1)->value('status'));
        $this->assertSame('payroll_posted', HrLoanEvent::where('loan_id', $loan->id)->orderByDesc('id')->value('action'));
        // The next instalment now has its pending item (month 2), and nothing further ahead.
        $this->assertCount(1, $this->pendingItems($loan));
        $this->assertSame(2, (int) HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'posted')->value('sequence'));

        // Month 2 and 3: payroll runs on the period end; simulate by deducting what is pending.
        HrPayrollItem::forCompany($this->company->id)->where('status', 'pending')->update(['period_date' => now()->subDay()->toDateString()]);
        $this->runPayroll($e, 900002);
        app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $this->assertEquals(300.0, (float) $loan->fresh()->balance);
        HrPayrollItem::forCompany($this->company->id)->where('status', 'pending')->update(['period_date' => now()->subDay()->toDateString()]);
        $this->runPayroll($e, 900003);
        app(LoanPayrollService::class)->syncFromPayroll($this->company->id);

        $loan = $loan->fresh();
        $this->assertEquals(0.0, (float) $loan->balance);
        $this->assertSame('closed', $loan->status);
        $this->assertNotNull($loan->closed_at);
        $this->assertSame(3, HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'paid')->count());
        // Items stop: nothing pending, and more syncs create nothing.
        app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $this->assertCount(0, $this->pendingItems($loan));
        $this->assertSame(3, HrPayrollItem::forCompany($this->company->id)->where('employee_id', $e->id)->count());
        $this->assertEquals(0.0, $this->svc()->openBalance($this->company->id, $e->id));
    }

    public function test_a_deleted_payroll_reverses_the_instalment_and_reopens_a_closed_loan(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 300, 300);
        $item = $this->pendingItems($loan)->first();
        $this->runPayroll($e);
        app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $this->assertSame('closed', $loan->fresh()->status);

        // Hrm frees the items of a deleted payroll (back to pending).
        $item->fresh()->forceFill(['status' => 'pending', 'payroll_id' => null, 'posted_at' => null])->save();
        $result = app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $this->assertSame(1, $result['reversed']);
        $loan = $loan->fresh();
        $this->assertSame('active', $loan->status);
        $this->assertNull($loan->closed_at);
        $this->assertEquals(300.0, (float) $loan->balance);
        $instalment = HrLoanInstalment::where('loan_id', $loan->id)->firstOrFail();
        $this->assertSame('posted', $instalment->status);
        $this->assertNull($instalment->paid_at);
        $this->assertSame('payroll_reversed', HrLoanEvent::where('loan_id', $loan->id)->orderByDesc('id')->value('action'));
        $this->assertCount(1, $this->pendingItems($loan), 'the freed item is the live one again, no duplicate');
    }

    public function test_unpaid_overdue_instalments_are_carried_over_as_pending_items(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 1200, 300, Carbon::now()->subMonths(2)->startOfMonth());
        $items = $this->pendingItems($loan);
        $this->assertCount(3, $items, 'two overdue months and the current one, nothing further ahead');
        $this->assertEquals(900.0, round((float) $items->sum('amount'), 2));
        $pending = app(PayrollItemService::class)->pending($this->company->id, $e->id, now()->endOfMonth())->where('kind', 'loan_instalment');
        $this->assertCount(3, $pending, 'a payroll run for this month deducts the arrears too');
        // Running the sync again creates no duplicates.
        app(LoanPayrollService::class)->sync($loan);
        $this->assertCount(3, $this->pendingItems($loan));
    }

    public function test_the_daily_command_reconciles_and_creates_items(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 600, 300);
        $this->runPayroll($e);
        $this->assertSame(0, Artisan::call('hra:loan-sync', ['--company' => $this->company->id]));
        $this->assertSame('paid', HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 1)->value('status'));
        $this->assertEquals(300.0, (float) $loan->fresh()->balance);
        $this->assertCount(1, $this->pendingItems($loan));
        $this->assertSame(2, Artisan::call('hra:loan-sync', ['--company' => 'abc']));
    }

    // ----------------------------------------------------------- adjustments

    public function test_skip_extends_the_schedule_cancels_the_item_and_is_logged(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 1200, 300);
        $first = HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 1)->firstOrFail();
        $item = $this->pendingItems($loan)->first();

        $this->assertField('reason', fn () => $this->adj()->skip($this->company->id, $this->company, $loan->id, $first->id, '  '));
        $this->adj()->skip($this->company->id, $this->company, $loan->id, $first->id, 'Employee on leave');

        $first = $first->fresh();
        $this->assertSame('skipped', $first->status);
        $this->assertSame('cancelled', $item->fresh()->status);
        $rows = HrLoanInstalment::where('loan_id', $loan->id)->orderBy('sequence')->get();
        $this->assertCount(5, $rows);
        $this->assertSame('scheduled', $rows->last()->status);
        $this->assertSame($loan->start_month->copy()->addMonthsNoOverflow(4)->toDateString(), $rows->last()->due_month->format('Y-m-d'));
        $active = $rows->whereNotIn('status', ['skipped', 'cancelled']);
        $this->assertEquals(1200.0, round((float) $active->sum('amount'), 2), 'the schedule still adds up to the loan');
        $this->assertEquals(1200.0, (float) $loan->fresh()->balance);
        // The next instalment (2) is now the one handed to payroll.
        $pending = $this->pendingItems($loan);
        $this->assertCount(1, $pending);
        $this->assertSame($rows[1]->id, (int) $pending[0]->source_id);
        $event = HrLoanEvent::where('loan_id', $loan->id)->where('action', 'skip')->firstOrFail();
        $this->assertSame($this->company->id, (int) $event->actor_user_id);
        $this->assertStringContainsString('Employee on leave', (string) $event->reason);
        $this->assertTrue(HrAuditLog::where('auditable_type', 'hra_loan')->where('auditable_id', $loan->id)->exists());
    }

    public function test_a_deducted_instalment_cannot_be_skipped_or_rescheduled_and_reschedule_rules(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 900, 300);
        $first = HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 1)->firstOrFail();
        $this->runPayroll($e); // payroll used the item; the loan has not been reconciled yet
        $this->assertField('instalment', fn () => $this->adj()->skip($this->company->id, $this->company, $loan->id, $first->id, 'late'));
        $this->assertField('instalment', fn () => $this->adj()->reschedule($this->company->id, $this->company, $loan->id, $first->id, now()->addMonths(3)->format('Y-m'), 'late'));
        $this->assertSame('paid', $first->fresh()->status, 'the adjustment reconciled with payroll first');

        $second = HrLoanInstalment::where('loan_id', $loan->id)->where('sequence', 2)->firstOrFail();
        $this->assertField('due_month', fn () => $this->adj()->reschedule($this->company->id, $this->company, $loan->id, $second->id, now()->subMonths(2)->format('Y-m'), 'x'));
        $this->assertField('due_month', fn () => $this->adj()->reschedule($this->company->id, $this->company, $loan->id, $second->id, 'soon', 'x'));
        $target = now()->addMonths(6)->startOfMonth();
        $this->adj()->reschedule($this->company->id, $this->company, $loan->id, $second->id, $target->format('Y-m'), 'Cash flow');
        $this->assertSame($target->toDateString(), $second->fresh()->due_month->format('Y-m-d'));
        $this->assertTrue(HrLoanEvent::where('loan_id', $loan->id)->where('action', 'reschedule')->exists());
        // The rescheduled instalment is no longer the next one: the third is handed to payroll, the moved one has no item.
        $this->assertSame('scheduled', $second->fresh()->status);
        $this->assertSame(3, (int) HrLoanInstalment::where('id', $this->pendingItems($loan)->first()->source_id)->value('sequence'));
    }

    public function test_early_settlement_through_payroll_is_one_pending_item_for_the_whole_balance(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 1000, 250);
        $this->assertField('via', fn () => $this->adj()->earlySettle($this->company->id, $this->company, $loan->id, 'Leaving', 'cheque'));
        $this->adj()->earlySettle($this->company->id, $this->company, $loan->id, 'Employee wants to close', 'payroll');

        $loan = $loan->fresh();
        $this->assertSame('settled_early', $loan->status);
        $this->assertEquals(1000.0, (float) $loan->balance);
        $items = $this->pendingItems($loan);
        $this->assertCount(1, $items);
        $this->assertEquals(1000.0, (float) $items[0]->amount);
        $this->assertSame('Loan early settlement', $items[0]->label);
        $this->assertSame(4, HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'cancelled')->count());
        $this->assertEquals(1000.0, (float) $this->svc()->openBalance($this->company->id, $e->id), 'an unpaid early settlement is still owed');

        $this->runPayroll($e);
        app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $loan = $loan->fresh();
        $this->assertEquals(0.0, (float) $loan->balance);
        $this->assertSame('settled_early', $loan->status);
        $this->assertNotNull($loan->closed_at);
        $this->assertCount(0, $this->pendingItems($loan));
        $this->assertEquals(0.0, $this->svc()->openBalance($this->company->id, $e->id));
    }

    public function test_early_settlement_in_cash_needs_a_reference_and_closes_at_once(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 800, 200);
        $this->assertField('reference', fn () => $this->adj()->earlySettle($this->company->id, $this->company, $loan->id, 'Paid at cashier', 'cash'));
        $this->adj()->earlySettle($this->company->id, $this->company, $loan->id, 'Paid at cashier', 'cash', 'REC-7781');
        $loan = $loan->fresh();
        $this->assertSame('settled_early', $loan->status);
        $this->assertEquals(0.0, (float) $loan->balance);
        $this->assertCount(0, $this->pendingItems($loan));
        $this->assertSame(4, HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'settled')->count());
        $this->assertStringContainsString('REC-7781', (string) HrLoanEvent::where('loan_id', $loan->id)->where('action', 'early_settle')->value('reason'));
        // A closed loan accepts no more adjustments.
        $this->assertField('loan', fn () => $this->adj()->writeOff($this->company->id, $this->company, $loan->id, 'again'));
    }

    public function test_write_off_needs_the_approval_permission_and_stops_payroll(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 900, 300);
        $manager = $this->staff($this->company, ['manage-hra-loans']);
        $this->expectException(AuthorizationException::class);
        try {
            $this->adj()->writeOff($this->company->id, $manager, $loan->id, 'Uncollectable');
        } finally {
            $this->assertSame('active', $loan->fresh()->status);
        }
    }

    public function test_write_off_closes_the_loan_cancels_items_and_keeps_paid_history(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 900, 300);
        $this->runPayroll($e);
        $this->adj()->writeOff($this->company->id, $this->company, $loan->id, 'Employee absconded');
        $loan = $loan->fresh();
        $this->assertSame('written_off', $loan->status);
        $this->assertEquals(0.0, (float) $loan->balance);
        $this->assertCount(0, $this->pendingItems($loan));
        $this->assertSame(1, HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'paid')->count());
        $this->assertSame(2, HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'written_off')->count());
        $this->assertEquals(600.0, (float) HrLoanEvent::where('loan_id', $loan->id)->where('action', 'write_off')->value('amount'));
        $this->assertEquals(0.0, $this->svc()->openBalance($this->company->id, $e->id));
        // Cancelling is only for a loan nothing was deducted for.
        $other = $this->makeLoan($this->emp(), 300, 100);
        $this->runPayroll(\Workdo\Hrm\Models\Employee::find($other->employee_id));
        $this->assertField('loan', fn () => $this->adj()->cancel($this->company->id, $this->company, $other->id, 'wrong entry'));
        $fresh = $this->makeLoan($this->emp(), 300, 100);
        $this->adj()->cancel($this->company->id, $this->company, $fresh->id, 'wrong entry');
        $this->assertSame('cancelled', $fresh->fresh()->status);
        $this->assertCount(0, $this->pendingItems($fresh));
    }

    /** A real settlement row (the loan links to it with a foreign key). */
    private function realSettlementId(\Workdo\Hrm\Models\Employee $e): int
    {
        $case = \Workdo\HrAdvanced\Models\HrExitCase::createForCompany($this->company->id, [
            'employee_id' => $e->id, 'exit_type' => 'resignation', 'request_date' => now()->toDateString(), 'last_working_day' => now()->addDays(30)->toDateString(), 'status' => 'settlement',
        ]);

        return (int) \Workdo\HrAdvanced\Models\HrSettlement::createForCompany($this->company->id, [
            'exit_case_id' => $case->id, 'employee_id' => $e->id, 'status' => 'draft', 'as_of_date' => now()->toDateString(),
        ])->id;
    }

    public function test_moving_a_loan_to_the_settlement_freezes_it_and_can_be_restored_or_closed(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e, 900, 300);
        [$s77, $s78] = [$this->realSettlementId($e), $this->realSettlementId($this->emp())];
        $s79 = $s77;
        $this->assertEquals(900.0, $this->svc()->openBalance($this->company->id, $e->id));
        $this->assertCount(1, $this->svc()->openLoans($this->company->id, $e->id));

        $this->svc()->markMovedToSettlement($loan, $s77, $this->company);
        $loan = $loan->fresh();
        $this->assertSame('moved_to_settlement', $loan->status);
        $this->assertSame($s77, (int) $loan->settlement_id);
        $this->assertEquals(900.0, (float) $loan->balance);
        $this->assertCount(0, $this->pendingItems($loan));
        $this->assertEquals(0.0, $this->svc()->openBalance($this->company->id, $e->id), 'no longer collected through payroll');
        $this->assertEquals(900.0, app(LoanBalanceService::class)->forEmployee($this->company->id, $e->id)['frozen_balance']);
        // Same settlement again: nothing changes. Another settlement: refused.
        $this->svc()->markMovedToSettlement($loan, $s77, $this->company);
        $this->assertField('loan', fn () => $this->svc()->markMovedToSettlement($loan->fresh(), $s78, $this->company));
        // The sync never creates items for a frozen loan.
        app(LoanPayrollService::class)->syncFromPayroll($this->company->id);
        $this->assertCount(0, $this->pendingItems($loan));

        $this->svc()->restoreFromSettlement($loan->fresh(), $this->company, 'Settlement cancelled');
        $loan = $loan->fresh();
        $this->assertSame('active', $loan->status);
        $this->assertNull($loan->settlement_id);
        $this->assertCount(1, $this->pendingItems($loan));

        $this->svc()->markMovedToSettlement($loan, $s79, $this->company);
        $this->svc()->closeFromSettlement($loan->fresh(), $s79, $this->company);
        $loan = $loan->fresh();
        $this->assertSame('closed', $loan->status);
        $this->assertEquals(0.0, (float) $loan->balance);
        $this->assertSame(3, HrLoanInstalment::where('loan_id', $loan->id)->where('status', 'settled')->count());
        $this->assertCount(0, $this->pendingItems($loan));
        $actions = HrLoanEvent::where('loan_id', $loan->id)->pluck('action')->all();
        foreach (['moved_to_settlement', 'restored', 'settlement_closed'] as $action) {
            $this->assertContains($action, $actions);
        }
    }

    public function test_events_are_append_only(): void
    {
        $e = $this->emp();
        $loan = $this->makeLoan($e);
        $event = HrLoanEvent::where('loan_id', $loan->id)->firstOrFail();
        $this->expectException(\LogicException::class);
        $event->update(['reason' => 'changed']);
    }

    // ----------------------------------------------------------- balances and lookup

    public function test_balance_service_and_the_form_lookup_show_open_balance_and_two_years_of_loans(): void
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $this->assertSame(0, app(LoanBalanceService::class)->forEmployee($cid, $e->id)['open_loans_count']);

        $recent = $this->makeLoan($e, 600, 200);
        $oldStart = Carbon::now()->subYears(4)->startOfMonth();
        $this->makeLoan($e, 1000, 500, $oldStart, ['approved_on' => now()->subYears(3)->toDateString()], [
            ['sequence' => 1, 'due_month' => $oldStart->toDateString(), 'amount' => 500, 'status' => 'paid'],
            ['sequence' => 2, 'due_month' => $oldStart->copy()->addMonth()->toDateString(), 'amount' => 500, 'status' => 'paid'],
        ]);
        $this->runPayroll($e);

        $info = app(LoanBalanceService::class)->forEmployee($cid, $e->id);
        $this->assertEquals(400.0, $info['open_balance']);
        $this->assertSame(1, $info['open_loans_count']);
        $this->assertCount(1, $info['last_two_years'], 'the loan approved three years ago is not in the last two years');
        $this->assertSame($recent->id, $info['last_two_years'][0]['loan_id']);
        $this->assertEquals(600.0, $info['two_years_total']);
        $this->assertNotNull($info['next_instalment']);
        $this->assertEquals(200.0, $info['next_instalment']['amount']);

        $lookup = app(FormLookupService::class);
        $values = $lookup->forEmployee($cid, $e);
        $this->assertEquals(400.0, $values['loan_open_balance']);
        $this->assertSame(1, $values['loan_count_two_years']);
        $this->assertEquals(600.0, $values['loan_total_two_years']);
        $this->assertStringContainsString('600.00', (string) $values['loan_history_two_years']);
        $masked = $lookup->maskFor($values, $this->staff($this->company, []));
        $this->assertStringStartsWith('****', (string) $masked['loan_open_balance']);
        $this->assertStringStartsWith('****', (string) $masked['loan_total_two_years']);
        $this->assertSame(1, $masked['loan_count_two_years']);
        $this->assertSame(400.0, (float) $lookup->maskFor($values, $this->company)['loan_open_balance']);
        // The lookup never errors, even for an unknown employee.
        $this->assertNull($lookup->forEmployee($cid, 999999999)['loan_open_balance']);
    }

    // ----------------------------------------------------------- end of service

    public function test_end_of_service_estimate_follows_the_settings(): void
    {
        $cid = $this->company->id;
        $est = EndOfServiceCalculator::estimate($cid, 3000, '2020-01-01', '2024-01-01');
        $this->assertSame(1461, $est['service_days']);
        $this->assertEqualsWithDelta(1461 / 365, $est['years'], 0.0001);
        $this->assertEqualsWithDelta(3000 / 30 * 21 * round(1461 / 365, 4), $est['amount'], 0.01);
        $this->assertTrue($est['eligible']);
        $this->assertEquals(21.0, $est['days_per_year']);

        // Unpaid days are not service.
        $less = EndOfServiceCalculator::estimate($cid, 3000, '2020-01-01', '2024-01-01', 365);
        $this->assertEqualsWithDelta(1096 / 365, $less['years'], 0.0001);
        $this->assertLessThan($est['amount'], $less['amount']);

        // Under the minimum service nothing is due.
        $short = EndOfServiceCalculator::estimate($cid, 3000, '2024-01-01', '2024-06-01');
        $this->assertFalse($short['eligible']);
        $this->assertEquals(0.0, $short['amount']);
        $this->assertGreaterThan(0, $short['years']);

        // HR changes the numbers.
        MoneySettings::save($cid, ['eos_days_per_year' => 30, 'eos_min_service_days' => 100]);
        $changed = EndOfServiceCalculator::estimate($cid, 3000, '2024-01-01', '2024-06-01');
        $this->assertTrue($changed['eligible']);
        $this->assertEqualsWithDelta(3000 / 30 * 30 * round(152 / 365, 4), $changed['amount'], 0.01);

        // No joining date: zero service, never an error.
        $none = EndOfServiceCalculator::estimate($cid, 3000, null);
        $this->assertFalse($none['eligible']);
        $this->assertSame(0, $none['service_days']);

        // The form lookup uses the same calculator.
        MoneySettings::save($cid, ['eos_days_per_year' => 21, 'eos_min_service_days' => 365]);
        $e = $this->emp(null, ['basic_salary' => 3000, 'date_of_joining' => now()->subYears(2)->toDateString()]);
        $values = app(FormLookupService::class)->forEmployee($cid, $e);
        $this->assertEquals(EndOfServiceCalculator::estimate($cid, 3000, now()->subYears(2)->toDateString())['amount'], $values['eos_estimate']);
    }

    public function test_money_settings_are_editable_company_data_with_a_confirmed_flag(): void
    {
        $cid = $this->company->id;
        $this->assertSame('8', MoneySettings::get($cid, 'payroll_hours_per_day'));
        $this->assertFalse(HrSetting::isConfirmed($cid, 'payroll_hours_per_day'));
        MoneySettings::save($cid, ['payroll_hours_per_day' => 9]);
        $this->assertEquals(9.0, MoneySettings::hoursPerDay($cid));
        $this->assertTrue(HrSetting::isConfirmed($cid, 'payroll_hours_per_day'));
        $this->assertEquals(8.0, MoneySettings::hoursPerDay($this->other->id), 'settings are per company');
    }
}
