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
 * Finance phase 2, Planning B1b stage 5 (Shakir #48): forecast versions.
 * Rules: docs/plans/finance-phase-2-planning-plan.md section 8. Uses 2031 so no real journals fall in the period.
 */
class GlForecastTest extends TestCase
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
            'name' => 'B1b Staff '.uniqid(), 'email' => 'b1b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo($permissions);

        return $user->fresh();
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function journal(string $date, array $lines): void
    {
        $total = array_sum(array_map(fn ($line) => $line[2] === 'debit' ? $line[1] : 0, $lines));
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'B1B-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'manual', 'description' => 'B1b test',
            'total_debit' => $total, 'total_credit' => $total, 'status' => 'posted',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$code, $amount, $side]) {
            DB::table('journal_entry_items')->insert([
                'journal_entry_id' => $id, 'account_id' => $this->account($code), 'description' => 'B1b',
                'debit_amount' => $side === 'debit' ? $amount : 0, 'credit_amount' => $side === 'credit' ? $amount : 0,
                'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function closeThrough(string $date): void
    {
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2031-01-01', 'closed_through' => $date, 'updated_at' => now()]);
    }

    private function budget(): GlBudget
    {
        $budget = GlBudget::create(['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'name' => 'B1b source', 'kind' => 'budget',
            'fiscal_year_start' => '2031-01-01', 'status' => 'approved', 'approved_at' => now()]);
        foreach ([['4010', '2031-01', 1000], ['4010', '2031-02', 1000], ['4010', '2031-03', 1000], ['5104', '2031-01', 300]] as [$code, $month, $amount]) {
            GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $this->account($code), 'month' => $month, 'cost_centre_id' => null, 'amount' => $amount]);
        }

        return $budget;
    }

    /** January actuals: revenue 700, outsourcing 250. January is closed. */
    private function scene(): GlBudget
    {
        $budget = $this->budget();
        $this->journal('2031-01-15', [['1200', 700, 'debit'], ['4010', 700, 'credit']]);
        $this->journal('2031-01-20', [['5104', 250, 'debit'], ['1200', 250, 'credit']]);
        $this->closeThrough('2031-01-31');

        return $budget;
    }

    private function line(GlBudget $budget, string $code, string $month): ?GlBudgetLine
    {
        return GlBudgetLine::where('gl_budget_id', $budget->id)->where('account_id', $this->account($code))->where('month', $month)->whereNull('cost_centre_id')->first();
    }

    private function makeForecast(GlBudget $source, string $name = 'B1b forecast'): GlBudget
    {
        $this->post(route('double-entry.budgets.forecast', $source), ['name' => $name])->assertRedirect();

        return GlBudget::where('source_budget_id', $source->id)->where('name', $name)->firstOrFail();
    }

    public function test_closed_months_take_actuals_and_refuse_edits(): void
    {
        $this->owner();
        $source = $this->scene();
        $forecast = $this->makeForecast($source);

        $this->assertSame('forecast', $forecast->kind);
        $this->assertSame('draft', $forecast->status);
        $this->assertSame(700.0, (float) $this->line($forecast, '4010', '2031-01')->amount);
        $this->assertNotNull($this->line($forecast, '4010', '2031-01')->actual_locked_at);
        $this->assertSame(250.0, (float) $this->line($forecast, '5104', '2031-01')->amount);
        $this->assertSame(1000.0, (float) $this->line($forecast, '4010', '2031-02')->amount);
        $this->assertNull($this->line($forecast, '4010', '2031-02')->actual_locked_at);
        // The source budget is unchanged.
        $this->assertSame(1000.0, (float) $this->line($source, '4010', '2031-01')->amount);
        $this->assertSame(300.0, (float) $this->line($source, '5104', '2031-01')->amount);

        // Editing a closed month is refused server-side, even when the grid is bypassed.
        $this->put(route('double-entry.budgets.lines', $forecast), ['cost_centre_id' => null, 'rows' => [
            ['account_id' => $this->account('4010'), 'amounts' => ['2031-01' => 5000, '2031-02' => 1200]],
        ]])->assertSessionHasErrors('budget');
        $this->assertSame(700.0, (float) $this->line($forecast, '4010', '2031-01')->amount);
        $this->assertSame(1000.0, (float) $this->line($forecast, '4010', '2031-02')->amount);

        // Open months save.
        $this->put(route('double-entry.budgets.lines', $forecast), ['cost_centre_id' => null, 'rows' => [
            ['account_id' => $this->account('4010'), 'amounts' => ['2031-02' => 1200]],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1200.0, (float) $this->line($forecast, '4010', '2031-02')->amount);

        // The edit page marks the closed month.
        $this->get(route('double-entry.budgets.edit', $forecast))->assertOk()
            ->assertInertia(fn ($page) => $page->where('closedMonths', ['2031-01'])->where('budget.source', 'B1b source'));

        $this->assertDatabaseHas('audit_logs', ['company_id' => self::COMPANY, 'document_type' => 'gl_budget', 'document_id' => $forecast->id, 'action' => 'created']);
    }

    public function test_approved_forecast_is_kept_and_changed_actuals_are_flagged(): void
    {
        $this->owner();
        $source = $this->scene();
        $forecast = $this->makeForecast($source);
        $this->put(route('double-entry.budgets.lines', $forecast), ['cost_centre_id' => null, 'rows' => [
            ['account_id' => $this->account('4010'), 'amounts' => ['2031-02' => 1200]],
        ]])->assertSessionHasNoErrors();

        // Maker-checker: the owner made it, a second person approves it.
        $this->post(route('double-entry.budgets.approve', $forecast))->assertSessionHasErrors('budget');
        $this->login($this->staff(['manage-gl-budgets', 'approve-gl-budgets']));
        $this->post(route('double-entry.budgets.approve', $forecast))->assertSessionHasNoErrors();
        $this->assertSame('approved', $forecast->fresh()->status);

        // An approved forecast does not go back to draft.
        $this->put(route('double-entry.budgets.status', $forecast), ['status' => 'draft'])->assertSessionHasErrors('budget');
        $this->assertSame('approved', $forecast->fresh()->status);

        $this->owner();
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual', 'budget' => $forecast->id] + self::PERIOD))->assertOk()->json();
        $keys = array_column($report['columns'], 'key');
        $this->assertSame(['account', 'original', 'budget', 'actual'], array_slice($keys, 0, 4));
        $this->assertSame('Forecast', $report['columns'][2]['label']);
        $revenue = collect($report['rows'])->first(fn ($row) => str_starts_with((string) ($row['account'] ?? ''), '4010 - '));
        $this->assertSame(3000.0, (float) $revenue['original']);
        $this->assertSame(2900.0, (float) $revenue['budget']);                       // 700 actual + 1200 + 1000
        $this->assertStringNotContainsString('differ from the current posted actual', implode(' | ', $report['notes']));

        // A later January journal (as after reopening the month): the approved forecast is not rewritten, only flagged.
        $this->journal('2031-01-25', [['1200', 50, 'debit'], ['4010', 50, 'credit']]);
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual', 'budget' => $forecast->id] + self::PERIOD))->assertOk()->json();
        $this->assertStringContainsString('1 closed-month forecast amount(s) differ from the current posted actual', implode(' | ', $report['notes']));
        $this->assertSame(700.0, (float) $this->line($forecast, '4010', '2031-01')->amount);
        $this->get(route('double-entry.budgets.edit', $forecast))->assertOk()
            ->assertInertia(fn ($page) => $page->where('changedActuals', [$this->account('4010').'|2031-01']));

        // A new version picks up the new actual; the approved one stays.
        $version = $this->makeForecast($forecast, 'B1b forecast v2');
        $this->assertSame(750.0, (float) $this->line($version, '4010', '2031-01')->amount);
        $this->assertSame(1200.0, (float) $this->line($version, '4010', '2031-02')->amount);
        $this->assertSame(700.0, (float) $this->line($forecast, '4010', '2031-01')->amount);
    }

    public function test_isolation_permissions_and_draft_source(): void
    {
        $this->owner();
        $source = $this->scene();
        $draft = GlBudget::create(['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'name' => 'B1b draft', 'kind' => 'budget',
            'fiscal_year_start' => '2031-01-01', 'status' => 'draft']);
        $this->post(route('double-entry.budgets.forecast', $draft), ['name' => 'Nope'])->assertSessionHasErrors('budget');
        $this->post(route('double-entry.budgets.forecast', $source), ['name' => ''])->assertSessionHasErrors('name');

        $this->login($this->staff(['manage-double-entry-reports']));
        $this->post(route('double-entry.budgets.forecast', $source), ['name' => 'No permission'])->assertForbidden();

        $this->login(User::findOrFail(self::OTHER_COMPANY));
        $this->post(route('double-entry.budgets.forecast', $source), ['name' => 'Other company'])->assertNotFound();
        $this->assertSame(0, GlBudget::where('source_budget_id', $source->id)->count());
    }
}
