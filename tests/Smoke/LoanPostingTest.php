<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\FinanceLoan;
use Workdo\DoubleEntry\Models\FinanceLoanPayment;
use Workdo\DoubleEntry\Services\FinanceLoanPosting;
use Workdo\DoubleEntry\Services\FinanceLoans;

/**
 * Finance phase 2 D3b (PROVISIONAL): loan postings. Checks: drawdown Dr bank / Cr liability, refused when a drawdown
 * journal is linked; instalments in order with frozen schedule figures; a repayment with a matching journal is linked
 * and not posted again, a mismatched journal refused; no duplicate after a date change; current portion pair with
 * reversal on day 1, two consecutive closes; cancel compensates and unlinks; terms and linked repayments frozen;
 * switch, permission and company isolation.
 *
 * Loan: 10,000 at 6% over 12 monthly instalments (annuity): instalment 860.66, the first is 50.00 interest + 810.66 principal.
 */
class LoanPostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private array $acc = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->acc = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->whereIn('account_code', ['1010', '2100', '2300', '5810'])->pluck('id', 'account_code')->all();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->login(User::findOrFail(self::COMPANY));
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(bool $posting = true): void
    {
        setSetting(FinanceLoans::ENABLED, 'on', self::COMPANY);
        setSetting(FinanceLoanPosting::ENABLED, $posting ? 'on' : 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function loan(array $extra = []): FinanceLoan
    {
        return FinanceLoan::create($extra + [
            'number' => 'QA-LN-'.uniqid(), 'lender' => 'QA Bank', 'principal' => 10000, 'annual_rate' => 6, 'start_date' => '2031-01-01', 'first_payment_date' => '2031-02-01',
            'instalments' => 12, 'frequency' => 'monthly', 'method' => 'annuity', 'liability_account_id' => $this->acc['2300'], 'short_term_account_id' => $this->acc['2100'],
            'interest_account_id' => $this->acc['5810'], 'bank_account_id' => $this->acc['1010'], 'status' => 'active', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
        ]);
    }

    private function postLoan(FinanceLoan $loan, array $body)
    {
        return $this->post(route('double-entry.loans.postings.store', $loan->id), $body);
    }

    /** [account_id => [debit, credit]] of a journal. */
    private function lines(int $journalId): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $journalId)->get()
            ->mapWithKeys(fn ($l) => [(int) $l->account_id => [round((float) $l->debit_amount, 2), round((float) $l->credit_amount, 2)]])->sortKeys()->all();
    }

    private function posting(FinanceLoan $loan, string $slot): ?object
    {
        return DB::table('finance_loan_postings')->where('loan_id', $loan->id)->where('slot', $slot)->where('status', 'posted')->first();
    }

    /** A posted journal of the company with the given [account, debit, credit] lines. */
    private function journal(array $lines, string $status = 'posted'): int
    {
        $total = array_sum(array_column($lines, 1));
        $id = DB::table('journal_entries')->insertGetId(['journal_number' => 'QA-LNJ-'.uniqid(), 'journal_date' => '2031-02-01', 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0,
            'description' => 'QA', 'total_debit' => $total, 'total_credit' => $total, 'status' => $status, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as [$account, $dr, $cr]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'description' => 'QA', 'account_id' => $account, 'debit_amount' => $dr, 'credit_amount' => $cr, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_drawdown_and_instalments_post_in_order_with_frozen_figures(): void
    {
        $this->switchOn();
        $loan = $this->loan();

        $this->postLoan($loan, ['kind' => 'drawdown'])->assertSessionHasNoErrors();
        $drawdown = $this->posting($loan, 'drawdown');
        $this->assertSame('2031-01-01', $drawdown->posting_date);
        $this->assertEquals([$this->acc['1010'] => [10000.0, 0.0], $this->acc['2300'] => [0.0, 10000.0]], $this->lines($drawdown->journal_id));
        $this->postLoan($loan, ['kind' => 'drawdown'])->assertSessionHasErrors('loan');

        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 2])->assertSessionHasErrors('instalment');
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 1])->assertSessionHasNoErrors();
        $first = $this->posting($loan, 'i:1');
        $this->assertSame('2031-02-01', $first->posting_date);
        $this->assertEquals([$this->acc['1010'] => [0.0, 860.66], $this->acc['2300'] => [810.66, 0.0], $this->acc['5810'] => [50.0, 0.0]], $this->lines($first->journal_id));
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 1])->assertSessionHasErrors('loan');

        // Terms are frozen once posted.
        $this->put(route('double-entry.loans.update', $loan->id), ['lender' => 'X', 'principal' => '20000', 'annual_rate' => '6', 'start_date' => '2031-01-01', 'first_payment_date' => '2031-02-01',
            'instalments' => '12', 'frequency' => 'monthly', 'method' => 'annuity'])->assertSessionHasErrors('loan');
        $this->post(route('double-entry.loans.cancel', $loan->id), ['reason' => 'x'])->assertSessionHasErrors('loan');
        $this->assertEquals(10000.00, (float) $loan->fresh()->principal);
    }

    public function test_drawdown_refused_when_already_linked(): void
    {
        $this->switchOn();
        $existing = $this->journal([[$this->acc['1010'], 10000, 0], [$this->acc['2300'], 0, 10000]]);
        $loan = $this->loan(['drawdown_journal_id' => $existing]);
        $this->postLoan($loan, ['kind' => 'drawdown'])->assertSessionHasErrors('loan');
        $this->assertNull($this->posting($loan, 'drawdown'));
    }

    public function test_repayment_with_matching_journal_is_linked_mismatch_refused_and_no_duplicate_after_date_change(): void
    {
        $this->switchOn();
        $loan = $this->loan(['drawdown_journal_id' => $this->journal([[$this->acc['1010'], 10000, 0], [$this->acc['2300'], 0, 10000]])]);
        $journals = DB::table('journal_entries')->count();

        $wrong = $this->journal([[$this->acc['2300'], 860.66, 0], [$this->acc['1010'], 0, 860.66]]);   // no interest line
        $bad = FinanceLoanPayment::create(['loan_id' => $loan->id, 'payment_date' => '2031-02-03', 'amount' => 860.66, 'journal_id' => $wrong, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 1, 'payment_id' => $bad->id])->assertSessionHasErrors('payment_id');

        $short = FinanceLoanPayment::create(['loan_id' => $loan->id, 'payment_date' => '2031-02-03', 'amount' => 800, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 1, 'payment_id' => $short->id])->assertSessionHasErrors('payment_id');

        $right = $this->journal([[$this->acc['2300'], 810.66, 0], [$this->acc['5810'], 50, 0], [$this->acc['1010'], 0, 860.66]]);
        $good = FinanceLoanPayment::create(['loan_id' => $loan->id, 'payment_date' => '2031-02-04', 'amount' => 860.66, 'journal_id' => $right, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $before = DB::table('journal_entries')->count();
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 1, 'payment_id' => $good->id])->assertSessionHasNoErrors();
        $posting = $this->posting($loan, 'i:1');
        $this->assertTrue((bool) $posting->linked);
        $this->assertSame($right, (int) $posting->journal_id);
        $this->assertSame($before, DB::table('journal_entries')->count());

        // The linked repayment cannot be removed; changing its date does not allow a second posting of instalment 1.
        $this->delete(route('double-entry.loans.payments.destroy', $good->id))->assertSessionHasErrors('payment');
        DB::table('finance_loan_payments')->where('id', $good->id)->update(['payment_date' => '2031-02-10']);
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 1])->assertSessionHasErrors('loan');

        // Instalment 2 with a repayment without a journal: posted on the repayment date and linked to it.
        $plain = FinanceLoanPayment::create(['loan_id' => $loan->id, 'payment_date' => '2031-03-02', 'amount' => 860.66, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->postLoan($loan, ['kind' => 'instalment', 'instalment_no' => 2, 'payment_id' => $plain->id])->assertSessionHasNoErrors();
        $second = $this->posting($loan, 'i:2');
        $this->assertSame('2031-03-02', $second->posting_date);
        $this->assertSame((int) $second->journal_id, (int) $plain->fresh()->journal_id);

        // Cancelling instalment 1 first is refused; cancelling 2 unlinks its repayment and compensates its journal.
        $this->post(route('double-entry.loans.postings.cancel', [$loan->id, $posting->id]), ['cancel_reason' => 'x'])->assertSessionHasErrors('cancel_reason');
        $this->post(route('double-entry.loans.postings.cancel', [$loan->id, $second->id]), ['cancel_reason' => 'Wrong date'])->assertSessionHasNoErrors();
        $cancelled = DB::table('finance_loan_postings')->find($second->id);
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull($plain->fresh()->journal_id);
        $net = DB::table('journal_entry_items')->whereIn('journal_entry_id', [$cancelled->journal_id, $cancelled->cancel_journal_id])->groupBy('account_id')
            ->selectRaw('ROUND(SUM(debit_amount - credit_amount), 2) as n')->pluck('n')->map(fn ($n) => (float) $n)->unique()->values()->all();
        $this->assertSame([0.0], $net);
        // Cancelling the linked instalment 1 posts nothing.
        $count = DB::table('journal_entries')->count();
        $this->post(route('double-entry.loans.postings.cancel', [$loan->id, $posting->id]), ['cancel_reason' => 'Relink'])->assertSessionHasNoErrors();
        $this->assertSame($count, DB::table('journal_entries')->count());
        $this->assertSame($right, (int) $good->fresh()->journal_id);
        $this->assertGreaterThan($journals, DB::table('journal_entries')->count());
    }

    public function test_current_portion_pair_and_two_consecutive_closes(): void
    {
        $this->switchOn();
        $loan = $this->loan();

        $this->postLoan($loan, ['kind' => 'reclass', 'month_end' => '2031-01-30'])->assertSessionHasErrors('month_end');
        $this->postLoan($loan, ['kind' => 'reclass', 'month_end' => '2031-01-31'])->assertSessionHasNoErrors();
        $jan = $this->posting($loan, 'r:2031-01-31');
        $this->assertSame('2031-02-01', $jan->reversal_date);
        $this->assertEquals(10000.00, (float) $jan->principal);     // all 12 instalments fall in the next 12 months
        $this->assertEquals([$this->acc['2100'] => [0.0, 10000.0], $this->acc['2300'] => [10000.0, 0.0]], $this->lines($jan->journal_id));
        $this->assertEquals([$this->acc['2100'] => [10000.0, 0.0], $this->acc['2300'] => [0.0, 10000.0]], $this->lines($jan->reversal_journal_id));
        $this->postLoan($loan, ['kind' => 'reclass', 'month_end' => '2031-01-31'])->assertSessionHasErrors('loan');

        $this->postLoan($loan, ['kind' => 'reclass', 'month_end' => '2031-02-28'])->assertSessionHasNoErrors();
        $feb = $this->posting($loan, 'r:2031-02-28');
        $this->assertEquals(round(10000 - 810.66, 2), (float) $feb->principal);   // instalment 1 is due by then

        // Closed month refused, nothing posted.
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2026-01-01', 'closed_through' => '2031-03-31']);
        $count = DB::table('journal_entries')->count();
        $this->postLoan($loan, ['kind' => 'reclass', 'month_end' => '2031-03-31'])->assertSessionHas('error');
        $this->assertSame($count, DB::table('journal_entries')->count());
    }

    public function test_switch_permission_and_company_isolation(): void
    {
        $this->switchOn(false);
        $loan = $this->loan();
        $this->postLoan($loan, ['kind' => 'drawdown'])->assertSessionHasErrors('loan');

        config(['provisional.finance' => false]);
        $this->put(route('double-entry.loans.posting-switch'), ['enabled' => true])->assertStatus(403);
        config(['provisional.finance' => true]);
        $this->assertFalse(FinanceLoanPosting::enabled(self::COMPANY));

        $this->switchOn();
        $this->postLoan($loan, ['kind' => 'drawdown'])->assertSessionHasNoErrors();
        $drawdown = $this->posting($loan, 'drawdown');

        $this->login(User::findOrFail(self::OTHER));
        setSetting(FinanceLoans::ENABLED, 'on', self::OTHER);
        Cache::forget('company_settings_'.self::OTHER);
        $this->post(route('double-entry.loans.postings.store', $loan->id), ['kind' => 'instalment', 'instalment_no' => 1])->assertNotFound();
        $this->post(route('double-entry.loans.postings.cancel', [$loan->id, $drawdown->id]), ['cancel_reason' => 'x'])->assertNotFound();

        $id = DB::table('users')->insertGetId(['name' => 'Loan Viewer', 'email' => 'd3b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-loan-register']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->post(route('double-entry.loans.postings.store', $loan->id), ['kind' => 'instalment', 'instalment_no' => 1])->assertForbidden();
        $this->post(route('double-entry.loans.postings.cancel', [$loan->id, $drawdown->id]), ['cancel_reason' => 'x'])->assertForbidden();
        $this->assertSame('posted', DB::table('finance_loan_postings')->where('id', $drawdown->id)->value('status'));
    }
}
