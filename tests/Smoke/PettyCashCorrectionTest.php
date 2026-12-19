<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashCorrection;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/** Approved petty cash spending of a closed month is corrected: the month keeps its figures and the money goes back to the fund of the correction day. */
class PettyCashCorrectionTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const PETTY = 'petty-cash-management.';

    private string $from;

    private string $to;

    private PettyCash $old;

    private PettyCash $new;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $this->to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $bank = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->value('id');
        $this->category = $this->make(PettyCashCategory::class, ['name' => 'Correction '.uniqid(),
            'account_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '5200')->value('id')])->id;
        // A fund of last month, and the newest fund, opened today from its closing balance.
        $this->old = $this->make(PettyCash::class, ['date' => $this->from, 'opening_balance' => 0, 'added_amount' => 500, 'total_balance' => 500, 'total_expense' => 0,
            'closing_balance' => 500, 'status' => 1, 'bank_account_id' => $bank]);
    }

    /** Approved on the real page, on a day of last month, from the old fund. */
    private function spending(float $amount = 30): PettyCashExpense
    {
        $this->checkFailure = false;
        $this->ok($this->post(route(self::PETTY.'petty-cash-requests.store'), ['user_id' => self::COMPANY, 'categorie_id' => $this->category, 'requested_amount' => $amount,
            'request_date' => $this->from, 'remarks' => 'Taxi']));
        $request = PettyCashRequest::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->ok($this->put(route(self::PETTY.'petty-cash-requests.update-status', $request), ['status' => '1', 'approved_amount' => $amount, 'approved_at' => $this->from]));
        $this->checkFailure = true;

        return PettyCashExpense::where('request_id', $request->id)->sole();
    }

    private function openNewFund(): void
    {
        $closing = (float) $this->old->fresh()->closing_balance;
        $this->new = $this->make(PettyCash::class, ['date' => now()->toDateString(), 'opening_balance' => $closing, 'added_amount' => 100, 'total_balance' => $closing + 100,
            'total_expense' => 0, 'closing_balance' => $closing + 100, 'status' => 1, 'bank_account_id' => $this->old->bank_account_id]);
    }

    private function correct(PettyCashExpense $expense, array $data = [])
    {
        $this->forgetMessages();

        return $this->post(route(self::PETTY.'petty-cash-expenses.correct', $expense), $data + ['reason' => 'Paid twice']);
    }

    private function fund(PettyCash $fund): array
    {
        $fund = $fund->fresh();

        return array_map('floatval', [$fund->opening_balance, $fund->corrected_amount, $fund->total_balance, $fund->total_expense, $fund->closing_balance]);
    }

    public function test_spending_of_a_closed_month_is_corrected_today(): void
    {
        $expense = $this->spending();
        $this->openNewFund();
        $journal = JournalEntry::where('reference_type', 'petty_cash_expense')->where('reference_id', $expense->id)->sole();
        $this->assertSame($this->from, $journal->journal_date->toDateString());

        $this->correct($expense)->assertSessionHas('error', 'The month of this spending is open. Delete its request or reimbursement instead.');
        $this->closeThrough(self::COMPANY, $this->to);
        $page = $this->get(route(self::PETTY.'petty-cash-expenses.index'))->viewData('page')['props'];
        $row = collect($page['pettycashexpenses']['data'])->firstWhere('id', $expense->id);
        $this->assertSame([$this->to, true, $this->from], [$page['closedThrough'], $page['canCorrect'], substr($row['journal_date'], 0, 10)]);
        $this->delete(route(self::PETTY.'petty-cash-requests.destroy', $expense->request_id))
            ->assertSessionHas('error', fn ($text) => str_contains($text, 'Use Correct on the spending in Petty Cash Expenses'));
        $reports = $this->reportsOf($this->from, $this->to);
        $old = $this->fund($this->old);
        $this->mark();

        $this->correct($expense, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->correct($expense, ['date' => $this->to])->assertSessionHas('error', fn ($text) => str_contains($text, 'is closed'));
        $this->ok($this->correct($expense));
        $this->assertSame(['journal_entry created', 'petty_cash_correction created', 'petty_cash_fund spending_corrected'], $this->recorded(true));

        // The old fund keeps its spending; the fund of today gets the money as a correction.
        $this->assertSame($old, $this->fund($this->old));
        $this->assertSame([470.0, 30.0, 600.0, 0.0, 600.0], $this->fund($this->new));
        $correction = PettyCashCorrection::where('expense_id', $expense->id)->sole();
        $reversal = JournalEntry::where('reversal_of_id', $journal->id)->sole();
        $this->assertSame([$this->new->id, now()->toDateString(), $reversal->id, 'posted', 'petty_cash_correction', 'posted'],
            [$correction->pettycash_id, $correction->correction_date->toDateString(), $correction->journal_entry_id, $journal->fresh()->status, $reversal->reference_type, $reversal->status]);
        $this->assertSame([], DB::table('journal_entry_items')->whereIn('journal_entry_id', [$journal->id, $reversal->id])->groupBy('account_id')
            ->havingRaw('ROUND(SUM(debit_amount - credit_amount), 2) <> 0')->pluck('account_id')->all());
        $this->assertSame([], array_keys(array_diff_assoc($this->reportsOf($this->from, $this->to), $reports)), 'A report of the closed month changed.');
        // A draft fund keeps the correction when its top-up is changed.
        $this->new->forceFill(['status' => 0])->save();
        $this->put(route(self::PETTY.'petty-cashes.update', $this->new), ['date' => now()->toDateString(), 'added_amount' => 150, 'remarks' => 'More', 'bank_account_id' => $this->new->bank_account_id])->assertSessionHas('success');
        $this->assertSame([470.0, 30.0, 650.0, 0.0, 650.0], $this->fund($this->new));

        $this->correct($expense)->assertSessionHas('error', 'This spending is already corrected.');
        $row = collect($this->get(route(self::PETTY.'petty-cash-expenses.index'))->viewData('page')['props']['pettycashexpenses']['data'])->firstWhere('id', $expense->id);
        $this->assertSame('Paid twice', $row['correction']['reason']);
        // Also when the month is opened again, the request cannot be deleted any more: the fund would get the money twice.
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->delete(route(self::PETTY.'petty-cash-requests.destroy', $expense->request_id))->assertSessionHas('error', 'This spending was corrected in a closed month, so it cannot be deleted.');
        $this->assertTrue(PettyCashExpense::whereKey($expense->id)->exists());
    }

    /** On a chosen day before the newest fund: that day's fund gets the correction, the newer fund starts from more. */
    public function test_a_chosen_day_and_the_funds_opened_after_it(): void
    {
        $expense = $this->spending();
        $this->openNewFund();
        $this->old->forceFill(['date' => now()->startOfMonth()->toDateString()])->save();
        $this->closeThrough(self::COMPANY, $this->to);
        $day = now()->startOfMonth()->toDateString();
        if ($day === now()->toDateString()) {
            $this->markTestSkipped('Today is the first day of the month.');
        }

        $this->ok($this->correct($expense, ['date' => $day]));

        $this->assertSame([0.0, 30.0, 530.0, 30.0, 500.0], $this->fund($this->old));
        $this->assertSame([500.0, 0.0, 600.0, 0.0, 600.0], $this->fund($this->new));
        $this->assertSame($day, PettyCashCorrection::where('expense_id', $expense->id)->sole()->correction_date->toDateString());
    }

    public function test_imported_spending_rights_and_another_company_are_refused(): void
    {
        $imported = $this->spending();
        DB::table('journal_entries')->where('reference_type', 'petty_cash_expense')->where('reference_id', $imported->id)
            ->update(['entry_type' => 'manual', 'reference_type' => 'Zoho Petty Cash', 'reference_id' => null]);
        $expense = $this->spending(12);
        $this->closeThrough(self::COMPANY, $this->to);

        $books = $this->books();
        $this->correct($imported)->assertSessionHas('error', fn ($text) => str_contains($text, 'no petty cash journal'));
        $this->assertSame($books, $this->books());

        $this->checkFailure = false;
        $staff = User::forceCreate(['name' => 'Petty staff', 'email' => 'petty-'.uniqid().'@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', ['manage-petty-cash-expenses', 'manage-any-petty-cash-expenses'])->get());
        foreach ([$staff, User::findOrFail(664)] as $user) {
            $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
            $this->correct($expense);
            $this->assertSame(0, PettyCashCorrection::where('expense_id', $expense->id)->count());
        }
    }
}
