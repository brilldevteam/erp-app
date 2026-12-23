<?php

namespace Tests\Smoke;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrApprovalChain;
use Workdo\HrAdvanced\Models\HrAuditLog;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitEvent;
use Workdo\HrAdvanced\Models\HrFormEvent;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\Exit\AbscondedService;
use Workdo\HrAdvanced\Services\Forms\FormIntegrityException;
use Workdo\HrAdvanced\Services\Leave\PayrollItemService;
use Workdo\HrAdvanced\Services\Money\LoanAdjustmentService;
use Workdo\HrAdvanced\Services\Money\LoanService;
use Workdo\HrAdvanced\Services\Settlement\SettlementService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced Release 4 security review fixes (scratch database only, every change rolled back). */
class HrAdvancedReviewFixesTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private function settlements(): SettlementService
    {
        return app(SettlementService::class);
    }

    /** Employee with a real open loan, an approved exit whose clearance form is approved, and a calculated settlement. */
    private function withLoan(float $loan = 1200.0, float $instalment = 300.0): array
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $record = app(LoanService::class)->persist($this->company->id, $this->company->id, ['employee_id' => $e->id, 'approved_on' => now()->toDateString()], $loan, $instalment, Carbon::now()->startOfMonth());
        app(\Workdo\HrAdvanced\Services\Money\LoanPayrollService::class)->sync($record);
        $case = $this->approvedCase($e, '2031-06-30');
        $case->forceFill(['status' => 'settlement'])->save();
        $settlement = $this->settlements()->calculate($case, $this->company);

        return [$e, $record, $case->fresh(), $settlement];
    }

    // ----------------------------------------------------------- 1: stale loan lines

    public function test_a_loan_written_off_after_calculation_blocks_submit_until_recalculated(): void
    {
        [$e, $loan, $case, $s] = $this->withLoan();
        $this->assertSame(1200.0, (float) $s->lines->firstWhere('kind', 'loan')->amount);
        app(LoanAdjustmentService::class)->writeOff($this->company->id, $this->company, $loan->id, 'Agreed with the employee');

        $this->assertField('loan', fn () => $this->settlements()->submit($this->company->id, $this->company, $s));
        $this->assertSame('calculated', $s->fresh()->status);

        $s = $this->settlements()->calculate($case, $this->company);
        $this->assertNull($s->lines->firstWhere('kind', 'loan'));
        $this->assertSame('in_approval', $this->settlements()->submit($this->company->id, $this->company, $s)->status);
    }

    public function test_an_instalment_deducted_after_calculation_blocks_submit(): void
    {
        [$e, $loan, $case, $s] = $this->withLoan();
        $ids = app(PayrollItemService::class)->pending($this->company->id, $e->id, now()->endOfMonth())->where('kind', 'loan_instalment')->pluck('id')->all();
        $this->assertNotEmpty($ids);
        app(PayrollItemService::class)->markPosted($this->company->id, $ids, 900001);

        $this->assertField('loan', fn () => $this->settlements()->submit($this->company->id, $this->company, $s));
        $s = $this->settlements()->calculate($case, $this->company);
        $this->assertSame(900.0, (float) $s->lines->firstWhere('kind', 'loan')->amount);
        $this->settlements()->submit($this->company->id, $this->company, $s);
    }

    public function test_a_loan_closed_while_the_settlement_is_in_approval_refuses_the_posting(): void
    {
        [$e, $loan, $case, $s] = $this->withLoan();
        $s = $this->settlements()->submit($this->company->id, $this->company, $s);
        app(LoanAdjustmentService::class)->writeOff($this->company->id, $this->company, $loan->id, 'Agreed');

        try {
            $this->approveSettlement($s);
            $this->fail('The final approval must be refused');
        } catch (\Illuminate\Validation\ValidationException $ex) {
            $this->assertArrayHasKey('loan', $ex->errors());
        }
        $this->assertNotSame('posted', $s->fresh()->status);
        $this->assertSame('written_off', $loan->fresh()->status);
        $this->assertSame(0, HrPayrollItem::forCompany($this->company->id)->where('source_type', 'settlement_line')->count(), 'no deduction for a loan that is no longer open');
    }

    // ----------------------------------------------------------- 2: segregation of duties

    public function test_cash_settlement_and_move_to_settlement_need_the_adjustment_approval_permission(): void
    {
        $e = $this->emp();
        $make = fn () => app(LoanService::class)->persist($this->company->id, $this->company->id, ['employee_id' => $e->id], 600.0, 200.0, Carbon::now()->startOfMonth());
        $manager = $this->staff($this->company, ['view-hra-loans', 'manage-hra-loans']);
        $approver = $this->staff($this->company, ['view-hra-loans', 'manage-hra-loans', 'approve-hra-loan-adjustments']);
        $svc = app(LoanAdjustmentService::class);

        $loan = $make();
        $this->assertThrows(fn () => $svc->earlySettle($this->company->id, $manager, $loan->id, 'x', 'cash', 'R-1'), AuthorizationException::class);
        $this->assertThrows(fn () => $svc->moveToSettlement($this->company->id, $manager, $loan->id, 'x'), AuthorizationException::class);
        $this->assertSame('active', $loan->fresh()->status);
        // Settling through payroll (a deduction) stays with the manager.
        $this->assertSame('settled_early', $svc->earlySettle($this->company->id, $manager, $loan->id, 'x', 'payroll')->status);

        $loan = $make();
        $this->assertSame('settled_early', $svc->earlySettle($this->company->id, $approver, $loan->id, 'x', 'cash', 'R-2')->status);
        $loan = $make();
        $this->assertSame('moved_to_settlement', $svc->moveToSettlement($this->company->id, $approver, $loan->id, 'Leaving')->status);
    }

    // ----------------------------------------------------------- 4: submit when the engine approved at once

    public function test_submit_keeps_the_status_when_every_step_is_skipped_by_a_condition(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $case = $this->approvedCase($e, '2031-06-30');
        $case->forceFill(['status' => 'settlement'])->save();
        $s = $this->settlements()->calculate($case, $this->company);
        $chain = HrApprovalChain::forCompany($this->company->id)->where('code', 'final_settlement')->firstOrFail();
        foreach ($chain->steps as $step) {
            $step->forceFill(['condition' => ['field' => 'amount', 'operator' => '>', 'value' => 99999999]])->save();
        }

        $s = $this->settlements()->submit($this->company->id, $this->company, $s);
        $this->assertSame('posted', $s->status, 'an approval that finished inside start() must not be put back to in_approval');
        $this->assertNotNull($s->approval_request_id);
    }

    // ----------------------------------------------------------- 5: exit prerequisites

    public function test_closing_without_a_posted_settlement_or_over_open_tasks_needs_the_override_permission(): void
    {
        $plain = $this->staff($this->company, ['view-hra-exit', 'manage-hra-exit']);
        $boss = $this->staff($this->company, ['view-hra-exit', 'manage-hra-exit', 'override-hra-exit-close']);

        $case = $this->approvedCase($this->emp(), 30);
        $this->assertField('settlement_waived_reason', fn () => $this->exits()->close($this->company->id, $plain, $case, ['settlement_waived_reason' => 'Left the country']));
        $this->assertTrue($case->fresh()->isOpen());

        // Settlement posted, a clearance task still open: closing over it is also an override.
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $withTask = $this->approvedCase($e, '2031-06-30');
        $withTask->forceFill(['status' => 'settlement'])->save();
        $s = $this->settlements()->submit($this->company->id, $this->company, $this->settlements()->calculate($withTask, $this->company));
        $this->approveSettlement($s);
        $this->assertSame('posted', $s->fresh()->status);
        $this->exits()->addManualTask($this->company->id, $boss, $withTask->fresh(), 'Return the laptop', null);
        $this->assertField('clearance_override_reason', fn () => $this->exits()->close($this->company->id, $plain, $withTask->fresh(), ['clearance_override_reason' => 'Done verbally']));
        $this->assertTrue($withTask->fresh()->isOpen());
        $closed = $this->exits()->close($this->company->id, $boss, $withTask->fresh(), ['clearance_override_reason' => 'Done verbally']);
        $this->assertSame('closed', $closed->status);
    }

    public function test_a_settlement_is_submitted_only_after_the_clearance_form_is_approved_unless_overridden(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $case = $this->approvedCase($e, '2031-06-30'); // status clearance: the clearance form is not approved
        $s = $this->settlements()->calculate($case, $this->company);
        $plain = $this->staff($this->company, ['view-hra-settlements', 'manage-hra-settlements']);

        $this->assertField('status', fn () => $this->settlements()->submit($this->company->id, $plain, $s));
        $this->assertField('override_reason', fn () => $this->settlements()->submit($this->company->id, $this->company, $s));
        $this->assertSame('calculated', $s->fresh()->status);

        $s = $this->settlements()->submit($this->company->id, $this->company, $s, 'Clearance is being signed on paper');
        $this->assertSame('in_approval', $s->status);
        $event = HrExitEvent::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('action', 'settlement_submitted_before_clearance')->first();
        $this->assertNotNull($event);
        $this->assertSame('Clearance is being signed on paper', $event->note);
    }

    // ----------------------------------------------------------- 6: loan screens mask money

    public function test_loan_screens_mask_money_without_the_sensitive_permission(): void
    {
        $e = $this->emp();
        $loan = app(LoanService::class)->persist($this->company->id, $this->company->id, ['employee_id' => $e->id, 'approved_on' => now()->toDateString(), 'requested_amount' => 900], 900.0, 300.0, Carbon::now()->startOfMonth());
        \Workdo\HrAdvanced\Services\Money\LoanLedger::event($loan, 'created', $this->company->id, null, 900.0, 'test');

        $viewer = $this->staff($this->company, ['view-hra-loans']);
        $this->signIn($viewer);
        $index = $this->props(route('hra.loans.index'));
        $row = $index['rows']['data'][0];
        foreach (['approved_amount', 'monthly_instalment', 'balance'] as $key) {
            $this->assertSame('****', $row[$key], $key);
        }
        $this->assertSame('****', $index['summary']['open_balance']);
        $this->assertSame(1, $index['summary']['open_count']);
        $this->assertSame(3, $row['instalment_count']);

        $show = $this->props(route('hra.loans.show', $loan->id));
        foreach (['approved_amount', 'requested_amount', 'monthly_instalment', 'balance', 'paid_amount', 'written_off_amount'] as $key) {
            $this->assertSame('****', $show['loan'][$key], $key);
        }
        $this->assertNotEmpty($show['instalments']);
        foreach ($show['instalments'] as $i) {
            $this->assertSame('****', $i['amount']);
        }
        $this->assertSame('****', $show['events'][0]['amount']);
        foreach (['open_balance', 'frozen_balance', 'outstanding_balance', 'two_years_total'] as $key) {
            $this->assertSame('****', $show['employee_balance'][$key], $key);
        }
        $this->assertSame(1, $show['employee_balance']['open_loans_count']);

        $json = $this->getJson(route('hra.loans.employee', $e->id))->assertOk()->json();
        $this->assertSame('****', $json['open_balance']);
        $this->assertSame('****', $json['next_instalment']['amount']);
        $this->assertSame('****', $json['last_two_years'][0]['amount']);
        $this->assertSame('****', $json['last_two_years'][0]['balance']);
        $this->assertSame(1, $json['two_years_count']);

        // The owner sees the numbers.
        $this->signIn($this->company);
        $this->assertEquals(900.0, $this->props(route('hra.loans.index'))['rows']['data'][0]['approved_amount']);
        $this->assertEquals(900.0, $this->getJson(route('hra.loans.employee', $e->id))->json('open_balance'));
    }

    // ----------------------------------------------------------- 7 and 8: close revokes access and is audited

    public function test_closing_an_exit_revokes_sessions_and_tokens_and_is_audited(): void
    {
        $e = $this->emp();
        $user = User::findOrFail($e->user_id);
        $user->createToken('mobile');
        $before = (int) $user->security_version;
        $this->assertSame(1, $user->tokens()->count());
        $case = $this->approvedCase($e, 30);

        $this->exits()->close($this->company->id, $this->company, $case, ['settlement_waived_reason' => 'No settlement due', 'clearance_override_reason' => 'Left suddenly']);

        $user->refresh();
        $this->assertSame(0, (int) $user->is_enable_login);
        $this->assertSame($before + 1, (int) $user->security_version);
        $this->assertSame(0, $user->tokens()->count());
        $audit = HrAuditLog::where('auditable_type', 'hra_exit_case')->where('auditable_id', $case->id)->pluck('new_value', 'field');
        $this->assertSame('closed', $audit['exit_status']);
        $this->assertStringContainsString('yes', (string) $audit['login_disabled']);
    }

    public function test_marking_absconded_and_found_are_audited(): void
    {
        $e = $this->emp();
        $svc = app(AbscondedService::class);
        $case = $svc->mark($this->company->id, $this->company, $e, now()->subDay()->toDateString(), 'Did not return');
        $this->assertSame('absconded', HrAuditLog::where('auditable_type', 'hra_exit_case')->where('auditable_id', $case->id)->where('field', 'employee_status')->value('new_value'));
        $svc->unmark($this->company->id, $this->company, $e, 'Found at home');
        $this->assertTrue(HrAuditLog::where('auditable_type', 'hra_exit_case')->where('field', 'found_reason')->where('new_value', 'Found at home')->exists());
    }

    public function test_settlement_posting_and_the_eos_override_are_audited_with_amounts_hidden(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $case = $this->approvedCase($e, '2031-06-30');
        $case->forceFill(['status' => 'settlement'])->save();
        $s = $this->settlements()->calculate($case, $this->company);
        $this->settlements()->overrideEos($this->company->id, $this->company, $s, 1000.0, 'Agreed with the employee');
        $audit = HrAuditLog::where('auditable_type', 'hra_settlement')->where('auditable_id', $s->id)->where('field', 'eos_override_amount')->first();
        $this->assertNotNull($audit);
        $this->assertSame('****', $audit->new_value);

        $s = $this->settlements()->submit($this->company->id, $this->company, $s->fresh());
        $this->approveSettlement($s);
        $this->assertSame('posted', $s->fresh()->status);
        $this->assertTrue(HrAuditLog::where('auditable_type', 'hra_settlement')->where('auditable_id', $s->id)->where('field', 'status')->where('new_value', 'posted')->exists());
    }

    // ----------------------------------------------------------- 9: loan start month

    public function test_a_form_never_starts_a_loan_in_the_past(): void
    {
        $call = function (mixed $value): Carbon {
            $method = new \ReflectionMethod(LoanService::class, 'startMonth');

            return $method->invoke(app(LoanService::class), $value);
        };
        $this->assertSame(Carbon::now()->startOfMonth()->toDateString(), $call('2020-01')->toDateString());
        $this->assertSame(Carbon::now()->startOfMonth()->toDateString(), $call(Carbon::now()->subMonth()->format('Y-m-d'))->toDateString());
        $this->assertSame('2090-05-01', $call('2090-05')->toDateString());
        $this->assertSame(Carbon::now()->addMonthNoOverflow()->startOfMonth()->toDateString(), $call(null)->toDateString(), 'default is the month after the approval');
    }

    // ----------------------------------------------------------- 10: signature integrity

    private function submittedLoanForm(Employee $e): HrFormRequest
    {
        $form = $this->forms()->create($this->company->id, $this->company, $this->template('loan'), $e, ['loan_reason' => 'Family', 'loan_amount' => 600, 'monthly_installment' => 200, 'consent' => true]);

        return $this->forms()->submit($this->company->id, $this->company, $form, $this->sig(), null);
    }

    public function test_a_loan_form_whose_signed_data_changed_is_not_posted(): void
    {
        $e = $this->emp();
        $form = $this->submittedLoanForm($e);
        $tampered = false;
        try {
            $this->approveForm($form, [], function () use ($form, &$tampered) {
                if (!$tampered) {
                    $tampered = true;
                    $row = HrFormRequest::findOrFail($form->id);
                    $data = $row->data;
                    $data['request']['loan_reason'] = 'Changed in the database';
                    HrFormRequest::whereKey($form->id)->update(['data' => json_encode($data)]);
                }
            });
            $this->fail('The final approval must be refused');
        } catch (FormIntegrityException $ex) {
            $this->assertArrayHasKey('form', $ex->errors());
        }
        $this->assertSame(0, HrLoan::forCompany($this->company->id)->where('employee_id', $e->id)->count());
        $this->assertNotSame('approved', $form->fresh()->status);
        $event = HrFormEvent::forCompany($this->company->id)->where('form_request_id', $form->id)->where('action', 'integrity_failed')->first();
        $this->assertNotNull($event, 'the failed attempt is written to the form events');
        $this->assertContains('request', $event->meta['sections']);
    }

    public function test_an_untouched_loan_form_still_posts_the_loan(): void
    {
        $e = $this->emp();
        $form = $this->submittedLoanForm($e);
        $this->approveForm($form);
        $this->assertSame('approved', $form->fresh()->status);
        $this->assertSame(1, HrLoan::forCompany($this->company->id)->where('employee_id', $e->id)->count());
        $this->assertTrue(Schema::hasTable('hra_signatures'));
    }
}
