<?php

namespace Tests\Smoke;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Models\HrSettlementLine;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\Money\MoneySettings;
use Workdo\HrAdvanced\Services\Settlement\MoneyBridge;
use Workdo\HrAdvanced\Services\Settlement\SettlementPdfService;
use Workdo\HrAdvanced\Services\Settlement\SettlementService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced Release 4: final settlement (calculation, lines, approval, posting, PDF, screens). Scratch database only. */
class HrAdvancedExitSettlementTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    /** @var array<int, object> loans the fake bridge reports */
    private array $fakeLoans = [];
    private array $moved = [];

    private function settlements(): SettlementService
    {
        return app(SettlementService::class);
    }

    /** Replaces the loan side of the bridge with a fixed list; the end-of-service rule stays the real one. */
    private function fakeBridge(float ...$balances): void
    {
        $this->fakeLoans = [];
        foreach ($balances as $i => $balance) {
            $this->fakeLoans[] = (object) ['id' => 9000 + $i, 'balance' => $balance];
        }
        $test = $this;
        $this->app->instance(MoneyBridge::class, new class($test) extends MoneyBridge {
            public function __construct(private $test)
            {
            }

            public function openLoans(int $companyId, int $employeeId): \Illuminate\Support\Collection
            {
                return collect((fn () => $this->fakeLoans)->call($this->test));
            }

            public function markMoved(object $loan, int $settlementId, ?User $actor = null): void
            {
                (function () use ($loan, $settlementId) {
                    $this->moved[] = [$loan->id, $settlementId];
                })->call($this->test);
            }
        });
    }

    private function openingLeave(Employee $e, float $days, int $year = 2031): void
    {
        app(LeaveBalanceService::class)->post($this->company->id, [
            'employee_id' => $e->id, 'bucket' => 'annual', 'year' => $year, 'entry_type' => 'opening', 'source' => 'opening',
            'days' => $days, 'effective_date' => $year . '-01-01', 'period_key' => 'open-' . $year,
        ], $this->company->id);
    }

    /** Employee with a 3 year service ending 2031-06-30 (basic 3000), an approved cancellation and a calculated settlement. */
    private function calculated(array $leaveDays = [10.0], ?Employee $e = null): array
    {
        $e ??= $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        foreach ($leaveDays as $d) {
            $this->openingLeave($e, $d);
        }
        $case = $this->approvedCase($e, '2031-06-30');
        $case->forceFill(['status' => 'settlement'])->save(); // the clearance form is approved: a settlement can be submitted
        $settlement = $this->settlements()->calculate($case, $this->company);

        return [$e, $case->fresh(), $settlement];
    }

    private function line(HrSettlement $s, string $kind): ?HrSettlementLine
    {
        return HrSettlementLine::forCompany($this->company->id)->where('settlement_id', $s->id)->where('kind', $kind)->first();
    }

    // ----------------------------------------------------------- calculation

    public function test_the_settlement_cannot_be_calculated_before_the_exit_is_approved(): void
    {
        $case = $this->newCase($this->emp());
        $this->assertField('status', fn () => $this->settlements()->calculate($case, $this->company));
    }

    public function test_the_calculation_uses_the_ledger_the_eos_rule_loans_and_clearance_charges(): void
    {
        $this->fakeBridge(500.0);
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $this->openingLeave($e, 10.0);
        $case = $this->approvedCase($e, '2031-06-30');
        $case = $this->exits()->openClearance($this->company->id, $this->company, $case, $this->sig());
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($case->clearance_form_request_id);
        $this->approveForm($form, ['it_vehicle' => ['pc' => ['status' => 'damaged', 'remarks' => 'screen cracked', 'value' => 150]]]);

        $case = $case->fresh();
        $this->assertSame('settlement', $case->status);
        $settlement = HrSettlement::forCompany($this->company->id)->where('exit_case_id', $case->id)->firstOrFail();
        $this->assertSame('calculated', $settlement->status);

        // Salary is information only (payroll pays it); the rest are the settlement.
        $salary = $this->line($settlement, 'salary');
        $this->assertSame(3000.0, (float) $salary->amount);
        $this->assertFalse((bool) $salary->post_to_payroll);
        $this->assertSame(1000.0, (float) $this->line($settlement, 'leave')->amount, '10 days x 3000 / 30');
        $this->assertSame(10.0, (float) $settlement->leave_balance_days);
        $eos = (float) $this->line($settlement, 'eos')->amount;
        $this->assertEqualsWithDelta(6300.0, $eos, 20.0, '3 years x 21 days of 3000/30');
        $this->assertEqualsWithDelta(3.0, (float) $settlement->years_of_service, 0.01);
        $this->assertSame(500.0, (float) $this->line($settlement, 'loan')->amount);
        $this->assertSame('payment', $this->line($settlement, 'eos')->direction);
        $this->assertSame('deduction', $this->line($settlement, 'loan')->direction);
        $charge = $this->line($settlement, 'charge');
        $this->assertSame(150.0, (float) $charge->amount);
        $this->assertStringContainsString('PC', $charge->label);
        $this->assertEqualsWithDelta(1000 + $eos - 500 - 150, (float) $settlement->net_amount, 0.001);
        $this->assertSame(500.0, (float) $settlement->loan_balance);
        $this->assertSame(150.0, (float) $settlement->charges_total);
        $this->assertSame(3000.0, (float) $settlement->calc_snapshot['basic_salary']);
        $this->assertSame(21.0, (float) $settlement->calc_snapshot['settings']['eos_days_per_year']);

        // Recalculating rebuilds the calculated lines without doubling them and keeps manual lines.
        $this->settlements()->addLine($this->company->id, $this->company, $settlement, ['kind' => 'addition', 'label' => 'Bonus', 'amount' => 200]);
        $again = $this->settlements()->calculate($case, $this->company);
        $this->assertSame($settlement->id, $again->id);
        $this->assertSame(1, HrSettlementLine::forCompany($this->company->id)->where('settlement_id', $settlement->id)->where('kind', 'leave')->count());
        $this->assertSame(1, HrSettlementLine::forCompany($this->company->id)->where('settlement_id', $settlement->id)->where('kind', 'addition')->count());
        $this->assertEqualsWithDelta(1000 + $eos - 500 - 150 + 200, (float) $again->net_amount, 0.001);
    }

    public function test_an_unpriced_damaged_item_is_listed_for_hr_instead_of_charged(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30']);
        $case = $this->approvedCase($e, '2031-06-30');
        $case = $this->exits()->openClearance($this->company->id, $this->company, $case, $this->sig());
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($case->clearance_form_request_id);
        $this->approveForm($form, ['hr_officer' => ['vehicle' => ['status' => 'missing', 'remarks' => 'key lost', 'value' => null]]]);
        $settlement = HrSettlement::forCompany($this->company->id)->where('exit_case_id', $case->id)->firstOrFail();
        $this->assertNull($this->line($settlement, 'charge'));
        $present = $this->settlements()->present($settlement, false);
        $this->assertCount(1, $present['unpriced_items']);
        $this->assertSame('missing', $present['unpriced_items'][0]['status']);
    }

    public function test_a_negative_leave_balance_counts_as_zero_and_a_short_service_has_no_eos(): void
    {
        [$e, , $settlement] = $this->calculated([-3.0], $this->emp(null, ['date_of_joining' => '2031-01-01', 'basic_salary' => 3000]));
        $this->assertNull($this->line($settlement, 'leave'));
        $this->assertTrue($this->settlements()->present($settlement, false)['notes']['leave_clamped']);
        $this->assertSame(0.0, (float) $settlement->leave_balance_days);
        $this->assertNull($this->line($settlement, 'eos'), 'under the minimum service there is no end of service');
        $this->assertFalse($this->settlements()->present($settlement, false)['notes']['eos_eligible']);
        $this->assertSame(0.0, (float) $settlement->net_amount);
    }

    public function test_the_company_settings_drive_the_numbers(): void
    {
        MoneySettings::save($this->company->id, ['leave_payout_enabled' => 0, 'eos_days_per_year' => 30, 'leave_payout_month_days' => 26]);
        [, , $settlement] = $this->calculated([10.0]);
        $this->assertNull($this->line($settlement, 'leave'), 'payout switched off');
        $this->assertEqualsWithDelta(9000.0, (float) $this->line($settlement, 'eos')->amount, 30.0, '3 years x 30 days of 3000/30');

        MoneySettings::save($this->company->id, ['leave_payout_enabled' => 1]);
        $again = $this->settlements()->calculate(HrExitCase::forCompany($this->company->id)->findOrFail($settlement->exit_case_id), $this->company);
        $this->assertEqualsWithDelta(round(10 * 3000 / 26, 2), (float) $this->line($again, 'leave')->amount, 0.001);
    }

    public function test_unpaid_leave_in_the_ledger_shortens_the_service(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        app(LeaveBalanceService::class)->post($this->company->id, [
            'employee_id' => $e->id, 'bucket' => 'unpaid', 'year' => 2030, 'entry_type' => 'taken', 'source' => 'approval',
            'days' => -100, 'effective_date' => '2030-03-01', 'leave_application_id' => null, 'period_key' => 'u1',
        ], $this->company->id);
        [, , $settlement] = $this->calculated([], $e);
        $this->assertSame(100.0, (float) $settlement->unpaid_days);
        $this->assertLessThan(2.8, (float) $settlement->years_of_service);
    }

    // ----------------------------------------------------------- manual lines and override

    public function test_manual_lines_are_validated_and_totals_come_from_the_server(): void
    {
        [, , $s] = $this->calculated([0.0]);
        $base = (float) $s->net_amount;
        $this->assertField('label', fn () => $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'charge', 'label' => '  ', 'amount' => 10]));
        $this->assertField('amount', fn () => $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'charge', 'label' => 'x', 'amount' => -5]));
        $this->assertField('kind', fn () => $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'eos', 'label' => 'x', 'amount' => 5]));

        $ticket = $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'ticket', 'label' => 'Air ticket', 'amount' => 800]);
        $fine = $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'deduction', 'label' => 'Advance', 'amount' => 120.456]);
        $s = $s->fresh();
        $this->assertSame(800.0, (float) $s->ticket_amount);
        $this->assertSame(120.46, (float) $s->deductions_total);
        $this->assertEqualsWithDelta($base + 800 - 120.46, (float) $s->net_amount, 0.001);

        $this->settlements()->updateLine($this->company->id, $this->company, $s, $fine->id, ['label' => 'Advance', 'amount' => 100]);
        $this->assertEqualsWithDelta($base + 700, (float) $s->fresh()->net_amount, 0.001);
        $this->settlements()->removeLine($this->company->id, $this->company, $s, $ticket->id);
        $this->assertEqualsWithDelta($base - 100, (float) $s->fresh()->net_amount, 0.001);

        // A calculated line cannot be edited or removed.
        $eos = $this->line($s, 'eos');
        $this->assertField('line', fn () => $this->settlements()->removeLine($this->company->id, $this->company, $s, $eos->id));
        $this->assertField('line', fn () => $this->settlements()->updateLine($this->company->id, $this->company, $s, $eos->id, ['label' => 'x', 'amount' => 1]));
        // Another company's settlement is unreachable.
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->settlements()->addLine($this->other->id, $this->other, $s, ['kind' => 'ticket', 'label' => 'x', 'amount' => 1]);
    }

    public function test_the_eos_override_needs_a_reason_and_can_be_cleared(): void
    {
        [, , $s] = $this->calculated([0.0]);
        $calculated = (float) $this->line($s, 'eos')->amount;
        $this->assertField('reason', fn () => $this->settlements()->overrideEos($this->company->id, $this->company, $s, 5000.0, ' '));
        $this->assertField('amount', fn () => $this->settlements()->overrideEos($this->company->id, $this->company, $s, -1.0, 'x'));

        $s = $this->settlements()->overrideEos($this->company->id, $this->company, $s, 5000.0, 'Agreed with the employee');
        $this->assertSame(5000.0, (float) $this->line($s, 'eos')->amount);
        $this->assertSame(5000.0, (float) $s->eos_amount);
        $this->assertSame('Agreed with the employee', $s->eos_override_reason);
        $this->assertEqualsWithDelta($calculated, (float) $s->calc_snapshot['eos']['amount'], 0.001);

        // A recalculation keeps the override.
        $s = $this->settlements()->calculate(HrExitCase::forCompany($this->company->id)->findOrFail($s->exit_case_id), $this->company);
        $this->assertSame(5000.0, (float) $this->line($s, 'eos')->amount);

        $s = $this->settlements()->overrideEos($this->company->id, $this->company, $s, null, null);
        $this->assertEqualsWithDelta($calculated, (float) $this->line($s, 'eos')->amount, 0.001);
        $this->assertNull($s->eos_override_amount);
    }

    // ----------------------------------------------------------- approval, lock, post

    public function test_submit_locks_the_settlement_and_return_unlocks_it(): void
    {
        [, , $s] = $this->calculated([0.0]);
        $s = $this->settlements()->submit($this->company->id, $this->company, $s);
        $this->assertSame('in_approval', $s->status);
        $request = HrApprovalRequest::forCompany($this->company->id)->findOrFail($s->approval_request_id);
        $this->assertSame('settlement', $request->subject_type);
        $this->assertSame('final_settlement', $request->chain_code ?? 'final_settlement');
        $this->assertCount(3, \Workdo\HrAdvanced\Models\HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $request->id)->get());

        $this->assertField('status', fn () => $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'ticket', 'label' => 'x', 'amount' => 5]));
        $this->assertField('status', fn () => $this->settlements()->overrideEos($this->company->id, $this->company, $s, 1.0, 'x'));
        $this->assertField('status', fn () => $this->settlements()->calculate(HrExitCase::forCompany($this->company->id)->findOrFail($s->exit_case_id), $this->company));
        $this->assertField('status', fn () => $this->settlements()->submit($this->company->id, $this->company, $s));

        $step = app(ApprovalEngine::class)->actionableStepsFor($this->company, $request)->first();
        app(ApprovalEngine::class)->act($this->company->id, $this->company, $step->id, 'return', 'Check the loan');
        $this->assertSame('calculated', $s->fresh()->status);
        $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'ticket', 'label' => 'Ticket', 'amount' => 50]);
        $s = $this->settlements()->submit($this->company->id, $this->company, $s->fresh());
        $this->assertSame('in_approval', $s->status);
        $this->assertSame($request->id, (int) $s->approval_request_id, 'the same approval is resubmitted');
    }

    public function test_a_rejected_settlement_is_void(): void
    {
        [, , $s] = $this->calculated([0.0]);
        $s = $this->settlements()->submit($this->company->id, $this->company, $s);
        $request = HrApprovalRequest::forCompany($this->company->id)->findOrFail($s->approval_request_id);
        $step = app(ApprovalEngine::class)->actionableStepsFor($this->company, $request)->first();
        app(ApprovalEngine::class)->act($this->company->id, $this->company, $step->id, 'reject', 'Not correct');
        $this->assertSame('void', $s->fresh()->status);
        $this->assertSame(0, HrPayrollItem::forCompany($this->company->id)->where('source_type', 'settlement_line')->count());
    }

    public function test_the_final_approval_posts_payroll_items_marks_loans_and_files_the_pdf(): void
    {
        $this->fakeBridge(500.0, 250.0);
        [$e, $case, $s] = $this->calculated([10.0]);
        $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'ticket', 'label' => 'Air ticket', 'amount' => 800]);
        $this->settlements()->addLine($this->company->id, $this->company, $s, ['kind' => 'charge', 'label' => 'Lost laptop', 'amount' => 300]);
        $s = $this->settlements()->submit($this->company->id, $this->company, $s->fresh());
        $this->assertSame(3, $this->approveSettlement($s));

        $s = $s->fresh('lines');
        $this->assertSame('posted', $s->status);
        $this->assertNotNull($s->approved_at);
        $this->assertNotNull($s->posted_at);

        $items = HrPayrollItem::forCompany($this->company->id)->where('source_type', 'settlement_line')->where('employee_id', $e->id)->get();
        $byLine = $items->keyBy('source_id');
        $this->assertNull($byLine->get($this->line($s, 'salary')->id), 'the salary line is information only');
        $expected = [
            'leave' => ['settlement_payment', 1000.0], 'eos' => ['settlement_payment', (float) $this->line($s, 'eos')->amount], 'ticket' => ['settlement_payment', 800.0],
            'charge' => ['settlement_deduction', 300.0],
        ];
        foreach ($expected as $kind => [$itemKind, $amount]) {
            $item = $byLine->get($this->line($s, $kind)->id);
            $this->assertNotNull($item, $kind . ' must be posted');
            $this->assertSame($itemKind, $item->kind);
            $this->assertSame($amount, (float) $item->amount);
            $this->assertSame(1, (int) $item->quantity);
            $this->assertNull($item->leave_application_id);
            $this->assertSame(max('2031-06-30', now()->toDateString()), $item->period_date->toDateString());
        }
        // Both loan lines are deductions and both loans were moved to the settlement (payroll must not deduct their instalments as well).
        $loanLines = HrSettlementLine::forCompany($this->company->id)->where('settlement_id', $s->id)->where('kind', 'loan')->get();
        $this->assertCount(2, $loanLines);
        foreach ($loanLines as $l) {
            $this->assertSame('settlement_deduction', $byLine->get($l->id)->kind);
        }
        $this->assertEqualsCanonicalizing([[9000, $s->id], [9001, $s->id]], $this->moved);
        $this->assertSame($items->count(), 6);

        // Posting again changes nothing.
        $again = $this->settlements()->post($s, $this->company);
        $this->assertSame('posted', $again->status);
        $this->assertSame(6, HrPayrollItem::forCompany($this->company->id)->where('source_type', 'settlement_line')->count());
        $this->assertCount(2, $this->moved);

        // The PDF is archived on the private disk and filed as the employee's document.
        $this->assertNotNull($s->final_pdf_path);
        $this->assertStringStartsWith('%PDF', app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->get($s->final_pdf_path));
        $this->assertTrue(\Workdo\HrAdvanced\Services\Documents\ScanVault::isEncrypted(\Illuminate\Support\Facades\Storage::disk('local')->get($s->final_pdf_path)), 'the archived PDF is encrypted on disk');
        $doc = HrDocument::forCompany($this->company->id)->where('employee_id', $e->id)->where('file_path', $s->final_pdf_path)->first();
        $this->assertNotNull($doc);
        $this->assertSame('final_settlement', $doc->type->code);
        $this->assertSame(1, HrDocument::forCompany($this->company->id)->where('employee_id', $e->id)->where('file_path', $s->final_pdf_path)->count());

        // Posted: the exit can be closed without a waiver.
        $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, 'Signed');
        $closed = $this->exits()->close($this->company->id, $this->company, $case->fresh(), []);
        $this->assertSame('closed', $closed->status);
    }

    public function test_a_negative_net_is_posted_as_deductions(): void
    {
        $this->fakeBridge(20000.0);
        [, , $s] = $this->calculated([0.0]);
        $this->assertLessThan(0, (float) $s->net_amount);
        $this->assertTrue($this->settlements()->present($s, false)['employee_owes']);
        $s = $this->settlements()->submit($this->company->id, $this->company, $s);
        $this->approveSettlement($s);
        $loan = HrPayrollItem::forCompany($this->company->id)->where('kind', 'settlement_deduction')->where('amount', 20000)->first();
        $this->assertNotNull($loan);
    }

    public function test_post_refuses_a_settlement_that_is_not_approved(): void
    {
        [, , $s] = $this->calculated([0.0]);
        $this->assertField('status', fn () => $this->settlements()->post($s, $this->company));
        $this->assertSame(0, HrPayrollItem::forCompany($this->company->id)->where('source_type', 'settlement_line')->count());
    }

    public function test_loans_from_the_loan_service_move_to_the_settlement(): void
    {
        if (!Schema::hasTable('hra_loans') || !class_exists(\Workdo\HrAdvanced\Services\Money\LoanService::class)) {
            $this->markTestSkipped('Loan tables are not on the scratch database.');
        }
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $loan = app(\Workdo\HrAdvanced\Services\Money\LoanService::class)->persist($this->company->id, $this->company->id, [
            'employee_id' => $e->id, 'reason' => 'Test', 'requested_amount' => 1200,
        ], 1200.0, 100.0, \Carbon\Carbon::parse('2031-05-01'));
        [, , $s] = $this->calculated([0.0], $e);
        $this->assertSame(1200.0, (float) $this->line($s, 'loan')->amount);
        $s = $this->settlements()->submit($this->company->id, $this->company, $s);
        $this->approveSettlement($s);
        $loan = $loan->fresh();
        $this->assertSame('moved_to_settlement', $loan->status);
        $this->assertSame($s->id, (int) $loan->settlement_id);
    }

    // ----------------------------------------------------------- PDF and screens

    public function test_the_pdf_renders_unmasked_and_masked(): void
    {
        $this->fakeBridge(500.0);
        [, , $s] = $this->calculated([10.0]);
        $pdf = app(SettlementPdfService::class);
        $full = $pdf->render($s, false);
        $masked = $pdf->render($s, true);
        $this->assertStringStartsWith('%PDF', $full);
        $this->assertStringStartsWith('%PDF', $masked);
        $this->assertGreaterThan(5000, strlen($full));
        $view = $pdf->viewData($s, true, false);
        $this->assertNull($view['settlement']['net_amount']);
        $this->assertTrue($view['settlement']['masked']);
        $this->assertNotNull($pdf->viewData($s, false, false)['settlement']['net_amount']);
        $this->assertSame(SettlementService::numberOf($s), $view['number']);
    }

    public function test_the_screens_follow_the_permissions_and_mask_money(): void
    {
        [$e, $case, $s] = $this->calculated([10.0]);
        $props = $this->props('/hr-advanced/settlements/' . $s->id);
        $this->assertFalse($props['settlement']['masked']);
        $this->assertSame((float) $s->net_amount, (float) $props['settlement']['net_amount']);
        $this->assertTrue($props['viewer']['can_manage']);
        $this->assertTrue($props['viewer']['can_override_eos']);
        $this->assertSame($case->id, $props['case']['id']);
        $this->assertSame(['ticket', 'addition', 'charge', 'deduction'], $props['options']['manual_kinds']);
        $this->inertia('/hr-advanced/settlements/' . $s->id . '/print')->assertOk();
        $this->get('/hr-advanced/settlements/' . $s->id . '/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Without the sensitive-data permission every figure is hidden, on screen and in the PDF download.
        $viewer = $this->staff($this->company, ['view-hra-settlements']);
        $this->signIn($viewer);
        $masked = $this->props('/hr-advanced/settlements/' . $s->id);
        $this->assertTrue($masked['settlement']['masked']);
        $this->assertNull($masked['settlement']['net_amount']);
        $this->assertNull($masked['settlement']['lines'][0]['amount']);
        $this->assertFalse($masked['viewer']['can_manage']);
        $this->get('/hr-advanced/settlements/' . $s->id . '/pdf')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="' . SettlementService::numberOf($s) . '-masked.pdf"');

        // Writes need their own permissions.
        $this->post('/hr-advanced/settlements/' . $s->id . '/lines', ['kind' => 'ticket', 'label' => 'x', 'amount' => 1])->assertForbidden();
        $this->post('/hr-advanced/settlements/' . $s->id . '/submit')->assertForbidden();
        $manager = $this->staff($this->company, ['view-hra-settlements', 'manage-hra-settlements']);
        $this->signIn($manager);
        $this->post('/hr-advanced/settlements/' . $s->id . '/eos-override', ['amount' => 1, 'reason' => 'x'])->assertForbidden();
        $this->post('/hr-advanced/settlements/' . $s->id . '/act', ['request_step_id' => 1, 'action' => 'approve'])->assertForbidden();
        $this->post('/hr-advanced/settlements/' . $s->id . '/lines', ['kind' => 'ticket', 'label' => 'Ticket', 'amount' => 25])->assertRedirect();
        $this->assertSame(25.0, (float) $s->fresh()->ticket_amount);
    }

    public function test_a_settlement_of_another_company_is_a_404(): void
    {
        [, , $s] = $this->calculated([0.0]);
        $this->signIn($this->other);
        $this->get('/hr-advanced/settlements/' . $s->id)->assertNotFound();
        $this->get('/hr-advanced/settlements/' . $s->id . '/pdf')->assertNotFound();
        $this->post('/hr-advanced/settlements/' . $s->id . '/submit')->assertNotFound();
        $this->post('/hr-advanced/settlements/calculate/' . $s->exit_case_id)->assertNotFound();
        $this->assertSame('calculated', $s->fresh()->status);
    }

    public function test_the_whole_flow_runs_over_http(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2028-06-30', 'basic_salary' => 3000]);
        $case = $this->approvedCase($e, '2031-06-30');
        $case->forceFill(['status' => 'settlement'])->save();
        $this->post('/hr-advanced/settlements/calculate/' . $case->id)->assertRedirect();
        $s = HrSettlement::forCompany($this->company->id)->where('exit_case_id', $case->id)->firstOrFail();
        $this->post('/hr-advanced/settlements/' . $s->id . '/lines', ['kind' => 'addition', 'label' => 'Bonus', 'amount' => 100])->assertRedirect();
        $this->post('/hr-advanced/settlements/' . $s->id . '/lines', ['kind' => 'addition', 'label' => '', 'amount' => 100])->assertSessionHasErrors('label');
        $this->post('/hr-advanced/settlements/' . $s->id . '/eos-override', ['amount' => 1000, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/hr-advanced/settlements/' . $s->id . '/eos-override', ['amount' => 1000, 'reason' => 'Agreed'])->assertRedirect();
        $this->post('/hr-advanced/settlements/' . $s->id . '/submit')->assertRedirect();
        $props = $this->props('/hr-advanced/settlements/' . $s->id);
        $this->assertTrue($props['viewer']['can_approve']);
        for ($i = 0; $i < 3; $i++) {
            $step = $this->props('/hr-advanced/settlements/' . $s->id)['viewer']['actionable_steps'][0] ?? null;
            $this->assertNotNull($step);
            $this->postJson('/hr-advanced/settlements/' . $s->id . '/act', ['request_step_id' => $step['id'], 'action' => 'approve'])->assertOk();
        }
        $this->assertSame('posted', $s->fresh()->status);
        $this->post('/hr-advanced/settlements/' . $s->id . '/post')->assertRedirect();
        $this->assertSame(1000.0 + 100.0, (float) $s->fresh()->net_amount);
        // A step of some other approval cannot be used through this settlement.
        $this->postJson('/hr-advanced/settlements/' . $s->id . '/act', ['request_step_id' => 99999999, 'action' => 'approve'])->assertNotFound();
    }
}
