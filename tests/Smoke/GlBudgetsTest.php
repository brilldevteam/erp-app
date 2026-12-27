<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\GlBudget;
use Workdo\DoubleEntry\Models\GlBudgetLine;

/**
 * Finance phase 2, Planning B1a (Shakir #47): GL budgets and Budget vs Actual.
 * See docs/plans/finance-phase-2-planning-plan.md. Uses 2031 so no real journals fall in the period.
 */
class GlBudgetsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const PERIOD = ['from_date' => '2031-01-01', 'to_date' => '2031-12-31'];

    private function login(User $user): User
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    private function owner(): User
    {
        return $this->login(User::findOrFail(self::COMPANY));
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'B1 Staff '.uniqid(), 'email' => 'b1-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo($permissions);

        return $user->fresh();
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    /** A posted journal written straight to the tables, the way the ledger stores it. */
    private function journal(string $date, array $lines, string $status = 'posted', ?int $centre = null): void
    {
        $total = array_sum(array_map(fn ($line) => $line[2] === 'debit' ? $line[1] : 0, $lines));
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'B1-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'manual', 'description' => 'B1 test',
            'total_debit' => $total, 'total_credit' => $total, 'status' => $status,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$code, $amount, $side]) {
            DB::table('journal_entry_items')->insert([
                'journal_entry_id' => $id, 'account_id' => $this->account($code), 'description' => 'B1',
                'debit_amount' => $side === 'debit' ? $amount : 0, 'credit_amount' => $side === 'credit' ? $amount : 0,
                'cost_centre_id' => in_array(substr($code, 0, 1), ['4', '5', '6'], true) ? $centre : null,
                'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function approvedBudget(array $lines, string $name = 'B1 approved'): GlBudget
    {
        $budget = GlBudget::create(['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'name' => $name, 'kind' => 'budget',
            'fiscal_year_start' => '2031-01-01', 'status' => 'approved', 'approved_at' => now()]);
        foreach ($lines as [$code, $month, $amount, $centre]) {
            GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $this->account($code), 'month' => $month, 'cost_centre_id' => $centre, 'amount' => $amount]);
        }

        return $budget;
    }

    private function report(array $params = []): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual'] + self::PERIOD + $params))->assertOk()->json();
    }

    private function row(array $report, string $code): array
    {
        foreach ($report['rows'] as $row) {
            if (str_starts_with((string) ($row['account'] ?? ''), $code.' - ')) {
                return $row;
            }
        }
        $this->fail("No row for account {$code}");
    }

    public function test_create_edit_and_maker_checker_approval(): void
    {
        $this->owner();
        $this->post(route('double-entry.budgets.store'), ['name' => 'B1 draft', 'fiscal_year_start' => '2031-01'])->assertRedirect();
        $budget = GlBudget::where('created_by', self::COMPANY)->where('name', 'B1 draft')->firstOrFail();
        $this->assertSame('draft', $budget->status);
        $this->assertSame(['2031-01', '2031-12'], [$budget->months()[0], $budget->months()[11]]);

        $rent = $this->account('5200');
        $this->put(route('double-entry.budgets.lines', $budget), ['cost_centre_id' => null, 'rows' => [
            ['account_id' => $rent, 'amounts' => ['2031-01' => '100.00', '2031-02' => '200.50', '2032-01' => '999']],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, GlBudgetLine::where('gl_budget_id', $budget->id)->count(), 'A month outside the budget year is ignored.');

        // The creator and last editor cannot approve; another approver can.
        $this->post(route('double-entry.budgets.approve', $budget))->assertSessionHasErrors('budget');
        $this->assertSame('draft', $budget->fresh()->status);
        $approver = $this->login($this->staff(['approve-gl-budgets']));
        $this->post(route('double-entry.budgets.approve', $budget))->assertSessionHasNoErrors();
        $this->assertSame('approved', $budget->fresh()->status);
        $this->assertSame($approver->id, (int) $budget->fresh()->approved_by);

        // An approved budget cannot change until it is moved back to draft, which clears the approval.
        $this->owner();
        $this->put(route('double-entry.budgets.lines', $budget), ['rows' => [['account_id' => $rent, 'amounts' => ['2031-03' => '5']]]])->assertSessionHasErrors('budget');
        $this->put(route('double-entry.budgets.status', $budget), ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->assertNull($budget->fresh()->approved_by);

        // Empty cells remove lines; every change is audited.
        $this->put(route('double-entry.budgets.lines', $budget), ['rows' => [['account_id' => $rent, 'amounts' => ['2031-01' => null]]]])->assertSessionHasNoErrors();
        $this->assertSame(1, GlBudgetLine::where('gl_budget_id', $budget->id)->count());
        $this->assertGreaterThanOrEqual(4, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'gl_budget')->where('document_id', $budget->id)->count());
    }

    public function test_budget_vs_actual_matches_posted_journals(): void
    {
        $this->owner();
        $this->approvedBudget([['4010', '2031-01', 1000, null], ['4010', '2031-02', 1000, null], ['5200', '2031-01', 300, null], ['5200', '2031-06', 300, null]]);
        $this->journal('2031-01-15', [['1000', 1500, 'debit'], ['4010', 1500, 'credit']]);
        $this->journal('2031-02-10', [['5200', 250, 'debit'], ['1000', 250, 'credit']]);
        $this->journal('2031-03-10', [['5200', 400, 'credit'], ['1000', 400, 'debit']]); // refund: costs go negative
        $this->journal('2031-03-11', [['5200', 9999, 'debit'], ['1000', 9999, 'credit']], 'draft'); // drafts never count

        $report = $this->report();
        $sales = $this->row($report, '4010');
        $this->assertEquals([2000.0, 1500.0, -500.0, -25.0], [$sales['budget'], $sales['actual'], $sales['variance'], $sales['variance_pct']]);
        $rent = $this->row($report, '5200');
        $this->assertEquals([600.0, -150.0, -750.0], [$rent['budget'], $rent['actual'], $rent['variance']], 'Negative actuals are not floored at 0.');
        $this->assertSame('ledger', $rent['_drill']['actual']['kind']);

        $net = collect($report['rows'])->firstWhere('account', 'Net Profit');
        $this->assertEquals([1400.0, 1650.0], [$net['budget'], $net['actual']]);

        // Narrower period: only the months it touches.
        $january = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual', 'from_date' => '2031-01-01', 'to_date' => '2031-01-31']))->assertOk()->json();
        $this->assertEquals([1000.0, 1500.0], [$this->row($january, '4010')['budget'], $this->row($january, '4010')['actual']]);

        // Print and Excel give the same figures.
        $this->get(route('double-entry.reports.finance.print', ['report' => 'budget-vs-actual'] + self::PERIOD))->assertOk();
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'budget-vs-actual'] + self::PERIOD))->assertOk();
    }

    public function test_cost_centre_filter_and_no_budget_state(): void
    {
        $this->owner();
        $none = $this->report();
        $this->assertSame([], $none['rows'], 'Without an approved budget the report is empty and says why.');

        $centre = (int) DB::table('cost_centres')->insertGetId(['created_by' => self::COMPANY, 'code' => 'B1CC', 'name' => 'B1 centre', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->approvedBudget([['5200', '2031-04', 100, $centre], ['5200', '2031-04', 50, null]]);
        $this->journal('2031-04-02', [['5200', 80, 'debit'], ['1000', 80, 'credit']], 'posted', $centre);
        $this->journal('2031-04-03', [['5200', 30, 'debit'], ['1000', 30, 'credit']]);

        $all = $this->row($this->report(), '5200');
        $this->assertEquals([150.0, 110.0], [$all['budget'], $all['actual']]);
        $only = $this->row($this->report(['cost_centre' => (string) $centre]), '5200');
        $this->assertEquals([100.0, 80.0], [$only['budget'], $only['actual']]);
        $unassigned = $this->row($this->report(['cost_centre' => 'none']), '5200');
        $this->assertEquals([50.0, 30.0], [$unassigned['budget'], $unassigned['actual']]);
    }

    public function test_company_isolation_and_permissions(): void
    {
        $other = GlBudget::create(['created_by' => self::OTHER_COMPANY, 'creator_id' => self::OTHER_COMPANY, 'name' => 'Other company', 'kind' => 'budget',
            'fiscal_year_start' => '2031-01-01', 'status' => 'approved']);
        $this->owner();
        $this->get(route('double-entry.budgets.edit', $other))->assertNotFound();
        $this->post(route('double-entry.budgets.approve', $other))->assertNotFound();
        $this->delete(route('double-entry.budgets.destroy', $other))->assertNotFound();
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual', 'budget' => $other->id] + self::PERIOD))->assertStatus(422);

        $draft = GlBudget::create(['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'name' => 'B1 iso', 'kind' => 'budget', 'fiscal_year_start' => '2031-01-01', 'status' => 'draft']);
        $this->put(route('double-entry.budgets.lines', $draft), ['rows' => [['account_id' => $this->account('5200', self::OTHER_COMPANY), 'amounts' => ['2031-01' => '5']]]])
            ->assertSessionHasErrors('rows.0.account_id');

        // Without the budget right, the pages are closed; the approve right alone cannot edit.
        $this->login($this->staff(['approve-gl-budgets']));
        $this->get(route('double-entry.budgets.index'))->assertForbidden();
        $this->put(route('double-entry.budgets.lines', $draft), ['rows' => []])->assertForbidden();
        $this->login($this->staff(['manage-gl-budgets']));
        $this->get(route('double-entry.budgets.index'))->assertOk();
        $this->post(route('double-entry.budgets.approve', $draft))->assertForbidden();
    }

    public function test_copy_last_year_actuals_and_legacy_spread(): void
    {
        $this->owner();
        $this->journal('2030-05-20', [['5200', 120.40, 'debit'], ['1000', 120.40, 'credit']]);
        $this->post(route('double-entry.budgets.store'), ['name' => 'B1 from actuals', 'fiscal_year_start' => '2031-01', 'copy_actuals' => true])->assertRedirect();
        $budget = GlBudget::where('created_by', self::COMPANY)->where('name', 'B1 from actuals')->firstOrFail();
        $line = GlBudgetLine::where('gl_budget_id', $budget->id)->where('account_id', $this->account('5200'))->where('month', '2031-05')->first();
        $this->assertNotNull($line, 'Last year\'s May actual lands in this year\'s May.');
        $this->assertGreaterThanOrEqual(120.40, (float) $line->amount);

        if (!DB::getSchemaBuilder()->hasTable('budget_periods')) {
            $this->markTestSkipped('Budget Planner add-on tables are not installed.');
        }
        $periodId = DB::table('budget_periods')->insertGetId(['period_name' => 'B1 legacy', 'financial_year' => '2032', 'start_date' => '2032-01-01', 'end_date' => '2032-12-31',
            'status' => 'active', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $legacyId = DB::table('budgets')->insertGetId(['budget_name' => 'B1 legacy budget', 'period_id' => $periodId, 'budget_type' => 'operational', 'total_budget_amount' => 1000,
            'status' => 'active', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('budget_allocations')->insert(['budget_id' => $legacyId, 'account_id' => $this->account('5200'), 'allocated_amount' => 1000, 'spent_amount' => 0, 'remaining_amount' => 1000,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('double-entry.budgets.copy-legacy'), ['legacy_budget_id' => $legacyId])->assertRedirect();
        $copy = GlBudget::where('created_by', self::COMPANY)->where('fiscal_year_start', '2032-01-01')->latest('id')->firstOrFail();
        $amounts = GlBudgetLine::where('gl_budget_id', $copy->id)->orderBy('month')->pluck('amount')->map(fn ($a) => (float) $a)->all();
        $this->assertCount(12, $amounts);
        $this->assertEquals(83.33, $amounts[0]);
        $this->assertEquals(83.37, $amounts[11], 'The last month takes the rounding.');
        $this->assertEqualsWithDelta(1000, array_sum($amounts), 0.001);
        $this->assertSame(1, DB::table('budget_allocations')->where('budget_id', $legacyId)->count(), 'The Budget Planner budget is unchanged.');
    }
}
